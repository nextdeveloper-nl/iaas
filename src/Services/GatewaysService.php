<?php

namespace NextDeveloper\IAAS\Services;

use App\Services\IAAS\VirtualMachineServices;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use NextDeveloper\Commons\Exceptions\NotFoundException;
use NextDeveloper\Commons\Helpers\MetaHelper;
use NextDeveloper\IAAS\Actions\VirtualMachines\Commit;
use NextDeveloper\IAAS\Contracts\FirewallRuleCapableInterface;
use NextDeveloper\IAAS\Contracts\NatCapableInterface;
use NextDeveloper\IAAS\Database\Models\Gateways;
use NextDeveloper\IAAS\Database\Models\Networks;
use NextDeveloper\IAAS\Database\Models\RepositoryImages;
use NextDeveloper\IAAS\Exceptions\CannotFindAvailableResourceException;
use NextDeveloper\IAAS\Jobs\Gateways\CollectGatewayCredentials;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractGatewaysService;
use NextDeveloper\IAAS\Services\Hypervisors\GatewayDriverManager;
use NextDeveloper\IAAS\ValueObjects\GatewayHealthStatus;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * This class is responsible from managing the data for Gateways
 *
 * Class GatewaysService.
 *
 * @package NextDeveloper\IAAS\Database\Models
 */
class GatewaysService extends AbstractGatewaysService
{

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * Overrides AbstractGatewaysService::create() to strip credential fields
     * (ssh_username/ssh_password/api_token/api_url) from non-privileged requests -
     * these are meant to be populated by CollectGatewayCredentials/driver bootstrap()
     * during provisioning, not set directly by a client. Direct POST /iaas/gateways is
     * kept available (not removed, to avoid breaking existing route consumers) only for
     * a datacenter-admin/cloud-node-admin manually attaching an already-existing VM as a
     * gateway; everyone else should provision through GatewaysService::provisionForNetwork()
     * (via Actions\Networks\Create or the explicit Actions\Gateways\ProvisionGateway action) instead.
     */
    public static function create(array $data)
    {
        if (!(UserHelper::hasRole('datacenter-admin') || UserHelper::hasRole('cloud-node-admin'))) {
            unset($data['ssh_username'], $data['ssh_password'], $data['api_token'], $data['api_url']);
        }

        return parent::create($data);
    }

