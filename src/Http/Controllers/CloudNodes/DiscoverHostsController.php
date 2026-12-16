<?php

namespace NextDeveloper\IAAS\Http\Controllers\CloudNodes;

use NextDeveloper\IAAS\Exceptions\HostDiscoveryException;
use NextDeveloper\IAAS\Http\Controllers\AbstractController;
use NextDeveloper\IAAS\Http\Requests\CloudNodes\DiscoverHostsRequest;
use NextDeveloper\IAAS\Services\HostDiscoveryService;

/**
 * Read-only host discovery for the "New cloud node" wizard. Validates and delegates only;
 * see HostDiscoveryService for what actually happens. POST (not GET) so the SSH password
 * never lands in a URL / access log.
 */
class DiscoverHostsController extends AbstractController
{
    public function discover(DiscoverHostsRequest $request)
    {
        try {
            $hosts = HostDiscoveryService::discover($request->validated());
        } catch (HostDiscoveryException $e) {
            //  Stable error shape the panel can switch on: { error: { code, message } }
            return response()->json([
                'error' => [
                    'code'    => $e->getErrorCode(),
                    'message' => $e->getMessage(),
                ],
            ], $e->getHttpStatus());
        }

        return response()->json(['data' => $hosts]);
    }
}
