<?php

namespace NextDeveloper\IAAS\Services;

use NextDeveloper\IAAS\Database\Models\CloudNodesPerspective;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractCloudNodesPerspectiveService;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * This class is responsible from managing the data for CloudNodesPerspective
 *
 * Class CloudNodesPerspectiveService.
 *
 * @package NextDeveloper\IAAS\Database\Models
 */
class CloudNodesPerspectiveService extends AbstractCloudNodesPerspectiveService
{

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * Capacity / infrastructure numbers of a cloud node. Customers can read every public node
     * (CloudResourceOwner: own account OR is_public), so these are returned as null unless the
     * caller owns the node or is an operator (leo4#1545 follow-up).
     */
    public const CAPACITY_FIELDS = [
        'compute_member_count',
        'compute_pool_count',
        'storage_pool_count',
        'network_pool_count',
        'vm_count',
        'compute_vcpu_pct',
        'memory_pct',
        'storage_pct',
        'spend_currency',
        'spend_source',
        'spend_month_to_date',
        'spend_estimated_monthly',
        'spend_balance',
    ];

    /**
     * Operators see the capacity of every node (same role checks as VirtualMachinesPerspectiveService).
     */
    public static function isOperator(): bool
    {
        return UserHelper::hasRole('datacenter-admin')
            || UserHelper::hasRole('cloud-node-admin')
            || UserHelper::hasRole('cloud-sales-admin');
    }

    /**
     * True when the caller may see the capacity fields of this node: operator, or the node belongs
     * to the caller's current account.
     */
    public static function canSeeCapacity(CloudNodesPerspective $node): bool
    {
        if (self::isOperator()) {
            return true;
        }

        $account = UserHelper::currentAccount();

        return $account && (int) $node->iam_account_id === (int) $account->id;
    }

    /**
     * Sets every capacity field of an already transformed payload to null (keys stay, so the
     * panel renders its fallback).
     */
    public static function redactCapacity(array $payload): array
    {
        foreach (self::CAPACITY_FIELDS as $field) {
            if (array_key_exists($field, $payload)) {
                $payload[$field] = null;
            }
        }

        return $payload;
    }
}