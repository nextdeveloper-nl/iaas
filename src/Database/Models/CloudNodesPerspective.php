<?php

namespace NextDeveloper\IAAS\Database\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use NextDeveloper\Commons\Common\Cache\Traits\CleanCache;
use NextDeveloper\Commons\Database\Traits\Filterable;
use NextDeveloper\Commons\Database\Traits\HasStates;
use NextDeveloper\Commons\Database\Traits\Taggable;
use NextDeveloper\Commons\Database\Traits\UuidId;
use NextDeveloper\IAAS\Database\Observers\CloudNodesPerspectiveObserver;
use Illuminate\Notifications\Notifiable;
use NextDeveloper\Commons\Database\Traits\RunAsAdministrator;
use NextDeveloper\Commons\Database\Traits\HasObject;

/**
 * CloudNodesPerspective model.
 *
 * @package  NextDeveloper\IAAS\Database\Models
 * @property integer $id
 * @property string $uuid
 * @property string $name
 * @property boolean $is_public
 * @property boolean $is_alive
 * @property boolean $is_in_maintenance
 * @property string $datacenter_name
 * @property integer $compute_pool_count
 * @property integer $storage_pool_count
 * @property integer $network_pool_count
 * @property string $maintainer
 * @property string $responsible
 * @property integer $iam_user_id
 * @property integer $iam_account_id
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \Carbon\Carbon $deleted_at
 */
class CloudNodesPerspective extends Model
{
    use Filterable, UuidId, CleanCache, Taggable, HasStates, RunAsAdministrator, HasObject;
    use SoftDeletes;

    public $timestamps = true;

    protected $table = 'iaas_cloud_nodes_perspective';


    /**
     @var array
     */
    protected $guarded = [];

    protected $fillable = [
            'name',
            'is_public',
            'is_alive',
            'is_in_maintenance',
            'datacenter_name',
            'compute_pool_count',
            'storage_pool_count',
            'network_pool_count',
            'maintainer',
            'responsible',
            'iam_user_id',
            'iam_account_id',
            'datacenter_id',
            'virtualization',
            'platform',
            'platform_version',
            'compute_member_count',
            'vm_count',
            'compute_vcpu_pct',
            'memory_pct',
            'storage_pct',
            'provider',
            'provider_region',
            'is_provider_cloud',
            'connection_state',
            'last_synced_at',
            'spend_currency',
            'spend_source',
            'spend_month_to_date',
            'spend_estimated_monthly',
            'spend_balance',
    ];

    /**
      Here we have the fulltext fields. We can use these for fulltext search if enabled.
     */
    protected $fullTextFields = [

    ];

    /**
     @var array
     */
    protected $appends = [

    ];

    /**
     We are casting fields to objects so that we can work on them better
     *
     @var array
     */
    protected $casts = [
    'id' => 'integer',
    'name' => 'string',
    'is_public' => 'boolean',
    'is_alive' => 'boolean',
    'is_in_maintenance' => 'boolean',
    'datacenter_name' => 'string',
    'compute_pool_count' => 'integer',
    'storage_pool_count' => 'integer',
    'network_pool_count' => 'integer',
    'maintainer' => 'string',
    'responsible' => 'string',
    'datacenter_id' => 'string',
    'virtualization' => 'string',
    'platform' => 'string',
    'platform_version' => 'string',
    'compute_member_count' => 'integer',
    'vm_count' => 'integer',
    'compute_vcpu_pct' => 'float',
    'memory_pct' => 'float',
    'storage_pct' => 'float',
    'provider' => 'string',
    'provider_region' => 'string',
    'is_provider_cloud' => 'boolean',
    'connection_state' => 'string',
    'last_synced_at' => 'datetime',
    'spend_currency' => 'string',
    'spend_source' => 'string',
    'spend_month_to_date' => 'float',
    'spend_estimated_monthly' => 'float',
    'spend_balance' => 'float',
    'created_at' => 'datetime',
    'updated_at' => 'datetime',
    'deleted_at' => 'datetime',
    ];

    /**
     We are casting data fields.
     *
     @var array
     */
    protected $dates = [
    'created_at',
    'updated_at',
    'deleted_at',
    ];

    /**
     @var array
     */
    protected $with = [

    ];

    /**
     @var int
     */
    protected $perPage = 20;

    /**
     @return void
     */
    public static function boot()
    {
        parent::boot();

        //  We create and add Observer even if we wont use it.
        parent::observe(CloudNodesPerspectiveObserver::class);

        self::registerScopes();
    }

    public static function registerScopes()
    {
        $globalScopes = config('iaas.scopes.global');
        $modelScopes = config('iaas.scopes.iaas_cloud_nodes_perspective');

        if(!$modelScopes) { $modelScopes = [];
        }
        if (!$globalScopes) { $globalScopes = [];
        }

        $scopes = array_merge(
            $globalScopes,
            $modelScopes
        );

        if($scopes) {
            foreach ($scopes as $scope) {
                static::addGlobalScope(app($scope));
            }
        }
    }

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE













































}
