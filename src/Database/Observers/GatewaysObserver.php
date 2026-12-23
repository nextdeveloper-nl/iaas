<?php

namespace NextDeveloper\IAAS\Database\Observers;

use Illuminate\Database\Eloquent\Model;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\Events\Services\Events;
use NextDeveloper\IAAS\Jobs\Gateways\PushGatewayConfiguration;
use NextDeveloper\IAAS\Services\GatewayConfigurationService;
use NextDeveloper\IAAS\Services\GatewayConfigurationValidator;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Class GatewaysObserver
 *
 * @package NextDeveloper\IAAS\Database\Observers
 */
class GatewaysObserver
{
    /**
     * Triggered when a new record is retrieved.
     *
     * @param Model $model
     */
    public function retrieved(Model $model)
    {

    }

    /**
     * @param Model $model
     *
     * @return mixed
     */
    public function creating(Model $model)
    {
        throw_if(
            !UserHelper::can('create', $model),
            new NotAllowedException('You are not allowed to create this record')
        );

        Events::fire('creating:NextDeveloper\IAAS\Gateways', $model);
    }

    /**
     * @param Model $model
     *
     * @return mixed
     */
    public function created(Model $model)
    {
        Events::fire('created:NextDeveloper\IAAS\Gateways', $model);
    }

    /**
     * @param Model $model
     *
     * @return mixed
     */
    public function saving(Model $model)
    {
        throw_if(
            !UserHelper::can('save', $model),
            new NotAllowedException('You are not allowed to save this record')
        );

        Events::fire('saving:NextDeveloper\IAAS\Gateways', $model);

        $this->bumpConfigurationRevision($model);
    }

    /**
     * @param Model $model
     *
     * @return mixed
     */
    public function saved(Model $model)
    {
        Events::fire('saved:NextDeveloper\IAAS\Gateways', $model);
    }


    /**
     * @param Model $model
     */
    public function updating(Model $model)
    {
        throw_if(
            !UserHelper::can('update', $model),
            new NotAllowedException('You are not allowed to update this record')
        );

        Events::fire('updating:NextDeveloper\IAAS\Gateways', $model);
    }

    /**
     * @param Model $model
     *
     * @return mixed
     */
    public function updated(Model $model)
    {
        Events::fire('updated:NextDeveloper\IAAS\Gateways', $model);

        $this->pushConfigurationToAgent($model);
    }


    /**
     * @param Model $model
     */
    public function deleting(Model $model)
    {
        throw_if(
            !UserHelper::can('delete', $model),
            new NotAllowedException('You are not allowed to delete this record')
        );

        Events::fire('deleting:NextDeveloper\IAAS\Gateways', $model);
    }

    /**
     * @param Model $model
     *
     * @return mixed
     */
    public function deleted(Model $model)
    {
        Events::fire('deleted:NextDeveloper\IAAS\Gateways', $model);
    }

    /**
     * @param Model $model
     *
     * @return mixed
     */
    public function restoring(Model $model)
    {
        throw_if(
            !UserHelper::can('restore', $model),
            new NotAllowedException('You are not allowed to restore this record')
        );

        Events::fire('restoring:NextDeveloper\IAAS\Gateways', $model);
    }

    /**
     * @param Model $model
     *
     * @return mixed
     */
    public function restored(Model $model)
    {
        Events::fire('restored:NextDeveloper\IAAS\Gateways', $model);
    }
    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE
    //  saving() and updated() above call these two helpers - re-add those calls if the file is regenerated.

    /**
     * Validates every change to gateway_data against the v1 schema, then counts it as a new
     * revision of the gateway configuration so the agent can tell a new document from a replayed
     * one. A caller that sets a higher gateway.revision itself (e.g. a restore) keeps its value.
     */
    private function bumpConfigurationRevision(Model $model): void
    {
        if (!$model->isDirty('gateway_data')) {
            return;
        }

        //  Reject a malformed document before it is stored (and so before it can reach an agent
        //  or the config ISO). Throws a ValidationException, which the API returns as HTTP 422.
        GatewayConfigurationValidator::assertValidGatewayData((array) ($model->gateway_data ?? []));

        if (!$model->exists) {
            return;
        }

        $new = (array) ($model->gateway_data ?? []);
        $old = (array) ($model->getOriginal('gateway_data') ?? []);

        $newRevision = GatewayConfigurationService::revisionOf($new);

        if ($newRevision > GatewayConfigurationService::revisionOf($old)) {
            return;
        }

        $new['gateway']['revision'] = GatewayConfigurationService::revisionOf($old) + 1;

        $model->gateway_data = $new;
    }

    /**
     * Pushes the changed configuration to the firewall VM's agent over NATS. Queued rather than
     * inline so a slow or not-yet-booted agent never blocks the API request that changed it.
     */
    private function pushConfigurationToAgent(Model $model): void
    {
        if (!$model->wasChanged('gateway_data') || !$model->iaas_virtual_machine_id) {
            return;
        }

        dispatch(new PushGatewayConfiguration($model));
    }
}
