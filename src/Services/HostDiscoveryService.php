<?php

namespace NextDeveloper\IAAS\Services;

use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\IAAS\Exceptions\HostDiscoveryException;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\AbstractXenService;
use NextDeveloper\IAM\Helpers\UserHelper;
use phpseclib3\Net\SSH2;

/**
 * Read-only discovery of the hosts of a XenServer / XCP-ng pool, used by the "New cloud node"
 * wizard BEFORE any node/pool/member exists.
 *
 * It opens a short SSH session to one host with the credentials the operator typed, runs read-only
 * `xe ... list` commands and `lsblk`, and returns the result. Nothing is stored, no model is
 * created, nothing is changed on the hosts, the credentials are not logged or cached (this class
 * deliberately has no Log calls that include input, and exception messages never contain it).
 */
class HostDiscoveryService
{
    //  Platforms accepted by the wizard. Both speak XAPI (`xe`), so the same commands work.
    private const SUPPORTED = ['xenserver-8.2', 'xcp-ng-8.2'];

    //  Seconds: connect+login timeout for the contacted host, and for each additional pool member.
    private const CONNECT_TIMEOUT = 10;
    private const MEMBER_TIMEOUT  = 5;

    //  Seconds: command timeout, and an overall budget so a 13 host pool cannot hang the button.
    private const COMMAND_TIMEOUT = 15;
    private const TOTAL_BUDGET    = 45;

    /**
     * @param array $input virtualization, hostname|ip_addr, ssh_username, ssh_password, ssh_port?
     *
     * @return array one entry per host of the pool: name, hostname, ip_addr, cpu, ram, disks, is_pool_master
     *
     * @throws HostDiscoveryException
     * @throws NotAllowedException when the caller is not an operator that may create cloud nodes
     */
    public static function discover(array $input): array
    {
        //  Opening SSH sessions from the API server to arbitrary addresses is operator-only.
        if (!UserHelper::hasRole('datacenter-admin') && !UserHelper::hasRole('cloud-node-admin')) {
            throw new NotAllowedException('You are not allowed to discover cloud node hosts.');
        }

        $virtualization = strtolower(trim($input['virtualization']));
        //  Accept "xenserver-8.2-ssh" / "-agent" style values too; only the platform matters here.
        $platform = preg_replace('/-(ssh|agent|api)$/', '', $virtualization);

        if (!in_array($platform, self::SUPPORTED, true)) {
            throw new HostDiscoveryException(
                HostDiscoveryException::UNSUPPORTED_VIRTUALIZATION,
                'Host discovery supports only: ' . implode(', ', self::SUPPORTED) . '.',
                422
            );
        }

        $address = self::cleanAddress($input['ip_addr'] ?? null) ?: self::cleanAddress($input['hostname'] ?? null);

        if (!$address) {
            throw new HostDiscoveryException(
                HostDiscoveryException::HOST_UNREACHABLE,
                'A valid hostname or ip_addr is required.',
                422
            );
        }

        $port     = (int) ($input['ssh_port'] ?? 22) ?: 22;
        $username = $input['ssh_username'];
        $password = $input['ssh_password'];
        $started  = microtime(true);

        $ssh = self::open($address, $port, $username, $password, self::CONNECT_TIMEOUT, true);

        try {
            $hosts = self::listHosts($ssh);

            //  Disks: reuse the open session for the contacted host, open a short one per other
            //  member (same credentials/port; a pool shares them). A member that cannot be reached
            //  still appears, with disks = null, so the panel can show the host and warn.
            foreach ($hosts as &$host) {
                if (self::sameHost($host, $address)) {
                    $host['disks'] = self::listDisks($ssh);
                    continue;
                }

                if ((microtime(true) - $started) > self::TOTAL_BUDGET || !$host['ip_addr']) {
                    $host['disks'] = null;
                    continue;
                }

                try {
                    $member        = self::open($host['ip_addr'], $port, $username, $password, self::MEMBER_TIMEOUT, false);
                    $host['disks'] = self::listDisks($member);
                    $member->disconnect();
                } catch (HostDiscoveryException $e) {
                    $host['disks'] = null;
                }
            }
            unset($host);
        } finally {
            $ssh->disconnect();
        }

        return array_values($hosts);
    }

    /**
     * Strips a CIDR suffix / whitespace and rejects anything that is not a plain host or IP, so the
     * value can never smuggle other syntax into the connection.
     */
    private static function cleanAddress(?string $value): ?string
    {
        if (!$value) {
            return null;
        }

        $value = trim(explode('/', trim($value))[0]);

        if (filter_var($value, FILTER_VALIDATE_IP)) {
            return $value;
        }

        return preg_match('/^[A-Za-z0-9]([A-Za-z0-9.-]{0,253}[A-Za-z0-9])?$/', $value) ? $value : null;
    }

