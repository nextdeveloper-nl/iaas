<?php

namespace NextDeveloper\IAAS\Services;

use Illuminate\Support\Str;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\IAAS\Actions\ComputeMembers\Scan;
use NextDeveloper\IAAS\Database\Models\CloudNodes;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Database\Models\ComputePools;
use NextDeveloper\IAAS\Database\Models\Datacenters;
use NextDeveloper\IAAS\Services\Hypervisors\DigitalOcean\DigitalOceanApiClient;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Connects a customer's own DigitalOcean project READ-ONLY: validates the API token, then
 * builds the cloud node + compute/storage/network pool + one logical compute member that the
 * rest of the IAAS module needs, and kicks off the first server sync. Mirrors
 * VultrConnectionService; nothing is ever written to DigitalOcean.
 *
 * One node per (account, DigitalOcean region, e.g. "nyc3"): a DigitalOcean token covers the whole
 * team, so the node only syncs the droplets of its own region (see DigitalOceanDriver).
 * Everything is owned by the calling user/account and private (is_public=false).
 * Idempotent per (account, location): connecting again only refreshes the stored token.
 */
class DigitalOceanConnectionService
{
    public const VIRTUALIZATION = 'digitalocean-api';

    /**
     * Lists the DigitalOcean locations the token can use, for the connect form. Validates the token
     * as a side effect (an invalid token fails with DigitalOceanApiException 401). Nothing is stored.
     * Only the region slug (location_id) and display name are returned; unavailable regions are left out.
     */
    public static function locations(string $apiToken): array
    {
        return collect((new DigitalOceanApiClient($apiToken))->listLocations())
            ->filter(fn (array $region) => $region['available'] ?? true)
            ->map(fn (array $region) => [
                'location_id' => $region['slug'] ?? null,
                'name'        => $region['name'] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * @param string|null $projectName Label shown in the node name; defaults to the DigitalOcean team name.
     *
     * @throws \NextDeveloper\IAAS\Services\Hypervisors\DigitalOcean\DigitalOceanApiException when the token is invalid or DigitalOcean is unreachable
     * @throws \InvalidArgumentException when the location does not exist on DigitalOcean
     */
    public static function connect(string $apiToken, string $locationId, ?string $projectName = null): CloudNodes
    {
        $client = new DigitalOceanApiClient($apiToken);

        //  Fails fast (401) on a bad token - nothing is created in that case.
        $account = $client->getAccount();

        $location = collect($client->listLocations())->firstWhere('slug', $locationId);

        if (!$location) {
            throw new \InvalidArgumentException('Unknown DigitalOcean location: ' . $locationId);
        }

        //  Customers do not hold role permissions on cloud nodes/pools (operator objects). The caller
        //  is authenticated and everything below is owned by their own account, so only the role
        //  check is bypassed; the acting user/account stay the caller's.
        return UserHelper::withRolesCheckBypassed(
            fn () => self::provision($apiToken, $location, $locationId, $projectName ?: ($account['team']['name'] ?? 'DigitalOcean'))
        );
    }

    private static function provision(string $apiToken, array $location, string $locationId, string $projectName): CloudNodes
    {
        $accountId = UserHelper::currentAccount()->id;
        $slug = 'digitalocean-' . $locationId . '-' . $accountId;

        $cloudNode = CloudNodes::withoutGlobalScopes()
            ->where('slug', $slug)
            ->where('iam_account_id', $accountId)
            ->first();

        if ($cloudNode) {
            //  Re-connect: just rotate the token and re-sync.
            $cloudNode->update([
                'credentials' => ['api_token' => $apiToken],
                'cloud_state' => array_merge($cloudNode->cloud_state ?? [], ['credentials_invalid' => false]),
            ]);

            self::dispatchSync($cloudNode);

            return $cloudNode->fresh();
        }

        $datacenter = self::findOrCreateDatacenter($location);
        $baseName = $datacenter->name . '/' . $projectName;

        $cloudNode = CloudNodesService::create([
            'name'               => $baseName,
            'slug'               => $slug,
            'is_active'          => true,
            'is_public'          => false,
            'is_alive'           => true,
            'iaas_datacenter_id' => $datacenter->uuid,
            'tags'               => ['digitalocean'],
        ]);

        //  credentials/cloud_state are not accepted from request input anywhere, so they are
        //  set here directly rather than through the generic create payload.
        $cloudNode->update([
            'credentials' => ['api_token' => $apiToken],
            'cloud_state' => ['provider' => 'digitalocean', 'region' => $locationId],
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
            'hostname'             => 'api.digitalocean.com',
            'is_alive'             => true,
            'iaas_compute_pool_id' => $computePool->uuid,
        ]);

        self::dispatchSync($cloudNode);

        return $cloudNode->fresh();
    }

    /**
     * Soft-deletes the customer's DigitalOcean connection. Imported VMs are left as they are;
     * the token is wiped so nothing can talk to DigitalOcean anymore.
     */
    public static function disconnect(CloudNodes $cloudNode): void
    {
        if (($cloudNode->cloud_state['provider'] ?? null) !== 'digitalocean') {
            throw new NotAllowedException('This cloud node is not a DigitalOcean connection.');
        }

        //  The role check is bypassed below, so ownership must be enforced here: the model
        //  authorization scope can be wider than "own account" (admins, partners).
        if ((int) $cloudNode->iam_account_id !== (int) UserHelper::currentAccount()->id) {
            throw new NotAllowedException('You can only disconnect your own DigitalOcean connection.');
        }

        UserHelper::withRolesCheckBypassed(function () use ($cloudNode) {
            $cloudNode->update(['credentials' => null, 'is_active' => false]);
            $cloudNode->delete();
        });
    }

    /**
     * Pushes the first (and any manual) sync onto the iaas queue via the Scan action;
     * Scan routes cloud-API members to the driver's syncMember()/syncVirtualMachines().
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
     * DigitalOcean locations are datacenters we do not own; one shared, non-public Datacenters row
     * per location is reused across all customers.
     */
    private static function findOrCreateDatacenter(array $location): Datacenters
    {
        $slug = 'digitalocean-' . $location['slug'];

        $datacenter = Datacenters::withoutGlobalScopes()->where('slug', $slug)->first();

        if ($datacenter) {
            return $datacenter;
        }

        return UserHelper::runAsAdmin(function () use ($location, $slug) {
            return DatacentersService::create([
                'name'      => 'DigitalOcean ' . ($location['name'] ?? $location['slug']),
                'slug'      => $slug,
                'is_active' => true,
                'is_public' => false,
            ]);
        });
    }
}
