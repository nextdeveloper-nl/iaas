<?php

namespace NextDeveloper\IAAS\Database\Filters;

use Illuminate\Database\Eloquent\Builder;
use NextDeveloper\Commons\Database\Filters\AbstractQueryFilter;
use NextDeveloper\IAAS\Database\Models\EnvVarGroups;
use NextDeveloper\IAM\Database\Models\Accounts;
use NextDeveloper\IAM\Database\Models\Users;

/**
 * This class automatically puts where clause on database so that use can filter
 * data returned from the query.
 */
class EnvVarGroupVarsQueryFilter extends AbstractQueryFilter
{
    /**
     * @var Builder
     */
    protected $builder;

    public function key($value)
    {
        return $this->builder->where('key', 'ilike', '%'.$value.'%');
    }

    public function value($value)
    {
        return $this->builder->where('value', 'ilike', '%'.$value.'%');
    }

    public function sourceType($value)
    {
        return $this->builder->where('source_type', 'ilike', '%'.$value.'%');
    }

    //  This is an alias function of sourceType
    public function source_type($value)
    {
        return $this->sourceType($value);
    }

    public function description($value)
    {
        return $this->builder->where('description', 'ilike', '%'.$value.'%');
    }

    public function isSecret($value)
    {
        return $this->builder->where('is_secret', $value);
    }

    //  This is an alias function of isSecret
    public function is_secret($value)
    {
        return $this->isSecret($value);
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

    public function iaasEnvVarGroupId($value)
    {
        $iaasEnvVarGroup = EnvVarGroups::where('uuid', $value)->first();

        if ($iaasEnvVarGroup) {
            return $this->builder->where('iaas_env_var_group_id', '=', $iaasEnvVarGroup->id);
        }
    }

    //  This is an alias function of iaasEnvVarGroupId
    public function iaas_env_var_group_id($value)
    {
        return $this->iaasEnvVarGroupId($value);
    }

    public function sourceId($value)
    {
        return $this->builder->where('source_id', '=', $value);
    }

    //  This is an alias function of sourceId
    public function source_id($value)
    {
        return $this->sourceId($value);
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
        $iamUser = Users::where('uuid', $value)->first();

        if ($iamUser) {
            return $this->builder->where('iam_user_id', '=', $iamUser->id);
        }
    }

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

}