    /**
     * Opens + authenticates one SSH session. Maps failures to HostDiscoveryException codes:
     * cannot connect -> host_unreachable, wrong login -> invalid_credentials.
     */
    private static function open(string $address, int $port, string $username, string $password, int $timeout, bool $contacted): SSH2
    {
        $label = $contacted ? 'the host' : 'pool member ' . $address;

        try {
            $ssh = new SSH2($address, $port, $timeout);
            $ssh->setTimeout(self::COMMAND_TIMEOUT);
            $loggedIn = $ssh->login($username, $password);
        } catch (\Throwable $e) {
            //  phpseclib throws on socket failure/timeouts. Its message can name the address but
            //  never the password; still, we answer with our own text.
            throw new HostDiscoveryException(
                HostDiscoveryException::HOST_UNREACHABLE,
                "Cannot reach {$label} at {$address}:{$port} over SSH. Check the address, the port and the network path.",
                422,
                $e
            );
        }

        if (!$loggedIn) {
            throw new HostDiscoveryException(
                HostDiscoveryException::INVALID_CREDENTIALS,
                "SSH login to {$label} was rejected. Check the username and password.",
                422
            );
        }

        return $ssh;
    }

    /**
     * Reads the pool members through XAPI. Fails with not_a_xen_pool when `xe` is not there.
     *
     * @return array<int, array>
     */
    private static function listHosts(SSH2 $ssh): array
    {
        $raw = $ssh->exec('xe host-list params=uuid,name-label,hostname,address,cpu_info,memory-total');

        if ($ssh->getExitStatus() !== 0 || !is_string($raw) || trim($raw) === '') {
            throw new HostDiscoveryException(
                HostDiscoveryException::NOT_A_XEN_POOL,
                'Logged in, but this machine did not answer to the XenServer/XCP-ng "xe" tool. ' .
                'Make sure it is a XenServer or XCP-ng host and the user may run xe.',
                422
            );
        }

        $masterUuid = trim((string) $ssh->exec('xe pool-list params=master --minimal'));

        $hosts = [];

        foreach (AbstractXenService::parseListResult($raw) as $entry) {
            if (empty($entry['uuid'])) {
                continue;
            }

            $cpu = null;
            //  cpu_info is a map: "cpu_count: 16; socket_count: 2; vendor: ...".
            if (!empty($entry['cpu_info']) && preg_match('/cpu_count:\s*(\d+)/', $entry['cpu_info'], $m)) {
                $cpu = (int) $m[1];
            }

            $hosts[] = [
                'name'           => $entry['name-label'] ?? $entry['hostname'] ?? null,
                'hostname'       => $entry['hostname'] ?? null,
                'ip_addr'        => $entry['address'] ?? null,
                'cpu'            => $cpu,
                'ram'            => isset($entry['memory-total']) ? (int) round(((float) $entry['memory-total']) / 1024 / 1024 / 1024) : null,
                'disks'          => [],
                'is_pool_master' => $masterUuid !== '' && $entry['uuid'] === $masterUuid,
            ];
        }

        if (!$hosts) {
            throw new HostDiscoveryException(
                HostDiscoveryException::NOT_A_XEN_POOL,
                'The XenServer/XCP-ng tool answered, but no hosts were listed.',
                422
            );
        }

        return $hosts;
    }

    /**
     * Physical disks of the host the session is connected to: name + size in GB (loop/ram/cd
     * devices excluded). Returns null when lsblk fails so the panel can tell "unknown" from "none".
     */
    private static function listDisks(SSH2 $ssh): ?array
    {
        $raw = $ssh->exec('lsblk -dbn -o NAME,SIZE,TYPE');

        if ($ssh->getExitStatus() !== 0 || !is_string($raw)) {
            return null;
        }

        $disks = [];

        foreach (explode("\n", trim($raw)) as $line) {
            $parts = preg_split('/\s+/', trim($line));

            if (count($parts) < 3 || $parts[2] !== 'disk') {
                continue;
            }

            $disks[] = [
                'name'    => $parts[0],
                'size_gb' => (int) round(((float) $parts[1]) / 1000 / 1000 / 1000),
            ];
        }

        return $disks;
    }

    /**
     * True when the discovered host is the one we are connected to (address or hostname match).
     */
    private static function sameHost(array $host, string $address): bool
    {
        return strcasecmp((string) $host['ip_addr'], $address) === 0
            || strcasecmp((string) $host['hostname'], $address) === 0;
    }
}
