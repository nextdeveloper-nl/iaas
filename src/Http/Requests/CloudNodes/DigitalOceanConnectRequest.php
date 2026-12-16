<?php

namespace NextDeveloper\IAAS\Http\Requests\CloudNodes;

use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

/**
 * Validates the "connect my DigitalOcean project" payload. Only validates - all work is in
 * DigitalOceanConnectionService.
 */
class DigitalOceanConnectRequest extends AbstractFormRequest
{
    public function rules()
    {
        return [
            'api_token'    => 'required|string',
            'location_id'  => 'required|string',
            'project_name' => 'nullable|string',
        ];
    }
}
