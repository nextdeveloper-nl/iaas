<?php

namespace NextDeveloper\IAAS\Http\Requests\CloudNodes;

use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

/**
 * Validates the "list Hetzner locations" payload (token only). Work is in HetznerConnectionService.
 */
class HetznerLocationsRequest extends AbstractFormRequest
{
    public function rules()
    {
        return [
            'api_token' => 'required|string',
        ];
    }
}