    /**
     * Provisions a firewall VM for $network and creates its Gateways row - the shared
     * implementation behind both the implicit "network created" flow
     * (Actions\Networks\Create, gated by its own create_gateway param) and the
     * explicit, user-triggered Actions\Gateways\ProvisionGateway action.
     *
     * Throws CannotFindAvailableResourceException (same exception type
     * ComputePoolsService::getDefaultPool()/NetworksService::getPublicNetwork() already
     * use for identical "nothing matched" situations below) when the gateway_type has
     * no configured image mapping, or no RepositoryImages row matches it - both are
     * real misconfigurations, not expected states, and previously caused an uncaught
     * TypeError (null->uuid) that silently killed the queued provisioning job instead
     * of surfacing anything to the caller. Callers are expected to catch this and
     * report it clearly (see Actions\Networks\Create and Actions\Gateways\ProvisionGateway).
     *
     * @param  Networks  $network
     * @param  array  $overrides  may contain 'gateway_type' to pick a driver other than
     *                            config('leo.iaas.default_firewall_type'), and/or
     *                            'repository_image_id' (a RepositoryImages uuid) to pin
     *                            the gateway to a specific firewall image instead of the
     *                            config-driven os/distro/version lookup below.
     * @throws CannotFindAvailableResourceException
     */
    public static function provisionForNetwork(Networks $network, array $overrides = []): ?Gateways
    {
        $cloudNode = NetworksService::getCloudNode($network);

        $gatewayType = $overrides['gateway_type'] ?? config('leo.iaas.default_firewall_type');

        $repositories = CloudNodesService::getRepositories($cloudNode);

        if (!empty($overrides['repository_image_id'])) {
            $repositoryImage = RepositoryImages::where('uuid', $overrides['repository_image_id'])
                ->where('os', 'firewall')
                ->whereIn('iaas_repository_id', $repositories->pluck('id'))
                ->first();

            if (!$repositoryImage) {
                throw new CannotFindAvailableResourceException(
                    "The requested firewall image \"{$overrides['repository_image_id']}\" was not found, " .
                    "is not a firewall image, or is not available on cloud node \"{$cloudNode->name}\"."
                );
            }
        } else {
            $imageConfig = config('leo.iaas.firewalls.' . $gatewayType);

            if (!$imageConfig) {
                throw new CannotFindAvailableResourceException(
                    "We don't have an image configuration for gateway type \"{$gatewayType}\". " .
                    'Please consult to your cloud provider.'
                );
            }

            $repositoryImage = RepositoryImages::where([
                'os'        =>  $imageConfig['os'],
                'distro'    =>  $imageConfig['distro'],
                'version'   =>  $imageConfig['version'],
            ])
                ->whereIn('iaas_repository_id', $repositories->pluck('id'))
                ->first();

            if (!$repositoryImage) {
                throw new CannotFindAvailableResourceException(
                    "We cannot find a firewall image matching \"{$imageConfig['distro']} {$imageConfig['version']}\" " .
                    "for gateway type \"{$gatewayType}\" on cloud node \"{$cloudNode->name}\". " .
                    'Please consult to your cloud provider.'
                );
            }
        }

        $defaultComputePool = ComputePoolsService::getDefaultPool($cloudNode);

        $publicNetwork = NetworksService::getPublicNetwork($cloudNode);

        $firewall = VirtualMachineServices::createWizard([
            'iaas_repository_image_id' =>  $repositoryImage->uuid,
            'iaas_compute_pool_id'  =>  $defaultComputePool->uuid,
            'iaas_network_id' => $publicNetwork->uuid,
            'name' => $network->name . ' VDC Firewall',
            'ram' => '2gb',
            'cpu' => 2,
            'disk' => 20,
            'backup_interval'     =>  'none',
            'backup_time'       =>  'in:12+4',
            'monitoring_enabled'    =>  false,
            'auto_deploy'       =>  false,
            'boot_after_deploy' =>  true,
        ]);

        $vif = VirtualNetworkCardsService::create([
            'name'  =>  'eth1',
            'iaas_virtual_machine_id'   =>  $firewall->id,
            'iaas_network_id'   =>  $network->id
        ]);

        if($vif) {
            MetaHelper::set($vif, 'auto_add_ip_v4', false);

            IpAddressesService::create([
                'iaas_network_id'   =>  $network->id,
                'iaas_virtual_network_card_id'  =>  $vif->id,
                'ip_addr'   =>  '10.128.0.1/32',
            ]);
        }

        $gateway = self::create([
            'name'  =>  $network->name . ' Gateway',
            'iaas_virtual_machine_id'   =>  $firewall->id,
            'gateway_data'  =>  [],
            'gateway_type'  =>  $gatewayType,
            'is_public'  =>  false
        ]);

        dispatch(new Commit($firewall));

        //  Credentials (ssh_username/ssh_password/api_token/api_url) can't be populated
        //  synchronously here - the VM hasn't booted yet. CollectGatewayCredentials polls
        //  until it's reachable, then runs the driver's bootstrap() and writes them back.
        dispatch((new CollectGatewayCredentials($gateway))->delay(now()->addMinutes(3)));

        Log::info(__METHOD__ . " | Provisioned gateway {$gateway->uuid} for network {$network->uuid}");

        return $gateway;
    }

    /**
     * Reachability/API-auth status for a gateway, via its driver's healthCheck().
     */
    public static function getHealth(string $gatewayRef): GatewayHealthStatus
    {
        $gateway = self::getByRef($gatewayRef);

        $driver = app(GatewayDriverManager::class)->requireAdapter($gateway);

        return $driver->healthCheck($gateway);
    }

