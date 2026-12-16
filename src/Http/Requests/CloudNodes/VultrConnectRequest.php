<?php

namespace NextDeveloper\IAAS\Http\Requests\CloudNodes;

use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

/**
 * Validates the "connect my Vultr account" payload. Only validates - all work is in
 * VultrConnectionService.
 */
class VultrConnectRequest extends AbstractFormRequest
{
    public function rules()
    {
        return [
            'api_key'   => 'required|string',
            'region_id' => 'required|string',
        ];
    }
}
