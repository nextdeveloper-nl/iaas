<?php

namespace NextDeveloper\IAAS\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\IAAS\Database\Models\DatacentersPerspective;
use NextDeveloper\IAAS\Services\DatacentersPerspectiveService;
use NextDeveloper\IAAS\Http\Transformers\AbstractTransformers\AbstractDatacentersPerspectiveTransformer;

/**
 * Class DatacentersPerspectiveTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\IAAS\Http\Transformers
 */
class DatacentersPerspectiveTransformer extends AbstractDatacentersPerspectiveTransformer
{

    /**
     * @param DatacentersPerspective $model
     *
     * @return array
     */
    public function transform(DatacentersPerspective $model)
    {
        //  The cache holds the FULL payload and is shared by every viewer (its key has no user in it).
        //  Redaction therefore happens after the cache, per request - never before Cache::set().
        $transformed = Cache::get(
            CacheHelper::getKey('DatacentersPerspective', $model->uuid, 'Transformed')
        );

        if(!$transformed) {
            $transformed = parent::transform($model);

            Cache::set(
                CacheHelper::getKey('DatacentersPerspective', $model->uuid, 'Transformed'),
                $transformed
            );
        }

        //  Customers can read every public datacenter; node / pool counts are only for the owning
        //  account and operators (leo4#1545 follow-up).
        if(!DatacentersPerspectiveService::canSeeCapacity($model)) {
            return DatacentersPerspectiveService::redactCapacity($transformed);
        }

        return $transformed;
    }
}
