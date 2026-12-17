<?php

namespace NextDeveloper\IAAS\Http\Controllers\VirtualNetworkCards;

use Illuminate\Http\Request;
use NextDeveloper\Commons\Http\Response\ResponsableFactory;
use NextDeveloper\Commons\Http\Traits\Addresses;
use NextDeveloper\Commons\Http\Traits\Tags;
use NextDeveloper\IAAS\Database\Filters\VirtualNetworkCardsQueryFilter;
use NextDeveloper\IAAS\Database\Models\VirtualNetworkCards;
use NextDeveloper\IAAS\Http\Controllers\AbstractController;
use NextDeveloper\IAAS\Http\Requests\VirtualNetworkCards\VirtualNetworkCardsCreateRequest;
use NextDeveloper\IAAS\Http\Requests\VirtualNetworkCards\VirtualNetworkCardsSetIpAddressRequest;
use NextDeveloper\IAAS\Http\Requests\VirtualNetworkCards\VirtualNetworkCardsUpdateRequest;
use NextDeveloper\IAAS\Http\Transformers\IpAddressesTransformer;
use NextDeveloper\IAAS\Services\VirtualNetworkCardsService;

class VirtualNetworkCardsController extends AbstractController
{
    private $model = VirtualNetworkCards::class;

    use Tags;
    use Addresses;
    /**
     * This method returns the list of virtualnetworkcards.
     *
     * optional http params:
     * - paginate: If you set paginate parameter, the result will be returned paginated.
     *
     * @param  VirtualNetworkCardsQueryFilter $filter  An object that builds search query
     * @param  Request                        $request Laravel request object, this holds all data about request. Automatically populated.
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(VirtualNetworkCardsQueryFilter $filter, Request $request)
    {
        $data = VirtualNetworkCardsService::get($filter, $request->all());

        return ResponsableFactory::makeResponse($this, $data);
    }

    /**
     * This function returns the list of actions that can be performed on this object.
     *
     * @return void
     */
    public function getActions()
    {
        $data = VirtualNetworkCardsService::getActions();

        return ResponsableFactory::makeResponse($this, $data);
    }

    /**
     * Makes the related action to the object
     *
     * @param  $objectId
     * @param  $action
     * @return array
     */
    public function doAction($objectId, $action)
    {
        $actionId = VirtualNetworkCardsService::doAction($objectId, $action, request()->all());

        return $this->withArray(
            [
            'action_id' =>  $actionId
            ]
        );
    }

    /**
     * This method receives ID for the related model and returns the item to the client.
     *
     * @param  $virtualNetworkCardsId
     * @return mixed|null
     * @throws \Laravel\Octane\Exceptions\DdException
     */
    public function show($ref)
    {
        //  Here we are not using Laravel Route Model Binding. Please check routeBinding.md file
        //  in NextDeveloper Platform Project
        $model = VirtualNetworkCardsService::getByRef($ref);

        return ResponsableFactory::makeResponse($this, $model);
    }

    /**
     * POST /iaas/virtual-network-cards/{ref}/ip-address
     *
     * Records by hand the address the card really uses (leo4#1550). The URI has more than two
     * segments, so the IAM Authorize middleware does not check an operation for it: the card is
     * loaded through the account-scoped getByRef() and setManualIpAddress() checks network
     * ownership itself.
     */
    public function setIpAddress($ref, VirtualNetworkCardsSetIpAddressRequest $request)
    {
        $card = VirtualNetworkCardsService::getByRef($ref);

        if (!$card) {
            return $this->errorNotFound('Network card not found.');
        }

        $ipAddress = VirtualNetworkCardsService::setManualIpAddress($card, $request->validated());

        return response()->json([
            'data' => (new IpAddressesTransformer())->transform($ipAddress),
        ]);
    }

    /**
     * This method returns the list of sub objects the related object. Sub object means an object which is preowned by
     * this object.
     *
     * It can be tags, addresses, states etc.
     *
     * @param  $ref
     * @param  $subObject
     * @return void
     */
    public function relatedObjects($ref, $subObject)
    {
        $objects = VirtualNetworkCardsService::relatedObjects($ref, $subObject);

        return ResponsableFactory::makeResponse($this, $objects);
    }

    /**
     * This method created VirtualNetworkCards object on database.
     *
     * @param  VirtualNetworkCardsCreateRequest $request
     * @return mixed|null
     * @throws \NextDeveloper\Commons\Exceptions\CannotCreateModelException
     */
    public function store(VirtualNetworkCardsCreateRequest $request)
    {
        if($request->has('validateOnly') && $request->get('validateOnly') == true) {
            return [
                'validation'    =>  'success'
            ];
        }

        $model = VirtualNetworkCardsService::create($request->validated());

        return ResponsableFactory::makeResponse($this, $model);
    }

    /**
     * This method updates VirtualNetworkCards object on database.
     *
     * @param  $virtualNetworkCardsId
     * @param  VirtualNetworkCardsUpdateRequest $request
     * @return mixed|null
     * @throws \NextDeveloper\Commons\Exceptions\CannotCreateModelException
     */
    public function update($virtualNetworkCardsId, VirtualNetworkCardsUpdateRequest $request)
    {
        if($request->has('validateOnly') && $request->get('validateOnly') == true) {
            return [
                'validation'    =>  'success'
            ];
        }

        $model = VirtualNetworkCardsService::update($virtualNetworkCardsId, $request->validated());

        return ResponsableFactory::makeResponse($this, $model);
    }

    /**
     * This method updates VirtualNetworkCards object on database.
     *
     * @param  $virtualNetworkCardsId
     * @return mixed|null
     * @throws \NextDeveloper\Commons\Exceptions\CannotCreateModelException
     */
    public function destroy($virtualNetworkCardsId)
    {
        $model = VirtualNetworkCardsService::delete($virtualNetworkCardsId);

        return $this->noContent();
    }

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

}
