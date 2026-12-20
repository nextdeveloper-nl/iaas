<?php

namespace NextDeveloper\IAAS\Http\Controllers\CloudNodes;

use NextDeveloper\Commons\Http\Response\ResponsableFactory;
use NextDeveloper\IAAS\Database\Models\CloudNodes;
use NextDeveloper\IAAS\Http\Controllers\AbstractController;
use NextDeveloper\IAAS\Http\Requests\CloudNodes\DigitalOceanConnectRequest;
use NextDeveloper\IAAS\Http\Requests\CloudNodes\DigitalOceanLocationsRequest;
use NextDeveloper\IAAS\Services\DigitalOceanConnectionService;

/**
 * Bring-your-own DigitalOcean API token endpoints (read-only integration). Validates and
 * delegates only; see DigitalOceanConnectionService for what actually happens.
 */
class DigitalOceanCloudNodesController extends AbstractController
{
    private $model = CloudNodes::class;

    /**
     * POST (not GET) so the token never lands in a URL / access log.
     */
    public function locations(DigitalOceanLocationsRequest $request)
    {
        return response()->json([
            'data' => DigitalOceanConnectionService::locations($request->validated()['api_token']),
        ]);
    }

    public function connect(DigitalOceanConnectRequest $request)
    {
        $validated = $request->validated();

        $cloudNode = DigitalOceanConnectionService::connect(
            $validated['api_token'],
            $validated['location_id'],
            $validated['project_name'] ?? null
        );

        return ResponsableFactory::makeResponse($this, $cloudNode);
    }

    public function disconnect($cloudNodeId)
    {
        $cloudNode = CloudNodes::where('uuid', $cloudNodeId)->firstOrFail();

        DigitalOceanConnectionService::disconnect($cloudNode);

        return ResponsableFactory::makeResponse($this, $cloudNode);
    }
}
