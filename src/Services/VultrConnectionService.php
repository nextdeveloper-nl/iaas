<?php

namespace NextDeveloper\IAAS\Services;

use Illuminate\Support\Str;
use NextDeveloper\IAAS\Actions\ComputeMembers\Scan;
use NextDeveloper\IAAS\Database\Models\CloudNodes;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Database\Models\ComputePools;
use NextDeveloper\IAAS\Database\Models\Datacenters;
use NextDeveloper\IAAS\Database\Models\NetworkPools;
use NextDeveloper\IAAS\Database\Models\StorageMembers;
use NextDeveloper\IAAS\Database\Models\StoragePools;
use NextDeveloper\IAAS\Database\Models\StorageVolumes;
use NextDeveloper\IAAS\Database\Models\Networks;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\IAAS\Services\Hypervisors\Vultr\VultrApiClient;
use NextDeveloper\IAAS\Services\Hypervisors\Vultr\VultrApiException;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Connects a customer's own Vultr account to the platform: validates the API key, then
 * builds the cloud node + compute/storage/network pool + one logical compute member that
 * the rest of the IAAS module needs, and kicks off the first instance sync.
 *
 * Everything is owned by the calling user/account (UserHelper::me() / currentAccount()),
 * private (is_public=false) so public provisioning never lands on a customer's Vultr cloud.
 * Idempotent per (account, region): connecting again only refreshes the stored key.
 */
class VultrConnectionService
{
    public const VIRTUALIZATION = 'vultr-api';

    /**
     * @throws VultrApiException when the key is invalid or Vultr is unreachable
     * @throws \InvalidArgumentException when the region does not exist on Vultr
     */
    public static function connect(string $apiKey, string $regionId): CloudNodes
    {
        $client = new VultrApiClient($apiKey);

        //  Fails fast (401) on a bad key - nothing is created in that case.
        $vultrAccount = $client->getAccount();

        //  Name used in node names: the Vultr organization (e.g. "Greenference"), not the
        //  account owner's personal name. Falls back to the account name/email when the key
        //  cannot read organizations or the account has none.
        $vultrAccountName = self::organizationName($client)
            ?? $vultrAccount['name']
            ?? $vultrAccount['email']
            ?? 'unknown';

        $region = collect($client->listRegions())->firstWhere('id', $regionId);

        if (!$region) {
            throw new \InvalidArgumentException('Unknown Vultr region: ' . $regionId);
        }

        //  Customers do not hold role permissions on cloud nodes/pools (those are operator
        //  objects). The caller is already authenticated and everything below is created
        //  for - and owned by - their own account, so only the role check is bypassed;
        //  the acting user/account stay the caller's.
        return UserHelper::withRolesCheckBypassed(
            fn () => self::provision($apiKey, $region, $regionId, $vultrAccountName)
        );
    }

    private static function provision(string $apiKey, array $region, string $regionId, string $vultrAccountName): CloudNodes
    {
        $accountId = UserHelper::currentAccount()->id;
        $slug = 'vultr-' . $regionId . '-' . $accountId;

        $cloudNode = CloudNodes::withoutGlobalScopes()
            ->where('slug', $slug)
            ->where('iam_account_id', $accountId)
            ->first();

        if ($cloudNode) {
            //  Re-connect: just rotate the key and re-sync.
            $cloudNode->update([
                //  Also heals nodes created before the <dc-name>/<account-name> naming.
                'name'        => $baseName = self::cloudNodeName(self::findOrCreateDatacenter($region), $vultrAccountName),
                'credentials' => ['api_key' => $apiKey],
                'cloud_state' => array_merge($cloudNode->cloud_state ?? [], ['credentials_invalid' => false]),
            ]);

            self::renameChildren($cloudNode, $baseName);
            self::dispatchSync($cloudNode);

            return $cloudNode->fresh();
        }

        $datacenter = self::findOrCreateDatacenter($region);
        $baseName = self::cloudNodeName($datacenter, $vultrAccountName);

        $cloudNode = CloudNodesService::create([
            'name'               => $baseName,
            'slug'               => $slug,
            'is_active'          => true,
            'is_public'          => false,
            'is_alive'           => true,
            'iaas_datacenter_id' => $datacenter->uuid,
            'tags'               => ['vultr'],
        ]);

        //  credentials/cloud_state are not accepted from request input anywhere, so they are
        //  set here directly rather than through the generic create payload.
        $cloudNode->update([
            'credentials' => ['api_key' => $apiKey],
            'cloud_state' => ['provider' => 'vultr', 'region' => $regionId],
        ]);

        $computePool = ComputePoolsService::create([
            'name'               => $baseName . ' compute',
            'virtualization'     => self::VIRTUALIZATION,
            'is_active'          => true,
            'is_alive'           => true,
            'is_public'          => false,
            'iaas_datacenter_id' => $datacenter->uuid,
            'iaas_cloud_node_id' => $cloudNode->uuid,
        ]);

        StoragePoolsService::create([
            'name'               => $baseName . ' storage',
            'is_active'          => true,
            'is_public'          => false,
            'iaas_datacenter_id' => $datacenter->uuid,
            'iaas_cloud_node_id' => $cloudNode->uuid,
        ]);

        NetworkPoolsService::create([
            'name'               => $baseName . ' network',
            'is_active'          => true,
            'iaas_datacenter_id' => $datacenter->uuid,
            'iaas_cloud_node_id' => $cloudNode->uuid,
        ]);

        //  One logical member: gives VirtualMachines their iaas_compute_member_id FK. It is not a host.
        ComputeMembersService::create([
            'name'                 => $baseName,
            'hostname'             => 'api.vultr.com',
            'is_alive'             => true,
            'iaas_compute_pool_id' => $computePool->uuid,
        ]);

        self::dispatchSync($cloudNode);

        return $cloudNode->fresh();
    }

