<?php

namespace NextDeveloper\IAAS\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Http\Transformers\AbstractTransformers\AbstractComputeMembersTransformer;

/**
 * Class ComputeMembersTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\IAAS\Http\Transformers
 */
class ComputeMembersTransformer extends AbstractComputeMembersTransformer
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
     * @param ComputeMembers $model
     *
     * @return array
     */
    public function transform(ComputeMembers $model)
    {
        $transformed = Cache::get(
            CacheHelper::getKey('ComputeMembers', $model->uuid, 'Transformed')
        );

        if($transformed) {
            return $this->stripSecrets($transformed);
        }

        $transformed = parent::transform($model);

        $transformed = $this->stripSecrets($transformed);

        Cache::set(
            CacheHelper::getKey('ComputeMembers', $model->uuid, 'Transformed'),
            $transformed
        );

        return $this->stripSecrets($transformed);
    }
}
