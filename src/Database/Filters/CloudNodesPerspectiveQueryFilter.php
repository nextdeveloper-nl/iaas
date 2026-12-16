<?php

namespace NextDeveloper\IAAS\Database\Filters;

use Illuminate\Database\Eloquent\Builder;
use NextDeveloper\Commons\Database\Filters\AbstractQueryFilter;
use NextDeveloper\IAAS\Services\CloudNodesPerspectiveService;
        

/**
 * This class automatically puts where clause on database so that use can filter
 * data returned from the query.
 */
class CloudNodesPerspectiveQueryFilter extends AbstractQueryFilter
{

    /**
     * @var Builder
     */
    protected $builder;

    public function name($value)
    {
        return $this->builder->where('name', 'ilike', '%' . $value . '%');
    }


    public function datacenterName($value)
    {
        return $this->builder->where('datacenter_name', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of datacenterName
    public function datacenter_name($value)
    {
        return $this->datacenterName($value);
    }

    public function maintainer($value)
    {
        return $this->builder->where('maintainer', 'ilike', '%' . $value . '%');
    }


    public function responsible($value)
    {
        return $this->builder->where('responsible', 'ilike', '%' . $value . '%');
    }


    public function computePoolCount($value)
    {
        $operator = substr($value, 0, 1);

        if ($operator != '<' || $operator != '>') {
            $operator = '=';
        } else {
            $value = substr($value, 1);
        }

        return $this->builder->where('compute_pool_count', $operator, $value);
    }

        //  This is an alias function of computePoolCount
    public function compute_pool_count($value)
    {
        return $this->computePoolCount($value);
    }

    public function storagePoolCount($value)
    {
        $operator = substr($value, 0, 1);

        if ($operator != '<' || $operator != '>') {
            $operator = '=';
        } else {
            $value = substr($value, 1);
        }

        return $this->builder->where('storage_pool_count', $operator, $value);
    }

        //  This is an alias function of storagePoolCount
    public function storage_pool_count($value)
    {
        return $this->storagePoolCount($value);
    }

    public function networkPoolCount($value)
    {
        $operator = substr($value, 0, 1);

        if ($operator != '<' || $operator != '>') {
            $operator = '=';
        } else {
            $value = substr($value, 1);
        }

        return $this->builder->where('network_pool_count', $operator, $value);
    }

        //  This is an alias function of networkPoolCount
    public function network_pool_count($value)
    {
        return $this->networkPoolCount($value);
    }

    public function isPublic($value)
    {
        return $this->builder->where('is_public', $value);
    }

        //  This is an alias function of isPublic
    public function is_public($value)
    {
        return $this->isPublic($value);
    }

    public function isAlive($value)
    {
        return $this->builder->where('is_alive', $value);
    }

        //  This is an alias function of isAlive
    public function is_alive($value)
    {
        return $this->isAlive($value);
    }

    public function isInMaintenance($value)
    {
        return $this->builder->where('is_in_maintenance', $value);
    }

        //  This is an alias function of isInMaintenance
    public function is_in_maintenance($value)
    {
        return $this->isInMaintenance($value);
    }

    public function createdAtStart($date)
    {
        return $this->builder->where('created_at', '>=', $date);
    }

    public function createdAtEnd($date)
    {
        return $this->builder->where('created_at', '<=', $date);
    }

    //  This is an alias function of createdAt
    public function created_at_start($value)
    {
        return $this->createdAtStart($value);
    }

    //  This is an alias function of createdAt
    public function created_at_end($value)
    {
        return $this->createdAtEnd($value);
    }

    public function updatedAtStart($date)
    {
        return $this->builder->where('updated_at', '>=', $date);
    }

    public function updatedAtEnd($date)
    {
        return $this->builder->where('updated_at', '<=', $date);
    }

    //  This is an alias function of updatedAt
    public function updated_at_start($value)
    {
        return $this->updatedAtStart($value);
    }

    //  This is an alias function of updatedAt
    public function updated_at_end($value)
    {
        return $this->updatedAtEnd($value);
    }

    public function deletedAtStart($date)
    {
        return $this->builder->where('deleted_at', '>=', $date);
    }

    public function deletedAtEnd($date)
    {
        return $this->builder->where('deleted_at', '<=', $date);
    }

    //  This is an alias function of deletedAt
    public function deleted_at_start($value)
    {
        return $this->deletedAtStart($value);
    }

    //  This is an alias function of deletedAt
    public function deleted_at_end($value)
    {
        return $this->deletedAtEnd($value);
    }

    public function iamUserId($value)
    {
            $iamUser = \NextDeveloper\IAM\Database\Models\Users::where('uuid', $value)->first();

        if($iamUser) {
            return $this->builder->where('iam_user_id', '=', $iamUser->id);
        }
    }


    public function iamAccountId($value)
    {
        //  Resolved WITHOUT the authorization scope: a staff user cannot see the IAM account of a customer through
        //  their own scope, the lookup came back empty, no where was added and the filter was silently ignored, so
        //  the endpoint returned every visible account's rows. The rows themselves stay protected by the model's
        //  own scopes. An unknown uuid returns nothing instead of everything.
        $iamAccount = \NextDeveloper\IAM\Database\Models\Accounts::withoutGlobalScopes()
            ->where('uuid', $value)
            ->first();

        if($iamAccount) {
            return $this->builder->where('iam_account_id', '=', $iamAccount->id);
        }

        return $this->builder->whereRaw('1 = 0');
    }


    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    // leo4#1545: filters for the cloud infrastructure page
    public function datacenterId($value)
    {
        return $this->builder->where('datacenter_id', '=', $value);
    }

    public function datacenter_id($value)
    {
        return $this->datacenterId($value);
    }

    public function platform($value)
    {
        return $this->builder->where('platform', 'ilike', '%' . $value . '%');
    }

    public function provider($value)
    {
        return $this->builder->where('provider', 'ilike', '%' . $value . '%');
    }

    public function connectionState($value)
    {
        return $this->builder->where('connection_state', '=', $value);
    }

    public function connection_state($value)
    {
        return $this->connectionState($value);
    }

    public function isProviderCloud($value)
    {
        return $this->builder->where('is_provider_cloud', filter_var($value, FILTER_VALIDATE_BOOLEAN));
    }

    public function is_provider_cloud($value)
    {
        return $this->isProviderCloud($value);
    }

    /**
     * Capacity columns that only the owning account and operators may see (see
     * CloudNodesPerspectiveService::CAPACITY_FIELDS). Filtering or sorting by them would let any
     * customer read the hidden values of public nodes by binary search ("compute_pool_count=6"), so
     * callers without an operator role get these filters/sort keys silently dropped.
     */
    public function filters()
    {
        $filters = parent::filters();

        if (CloudNodesPerspectiveService::isOperator()) {
            return $filters;
        }

        //  Request keys arrive as snake_case, camelCase or any casing: compare without underscores, lower-cased.
        $hidden = array_map(
            fn ($field) => strtolower(str_replace('_', '', $field)),
            CloudNodesPerspectiveService::CAPACITY_FIELDS
        );

        return array_filter(
            $filters,
            fn ($value, $key) => !in_array(strtolower(str_replace('_', '', (string) $key)), $hidden, true),
            ARRAY_FILTER_USE_BOTH
        );
    }

    public function order($value)
    {
        return parent::order($this->withoutCapacityColumns($value));
    }

    //  AbstractQueryFilter::sort() calls self::order(), which would bypass the override above.
    public function sort($value)
    {
        return parent::order($this->withoutCapacityColumns($value));
    }

    /**
     * Removes capacity columns from an order/sort value ("col|DESC,col2") for non-operators.
     */
    private function withoutCapacityColumns($value)
    {
        if (CloudNodesPerspectiveService::isOperator() || !is_string($value)) {
            return $value;
        }

        $kept = array_filter(
            explode(',', $value),
            fn ($item) => !in_array(explode('|', $item)[0], CloudNodesPerspectiveService::CAPACITY_FIELDS, true)
        );

        return implode(',', $kept);
    }
}
