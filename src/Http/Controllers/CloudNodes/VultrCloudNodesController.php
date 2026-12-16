<?php

namespace NextDeveloper\IAAS\Http\Controllers\CloudNodes;

use NextDeveloper\Commons\Http\Response\ResponsableFactory;
use NextDeveloper\IAAS\Database\Models\CloudNodes;
use NextDeveloper\IAAS\Http\Controllers\AbstractController;
use NextDeveloper\IAAS\Http\Requests\CloudNodes\VultrConnectRequest;
use NextDeveloper\IAAS\Services\VultrConnectionService;

/**
 * Bring-your-own Vultr API key endpoints. Validates and delegates only; see
 * VultrConnectionService for what actually happens.
 */
class VultrCloudNodesController extends AbstractController
{
    private $model = CloudNodes::class;

    public function connect(VultrConnectRequest $request)
    {
        $cloudNode = VultrConnectionService::connect(
            $request->validated()['api_key'],
            $request->validated()['region_id']
        );

        return ResponsableFactory::makeResponse($this, $cloudNode);
    }

    public function disconnect($cloudNodeId)
    {
        $cloudNode = CloudNodes::where('uuid', $cloudNodeId)->firstOrFail();

        VultrConnectionService::disconnect($cloudNode);

        return ResponsableFactory::makeResponse($this, $cloudNode);
    }
}
