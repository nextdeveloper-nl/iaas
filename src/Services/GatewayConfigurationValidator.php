<?php

namespace NextDeveloper\IAAS\Services;

use Illuminate\Validation\ValidationException;
use NextDeveloper\IAAS\Helpers\JsonSchemaValidator;

/**
 * Validates a gateway configuration document (schema v1) in two layers: the structure against
 * schemas/gateway-config.v1.json, then the references between entities (a group named by an
 * account must exist, a load-balancer frontend's certificate must exist, ...), which a JSON
 * Schema cannot express. Nothing here is vendor-specific - the same rules apply to every firewall.
 */
class GatewayConfigurationValidator
{
    private const SCHEMA_PATH = __DIR__ . '/../../schemas/gateway-config.v1.json';

    /** Interface names a rule may use besides the ones declared under "interfaces". */
    private const BUILT_IN_INTERFACES = ['wan', 'lan', 'any', 'openvpn', 'wireguard', 'ipsec'];

    /**
     * Validates stored gateway_data (the form kept on the Gateways row, which may lack the
     * identity fields and may still be in the pre-schema {rules, nat} shape).
     *
     * @return string[]
     */
    public static function errorsForGatewayData(?array $gatewayData): array
    {
        $document = GatewayConfigurationService::normalize($gatewayData ?? []);

        $document['schema_version'] = $document['schema_version'] ?? GatewayConfigurationService::SCHEMA_VERSION;
        $document['gateway']        = ($document['gateway'] ?? []) + ['revision' => 1];

        return self::errors($document);
    }

    /**
     * @return string[]
     */
    public static function errors(array $document): array
    {
        $errors = JsonSchemaValidator::fromFile(self::SCHEMA_PATH)->validate($document);

        //  References only make sense on a structurally valid document.
        if (!empty($errors)) {
            return $errors;
        }

        return self::referenceErrors($document);
    }

    /**
     * @throws ValidationException (renders as HTTP 422 with the messages under gateway_data)
     */
    public static function assertValidGatewayData(?array $gatewayData): void
    {
        $errors = self::errorsForGatewayData($gatewayData);

        if (!empty($errors)) {
            throw ValidationException::withMessages(['gateway_data' => $errors]);
        }
    }

