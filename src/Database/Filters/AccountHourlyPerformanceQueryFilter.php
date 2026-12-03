<?php

namespace NextDeveloper\IAAS\Database\Filters;

use Illuminate\Database\Eloquent\Builder;
use NextDeveloper\Commons\Database\Filters\AbstractQueryFilter;
    

/**
 * This class automatically puts where clause on database so that use can filter
 * data returned from the query.
 */
class AccountHourlyPerformanceQueryFilter extends AbstractQueryFilter
{

    /**
     * @var Builder
     */
    protected $builder;

    public function vmCount($value)
    {
        $operator = substr($value, 0, 1);

        if ($operator != '<' || $operator != '>') {
            $operator = '=';
        } else {
            $value = substr($value, 1);
        }

        return $this->builder->where('vm_count', $operator, $value);
    }

        //  This is an alias function of vmCount
    public function vm_count($value)
    {
        return $this->vmCount($value);
    }

    public function totalVcpus($value)
    {
        $operator = substr($value, 0, 1);

        if ($operator != '<' || $operator != '>') {
            $operator = '=';
        } else {
            $value = substr($value, 1);
        }

        return $this->builder->where('total_vcpus', $operator, $value);
    }

        //  This is an alias function of totalVcpus
    public function total_vcpus($value)
    {
        return $this->totalVcpus($value);
    }

    public function totalRamGb($value)
    {
        $operator = substr($value, 0, 1);

        if ($operator != '<' || $operator != '>') {
            $operator = '=';
        } else {
            $value = substr($value, 1);
        }

        return $this->builder->where('total_ram_gb', $operator, $value);
    }

        //  This is an alias function of totalRamGb
    public function total_ram_gb($value)
    {
        return $this->totalRamGb($value);
    }

    public function statHourStart($date)
    {
        return $this->builder->where('stat_hour', '>=', $date);
    }

    public function statHourEnd($date)
    {
        return $this->builder->where('stat_hour', '<=', $date);
    }

    //  This is an alias function of statHour
    public function stat_hour_start($value)
    {
        return $this->statHourStart($value);
    }

    //  This is an alias function of statHour
    public function stat_hour_end($value)
    {
        return $this->statHourEnd($value);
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
}
