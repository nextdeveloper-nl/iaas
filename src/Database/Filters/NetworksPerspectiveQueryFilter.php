<?php

namespace NextDeveloper\IAAS\Database\Filters;

use Illuminate\Database\Eloquent\Builder;
use NextDeveloper\Commons\Database\Filters\AbstractQueryFilter;
        

/**
 * This class automatically puts where clause on database so that use can filter
 * data returned from the query.
 */
class NetworksPerspectiveQueryFilter extends AbstractQueryFilter
{

    /**
     * @var Builder
     */
    protected $builder;

    public function name($value)
    {
        return $this->builder->where('name', 'ilike', '%' . $value . '%');
    }


    public function networkPoolName($value)
    {
        return $this->builder->where('network_pool_name', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of networkPoolName
    public function network_pool_name($value)
    {
        return $this->networkPoolName($value);
    }

    public function cloudPoolName($value)
    {
        return $this->builder->where('cloud_pool_name', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of cloudPoolName
    public function cloud_pool_name($value)
    {
        return $this->cloudPoolName($value);
    }

    public function bandwidth($value)
    {
        $operator = substr($value, 0, 1);

        if ($operator != '<' || $operator != '>') {
            $operator = '=';
        } else {
            $value = substr($value, 1);
        }

        return $this->builder->where('bandwidth', $operator, $value);
    }


    public function speedLimit($value)
    {
        $operator = substr($value, 0, 1);

        if ($operator != '<' || $operator != '>') {
            $operator = '=';
        } else {
            $value = substr($value, 1);
        }

        return $this->builder->where('speed_limit', $operator, $value);
    }

        //  This is an alias function of speedLimit
    public function speed_limit($value)
    {
        return $this->speedLimit($value);
    }

    public function isDmz($value)
    {
        return $this->builder->where('is_dmz', $value);
    }

        //  This is an alias function of isDmz
    public function is_dmz($value)
    {
        return $this->isDmz($value);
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


    public function iamUserId($value)
    {
            $iamUser = \NextDeveloper\IAM\Database\Models\Users::where('uuid', $value)->first();

        if($iamUser) {
            return $this->builder->where('iam_user_id', '=', $iamUser->id);
        }
    }


    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

































}
