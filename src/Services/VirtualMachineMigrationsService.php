<?php

namespace NextDeveloper\IAAS\Services;

use NextDeveloper\Commons\Database\Models\AvailableActions;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\IAAS\Actions\VirtualMachineMigrations\WarmCutover;
use NextDeveloper\IAAS\Actions\VirtualMachineMigrations\WarmPreSeed;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractVirtualMachineMigrationsService;

/**
 * This class is responsible from managing the data for VirtualMachineMigrations
 *
 * Class VirtualMachineMigrationsService.
 *
 * @package NextDeveloper\IAAS\Database\Models
 */
class VirtualMachineMigrationsService extends AbstractVirtualMachineMigrationsService
{

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * The warm migration actions run with the role check bypassed and are only allowed through the warm routes
     * (WarmMigrationPlanService), which check the operator role and the cloud node scope before dispatching them.
     * The generic POST .../do/{action} route would dispatch them without those checks, so it is refused here.
     */
    public static function doAction($objectId, $action, ...$params)
    {
        $registered = AvailableActions::where('name', $action)
            ->where('input', 'NextDeveloper\IAAS\VirtualMachineMigrations')
            ->first();

        if ($registered && in_array(ltrim((string) $registered->class, '\\'), [WarmPreSeed::class, WarmCutover::class], true)) {
            throw new NotAllowedException('Use the warm migration routes (/warm/start, /warm/cutover) to run this action.');
        }

        return parent::doAction($objectId, $action, ...$params);
    }
}