<?php

namespace NextDeveloper\IAAS\Http\Controllers\ComputeMembers;

use Illuminate\Http\Request;
use NextDeveloper\Commons\Http\Response\ResponsableFactory;
use NextDeveloper\Commons\Http\Traits\Addresses;
use NextDeveloper\Commons\Http\Traits\Tags;
use NextDeveloper\IAAS\Database\Filters\ComputeMembersQueryFilter;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Http\Controllers\AbstractController;
use NextDeveloper\IAAS\Http\Requests\ComputeMembers\ComputeMembersCreateRequest;
use NextDeveloper\IAAS\Http\Requests\ComputeMembers\ComputeMembersUpdateRequest;
use NextDeveloper\IAAS\Services\ComputeMembersService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\WarmMigrationPlanService;

class ComputeMembersController extends AbstractController
{
    private $model = ComputeMembers::class;

    use Tags;
    use Addresses;
    /**
     * This method returns the list of computemembers.
     *
     * optional http params:
     * - paginate: If you set paginate parameter, the result will be returned paginated.
     *
     * @param  ComputeMembersQueryFilter $filter  An object that builds search query
     * @param  Request                   $request Laravel request object, this holds all data about request. Automatically populated.
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(ComputeMembersQueryFilter $filter, Request $request)
    {
        $data = ComputeMembersService::get($filter, $request->all());

        return ResponsableFactory::makeResponse($this, $data);
    }

    /**
     * This function returns the list of actions that can be performed on this object.
     *
     * @return void
     */
    public function getActions()
    {
        $data = ComputeMembersService::getActions();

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
        $actionId = ComputeMembersService::doAction($objectId, $action, request()->all());

        return $this->withArray(
            [
            'action_id' =>  $actionId
            ]
        );
    }

    /**
     * This method receives ID for the related model and returns the item to the client.
     *
     * @param  $computeMembersId
     * @return mixed|null
     * @throws \Laravel\Octane\Exceptions\DdException
     */
    public function show($ref)
    {
        //  Here we are not using Laravel Route Model Binding. Please check routeBinding.md file
        //  in NextDeveloper Platform Project
        $model = ComputeMembersService::getByRef($ref);

        return ResponsableFactory::makeResponse($this, $model);
    }

    /**
     * POST /iaas/compute-members/{ref}/evacuation-plan
     *
     * Finds a plan to empty this host over the other hosts of its cloud node. Read only: nothing is saved. The admin
     * reviews / edits the result and sends it to /evacuation-approve.
     *
     * Body params (all optional):
     *   strategy                   string   spread (default) or pack
     *   target_compute_member_ids  array    only use these hosts as targets
     *   ram_reserve_pct            integer  percent of RAM kept free on every target, default 10
     *   max_vms_per_host           integer  hard cap of VMs per target (default: soft even share for spread)
     */
    public function evacuationPlan($ref, Request $request)
    {
        $input = $request->validate([
            'strategy'                    => 'sometimes|string|in:spread,pack',
            'target_compute_member_ids'   => 'sometimes|array',
            'target_compute_member_ids.*' => 'string',
            'ram_reserve_pct'             => 'sometimes|integer|min:0|max:50',
            'max_vms_per_host'            => 'sometimes|integer|min:1',
        ]);

        $input['source_compute_member_id'] = ComputeMembersService::getByRef($ref)->uuid;

        return response()->json(WarmMigrationPlanService::evacuationPlan($input));
    }

    /**
     * POST /iaas/compute-members/{ref}/evacuation-validate
     *
     * Dry run of /evacuation-approve for a plan the admin edited (VM moved to another host, VM removed). Nothing is
     * saved. Answers per row (ok, problems, storage / network mapping) and the hosts as they would be after the plan.
     *
     * Body params:
     *   assignments      array    required  rows of {vm_id, target_compute_member_id}
     *   ram_reserve_pct  integer  optional
     */
    public function evacuationValidate($ref, Request $request)
    {
        $input = $request->validate([
            'assignments'                            => 'required|array|min:1',
            'assignments.*.vm_id'                    => 'required|string',
            'assignments.*.target_compute_member_id' => 'required|string',
            'ram_reserve_pct'                        => 'sometimes|integer|min:0|max:50',
        ]);

        $input['source_compute_member_id'] = ComputeMembersService::getByRef($ref)->uuid;

        return response()->json(WarmMigrationPlanService::evacuationValidate($input));
    }

    /**
     * POST /iaas/compute-members/{ref}/evacuation-approve
     *
     * Saves the approved (possibly edited) plan as pending warm migrations. Nothing is copied or started; start each
     * migration with /iaas/virtual-machine-migrations/{id}/warm/start. Only vm_id and target_compute_member_id of each
     * row are read, the mappings are computed again. Every VM must be on this host.
     *
     * Body params:
     *   assignments                            array    required  rows of {vm_id, target_compute_member_id}
     *   ram_reserve_pct, rounds, cutover_at    optional
     */
    public function evacuationApprove($ref, Request $request)
    {
        $input = $request->validate([
            'assignments'                            => 'required|array|min:1',
            'assignments.*.vm_id'                    => 'required|string',
            'assignments.*.target_compute_member_id' => 'required|string',
            'ram_reserve_pct'                        => 'sometimes|integer|min:0|max:50',
            'rounds'                                 => 'sometimes|integer|min:0|max:' . WarmMigrationPlanService::MAX_ROUNDS,
            'cutover_at'                             => 'sometimes|nullable|date',
        ]);

        $input['source_compute_member_id'] = ComputeMembersService::getByRef($ref)->uuid;

        return response()->json(WarmMigrationPlanService::evacuationApprove($input));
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
        $objects = ComputeMembersService::relatedObjects($ref, $subObject);

        return ResponsableFactory::makeResponse($this, $objects);
    }

    /**
     * This method created ComputeMembers object on database.
     *
     * @param  ComputeMembersCreateRequest $request
     * @return mixed|null
     * @throws \NextDeveloper\Commons\Exceptions\CannotCreateModelException
     */
    public function store(ComputeMembersCreateRequest $request)
    {
        if($request->has('validateOnly') && $request->get('validateOnly') == true) {
            return [
                'validation'    =>  'success'
            ];
        }

        $model = ComputeMembersService::create($request->validated());

        return ResponsableFactory::makeResponse($this, $model);
    }

    /**
     * This method updates ComputeMembers object on database.
     *
     * @param  $computeMembersId
     * @param  ComputeMembersUpdateRequest $request
     * @return mixed|null
     * @throws \NextDeveloper\Commons\Exceptions\CannotCreateModelException
     */
    public function update($computeMembersId, ComputeMembersUpdateRequest $request)
    {
        if($request->has('validateOnly') && $request->get('validateOnly') == true) {
            return [
                'validation'    =>  'success'
            ];
        }

        $model = ComputeMembersService::update($computeMembersId, $request->validated());

        return ResponsableFactory::makeResponse($this, $model);
    }

    /**
     * This method updates ComputeMembers object on database.
     *
     * @param  $computeMembersId
     * @return mixed|null
     * @throws \NextDeveloper\Commons\Exceptions\CannotCreateModelException
     */
    public function destroy($computeMembersId)
    {
        $model = ComputeMembersService::delete($computeMembersId);

        return $this->noContent();
    }

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

}
