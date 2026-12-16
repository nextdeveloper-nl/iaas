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
     * @return array one entry per host of the pool: name, hostname, ip_addr, cpu, ram, disks, host_key_fingerprint, is_pool_master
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
        $pin      = $input['expected_host_key_fingerprint'] ?? null;
        //  Pins for the other pool members, keyed by their ip_addr. When ANY member pin is supplied the
        //  password is only sent to members that have a matching pin (see the loop below).
        $memberPins = array_filter((array) ($input['expected_member_fingerprints'] ?? []), 'is_string');
        $started  = microtime(true);

        //  Security: resolve the name ONCE and connect to that IP (DNS rebinding cannot swap the
        //  target between check and use); loopback / link-local / metadata / reserved ranges are refused.
        $ip = self::resolveAllowedIp($address);

        $ssh = self::open($ip, $port, $username, $password, self::CONNECT_TIMEOUT, true, $pin, $fingerprint);

        try {
            $hosts = self::listHosts($ssh);

            //  Disks: reuse the open session for the contacted host, open a short one per other
            //  member (same credentials/port; a pool shares them). A member that cannot be reached
            //  still appears, with disks = null, so the panel can show the host and warn.
            foreach ($hosts as &$host) {
                if (self::sameHost($host, $address, $ip)) {
                    $host['disks']                = self::listDisks($ssh);
                    $host['host_key_fingerprint'] = $fingerprint;
                    //  open() only returns when a supplied pin matched, so verified == pin was supplied.
                    $host['host_key_verified']    = (bool) $pin;
                    continue;
                }

                //  Security: the member address comes from the contacted host's own xe output, so it is
                //  untrusted. The typed password is only sent to a member that (a) is a plain address that
                //  passes the same range checks and (b) sits in the same subnet as the contacted host.
                //  Otherwise the member is still listed, just without disks.
                $memberIp = self::allowedMemberIp($host['ip_addr'], $ip);

                if ((microtime(true) - $started) > self::TOTAL_BUDGET || !$memberIp) {
                    $host['disks'] = null;
                    continue;
                }

                //  Security: in pin mode a member without a pin never receives the password.
                $memberPin = $memberPins[$memberIp] ?? null;

                if ($memberPins && !$memberPin) {
                    $host['disks'] = null;
                    continue;
                }

                $memberKey = null;

                try {
                    $member                       = self::open($memberIp, $port, $username, $password, self::MEMBER_TIMEOUT, false, $memberPin, $memberKey);
                    $host['disks']                = self::listDisks($member);
                    $host['host_key_fingerprint'] = $memberKey;
                    //  Verified only when the operator pinned this member and the key matched; otherwise
                    //  the fingerprint is a first-use (TOFU) value to be confirmed, not a verified one.
                    $host['host_key_verified']    = (bool) $memberPin;
                    $member->disconnect();
                } catch (HostDiscoveryException $e) {
                    //  Still report the key we saw (e.g. on a mismatch) so the panel can show it.
                    $host['host_key_fingerprint'] = $memberKey;
                    $host['disks']                = null;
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
    private static function open(
        string $address,
        int $port,
        string $username,
        string $password,
        int $timeout,
        bool $contacted,
        ?string $pin = null,
        ?string &$fingerprint = null
    ): SSH2 {
        $label = $contacted ? 'the host' : 'pool member ' . $address;

        try {
            $ssh = new SSH2($address, $port, $timeout);
            $ssh->setTimeout(self::COMMAND_TIMEOUT);

            //  Security: read the host key BEFORE sending any credential. The fingerprint is returned
            //  to the caller (trust on first use in the wizard) and, when a pin was supplied, the
            //  password is refused to any host that presents a different key.
            $hostKey     = $ssh->getServerPublicHostKey();
            $fingerprint = self::fingerprintOf($hostKey);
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

        if ($pin && !hash_equals($pin, (string) $fingerprint)) {
            throw new HostDiscoveryException(
                HostDiscoveryException::HOST_KEY_MISMATCH,
                "The SSH host key of {$label} does not match the expected fingerprint. No credentials were sent.",
                422
            );
        }

        try {
            $loggedIn = $ssh->login($username, $password);
        } catch (\Throwable $e) {
            throw new HostDiscoveryException(
                HostDiscoveryException::HOST_UNREACHABLE,
                "The SSH connection to {$label} at {$address}:{$port} was lost during login.",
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
     * OpenSSH style fingerprint ("SHA256:<base64>") of the key phpseclib reports as "<type> <base64>".
     */
    private static function fingerprintOf($hostKey): ?string
    {
        if (!is_string($hostKey)) {
            return null;
        }

        $parts = explode(' ', trim($hostKey));
        $blob  = base64_decode($parts[1] ?? $parts[0], true);

        return $blob === false ? null : 'SHA256:' . rtrim(base64_encode(hash('sha256', $blob, true)), '=');
    }

    /**
     * Resolves $address to ONE ip and refuses loopback, link-local (incl. the 169.254.169.254 cloud
     * metadata address), unspecified, multicast and other reserved ranges. Private ranges stay allowed:
     * hypervisors live there.
     */
    private static function resolveAllowedIp(string $address): string
    {
        //  gethostbyname() returns its input unchanged when resolution fails, which is not an IP.
        $ip = filter_var($address, FILTER_VALIDATE_IP) ? $address : gethostbyname($address);

        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            throw new HostDiscoveryException(
                HostDiscoveryException::HOST_UNREACHABLE,
                "Cannot resolve {$address}. Check the hostname.",
                422
            );
        }

        if (!self::isAllowedIp($ip)) {
            throw new HostDiscoveryException(
                HostDiscoveryException::ADDRESS_NOT_ALLOWED,
                'This address is not allowed for host discovery (loopback, link-local, metadata or reserved range).',
                422
            );
        }

        return $ip;
    }

    private static function isAllowedIp(string $ip): bool
    {
        //  NO_RES_RANGE drops 0/8, 127/8, 169.254/16, 240/4, ::1, fe80::/10 and friends.
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        $packed = inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 4) {
            $long = ip2long($ip);

            //  multicast 224/4, CGNAT 100.64/10, IETF protocol assignments 192.0.0/24
            return (ord($packed[0]) & 0xF0) !== 0xE0
                && ($long & 0xFFC00000) !== ip2long('100.64.0.0')
                && ($long & 0xFFFFFF00) !== ip2long('192.0.0.0');
        }

        //  IPv6: multicast ff00::/8
        if (ord($packed[0]) === 0xFF) {
            return false;
        }

        //  fd00:ec2::/64 (AWS IPv6 metadata)
        if (substr($packed, 0, 8) === "\xfd\x00\x0e\xc2\x00\x00\x00\x00") {
            return false;
        }

        //  Teredo 2001::/32 and NAT64 local-use 64:ff9b:1::/48: tunnels to arbitrary IPv4 hosts, refused.
        if (substr($packed, 0, 4) === "\x20\x01\x00\x00" || substr($packed, 0, 6) === "\x00\x64\xff\x9b\x00\x01") {
            return false;
        }

        //  Addresses that embed an IPv4 address must pass the IPv4 rules for the embedded one:
        //  IPv4-mapped ::ffff:0:0/96, IPv4-compatible ::/96, NAT64 64:ff9b::/96, 6to4 2002::/16.
        $zeros10 = str_repeat("\0", 10);

        if (substr($packed, 0, 12) === $zeros10 . "\xff\xff"
            || substr($packed, 0, 12) === str_repeat("\0", 12)
            || substr($packed, 0, 12) === "\x00\x64\xff\x9b" . str_repeat("\0", 8)) {
            return self::isAllowedIp(inet_ntop(substr($packed, 12, 4)));
        }

        if (substr($packed, 0, 2) === "\x20\x02") {
            return self::isAllowedIp(inet_ntop(substr($packed, 2, 4)));
        }

        return true;
    }

    /**
     * A pool member's reported address is only trusted when it is a plain, allowed IP in the same
     * network as the host we were asked to contact (IPv4 /16, IPv6 /64). Returns null otherwise.
     */
    private static function allowedMemberIp(?string $memberAddress, string $contactedIp): ?string
    {
        if (!$memberAddress || !filter_var($memberAddress, FILTER_VALIDATE_IP) || !self::isAllowedIp($memberAddress)) {
            return null;
        }

        $a = inet_pton($memberAddress);
        $b = inet_pton($contactedIp);

        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return null;
        }

        $bytes = strlen($a) === 4 ? 2 : 8;

        return substr($a, 0, $bytes) === substr($b, 0, $bytes) ? $memberAddress : null;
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
                'host_key_fingerprint' => null,
                'host_key_verified'    => false,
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
    private static function sameHost(array $host, string $address, string $resolvedIp): bool
    {
        return strcasecmp((string) $host['ip_addr'], $address) === 0
            || strcasecmp((string) $host['ip_addr'], $resolvedIp) === 0
            || strcasecmp((string) $host['hostname'], $address) === 0;
    }
}
