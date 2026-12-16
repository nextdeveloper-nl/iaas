<?php

namespace NextDeveloper\IAAS\Services\Hypervisors\DigitalOcean;

use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;
use NextDeveloper\IAAS\Contracts\CloudApiDriverInterface;
use NextDeveloper\IAAS\Contracts\HostSyncInterface;
use NextDeveloper\IAAS\Contracts\VirtualMachineAdapterInterface;
use NextDeveloper\IAAS\Database\Models\CloudNodes;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Database\Models\ComputePools;
use NextDeveloper\IAAS\Database\Models\IpAddresses;
use NextDeveloper\IAAS\Database\Models\Networks;
use NextDeveloper\IAAS\Database\Models\NetworkPools;
use NextDeveloper\IAAS\Database\Models\StorageMembers;
use NextDeveloper\IAAS\Database\Models\StoragePools;
use NextDeveloper\IAAS\Database\Models\StorageVolumes;
use NextDeveloper\IAAS\Database\Models\VirtualDiskImages;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAAS\Database\Models\VirtualNetworkCards;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractStorageMembersService;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractStorageVolumesService;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractVirtualDiskImagesService;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractVirtualNetworkCardsService;
use NextDeveloper\IAAS\Services\CloudNodeSyncStateService;
use NextDeveloper\IAAS\Services\IpAddressesService;
use NextDeveloper\IAAS\Services\NetworksService;
use NextDeveloper\IAM\Database\Models\Accounts;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Driver for customer-owned DigitalOcean projects (bring-your-own API token), registered in
 * config/virtualization.php as "digitalocean-api". There is no physical host: the compute member
 * is a logical row, the token lives on the cloud node (iaas_cloud_nodes.credentials) and
 * everything is an HTTP call to DigitalOcean.
 *
 * READ-ONLY by design (leo4#1545 follow-up): the only supported operation is a one-way sync of
 * the project's servers (of the node's location) into VirtualMachines. Power operations, delete
 * and every other change throw - nothing is ever modified at DigitalOcean. Host-level sync methods
 * (interfaces/networks/storage) are deliberate no-ops - DigitalOcean has no such concept.
 */
class DigitalOceanDriver implements VirtualMachineAdapterInterface, HostSyncInterface, CloudApiDriverInterface
{
    private const READ_ONLY = 'DigitalOcean is connected read-only: this operation is not supported.';

    public function __construct(private readonly array $config = [])
    {
    }

    // ------------------------------------------------------------------
    //  VirtualMachineAdapterInterface - read-only: everything that changes state throws
    // ------------------------------------------------------------------

    public function start(VirtualMachines $vm): VirtualMachines
    {
        throw new \Exception(self::READ_ONLY);
    }

    public function stop(VirtualMachines $vm, bool $force = false): VirtualMachines
    {
        throw new \Exception(self::READ_ONLY);
    }

    public function restart(VirtualMachines $vm, bool $force = false): VirtualMachines
    {
        throw new \Exception(self::READ_ONLY);
    }

    public function pause(VirtualMachines $vm): VirtualMachines
    {
        throw new \Exception(self::READ_ONLY);
    }

    public function resume(VirtualMachines $vm): VirtualMachines
    {
        throw new \Exception(self::READ_ONLY);
    }

    public function suspend(VirtualMachines $vm): VirtualMachines
    {
        throw new \Exception(self::READ_ONLY);
    }

    public function getHypervisorData(VirtualMachines $vm): array
    {
        return $this->clientForVm($vm)->getServer($this->serverId($vm));
    }

    public function delete(VirtualMachines $vm): bool
    {
        throw new \Exception(self::READ_ONLY);
    }

    /**
     * Re-reads one server from DigitalOcean and writes it back onto the VM row.
     */
    public function sync(VirtualMachines $vm): VirtualMachines
    {
        $server = $this->clientForVm($vm)->getServer($this->serverId($vm));

        if (empty($server['id'])) {
            throw new DigitalOceanApiException('DigitalOcean returned no server for ' . $vm->hypervisor_uuid);
        }

        $vm->updateQuietly($this->vmAttributesFromServer($server));

        return $vm->fresh();
    }