    /**
     * Soft-deletes the customer's Vultr connection. Imported VMs are left as they are;
     * the key is wiped so nothing can talk to Vultr anymore.
     */
    public static function disconnect(CloudNodes $cloudNode): void
    {
        if (($cloudNode->cloud_state['provider'] ?? null) !== 'vultr') {
            throw new NotAllowedException('This cloud node is not a Vultr connection.');
        }

        //  The role check is bypassed below, so ownership must be enforced here: the model
        //  authorization scope can be wider than "own account" (admins, partners), and a
        //  disconnect must only ever touch the caller's own connection.
        if ((int) $cloudNode->iam_account_id !== (int) UserHelper::currentAccount()->id) {
            throw new NotAllowedException('You can only disconnect your own Vultr connection.');
        }

        UserHelper::withRolesCheckBypassed(function () use ($cloudNode) {
            $cloudNode->update(['credentials' => null, 'is_active' => false]);
            $cloudNode->delete();
        });
    }

    /**
     * Pushes the first (and any manual) sync onto the iaas queue via the Scan action;
     * Scan routes Vultr members to VultrDriver::syncVirtualMachines().
     */
    private static function dispatchSync(CloudNodes $cloudNode): void
    {
        $computeMembers = ComputeMembers::withoutGlobalScopes()
            ->whereIn('iaas_compute_pool_id', ComputePools::withoutGlobalScopes()
                ->where('iaas_cloud_node_id', $cloudNode->id)
                ->pluck('id'))
            ->get();

        foreach ($computeMembers as $computeMember) {
            dispatch(new Scan($computeMember));
        }
    }

    /**
     * First organization of the Vultr account, or null when it cannot be read. A key without
     * the permission must not block connecting, so Vultr errors are swallowed here.
     */
    private static function organizationName(VultrApiClient $client): ?string
    {
        try {
            $name = $client->listOrganizations()[0]['name'] ?? null;
        } catch (VultrApiException) {
            return null;
        }

        return $name ?: null;
    }

    /**
     * Keeps pools and the logical member named after their node (<dc>/<account> + role),
     * including ones created before this naming existed.
     */
    private static function renameChildren(CloudNodes $cloudNode, string $baseName): void
    {
        $pools = ComputePools::withoutGlobalScopes()->where('iaas_cloud_node_id', $cloudNode->id)->get();

        foreach ($pools as $pool) {
            $pool->update(['name' => $baseName . ' compute']);

            ComputeMembers::withoutGlobalScopes()
                ->where('iaas_compute_pool_id', $pool->id)
                ->get()
                ->each(fn (ComputeMembers $member) => $member->update(['name' => $baseName]));
        }

        StoragePools::withoutGlobalScopes()->where('iaas_cloud_node_id', $cloudNode->id)
            ->get()->each(fn (StoragePools $pool) => $pool->update(['name' => $baseName . ' storage']));

        NetworkPools::withoutGlobalScopes()->where('iaas_cloud_node_id', $cloudNode->id)
            ->get()->each(fn (NetworkPools $pool) => $pool->update(['name' => $baseName . ' network']));

        //  Objects the first sync created under the pools (logical storage member/volume and
        //  the shared public network), named after the node at that time.
        $storagePoolIds = StoragePools::withoutGlobalScopes()->where('iaas_cloud_node_id', $cloudNode->id)->pluck('id');

        StorageMembers::withoutGlobalScopes()->whereIn('iaas_storage_pool_id', $storagePoolIds)
            ->get()->each(fn (StorageMembers $member) => $member->update(['name' => $baseName . ' storage']));

        StorageVolumes::withoutGlobalScopes()->whereIn('iaas_storage_pool_id', $storagePoolIds)
            ->get()->each(fn (StorageVolumes $volume) => $volume->update(['name' => $baseName . ' volume']));

        Networks::withoutGlobalScopes()->where('iaas_cloud_node_id', $cloudNode->id)
            ->get()->each(fn (Networks $network) => $network->update(['name' => $baseName . ' public network']));
    }

    /**
     * Cloud node name is "<datacenter name>/<account name on Vultr>": one account can connect
     * several Vultr regions (and several accounts share the same region datacenter row), so
     * the pair is what tells nodes apart in the panel.
     */
    private static function cloudNodeName(Datacenters $datacenter, string $vultrAccountName): string
    {
        return $datacenter->name . '/' . $vultrAccountName;
    }

    /**
     * Vultr regions are global datacenters we do not own; one shared, non-public
     * Datacenters row per region is reused across all customers.
     */
    private static function findOrCreateDatacenter(array $region): Datacenters
    {
        $slug = 'vultr-' . $region['id'];

        $datacenter = Datacenters::withoutGlobalScopes()->where('slug', $slug)->first();

        if ($datacenter) {
            return $datacenter;
        }

        return UserHelper::runAsAdmin(function () use ($region, $slug) {
            return DatacentersService::create([
                'name'      => 'Vultr ' . ($region['city'] ?? $region['id']) . ' (' . Str::upper($region['country'] ?? '') . ')',
                'slug'      => $slug,
                'is_active' => true,
                'is_public' => false,
            ]);
        });
    }
}
