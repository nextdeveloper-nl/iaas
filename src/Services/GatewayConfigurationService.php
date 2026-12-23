<?php

namespace NextDeveloper\IAAS\Services;

use NextDeveloper\Events\Services\AgentCommandService;
use NextDeveloper\IAAS\Database\Models\Gateways;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;

/**
 * Single source for the versioned gateway configuration document (gateway.json, schema
 * v1 - see docs/gateways/gateway-config-schema.md and leo's
 * docs/firewall/gateway-config.sample.json).
 *
 * There is exactly one document shape for every firewall, whatever the agent or vendor behind
 * it - the firewall agent translates it to its own backend. Nothing here (or in the push) is
 * vendor-specific.
 *
 * The same document is written to the firewall VM's config ISO at provisioning time
 * (VirtualMachinesXenService::updateConfigurationIso) and pushed to the running agent
 * over NATS whenever Gateways.gateway_data changes (Jobs\Gateways\PushGatewayConfiguration),
 * so both paths can never drift apart.
 */
class GatewayConfigurationService
{
    public const SCHEMA_VERSION = '1.0';

    /**
     * A VM gets the gateway configuration when its image is a firewall image
     * (RepositoryImages.os = 'firewall'), whatever the vendor.
     */
    public static function isFirewall(VirtualMachines $vm): bool
    {
        $image = VirtualMachinesService::getRepositoryImage($vm);

        $os = $image?->os ?: $vm->os;

        return strcasecmp(trim((string) $os), 'firewall') === 0;
    }

    public static function getGatewayForVirtualMachine(VirtualMachines $vm): ?Gateways
    {
        return Gateways::withoutGlobalScope(AuthorizationScope::class)
            ->where('iaas_virtual_machine_id', $vm->id)
            ->first();
    }

    /**
     * The document for a firewall VM, or null when the VM isn't a firewall. A firewall
     * VM without a Gateways row yet (the row is created right after the VM) still gets a
     * valid empty document so the agent has a schema version to start from.
     */
    public static function buildForVirtualMachine(VirtualMachines $vm): ?array
    {
        if (!self::isFirewall($vm)) {
            return null;
        }

        $gateway = self::getGatewayForVirtualMachine($vm);

        if ($gateway) {
            return self::build($gateway);
        }

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'gateway'        => [
                'uuid'         => null,
                'revision'     => 1,
                'generated_at' => now()->toIso8601String(),
            ],
        ];
    }

    public static function build(Gateways $gateway): array
    {
        $data = self::normalize((array) ($gateway->gateway_data ?? []));

        $revision = (int) ($data['gateway']['revision'] ?? 1);

        //  gateway identity always comes from the row, never from stored data.
        unset($data['schema_version'], $data['gateway']);

        return array_merge([
            'schema_version' => self::SCHEMA_VERSION,
            'gateway'        => [
                'uuid'         => $gateway->uuid,
                'revision'     => max(1, $revision),
                'generated_at' => now()->toIso8601String(),
            ],
        ], $data);
    }

    /**
     * Rows written before the schema existed hold {rules: [...], nat: [...]}. Move them to
     * their v1 homes (firewall.rules, nat.port_forwards) so the agent only ever sees one shape.
     */
    public static function normalize(array $data): array
    {
        if (isset($data['rules']) && is_array($data['rules'])) {
            $data['firewall']['rules'] = array_merge($data['firewall']['rules'] ?? [], $data['rules']);
            unset($data['rules']);
        }

        if (isset($data['nat']) && is_array($data['nat']) && array_is_list($data['nat'])) {
            $data['nat'] = ['port_forwards' => $data['nat']];
        }

        return $data;
    }

    /**
     * Sends the current document to the gateway VM's agent over NATS (firewall.config.apply).
     * The agent diffs it by entity uuid and ignores a revision it has already applied.
     * AgentTimeoutException propagates so callers (the queue job) can retry.
     *
     * @throws \Exception when the gateway has no VM or the agent rejects/fails the operation
     */
    public static function push(Gateways $gateway): void
    {
        $vm = $gateway->virtualMachines;

        if (!$vm) {
            throw new \Exception("Gateway {$gateway->uuid} has no underlying VM to reach its agent.");
        }

        $document = self::build($gateway);

        $result  = app(AgentCommandService::class)->send('vm', $vm->uuid, 'firewall.config.apply', [
            'revision' => $document['gateway']['revision'],
            'config'   => $document,
        ], 120);

        $payload = $result['payload'] ?? [];
        $status  = $payload['status'] ?? 'failed';

        if ($status !== 'completed') {
            throw new \Exception("Agent operation 'firewall.config.apply' {$status}: " . ($payload['message'] ?? 'no message'));
        }
    }

    /**
     * The revision stored in gateway_data (gateway.revision, not the row's own column, so no
     * migration is needed). Used by the observer to bump it on every change.
     */
    public static function revisionOf(?array $gatewayData): int
    {
        return (int) ($gatewayData['gateway']['revision'] ?? 0);
    }
}
