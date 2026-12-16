<?php

namespace NextDeveloper\IAAS\Http\Controllers\CloudNodes;

use NextDeveloper\Commons\Http\Response\ResponsableFactory;
use NextDeveloper\IAAS\Database\Models\CloudNodes;
use NextDeveloper\IAAS\Http\Controllers\AbstractController;
use NextDeveloper\IAAS\Http\Requests\CloudNodes\HetznerConnectRequest;
use NextDeveloper\IAAS\Http\Requests\CloudNodes\HetznerLocationsRequest;
use NextDeveloper\IAAS\Services\HetznerConnectionService;

/**
 * Bring-your-own Hetzner Cloud API token endpoints (read-only integration). Validates and
 * delegates only; see HetznerConnectionService for what actually happens.
 */
class HetznerCloudNodesController extends AbstractController
{
    private $model = CloudNodes::class;

    /**
     * POST (not GET) so the token never lands in a URL / access log.
     */
    public function locations(HetznerLocationsRequest $request)
    {
        return response()->json([
            'data' => HetznerConnectionService::locations($request->validated()['api_token']),
        ]);
    }

    public function connect(HetznerConnectRequest $request)
    {
        $validated = $request->validated();

        $cloudNode = HetznerConnectionService::connect(
            $validated['api_token'],
            $validated['location_id'],
            $validated['project_name'] ?? null
        );

        return ResponsableFactory::makeResponse($this, $cloudNode);
    }

    public function disconnect($cloudNodeId)
    {
        $cloudNode = CloudNodes::where('uuid', $cloudNodeId)->firstOrFail();

        HetznerConnectionService::disconnect($cloudNode);

        return ResponsableFactory::makeResponse($this, $cloudNode);
    }
}
