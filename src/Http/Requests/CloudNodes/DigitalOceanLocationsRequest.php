<?php

namespace NextDeveloper\IAAS\Http\Requests\CloudNodes;

use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

/**
 * Validates the "list DigitalOcean locations" payload (token only). Work is in DigitalOceanConnectionService.
 */
class DigitalOceanLocationsRequest extends AbstractFormRequest
{
    public function rules()
    {
        return [
            'api_token' => 'required|string',
        ];
    }
}
