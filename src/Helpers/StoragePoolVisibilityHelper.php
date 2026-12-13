<?php

namespace NextDeveloper\IAAS\Helpers;

use NextDeveloper\IAAS\Authorization\Roles\CloudNodeAdmin;
use NextDeveloper\IAAS\Authorization\Roles\CloudSalesAdmin;
use NextDeveloper\IAAS\Authorization\Roles\CloudSalesPerson;
use NextDeveloper\IAAS\Authorization\Roles\DatacenterAdmin;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Decides what a caller may see of a storage pool that belongs to another account (public pools), and who may
 * change the is_public flag. Customers can list public pools, but they must not learn who owns them or how
 * full they are.
 */
class StoragePoolVisibilityHelper
{
    //  Fields that identify the owner or reveal capacity. Both transformers use these names, absent keys are ignored.
    private const OWNER_FIELDS = [
        'maintainer', 'responsible', 'iam_account_id', 'iam_user_id',
        'used_hdd', 'free_hdd', 'virtual_allocation',
    ];

    /**
     * Platform staff roles that may see and manage every pool, whatever the owner account is.
     */
    public static function isStaff(): bool
    {
        foreach ([CloudSalesAdmin::NAME, CloudSalesPerson::NAME, DatacenterAdmin::NAME, CloudNodeAdmin::NAME] as $role) {
            if (UserHelper::hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Removes owner identifying and capacity fields from a transformed pool unless the caller owns the pool
     * or is platform staff. Must run AFTER the transformer cache: the cached payload is shared by all callers.
     *
     * @param array $payload          The transformed pool
     * @param int|null $poolAccountId The iam_account_id (integer id) of the pool
     */
    public static function redact(array $payload, ?int $poolAccountId): array
    {
        $currentAccount = UserHelper::currentAccount();

        if ($currentAccount && $poolAccountId !== null && (int) $currentAccount->id === (int) $poolAccountId) {
            return $payload;
        }

        if (self::isStaff()) {
            return $payload;
        }

        foreach (self::OWNER_FIELDS as $field) {
            if (array_key_exists($field, $payload)) {
                $payload[$field] = null;
            }
        }

        return $payload;
    }
}
