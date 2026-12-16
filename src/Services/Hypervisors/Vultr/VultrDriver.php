<?php

namespace NextDeveloper\IAAS\Services\Hypervisors\Vultr;

use Illuminate\Support\Facades\Log;
use NextDeveloper\IAAS\Contracts\CloudApiDriverInterface;
use NextDeveloper\IAAS\Contracts\ConsoleCapableInterface;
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
use NextDeveloper\IAAS\Database\Models\VirtualDiskImages;
use NextDeveloper\IAAS\Database\Models\VirtualNetworkCards;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractStorageMembersService;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractStorageVolumesService;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractVirtualDiskImagesService;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractVirtualNetworkCardsService;
use NextDeveloper\IAAS\Services\IpAddressesService;
use NextDeveloper\IAAS\Services\NetworksService;
use NextDeveloper\IAM\Database\Models\Accounts;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAAS\Database\Models\StorageVolumes;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAAS\Services\VirtualMachinesService;
use NextDeveloper\IAAS\ValueObjects\ConsoleSession;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Driver for customer-owned Vultr clouds (bring-your-own API key), registered in
 * config/virtualization.php as "vultr-api". There is no physical host: the compute
 * member is a logical row, the Vultr API key lives on the cloud node
 * (iaas_cloud_nodes.credentials) and every VM operation is an HTTP call to Vultr.
 *
 * Phase 1 scope: power operations, delete, console and a one-way sync of instances
 * into VirtualMachines. Instances are never created from our side yet. Host-level sync
 * methods (interfaces/networks/storage) are deliberate no-ops - Vultr has no such concept.
 */
class VultrDriver implements VirtualMachineAdapterInterface, HostSyncInterface, ConsoleCapableInterface, CloudApiDriverInterface
{
    public function __construct(private readonly array $config = [])
    {
    }

    // ------------------------------------------------------------------
    //  VirtualMachineAdapterInterface
    // ------------------------------------------------------------------

    public function start(VirtualMachines $vm): VirtualMachines
    {
        $this->clientForVm($vm)->startInstance($this->instanceId($vm));

        return $this->sync($vm);
    }

    //  Vultr v2 only has a hard "halt"; $force makes no difference.
    public function stop(VirtualMachines $vm, bool $force = false): VirtualMachines
    {
        $this->clientForVm($vm)->haltInstance($this->instanceId($vm));

        return $this->sync($vm);
    }

    public function restart(VirtualMachines $vm, bool $force = false): VirtualMachines
    {
        $this->clientForVm($vm)->rebootInstance($this->instanceId($vm));

        return $this->sync($vm);
    }

    public function pause(VirtualMachines $vm): VirtualMachines
    {
        throw new \Exception('Vultr does not support pausing an instance.');
    }

    public function resume(VirtualMachines $vm): VirtualMachines
    {
        throw new \Exception('Vultr does not support resuming a paused instance.');
    }

    public function suspend(VirtualMachines $vm): VirtualMachines
    {
        throw new \Exception('Vultr does not support suspending an instance.');
    }

    public function getHypervisorData(VirtualMachines $vm): array
    {
        return $this->clientForVm($vm)->getInstance($this->instanceId($vm));
    }

    public function delete(VirtualMachines $vm): bool
    {
        $this->clientForVm($vm)->deleteInstance($this->instanceId($vm));

        return true;
    }

    /**
     * Re-reads one instance from Vultr and writes it back onto the VM row.
     */
    public function sync(VirtualMachines $vm): VirtualMachines
    {
        $instance = $this->clientForVm($vm)->getInstance($this->instanceId($vm));

        if (empty($instance['id'])) {
            throw new VultrApiException('Vultr returned no instance for ' . $vm->hypervisor_uuid);
        }

        $vm->updateQuietly($this->vmAttributesFromInstance($instance));

        return $vm->fresh();
    }

    public function listAll(): array
    {
        throw new \Exception('Vultr listAll() has no key context - use syncVirtualMachines() on the compute member.');
    }

    // ------------------------------------------------------------------
    //  HostSyncInterface - Vultr has no host, only a logical compute member
    // ------------------------------------------------------------------

    public function detectVersion(ComputeMembers $computeMember): string
    {
        return 'vultr-api-v2';
    }

