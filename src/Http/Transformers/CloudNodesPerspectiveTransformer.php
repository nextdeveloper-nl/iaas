<?php

namespace NextDeveloper\IAAS\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\IAAS\Database\Models\CloudNodesPerspective;
use NextDeveloper\IAAS\Services\CloudNodesPerspectiveService;
use NextDeveloper\IAAS\Http\Transformers\AbstractTransformers\AbstractCloudNodesPerspectiveTransformer;

/**
 * Class CloudNodesPerspectiveTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\IAAS\Http\Transformers
 */
class CloudNodesPerspectiveTransformer extends AbstractCloudNodesPerspectiveTransformer
{

    /**
     * @param CloudNodesPerspective $model
     *
     * @return array
     */
    public function transform(CloudNodesPerspective $model)
    {
        //  The cache holds the FULL payload and is shared by every viewer (its key has no user in it).
        //  Redaction therefore happens after the cache, per request - never before Cache::set(), or one
        //  viewer's version would be served to everybody.
        $transformed = Cache::get(
            CacheHelper::getKey('CloudNodesPerspective', $model->uuid, 'Transformed')
        );

        if(!$transformed) {
            $transformed = parent::transform($model);

            Cache::set(
                CacheHelper::getKey('CloudNodesPerspective', $model->uuid, 'Transformed'),
                $transformed
            );
        }

        //  Customers can read every public node; hosts / pools / usage / VMs / spend are only for the
        //  owning account and operators (leo4#1545 follow-up).
        if(!CloudNodesPerspectiveService::canSeeCapacity($model)) {
            return CloudNodesPerspectiveService::redactCapacity($transformed);
        }

        return $transformed;
    }
}