    public function listAll(): array
    {
        throw new \Exception('DigitalOcean listAll() has no token context - use syncVirtualMachines() on the compute member.');
    }

    // ------------------------------------------------------------------
    //  HostSyncInterface - DigitalOcean has no host, only a logical compute member
    // ------------------------------------------------------------------

    public function detectVersion(ComputeMembers $computeMember): string
    {
        return 'digitalocean-cloud-api-v1';
    }

    //  Validates the token is still good and records liveness on the logical member.
    public function syncMember(ComputeMembers $computeMember): ComputeMembers
    {
        $isAlive = true;

        try {
            $this->clientForComputeMember($computeMember)->getAccount();
        } catch (DigitalOceanApiException $e) {
            $isAlive = false;
            Log::warning('[DigitalOceanDriver@syncMember] ' . $e->getMessage());
        }

        $computeMember->updateQuietly(['is_alive' => $isAlive]);

        return $computeMember->fresh();
    }

    public function syncInterfaces(ComputeMembers $computeMember): ComputeMembers
    {
        return $computeMember;
    }

    public function syncNetworks(ComputeMembers $computeMember): ComputeMembers
    {
        return $computeMember;
    }

    public function syncStorageVolumes(ComputeMembers $computeMember): ComputeMembers
    {
        return $computeMember;
    }

    public function syncStorageVolumeDisks(ComputeMembers $computeMember, StorageVolumes $volume): StorageVolumes
    {
        return $volume;
    }

    public function isPoolMember(ComputeMembers $computeMember): bool
    {
        return false;
    }

    /**
     * Imports every DigitalOcean server of the node's location into VirtualMachines (create or
     * update by server id), and soft-deletes rows whose server no longer exists at DigitalOcean.
     * Sync state (syncing / last_synced_at / last_error) goes through CloudNodeSyncStateService;
     * a revoked token additionally sets cloud_state.credentials_invalid.
     */
    public function syncVirtualMachines(ComputeMembers $computeMember): ComputeMembers
    {
        return CloudNodeSyncStateService::track($computeMember, fn () => $this->importServers($computeMember));
    }

    private function importServers(ComputeMembers $computeMember): ComputeMembers
    {
        $computePool = ComputePools::withoutGlobalScopes()->where('id', $computeMember->iaas_compute_pool_id)->first();
        $cloudNode = CloudNodes::withoutGlobalScopes()->where('id', $computePool->iaas_cloud_node_id)->first();

        try {
            $servers = DigitalOceanApiClient::forCloudNode($cloudNode)->listServers();
        } catch (DigitalOceanApiException $e) {
            $cloudNode->updateQuietly([
                'cloud_state' => array_merge($cloudNode->fresh()->cloud_state ?? [], [
                    'credentials_invalid' => $e->isAuthError(),
                ]),
            ]);

            throw $e;
        }

        //  A token covers the whole team; this node only represents one region of it.
        $location = $cloudNode->cloud_state['region'] ?? null;

        if ($location) {
            $servers = array_values(array_filter(
                $servers,
                fn ($server) => ($server['region']['slug'] ?? null) === $location
            ));
        }

        $seen = [];

        //  One logical storage member + volume per cloud node, created on first sync.
        $volume = $this->runAsOwner($computeMember, fn () => $this->ensureStorageVolume($cloudNode, $computeMember));

        foreach ($servers as $server) {
            if (empty($server['id'])) {
                continue;
            }

            $instance = $this->normalize($server);

            $seen[] = $instance['id'];

            $attributes = $this->vmAttributesFromServer($server) + [
                'iaas_compute_member_id' => $computeMember->id,
                'iaas_cloud_node_id'     => $cloudNode->id,
                'iaas_compute_pool_id'   => $computePool->id,
            ];

            //  Scoped to this compute member so another cloud's VM can never be hijacked.
            $dbVm = VirtualMachines::withoutGlobalScopes()
                ->where('hypervisor_uuid', $instance['id'])
                ->where('iaas_compute_member_id', $computeMember->id)
                ->first();

            if ($dbVm) {
                $dbVm->updateQuietly($attributes);
            } else {
                $dbVm = VirtualMachines::create($attributes + [
                    'name'           => $server['name'] ?: $instance['id'],
                    'iam_account_id' => $computeMember->iam_account_id,
                    'iam_user_id'    => $computeMember->iam_user_id,
                ]);
            }

            //  Scan runs as the system admin, which cannot see the customer-owned pools/VM the
            //  abstract services look up. Run as the owner instead.
            $this->runAsOwner($computeMember, function () use ($computeMember, $cloudNode, $dbVm, $instance, $volume) {
                $this->syncVirtualMachineNetwork($computeMember, $cloudNode, $dbVm, $instance);
                $this->syncVirtualMachineDisk($dbVm, $instance, $volume);
            });
        }

        $this->removeVanishedVirtualMachines($computeMember, $seen);

        $this->runAsOwner($computeMember, fn () => $this->updateVolumeTotals($volume));

        $cloudNode->updateQuietly([
            'cloud_state' => array_merge($cloudNode->fresh()->cloud_state ?? [], [
                'credentials_invalid' => false,
                'instance_count'      => count($seen),
            ]),
        ]);

        $this->recordSpend($cloudNode, $servers);

        return $computeMember->fresh();
    }