    //  Validates the key is still good and records liveness on the logical member.
    public function syncMember(ComputeMembers $computeMember): ComputeMembers
    {
        $isAlive = true;

        try {
            $this->clientForComputeMember($computeMember)->getAccount();
        } catch (VultrApiException $e) {
            $isAlive = false;
            Log::warning('[VultrDriver@syncMember] ' . $e->getMessage());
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
     * Imports every Vultr instance of the cloud node into VirtualMachines (create or
     * update by Vultr instance id), and soft-deletes rows whose instance no longer
     * exists at Vultr.
     */
    public function syncVirtualMachines(ComputeMembers $computeMember): ComputeMembers
    {
        $computePool = ComputePools::withoutGlobalScopes()->where('id', $computeMember->iaas_compute_pool_id)->first();
        $cloudNode = CloudNodes::withoutGlobalScopes()->where('id', $computePool->iaas_cloud_node_id)->first();

        //  Mark the node as syncing so the cloud-nodes-perspective connection_state shows "syncing".
        $cloudNode->updateQuietly([
            'cloud_state' => array_merge($cloudNode->cloud_state ?? [], ['syncing' => true, 'syncing_at' => now()->toIso8601String()]),
        ]);

        try {
            $instances = VultrApiClient::forCloudNode($cloudNode)->listInstances();
        } catch (VultrApiException $e) {
            //  Surface the failure (revoked key, rate limit...) on the node so the panel can show it.
            $cloudNode->updateQuietly([
                'cloud_state' => array_merge($cloudNode->cloud_state ?? [], [
                    'syncing'             => false,
                    'last_error'          => $e->getMessage(),
                    'last_error_at'       => now()->toIso8601String(),
                    'credentials_invalid' => $e->isAuthError(),
                ]),
            ]);

            throw $e;
        }

        $seen = [];

        //  One logical storage member + volume per cloud node, created on first sync.
        $volume = $this->runAsOwner($computeMember, fn () => $this->ensureStorageVolume($cloudNode, $computeMember));

        foreach ($instances as $instance) {
            //  Same guard as the Xen driver: a null id would make the where() below match
            //  every VM with a null hypervisor_uuid.
            if (empty($instance['id'])) {
                continue;
            }

            $seen[] = $instance['id'];

            $attributes = $this->vmAttributesFromInstance($instance) + [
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
                    'name'           => $instance['label'] ?: ($instance['hostname'] ?? $instance['id']),
                    'iam_account_id' => $computeMember->iam_account_id,
                    'iam_user_id'    => $computeMember->iam_user_id,
                ]);
            }

            //  Scan runs as the system admin, which cannot see (so cannot uuid->id resolve) the
            //  customer-owned pools/VM the abstract services look up. Run as the owner instead.
            $this->runAsOwner($computeMember, function () use ($computeMember, $cloudNode, $dbVm, $instance, $volume) {
                $this->syncVirtualMachineNetwork($computeMember, $cloudNode, $dbVm, $instance);
                $this->syncVirtualMachineDisk($dbVm, $instance, $volume);
            });
        }

        $this->removeVanishedVirtualMachines($computeMember, $seen);

        $this->runAsOwner($computeMember, fn () => $this->updateVolumeTotals($volume));

        $cloudNode->updateQuietly([
            'cloud_state' => array_merge($cloudNode->cloud_state ?? [], [
                'syncing'        => false,
                'last_synced_at' => now()->toIso8601String(),
                'last_error'     => null,
                'credentials_invalid' => false,
                'instance_count' => count($seen),
            ]),
        ]);

        $this->recordSpend($cloudNode);

        return $computeMember->fresh();
    }

    // ------------------------------------------------------------------
    //  ConsoleCapableInterface
    // ------------------------------------------------------------------

    public function getConsoleUrl(VirtualMachines $vm): ConsoleSession
    {
        $instance = $this->getHypervisorData($vm);

        if (empty($instance['kvm'])) {
            throw new \Exception('Vultr did not return a console URL for this instance.');
        }

        return new ConsoleSession($instance['kvm'], 'vultr-kvm');
    }

    // ------------------------------------------------------------------
    //  Helpers
    // ------------------------------------------------------------------

