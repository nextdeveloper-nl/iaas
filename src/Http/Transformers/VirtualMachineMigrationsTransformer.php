<?php

namespace NextDeveloper\IAAS\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\IAAS\Database\Models\VirtualMachineMigrations;
use NextDeveloper\Commons\Http\Transformers\AbstractTransformer;
use NextDeveloper\IAAS\Http\Transformers\AbstractTransformers\AbstractVirtualMachineMigrationsTransformer;

/**
 * Class VirtualMachineMigrationsTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\IAAS\Http\Transformers
 */
class VirtualMachineMigrationsTransformer extends AbstractVirtualMachineMigrationsTransformer
{

    /**
     * @param VirtualMachineMigrations $model
     *
     * @return array
     */
    public function transform(VirtualMachineMigrations $model)
    {
        $transformed = Cache::get(
            CacheHelper::getKey('VirtualMachineMigrations', $model->uuid, 'Transformed')
        );

        if($transformed) {
            return self::withSafeOptions($transformed);
        }

        $transformed = self::withSafeOptions(parent::transform($model));

        Cache::set(
            CacheHelper::getKey('VirtualMachineMigrations', $model->uuid, 'Transformed'),
            $transformed
        );

        return $transformed;
    }

    /**
     * Keys of the migration options that may leave the API. Everything else is execution detail that can hold
     * secrets: the rollback snapshot (a copy of the VM row), the collected source metadata and the dry-run command
     * lists (they can contain the storage member's sudo password).
     */
    private const SAFE_OPTION_KEYS = [
        'mode', 'nfs_share', 'warm_plan', 'warm', 'warm_running',
        'is_feasible', 'warnings', 'vm', 'source_compute_member', 'target_compute_member',
        'total_disk_size', 'storage_mapping', 'network_mapping', 'target_vm_uuid', 'target_vm_id',
    ];

    /**
     * Applied to fresh and to cached results, so entries cached before this filter existed are cleaned too.
     */
    private static function withSafeOptions(array $transformed): array
    {
        $options = $transformed['options'] ?? null;

        if (is_string($options)) {
            $options = json_decode($options, true);
        }

        //  Options that are not a decodable object are not returned at all.
        $transformed['options'] = is_array($options)
            ? array_intersect_key($options, array_flip(self::SAFE_OPTION_KEYS))
            : null;

        return $transformed;
    }
}
