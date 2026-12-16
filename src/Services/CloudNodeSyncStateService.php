<?php

namespace NextDeveloper\IAAS\Services;

use Illuminate\Support\Facades\Log;
use NextDeveloper\IAAS\Database\Models\CloudNodes;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Database\Models\ComputePools;
use Throwable;

/**
 * Writes the generic sync state of a cloud node into CloudNodes.cloud_state, for every driver
 * (leo4#1545 follow-up). The Vultr driver already wrote these keys itself; this service lets the
 * host based drivers (XenServer / XCP-ng) do the same, so the cloud-nodes-perspective view can show
 * connection_state and last_synced_at for every node, not only provider clouds.
 *
 * Keys written: syncing, syncing_at, last_synced_at, last_error, last_error_at.
 * cloud_state is never accepted from request input, so this is internal state only.
 */
class CloudNodeSyncStateService
{
    /**
     * Runs a host sync callback and records its outcome on the compute member's cloud node:
     * marks the node as syncing before, then either last_synced_at (success) or last_error (failure,
     * exception is re-thrown unchanged). State bookkeeping failures never break the sync itself.
     */
    public static function track(ComputeMembers $computeMember, callable $sync): mixed
    {
        $cloudNode = self::cloudNodeOf($computeMember);

        self::write($cloudNode, [
            'syncing'    => true,
            'syncing_at' => now()->toIso8601String(),
        ]);

        try {
            $result = $sync();
        } catch (Throwable $e) {
            self::write($cloudNode, [
                'syncing'       => false,
                'last_error'    => $e->getMessage(),
                'last_error_at' => now()->toIso8601String(),
            ]);

            throw $e;
        }

        self::write($cloudNode, [
            'syncing'        => false,
            'last_synced_at' => now()->toIso8601String(),
            'last_error'     => null,
        ]);

        return $result;
    }

    /**
     * Stores the latest spend figures of a provider node under cloud_state.spend (read by the
     * cloud-nodes-perspective view as spend_*). Best effort: bookkeeping failures never break a sync.
     *
     * Keys: currency, source ("api" | "estimate" | "api+estimate"), month_to_date, estimated_monthly,
     * balance (any may be null when the provider cannot tell), updated_at.
     */
    public static function recordSpend(?CloudNodes $cloudNode, array $spend): void
    {
        self::write($cloudNode, ['spend' => $spend + ['updated_at' => now()->toIso8601String()]]);
    }

    private static function cloudNodeOf(ComputeMembers $computeMember): ?CloudNodes
    {
        $pool = ComputePools::withoutGlobalScopes()->where('id', $computeMember->iaas_compute_pool_id)->first();

        if (!$pool) {
            return null;
        }

        return CloudNodes::withoutGlobalScopes()->where('id', $pool->iaas_cloud_node_id)->first();
    }

    private static function write(?CloudNodes $cloudNode, array $state): void
    {
        if (!$cloudNode) {
            return;
        }

        try {
            //  Re-read so a concurrent writer's keys (other host of the same node) are merged, not overwritten.
            $fresh = CloudNodes::withoutGlobalScopes()->where('id', $cloudNode->id)->first();

            $fresh?->updateQuietly([
                'cloud_state' => array_merge($fresh->cloud_state ?? [], $state),
            ]);
        } catch (Throwable $e) {
            Log::warning('[CloudNodeSyncStateService] Could not write sync state: ' . $e->getMessage());
        }
    }
}