    /**
     * Maps a Vultr instance object onto VirtualMachines columns. Vultr's "status" is
     * lifecycle (pending/active/suspended/resizing) and "power_status" is running/stopped;
     * we store the Xen-style power words the rest of the platform already understands.
     */
    private function vmAttributesFromInstance(array $instance): array
    {
        $status = match (true) {
            ($instance['status'] ?? null) === 'pending'   => 'starting',
            ($instance['power_status'] ?? null) === 'running' => 'running',
            default                                       => 'halted',
        };

        return [
            'domain_type'     => 'hvm',
            'cpu'             => $instance['vcpu_count'] ?? 0,
            'ram'             => $instance['ram'] ?? 0, //  Vultr reports MB, same unit we store
            'status'          => $status,
            //  Vultr exposes the hostname and the OS login name (user_scheme: root/administrator).
            //  It never returns the password after creation, so password stays empty.
            'hostname'        => $instance['hostname'] ?? null,
            'username'        => $instance['user_scheme'] ?? null,
            'hypervisor_uuid' => $instance['id'],
            'hypervisor_data' => $instance,
            'is_draft'        => false,
        ];
    }

    /**
     * Mirrors the instance's public IPs into the platform's network model: one shared
     * "public" Network per cloud node, one VirtualNetworkCard (eth0) per VM, one
     * IpAddresses row per address (IPv4 main_ip, IPv6 v6_main_ip). Vultr has no VLANs or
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

        //  An address Vultr no longer reports on this instance (e.g. after a reassignment).
        foreach ($existing as $row) {
            if (!in_array($this->normalizeIp((string) $row->ip_addr), array_map([$this, 'normalizeIp'], $wanted), true)) {
                $row->delete();
            }
        }
    }

    /**
     * The single public network every Vultr VM of this cloud node hangs off. Vultr spreads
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
     * Vultr gives each instance one block-storage root disk ("disk", in GB). It is recorded as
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
            'physical_utilisation'  => $sizeBytes, //  Vultr does not report usage; the disk is fully allocated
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
     * No real SR exists on Vultr - this only anchors the disks to the storage pool.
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
                'hostname'             => 'api.vultr.com',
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
     * was written with) so the total equals the sum of Vultr's own disk sizes. Vultr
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
     * Canonical text form of an address so Vultr's value and the stored inet value compare
     * equal: the database returns "1.2.3.4/32" / "::1/128" and writes IPv6 without leading
     * zeros, Vultr sends "...:06ff:...".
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
     * Spend from the Vultr account (GET /account): pending_charges = charges since the last invoice
     * (used as month to date) and balance as Vultr reports it. Both are account-wide, in USD.
     * Vultr does not price instances in the instance object, so there is no monthly estimate.
     * Any API failure just leaves the previous figures in place.
     */
    private function recordSpend(CloudNodes $cloudNode): void
    {
        try {
            $account = VultrApiClient::forCloudNode($cloudNode)->getAccount();
        } catch (VultrApiException $e) {
            Log::info('[VultrDriver@recordSpend] No account data: ' . $e->getMessage());

            return;
        }

        \NextDeveloper\IAAS\Services\CloudNodeSyncStateService::recordSpend($cloudNode, [
            'currency'          => 'USD',
            'source'            => 'api',
            'month_to_date'     => isset($account['pending_charges']) ? (float) $account['pending_charges'] : null,
            'estimated_monthly' => null,
            'balance'           => isset($account['balance']) ? (float) $account['balance'] : null,
        ]);
    }

    private function instanceId(VirtualMachines $vm): string
    {
        if (!$vm->hypervisor_uuid) {
            throw new \Exception('VM ' . $vm->uuid . ' has no Vultr instance id.');
        }

        return $vm->hypervisor_uuid;
    }

    private function clientForVm(VirtualMachines $vm): VultrApiClient
    {
        $pool = VirtualMachinesService::getComputePool($vm);

        return $this->clientForPool($pool);
    }

    private function clientForComputeMember(ComputeMembers $computeMember): VultrApiClient
    {
        return $this->clientForPool(
            ComputePools::withoutGlobalScopes()->where('id', $computeMember->iaas_compute_pool_id)->firstOrFail()
        );
    }

    private function clientForPool(ComputePools $pool): VultrApiClient
    {
        $cloudNode = CloudNodes::withoutGlobalScopes()->where('id', $pool->iaas_cloud_node_id)->firstOrFail();

        return VultrApiClient::forCloudNode($cloudNode);
    }
}