    /** @return \NextDeveloper\IAAS\ValueObjects\GatewayFirewallRule[] */
    public static function listFirewallRules(string $gatewayRef): array
    {
        return self::firewallRuleDriver($gatewayRef, function ($driver, $gateway) {
            return $driver->listRules($gateway);
        });
    }

    public static function createFirewallRule(string $gatewayRef, array $rule): \NextDeveloper\IAAS\ValueObjects\GatewayFirewallRule
    {
        return self::firewallRuleDriver($gatewayRef, function ($driver, $gateway) use ($rule) {
            return $driver->createRule($gateway, $rule);
        });
    }

    public static function deleteFirewallRule(string $gatewayRef, string $ruleRef): bool
    {
        return self::firewallRuleDriver($gatewayRef, function ($driver, $gateway) use ($ruleRef) {
            return $driver->deleteRule($gateway, $ruleRef);
        });
    }

    /** @return \NextDeveloper\IAAS\ValueObjects\GatewayPortForward[] */
    public static function listPortForwards(string $gatewayRef): array
    {
        return self::natDriver($gatewayRef, function ($driver, $gateway) {
            return $driver->listPortForwards($gateway);
        });
    }

    public static function createPortForward(string $gatewayRef, array $forward): \NextDeveloper\IAAS\ValueObjects\GatewayPortForward
    {
        return self::natDriver($gatewayRef, function ($driver, $gateway) use ($forward) {
            return $driver->createPortForward($gateway, $forward);
        });
    }

    public static function deletePortForward(string $gatewayRef, string $forwardRef): bool
    {
        return self::natDriver($gatewayRef, function ($driver, $gateway) use ($forwardRef) {
            return $driver->deletePortForward($gateway, $forwardRef);
        });
    }

    /**
     * Resolves the gateway + its driver and runs $callback against it, guarding that the
     * driver actually supports firewall-rule management (same instanceof-guard convention
     * as VirtualMachineManager's snapshot/clone capability checks).
     */
    private static function firewallRuleDriver(string $gatewayRef, \Closure $callback)
    {
        $gateway = self::getByRef($gatewayRef);
        $driver = app(GatewayDriverManager::class)->requireAdapter($gateway);

        if (!$driver instanceof FirewallRuleCapableInterface) {
            throw new \Exception("Gateway type {$gateway->gateway_type} does not support firewall rule management");
        }

        return $callback($driver, $gateway);
    }

    /**
     * Same as firewallRuleDriver(), guarding NAT/port-forward capability instead.
     */
    private static function natDriver(string $gatewayRef, \Closure $callback)
    {
        $gateway = self::getByRef($gatewayRef);
        $driver = app(GatewayDriverManager::class)->requireAdapter($gateway);

        if (!$driver instanceof NatCapableInterface) {
            throw new \Exception("Gateway type {$gateway->gateway_type} does not support NAT/port-forward management");
        }

        return $callback($driver, $gateway);
    }

    // -- Configuration document (gateway.json, schema v1) ---------------------------------
    //
    //  Every write below only edits Gateways.gateway_data and saves it through update(). The
    //  GatewaysObserver then validates the whole document (a bad edit is a 422 and nothing is
    //  stored), bumps its revision, and queues the NATS push to the firewall agent. Nothing here
    //  is vendor-specific.

    /**
     * The complete configuration document as the agent receives it.
     */
    public static function getConfiguration(string $gatewayRef): array
    {
        return GatewayConfigurationService::build(self::requireByRef($gatewayRef));
    }

    /**
     * Replaces the whole configuration. The body is a configuration document; its identity keys
     * (schema_version, gateway) are ignored because the platform owns them.
     */
    public static function replaceConfiguration(string $gatewayRef, array $document, ?int $expectedRevision = null): array
    {
        $gateway = self::requireByRef($gatewayRef);
        self::assertRevision($gateway, $expectedRevision);

        unset($document['schema_version'], $document['gateway']);

        return self::saveConfiguration($gateway, $document, null);
    }

