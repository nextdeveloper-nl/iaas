<?php

namespace NextDeveloper\IAAS\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\IAAS\Helpers\StoragePoolVisibilityHelper;
use NextDeveloper\IAAS\Database\Models\StoragePools;
use NextDeveloper\IAAS\Http\Transformers\AbstractTransformers\AbstractStoragePoolsTransformer;

/**
 * Class StoragePoolsTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\IAAS\Http\Transformers
 */
class StoragePoolsTransformer extends AbstractStoragePoolsTransformer
{

    /**
     * @param StoragePools $model
     *
     * @return array
     */
    public function transform(StoragePools $model)
    {
        $transformed = Cache::get(
            CacheHelper::getKey('StoragePools', $model->uuid, 'Transformed')
        );

        if($transformed) {
            //  Cached payload is shared by all callers, so redaction happens per caller on the way out.
            return StoragePoolVisibilityHelper::redact($transformed, $model->iam_account_id);
        }

        $transformed = parent::transform($model);

        Cache::set(
            CacheHelper::getKey('StoragePools', $model->uuid, 'Transformed'),
            $transformed
        );

        //  Cache keeps the full payload, the caller gets the redacted one.
        return StoragePoolVisibilityHelper::redact($transformed, $model->iam_account_id);
    }
}
