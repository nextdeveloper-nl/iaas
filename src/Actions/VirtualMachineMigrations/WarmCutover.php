<?php

namespace NextDeveloper\IAAS\Actions\VirtualMachineMigrations;

use NextDeveloper\IAM\Helpers\UserHelper;
use Illuminate\Support\Facades\Log;
use NextDeveloper\Commons\Actions\AbstractAction;
use NextDeveloper\IAAS\Database\Models\VirtualMachineMigrations;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\LocalDiskMigrationService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\WarmLocalDiskMigrationService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\WarmMigrationPlanService;

/**
 * Phase 2 of a warm migration, the only downtime: shutdown, final delta, recreate, validate, database sync, start.
 *
 * It can be queued for a time (delayed) or run right away. A delayed one remembers the cutover time it was queued
 * for ($scheduledFor). When it wakes up it only runs if the migration still has that very time: moving or clearing
 * the schedule, a manual cutover, or an abort leaves the old delayed action with nothing to do.
 */
class WarmCutover extends AbstractAction
{
    public const EVENTS = [
        'warm-cutting-over:NextDeveloper\IAAS\VirtualMachineMigrations',
        'warm-cut-over:NextDeveloper\IAAS\VirtualMachineMigrations',
        'warm-cutover-failed:NextDeveloper\IAAS\VirtualMachineMigrations',
    ];

    public $timeout = 21600;

    public $tries = 1;

    /** The cutover time (ISO 8601) this action was queued for, null for a manual cutover. */
    public ?string $scheduledFor = null;

    public function __construct(VirtualMachineMigrations $migration, $params = null, $previous = null)
    {
        $this->model = $migration;

        $this->scheduledFor = WarmMigrationPlanService::planOf($migration)['cutover_at'] ?? null;

        self::routeToMigrationQueue($this);

        parent::__construct($params, $previous);
    }

    /**
     * Long warm steps go to their own queue (iaas-migration) on the 'redis-migration' connection, whose retry_after
     * is above the action timeout, when the deployment has both: that connection is defined and the default queue
     * connection is redis too (a local sync/database setup has no such worker, so the action stays on the iaas queue).
     */
    public static function routeToMigrationQueue(AbstractAction $action): void
    {
        $defaultDriver = config('queue.connections.' . config('queue.default') . '.driver');

        if (config('queue.connections.redis-migration') && $defaultDriver === 'redis') {
            $action->onConnection('redis-migration');
            $action->queue = 'iaas-migration';
            return;
        }

        $action->queue = 'iaas';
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
        $migration = $this->model->fresh();
        $options   = is_array($migration->options) ? $migration->options : (json_decode($migration->options, true) ?? []);
        $plan      = $options['warm_plan'] ?? [];

        //  A scheduled cutover only runs when it is still the planned one.
        if ($this->scheduledFor !== null) {
            if (($plan['cutover_at'] ?? null) !== $this->scheduledFor) {
                $this->setFinished('Cutover skipped: it was rescheduled, cancelled or started by hand.');
                return;
            }

            if (($options['warm']['phase'] ?? '') !== 'seeded' || !empty($options['warm_running'])) {
                $this->setFinished('Cutover skipped: the migration is not in the seeded state or a step is running.');
                Log::warning('[WarmCutover] migration ' . $migration->uuid . ' scheduled cutover skipped, phase=' . ($options['warm']['phase'] ?? 'none'));
                return;
            }

            //  Claim the cutover so a manual call cannot start a second one meanwhile.
            $options['warm_running'] = 'cutover';
            $options['warm_plan']['cutover_at'] = null;
            $migration->updateQuietly(['options' => json_encode($options)]);
        }

        $this->setProgress(0, 'Warm migration cutover started');

        try {
            (new WarmLocalDiskMigrationService())->cutover($migration);
        } catch (\Throwable $e) {
            //  The source VM is halted but intact when the cutover fails before the database sync.
            WarmMigrationPlanService::clearRunning($migration);
            Log::error('[WarmCutover] migration ' . $migration->uuid . ' failed: ' . $e->getMessage());
            $this->setFinishedWithError('Warm migration cutover failed: ' . $e->getMessage());
            return;
        }

        WarmMigrationPlanService::clearRunning($migration);

        $this->setFinished('Warm migration cutover finished');
    }
}
