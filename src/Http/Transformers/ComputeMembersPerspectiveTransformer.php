<?php

namespace NextDeveloper\IAAS\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\IAAS\Database\Models\ComputeMembersPerspective;
use NextDeveloper\IAAS\Http\Transformers\AbstractTransformers\AbstractComputeMembersPerspectiveTransformer;

/**
 * Class ComputeMembersPerspectiveTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\IAAS\Http\Transformers
 */
class ComputeMembersPerspectiveTransformer extends AbstractComputeMembersPerspectiveTransformer
{

    /**
     * Secrets that must never leave the API. Stripped on every return path,
     * including cache hits, because entries cached before this fix still
     * contain the plaintext values.
     */
    private const HIDDEN_FIELDS = ['ssh_password', 'events_token'];

    private function stripSecrets(array $transformed): array
    {
        foreach (self::HIDDEN_FIELDS as $field) {
            unset($transformed[$field]);
        }

        return $transformed;
    }

    /**
     * @param ComputeMembersPerspective $model
     *
     * @return array
     */
    public function transform(ComputeMembersPerspective $model)
    {
        $transformed = Cache::get(
            CacheHelper::getKey('ComputeMembersPerspective', $model->uuid, 'Transformed')
        );

        if($transformed) {
            return $this->stripSecrets($transformed);
        }

        $transformed = $this->stripSecrets(parent::transform($model));

        Cache::set(
            CacheHelper::getKey('ComputeMembersPerspective', $model->uuid, 'Transformed'),
            $transformed
        );

        return $this->stripSecrets($transformed);
    }
}