    private static function referenceErrors(array $d): array
    {
        $errors = [];

        //  1. every entity id must be unique across the whole document.
        $seen = [];
        foreach (self::collectIds($d) as [$path, $id]) {
            if (isset($seen[$id])) {
                $errors[] = "{$path}: id '{$id}' is already used by {$seen[$id]}";
            } else {
                $seen[$id] = $path;
            }
        }

        $ids = fn (array $items) => array_column($items, 'uuid');

        $groups       = $ids($d['users']['groups'] ?? []);
        $accounts     = $ids($d['users']['accounts'] ?? []);
        $schedules    = $ids($d['firewall']['schedules'] ?? []);
        $authorities  = $ids($d['certificates']['authorities'] ?? []);
        $certificates = $ids($d['certificates']['certificates'] ?? []);
        $acme         = $ids($d['certificates']['acme'] ?? []);
        $backends     = $ids($d['load_balancer']['backends'] ?? []);
        $aliases      = array_column($d['firewall']['aliases'] ?? [], 'name');
        $interfaces   = array_merge(self::BUILT_IN_INTERFACES, array_column($d['interfaces'] ?? [], 'id'));

        $must = function (?string $value, array $allowed, string $path, string $what) use (&$errors) {
            if ($value !== null && !in_array($value, $allowed, true)) {
                $errors[] = "{$path} refers to unknown {$what} '{$value}'";
            }
        };

        $alias = function (mixed $value, string $path) use (&$errors, $aliases) {
            if (is_string($value) && str_starts_with($value, 'alias:') && !in_array(substr($value, 6), $aliases, true)) {
                $errors[] = "{$path} refers to unknown alias '" . substr($value, 6) . "'";
            }
        };

        foreach ($d['users']['accounts'] ?? [] as $i => $account) {
            foreach ($account['groups'] ?? [] as $g) {
                $must($g, $groups, "users.accounts[{$i}].groups", 'group');
            }
        }

        foreach ($d['system']['admin_access'] ?? [] as $service => $access) {
            foreach ($access['allowed_sources'] ?? [] as $source) {
                $alias($source, "system.admin_access.{$service}.allowed_sources");
            }
        }

        foreach ($d['firewall']['rules'] ?? [] as $i => $rule) {
            $must($rule['interface'], $interfaces, "firewall.rules[{$i}].interface", 'interface');
            $must($rule['schedule'] ?? null, $schedules, "firewall.rules[{$i}].schedule", 'schedule');
            foreach (['source', 'destination', 'source_port', 'destination_port'] as $field) {
                $alias($rule[$field] ?? null, "firewall.rules[{$i}].{$field}");
            }
        }

        foreach ($d['firewall']['rate_limits'] ?? [] as $i => $limit) {
            $must($limit['overload_alias'] ?? null, $aliases, "firewall.rate_limits[{$i}].overload_alias", 'alias');
        }

        foreach ($d['nat']['port_forwards'] ?? [] as $i => $forward) {
            $must($forward['interface'], $interfaces, "nat.port_forwards[{$i}].interface", 'interface');
            $alias($forward['external_port'], "nat.port_forwards[{$i}].external_port");
        }

        foreach ($d['nat']['one_to_one'] ?? [] as $i => $map) {
            $must($map['interface'], $interfaces, "nat.one_to_one[{$i}].interface", 'interface');
        }

        foreach ($d['dhcp']['servers'] ?? [] as $i => $server) {
            $must($server['interface'], $interfaces, "dhcp.servers[{$i}].interface", 'interface');
        }

        foreach ($d['certificates']['certificates'] ?? [] as $i => $cert) {
            $must($cert['ca'] ?? null, $authorities, "certificates.certificates[{$i}].ca", 'certificate authority');
            $must($cert['acme'] ?? null, $acme, "certificates.certificates[{$i}].acme", 'ACME order');

            if (($cert['source'] ?? null) === 'acme' && empty($cert['acme'])) {
                $errors[] = "certificates.certificates[{$i}] has source 'acme' but no 'acme' reference";
            }
        }

        foreach ($d['vpn']['wireguard'] ?? [] as $i => $tunnel) {
            foreach ($tunnel['peers'] ?? [] as $j => $peer) {
                $must($peer['user'] ?? null, $accounts, "vpn.wireguard[{$i}].peers[{$j}].user", 'user');
            }
        }

        foreach ($d['vpn']['openvpn']['servers'] ?? [] as $i => $server) {
            $must($server['certificate'], $certificates, "vpn.openvpn.servers[{$i}].certificate", 'certificate');
            $must($server['ca'], $authorities, "vpn.openvpn.servers[{$i}].ca", 'certificate authority');
            foreach ($server['auth']['user_groups'] ?? [] as $g) {
                $must($g, $groups, "vpn.openvpn.servers[{$i}].auth.user_groups", 'group');
            }
        }

        foreach ($d['load_balancer']['frontends'] ?? [] as $i => $frontend) {
            $must($frontend['ssl']['certificate'] ?? null, $certificates, "load_balancer.frontends[{$i}].ssl.certificate", 'certificate');
            $must($frontend['default_backend'] ?? null, $backends, "load_balancer.frontends[{$i}].default_backend", 'backend');
            foreach ($frontend['rules'] ?? [] as $j => $rule) {
                $must($rule['backend'], $backends, "load_balancer.frontends[{$i}].rules[{$j}].backend", 'backend');
            }
            if (!empty($frontend['ssl']['enabled']) && empty($frontend['ssl']['certificate'])) {
                $errors[] = "load_balancer.frontends[{$i}] enables ssl but names no certificate";
            }
        }

        foreach ($d['proxy']['forward']['interfaces'] ?? [] as $iface) {
            $must($iface, $interfaces, 'proxy.forward.interfaces', 'interface');
        }

        foreach ($d['security']['ids_ips']['interfaces'] ?? [] as $iface) {
            $must($iface, $interfaces, 'security.ids_ips.interfaces', 'interface');
        }

        foreach ($d['ha']['virtual_ips'] ?? [] as $i => $vip) {
            $must($vip['interface'], $interfaces, "ha.virtual_ips[{$i}].interface", 'interface');
        }

        return $errors;
    }

    /**
     * @return array<int, array{0: string, 1: string}> [path, id] for every entity id in the document
     */
    private static function collectIds(array $d): array
    {
        $found = [];

        $walk = function (mixed $node, string $path) use (&$walk, &$found) {
            if (!is_array($node)) {
                return;
            }

            if (!array_is_list($node) && isset($node['uuid']) && is_string($node['uuid'])) {
                $found[] = [$path, $node['uuid']];
            }

            foreach ($node as $key => $child) {
                //  gateway.uuid is the gateway's own id, not an entity of the document.
                if ($path === '$' && $key === 'gateway') {
                    continue;
                }
                $walk($child, is_int($key) ? "{$path}[{$key}]" : ($path === '$' ? $key : "{$path}.{$key}"));
            }
        };

        $walk($d, '$');

        return $found;
    }
}