    /**
     * Reads one node (list, entity or object) of the configuration, e.g. "dhcp/servers/dh-0001".
     *
     * @throws NotFoundException
     */
    public static function getConfigurationNode(string $gatewayRef, string $path): mixed
    {
        $gateway = self::requireByRef($gatewayRef);

        try {
            return GatewayConfigurationEditor::get(self::storedConfiguration($gateway), $path);
        } catch (\OutOfBoundsException $e) {
            throw new NotFoundException($e->getMessage());
        }
    }

    /**
     * Applies one edit - $operation is add (POST), put (PUT), patch (PATCH) or remove (DELETE) -
     * and returns {revision, data}: the new revision and the node as it is now (null after remove).
     *
     * @throws NotFoundException    unknown path or missing entity
     * @throws ValidationException  the edit is not allowed here, or the resulting document is invalid
     */
    public static function editConfiguration(string $gatewayRef, string $operation, string $path, array $payload = [], ?int $expectedRevision = null): array
    {
        $gateway = self::requireByRef($gatewayRef);
        self::assertRevision($gateway, $expectedRevision);

        try {
            $document = match ($operation) {
                'add'    => GatewayConfigurationEditor::add(self::storedConfiguration($gateway), $path, $payload),
                'put'    => GatewayConfigurationEditor::put(self::storedConfiguration($gateway), $path, $payload),
                'patch'  => GatewayConfigurationEditor::patch(self::storedConfiguration($gateway), $path, $payload),
                'remove' => GatewayConfigurationEditor::remove(self::storedConfiguration($gateway), $path),
            };
        } catch (\OutOfBoundsException $e) {
            throw new NotFoundException($e->getMessage());
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['path' => [$e->getMessage()]]);
        }

        //  An added entity gets its id generated by the editor; read it back from the saved document.
        return self::saveConfiguration($gateway, $document, $operation === 'remove' ? null : $path, $operation === 'add' ? $payload : null);
    }

    private static function requireByRef(string $gatewayRef): Gateways
    {
        $gateway = self::getByRef($gatewayRef);

        if (!$gateway) {
            throw new NotFoundException('Gateway not found.');
        }

        return $gateway;
    }

    /** gateway_data in the current (v1) shape, without the identity keys the platform owns. */
    private static function storedConfiguration(Gateways $gateway): array
    {
        $data = GatewayConfigurationService::normalize((array) ($gateway->gateway_data ?? []));

        unset($data['schema_version']);

        return $data;
    }

    /**
     * Optimistic concurrency: a client that read revision N and sends it back gets a 409 when the
     * configuration has moved on, instead of silently overwriting someone else's edit.
     */
    private static function assertRevision(Gateways $gateway, ?int $expected): void
    {
        if ($expected === null) {
            return;
        }

        $current = max(1, GatewayConfigurationService::revisionOf((array) ($gateway->gateway_data ?? [])));

        if ($expected !== $current) {
            abort(409, "Gateway configuration is at revision {$current}, not {$expected}. Reload it and retry.");
        }
    }

    private static function saveConfiguration(Gateways $gateway, array $document, ?string $path, ?array $added = null): array
    {
        //  The observer validates this on save (ValidationException -> 422) and bumps the revision.
        $saved = self::update($gateway->uuid, ['gateway_data' => $document]);

        $data = (array) ($saved->gateway_data ?? []);

        $node = null;

        if ($path !== null) {
            //  After an add, the new entity sits at the end of the list - return it with its id.
            $node = $added !== null
                ? last((array) GatewayConfigurationEditor::get($data, $path))
                : GatewayConfigurationEditor::get($data, $path);
        }

        return [
            'revision' => max(1, GatewayConfigurationService::revisionOf($data)),
            'data'     => $node,
        ];
    }
}