    // ------------------------------------------------------------------
    //  Helpers
    // ------------------------------------------------------------------

    /**
     * DigitalOcean droplet ids are integers but VirtualMachines.hypervisor_uuid is a uuid column, so
     * the id is stored as a deterministic uuid (v5). The real id stays in hypervisor_data['id'].
     */
    private function uuidForServerId(int|string $serverId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'digitalocean-cloud-server:' . $serverId)->toString();
    }

    /**
     * Reduces a DigitalOcean server object to the keys the shared network/disk helpers below read
     * (id as uuid, main_ip, v6_main_ip, disk in GB, os).
     */
    private function normalize(array $server): array
    {
        //  networks.v4 / v6 are lists of {ip_address, type: public|private}; only public ones are mirrored.
        $public = fn (string $family) => collect($server['networks'][$family] ?? [])
            ->firstWhere('type', 'public')['ip_address'] ?? null;

        return [
            'id'         => $this->uuidForServerId($server['id']),
            'main_ip'    => $public('v4'),
            'v6_main_ip' => $public('v6'),
            'disk'       => $server['disk'] ?? 0, //  GB
            'os'         => $server['image']['name'] ?? $server['image']['distribution'] ?? null,
        ];
    }

    /**
     * Maps a DigitalOcean server object onto VirtualMachines columns. DigitalOcean status words
     * (running, off, initializing, starting, stopping...) become the Xen-style power words the
     * rest of the platform already understands.
     */
    private function vmAttributesFromServer(array $server): array
    {
        //  DigitalOcean droplet status: new (creating), active (on), off, archive.
        $status = match ($server['status'] ?? null) {
            'active' => 'running',
            'new'    => 'starting',
            default  => 'halted',
        };

        return [
            'domain_type'     => 'hvm',
            'cpu'             => $server['vcpus'] ?? 0,
            //  DigitalOcean reports memory in MB, same unit we store.
            'ram'             => (int) ($server['memory'] ?? 0),
            'status'          => $status,
            'hostname'        => $server['name'] ?? null,
            'hypervisor_uuid' => $this->uuidForServerId($server['id']),
            'hypervisor_data' => $server,
            'is_draft'        => false,
        ];
    }

    /**
     * Mirrors the instance's public IPs into the platform's network model: one shared
     * "public" Network per cloud node, one VirtualNetworkCard (eth0) per VM, one
     * IpAddresses row per address (IPv4 main_ip, IPv6 v6_main_ip). DigitalOcean has no VLANs or
     * hypervisor-side VIFs, so the card is created through the abstract service - never
     * VirtualNetworkCardsService::create(), which would run the Xen Attach action.
     */
    private function syncVirtualMachineNetwork(ComputeMembers $computeMember, CloudNodes $cloudNode, VirtualMachines $vm, array $instance): void
    {
        $network = $this->ensureNetwork($cloudNode, $computeMember);

        $ownerAccount = Accounts::withoutGlobalScopes()->where('id', $vm->iam_account_id)->value('uuid');
        $ownerUser = Users::withoutGlobalScopes()->where('id', $vm->iam_user_id)->value('uuid');

        $card = VirtualNetworkCards::withoutGlobalScopes()
            ->where('iaas_virtual_machine_id', $vm->id)
            ->orderBy('id')
            ->first();

        if (!$card) {
            $card = AbstractVirtualNetworkCardsService::create([
                'name'                    => 'eth0',
                'device_number'           => 0,
                'is_draft'                => false,
                'iaas_network_id'         => $network->uuid,
                'iaas_virtual_machine_id' => $vm->uuid,
                'iam_account_id'          => $ownerAccount,
                'iam_user_id'             => $ownerUser,
            ]);
        }

        $wanted = array_values(array_filter([
            $instance['main_ip'] ?? null,
            $instance['v6_main_ip'] ?? null,
        ], fn ($ip) => $ip && $ip !== '0.0.0.0'));

        $existing = IpAddresses::withoutGlobalScopes()
            ->where('iaas_virtual_network_card_id', $card->id)
            ->get();

        foreach ($wanted as $ip) {
            if ($existing->contains(fn ($row) => $this->normalizeIp((string) $row->ip_addr) === $this->normalizeIp($ip))) {
                continue;
            }

            IpAddressesService::create([
                'ip_addr'                      => $ip,
                'is_reserved'                  => false,
                'iaas_network_id'              => $network->uuid,
                'iaas_virtual_network_card_id' => $card->uuid,
                'iam_account_id'               => $ownerAccount,
                'iam_user_id'                  => $ownerUser,
            ]);
        }

        //  An address DigitalOcean no longer reports on this instance (e.g. after a reassignment).
        foreach ($existing as $row) {
            if (!in_array($this->normalizeIp((string) $row->ip_addr), array_map([$this, 'normalizeIp'], $wanted), true)) {
                $row->delete();
            }
        }
    }

    /**
     * The single public network every DigitalOcean VM of this cloud node hangs off. DigitalOcean spreads
     * addresses over many subnets, so it carries no cidr/vlan - it only anchors IpAddresses
     * and VirtualNetworkCards to the node. Vlan is set explicitly so NetworksService does not
     * consume a vlan from the pool.
     */
    private function ensureNetwork(CloudNodes $cloudNode, ComputeMembers $computeMember): Networks
    {
        $networkPool = NetworkPools::withoutGlobalScopes()->where('iaas_cloud_node_id', $cloudNode->id)->firstOrFail();

        $network = Networks::withoutGlobalScopes()
            ->where('iaas_network_pool_id', $networkPool->id)
            ->first();

        if ($network) {
            return $network;
        }

        return NetworksService::create([
            'name'                 => $cloudNode->name . ' public network',
            'vlan'                 => 0,
            'vxlan'                => -1,
            'is_public'            => true,
            'iaas_network_pool_id' => $networkPool->uuid,
            'iaas_cloud_node_id'   => $cloudNode->uuid,
            //  AbstractNetworksService does not uuid->id convert the datacenter, so the raw id goes in.
            'iaas_datacenter_id'   => $cloudNode->iaas_datacenter_id,
            'iam_account_id'       => Accounts::withoutGlobalScopes()->where('id', $computeMember->iam_account_id)->value('uuid'),
            'iam_user_id'          => Users::withoutGlobalScopes()->where('id', $computeMember->iam_user_id)->value('uuid'),
        ]);
    }

    /**
     * DigitalOcean gives each instance one block-storage root disk ("disk", in GB). It is recorded as
     * a VirtualDiskImages row on the node's logical volume. Created through the abstract
     * service because VirtualDiskImagesService::create() runs hypervisor provisioning.
     * Size is stored in bytes, like the Xen driver does.
     */
    private function syncVirtualMachineDisk(VirtualMachines $vm, array $instance, StorageVolumes $volume): void
    {
        $sizeBytes = (int) ($instance['disk'] ?? 0) * 1024 * 1024 * 1024;

        $data = [
            'name'                  => 'Disk of: ' . $vm->name,
            'size'                  => $sizeBytes,
            'physical_utilisation'  => $sizeBytes, //  DigitalOcean does not report usage; the disk is fully allocated
            'device_number'         => 0,
            'is_cdrom'              => false,
            'is_draft'              => false,
            //  uuid column: the root disk is 1:1 with the instance, so it shares the instance's uuid.
            'hypervisor_uuid'       => $instance['id'],
            'hypervisor_data'       => ['disk' => $instance['disk'] ?? null, 'os' => $instance['os'] ?? null],
        ];

        $disk = VirtualDiskImages::withoutGlobalScopes()
            ->where('iaas_virtual_machine_id', $vm->id)
            ->where('device_number', 0)
            ->first();

        if ($disk) {
            $disk->updateQuietly($data + ['iaas_storage_volume_id' => $volume->id, 'iaas_storage_pool_id' => $volume->iaas_storage_pool_id]);

            return;
        }

        AbstractVirtualDiskImagesService::create($data + [
            'iaas_virtual_machine_id' => $vm->uuid,
            'iaas_storage_volume_id'  => $volume->uuid,
            'iaas_storage_pool_id'    => StoragePools::withoutGlobalScopes()->where('id', $volume->iaas_storage_pool_id)->value('uuid'),
            'iam_account_id'          => Accounts::withoutGlobalScopes()->where('id', $vm->iam_account_id)->value('uuid'),
            'iam_user_id'             => Users::withoutGlobalScopes()->where('id', $vm->iam_user_id)->value('uuid'),
        ]);
    }

    /**
     * The node's single logical storage volume (and the logical storage member it needs).
     * No real SR exists on DigitalOcean - this only anchors the disks to the storage pool.
     */
    private function ensureStorageVolume(CloudNodes $cloudNode, ComputeMembers $computeMember): StorageVolumes
    {
        $storagePool = StoragePools::withoutGlobalScopes()->where('iaas_cloud_node_id', $cloudNode->id)->firstOrFail();

        $volume = StorageVolumes::withoutGlobalScopes()->where('iaas_storage_pool_id', $storagePool->id)->first();

        if ($volume) {
            return $volume;
        }

        $owner = [
            'iam_account_id' => Accounts::withoutGlobalScopes()->where('id', $computeMember->iam_account_id)->value('uuid'),
            'iam_user_id'    => Users::withoutGlobalScopes()->where('id', $computeMember->iam_user_id)->value('uuid'),
        ];

        $member = StorageMembers::withoutGlobalScopes()->where('iaas_storage_pool_id', $storagePool->id)->first()
            ?? AbstractStorageMembersService::create([
                'name'                 => $cloudNode->name . ' storage',
                'hostname'             => 'api.digitalocean.com',
                'is_alive'             => true,
                'is_healthy'           => true,
                'iaas_storage_pool_id' => $storagePool->uuid,
            ] + $owner);

        return AbstractStorageVolumesService::create([
            'name'                   => $cloudNode->name . ' volume',
            //  hypervisor_uuid is a uuid column: the node's own uuid identifies its logical volume.
            'hypervisor_uuid'        => $cloudNode->uuid,
            'disk_physical_type'     => 'ssd',
            'is_storage'             => true,
            'is_repo'                => false,
            'is_cdrom'               => false,
            'is_alive'               => true,
            'total_hdd'              => 0,
            'used_hdd'               => 0,
            'virtual_allocation'     => 0,
            'iaas_storage_pool_id'   => $storagePool->uuid,
            'iaas_storage_member_id' => $member->uuid,
        ] + $owner);
    }

    /**
     * Volume totals = sum of its live disks in GB. Divided by 1024^3 (the same factor the disk size
     * was written with) so the total equals the sum of DigitalOcean's own disk sizes. DigitalOcean
     * disks are fully allocated, so used == total (free_hdd is a generated column, never written).
     */
    private function updateVolumeTotals(StorageVolumes $volume): void
    {
        $gb = (int) ceil(
            VirtualDiskImages::withoutGlobalScopes()
                ->where('iaas_storage_volume_id', $volume->id)
                ->whereNull('deleted_at')
                ->sum('size') / 1024 / 1024 / 1024
        );

        $volume->update([
            'total_hdd'          => $gb,
            'used_hdd'           => $gb,
            'virtual_allocation' => $gb,
        ]);
    }

    /**
     * Canonical text form of an address so DigitalOcean's value and the stored inet value compare
     * equal: the database returns "1.2.3.4/32" / "::1/128" and writes IPv6 without leading
     * zeros, DigitalOcean sends "...:06ff:...".
     */
    private function normalizeIp(string $ip): string
    {
        $ip = explode('/', $ip)[0];
        $packed = @inet_pton($ip);

        return $packed === false ? $ip : inet_ntop($packed);
    }

    /**
     * Runs $callback as the compute member's owner (user + account) and restores whoever was
     * acting before. Role checks are bypassed: the owner may hold no IAAS roles, but the
     * records written are theirs and the sync is system-triggered.
     */
    private function runAsOwner(ComputeMembers $computeMember, callable $callback): mixed
    {
        $previousUser = UserHelper::me();
        $previousAccount = UserHelper::currentAccount();

        UserHelper::setUserById($computeMember->iam_user_id);
        UserHelper::setCurrentAccountById($computeMember->iam_account_id);

        try {
            return UserHelper::withRolesCheckBypassed($callback);
        } finally {
            if ($previousUser && $previousAccount) {
                UserHelper::setCurrentUserAndAccount($previousUser, $previousAccount);
            }
        }
    }

    private function removeVanishedVirtualMachines(ComputeMembers $computeMember, array $seenInstanceIds): void
    {
        //  A failed/empty listing is handled before this point (listInstances throws), so an
        //  empty $seen here genuinely means the account has no instances left.
        $vanished = VirtualMachines::withoutGlobalScopes()
            ->where('iaas_compute_member_id', $computeMember->id)
            ->whereNotIn('hypervisor_uuid', $seenInstanceIds ?: [''])
            ->whereNull('deleted_at')
            ->get();

        foreach ($vanished as $vm) {
            UserHelper::runAsAdmin(function () use ($vm) {
                VirtualDiskImages::withoutGlobalScopes()->where('iaas_virtual_machine_id', $vm->id)->get()->each->delete();
                $vm->delete();
            });
        }
    }


    /**
     * Spend of the node: estimated_monthly = sum of the node's droplets' monthly size prices (USD);
     * month_to_date / balance come from the account billing endpoint and are account-wide. A token
     * without billing access (401/403) or any API failure only leaves those two null.
     */
    private function recordSpend(CloudNodes $cloudNode, array $droplets): void
    {
        $estimated = round(collect($droplets)->sum(fn ($d) => (float) ($d['size']['price_monthly'] ?? 0)), 2);

        $spend = [
            'currency'          => 'USD',
            'source'            => 'estimate',
            'month_to_date'     => null,
            'estimated_monthly' => $estimated,
            'balance'           => null,
        ];

        try {
            $balance = DigitalOceanApiClient::forCloudNode($cloudNode)->getBalance();

            $spend['source'] = 'api+estimate';
            $spend['month_to_date'] = isset($balance['month_to_date_usage']) ? (float) $balance['month_to_date_usage'] : null;
            $spend['balance'] = isset($balance['account_balance']) ? (float) $balance['account_balance'] : null;
        } catch (DigitalOceanApiException $e) {
            Log::info('[DigitalOceanDriver@recordSpend] No billing data: ' . $e->getMessage());
        }

        CloudNodeSyncStateService::recordSpend($cloudNode, $spend);
    }

    private function serverId(VirtualMachines $vm): int|string
    {
        $id = $vm->hypervisor_data['id'] ?? null;

        if (!$id) {
            throw new \Exception('VM ' . $vm->uuid . ' has no DigitalOcean server id.');
        }

        return $id;
    }

    private function clientForVm(VirtualMachines $vm): DigitalOceanApiClient
    {
        $pool = \NextDeveloper\IAAS\Services\VirtualMachinesService::getComputePool($vm);

        return $this->clientForPool($pool);
    }

    private function clientForComputeMember(ComputeMembers $computeMember): DigitalOceanApiClient
    {
        return $this->clientForPool(
            ComputePools::withoutGlobalScopes()->where('id', $computeMember->iaas_compute_pool_id)->firstOrFail()
        );
    }

    private function clientForPool(ComputePools $pool): DigitalOceanApiClient
    {
        $cloudNode = CloudNodes::withoutGlobalScopes()->where('id', $pool->iaas_cloud_node_id)->firstOrFail();

        return DigitalOceanApiClient::forCloudNode($cloudNode);
    }
}
