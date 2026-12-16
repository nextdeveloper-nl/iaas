<?php

namespace NextDeveloper\IAAS\Services;

use NextDeveloper\IAAS\Database\Models\DatacentersPerspective;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractDatacentersPerspectiveService;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * This class is responsible from managing the data for DatacentersPerspective
 *
 * Class DatacentersPerspectiveService.
 *
 * @package NextDeveloper\IAAS\Database\Models
 */
class DatacentersPerspectiveService extends AbstractDatacentersPerspectiveService
{

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * Infrastructure counts of a datacenter. Customers can read every public datacenter, so these are
     * returned as null unless the caller owns the datacenter or is an operator (same rule as
     * CloudNodesPerspectiveService, leo4#1545 follow-up).
     */
    public const CAPACITY_FIELDS = [
        'cloud_nodes_count',
        'compute_pools_count',
        'storage_pools_count',
        'network_pools_count',
    ];

    /**
     * Operators see the counts of every datacenter. Reuses the cloud node rule so both perspectives agree.
     */
    public static function isOperator(): bool
    {
        return CloudNodesPerspectiveService::isOperator();
    }

    /**
     * True when the caller may see the counts of this datacenter: operator, or the datacenter belongs
     * to the caller's current account.
     */
    public static function canSeeCapacity(DatacentersPerspective $datacenter): bool
    {
        if (self::isOperator()) {
            return true;
        }

        $account = UserHelper::currentAccount();

        return $account && (int) $datacenter->iam_account_id === (int) $account->id;
    }

    /**
     * Sets every capacity field of an already transformed payload to null (keys stay, so the panel
     * renders its fallback).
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