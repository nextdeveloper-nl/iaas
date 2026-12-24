<?php

namespace NextDeveloper\IAAS\Actions\VirtualMachineMigrations;

use NextDeveloper\IAM\Helpers\UserHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use NextDeveloper\Commons\Actions\AbstractAction;
use NextDeveloper\IAAS\Database\Models\VirtualMachineMigrations;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\LocalDiskMigrationService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\WarmLocalDiskMigrationService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\WarmMigrationPlanService;

/**
 * Phase 1 of a warm migration (the VM keeps running): pre-flight checks, metadata, the seed copy and the planned
 * number of delta rounds. When the migration has a cutover time, the cutover is queued here, delayed until then.
 *
 * Long running (it copies whole disks), so it has its own queue connection when one is configured:
 * config('queue.connections.redis-migration') has a retry_after above this action's timeout, which the default
 * connection (3900 s) does not. Without it the action still runs, on the normal iaas queue.
 */
class WarmPreSeed extends AbstractAction
{
    public const EVENTS = [
        'warm-pre-seeding:NextDeveloper\IAAS\VirtualMachineMigrations',
        'warm-pre-seeded:NextDeveloper\IAAS\VirtualMachineMigrations',
        'warm-pre-seed-failed:NextDeveloper\IAAS\VirtualMachineMigrations',
    ];

    public $timeout = 21600;

    public $tries = 1;

    public function __construct(VirtualMachineMigrations $migration, $params = null, $previous = null)
    {
        $this->model = $migration;

        WarmCutover::routeToMigrationQueue($this);

        parent::__construct($params, $previous);
    }

    public function handle()
    {
        //  Every migration log line of this job carries the migration uuid (see LocalDiskMigrationService::tagLogs).
        LocalDiskMigrationService::tagLogs($this->model->uuid);

        try {
            //  The operator role was checked when the API call was accepted (WarmMigrationPlanService::assertOperator).
            //  The migration writes VM, disk and NIC rows for the target host, which operator roles are not granted
            //  ("You are not allowed to save this record" in the sync step), so the role check is bypassed for this job.
            UserHelper::withRolesCheckBypassed(fn () => $this->process());
        } finally {
            LocalDiskMigrationService::tagLogs(null);
        }
    }

    private function process()
    {
        $this->setProgress(0, 'Warm migration pre-seed started');

        $migration = $this->model->fresh();
        $plan      = WarmMigrationPlanService::planOf($migration);

        try {
            (new WarmLocalDiskMigrationService())->preSeed($migration, (int) ($plan['rounds'] ?? WarmMigrationPlanService::DEFAULT_ROUNDS));
        } catch (\Throwable $e) {
            //  The migration service already marked the record as failed; the operator can start again after fixing it.
            WarmMigrationPlanService::clearRunning($migration);
            Log::error('[WarmPreSeed] migration ' . $migration->uuid . ' failed: ' . $e->getMessage());
            $this->setFinishedWithError('Warm migration pre-seed failed: ' . $e->getMessage());
            return;
        }

        WarmMigrationPlanService::clearRunning($migration);

        $this->queueScheduledCutover($migration);

        $this->setFinished('Warm migration pre-seed finished');
    }

    /**
     * Queues the cutover for the planned time. A time that already passed while the seed was copying is NOT run:
     * shutting a customer VM down because a copy was slow would be a surprise, so the operator decides.
     */
    private function queueScheduledCutover(VirtualMachineMigrations $migration): void
    {
        $cutoverAt = WarmMigrationPlanService::planOf($migration)['cutover_at'] ?? null;

        if (!$cutoverAt) {
            return;
        }

        $at = Carbon::parse($cutoverAt);

        if ($at->isPast()) {
            $migration->updateQuietly([
                'step_message' => 'Pre-seed finished after the planned cutover time (' . $cutoverAt . '). Start the cutover or reschedule it.',
            ]);

            Log::warning('[WarmPreSeed] migration ' . $migration->uuid . ' finished after its cutover time ' . $cutoverAt . ', not cutting over by itself.');
            return;
        }

        $cutover = new WarmCutover($migration);
        $cutover->delay($at);
        dispatch($cutover);
    }
}
