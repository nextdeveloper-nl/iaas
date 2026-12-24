<?php

namespace NextDeveloper\IAAS\Services\Hypervisors\XenServer;

use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\Commons\Database\GlobalScopes\LimitScope;
use NextDeveloper\IAAS\Actions\VirtualMachineMigrations\WarmCutover;
use NextDeveloper\IAAS\Actions\VirtualMachineMigrations\WarmPreSeed;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Services\ComputeMembersService;
use NextDeveloper\IAAS\Database\Models\StorageVolumes;
use NextDeveloper\IAAS\Database\Models\VirtualDiskImages;
use NextDeveloper\IAAS\Database\Models\VirtualMachineMigrations;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAAS\Services\Hypervisors\EvacuationPlacementService;
use NextDeveloper\IAAS\Services\Hypervisors\EvacuationService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Plans and triggers warm (snapshot + delta) VM migrations for the REST API.
 *
 * The step-by-step logic lives in WarmLocalDiskMigrationService; this class only does what the
 * `leo:migrate-local-vm-warm` command does around it:
 *
 *   propose()    dry plan, no DB writes
 *   approve()    creates the migration record, marks it warm, stores the NFS share, the number of delta
 *                rounds and the optional cutover time
 *   start()      queues phase 1 (pre-seed): the VM keeps running
 *   cutoverNow() queues phase 2 (the downtime) right away
 *   reschedule() moves (or clears) the scheduled cutover
 *   abort() / cleanup() / status()
 *
 * Everything that runs long (pre-seed, cutover) is a queued Action, never part of the HTTP request.
 * The scheduled cutover is a delayed Action: when it wakes up it re-reads the migration and only runs when
 * its own cutover time is still the one stored on the record (see WarmCutover).
 *
 * The options live in VirtualMachineMigrations.options:
 *   mode = 'warm', nfs_share, warm_plan = {rounds, cutover_at (ISO 8601 or null)}, warm = {...state...}
 */
class WarmMigrationPlanService
{
    /** Default number of delta rounds between the seed and the cutover. */
    public const DEFAULT_ROUNDS = 2;

    public const MAX_ROUNDS = 20;

    /**
     * True only inside asConsole(). The role and cloud node gates are for API callers; an artisan command runs as the
     * system user, which holds no operator role, and whoever can run artisan on the server is trusted already
     * (the other leo:migrate-* commands call EvacuationService directly and skip these gates the same way).
     */
    private static bool $consoleTrusted = false;

    /** Runs the callback with the operator / cloud node gates off. Refused outside the console. */
    public static function asConsole(callable $callback): mixed
    {
        if (!app()->runningInConsole()) {
            throw new NotAllowedException('asConsole() can only be used from the console.');
        }

        $previous              = self::$consoleTrusted;
        self::$consoleTrusted = true;

        try {
            return $callback();
        } finally {
            self::$consoleTrusted = $previous;
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PLAN
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Proposes a plan without any database change.
     *
     * @param array $input vm_id, target_compute_member_id, optional target_storage_volume_id or preferred_storage_type
     */
    public static function propose(array $input): array
    {
        self::assertOperator();

        $vm     = self::findVm($input['vm_id']);
        $target = self::findComputeMember($input['target_compute_member_id']);

        self::assertCloudNodeScope(null, $vm, $target);

        return EvacuationService::proposePlan($vm, $target, self::storageOptions($vm, $input));
    }

    /**
     * Approves a migration: creates the migration record and marks it as warm.
     *
     * The plan is NOT taken from the caller. It is computed again here from the ids (the same way propose() does),
     * because the plan is stored on the record and the migration service later reads and acts on it. A client that
     * could send its own plan could write execution state into it (target_vm_uuid, vdi_uuid_map, warm, ...), for
     * example a VM uuid that abort() would then uninstall on the target host.
     *
     * @param array $input vm_id, target_compute_member_id, optional target_storage_volume_id / preferred_storage_type,
     *                     nfs_share, optional rounds and cutover_at (ISO 8601, in the future)
     */
    public static function approve(array $input): VirtualMachineMigrations
    {
        self::assertOperator();

        //  The NFS share is fixed server side (config iaas.migration.nfs_share). The API never takes a destination
        //  from the caller, so an operator cannot point VM disk exports at an arbitrary NFS server.
        $nfsShare  = (string) config('iaas.migration.nfs_share');
        $rounds    = (int) ($input['rounds'] ?? self::DEFAULT_ROUNDS);
        $cutoverAt = !empty($input['cutover_at']) ? Carbon::parse($input['cutover_at']) : null;

        self::assertNfsShare($nfsShare);

        if ($rounds < 0 || $rounds > self::MAX_ROUNDS) {
            throw new \InvalidArgumentException('rounds must be between 0 and ' . self::MAX_ROUNDS . '.');
        }

        if ($cutoverAt && $cutoverAt->isPast()) {
            throw new \InvalidArgumentException('cutover_at must be in the future.');
        }

        $vm     = self::findVm($input['vm_id']);
        $target = self::findComputeMember($input['target_compute_member_id']);

        self::assertCloudNodeScope(null, $vm, $target);

        $plan = EvacuationService::proposePlan(
            $vm,
            $target,
            self::storageOptions($vm, $input)
        );

        if (!$plan['is_feasible']) {
            throw new \InvalidArgumentException('The plan is not feasible: ' . implode(' | ', $plan['warnings']));
        }

        //  One migration at a time per VM: a second record would race the first one over the same snapshots.
        if (self::activeMigrationOf((int) $plan['vm']['id'])) {
            throw new \InvalidArgumentException('This virtual machine already has an unfinished migration.');
        }

        // The operator role was checked above (assertOperator). The roles only grant read on the migrations table on
        // purpose, so the create policy would answer "You are not allowed to save this record" (422). Bypass the
        // role check for this one create call only.
        $migration = UserHelper::withRolesCheckBypassed(
            fn () => EvacuationService::approvePlan($plan)
        );

        $options              = self::options($migration);
        $options['mode']      = 'warm';
        $options['nfs_share'] = $nfsShare;
        $options['warm_plan'] = [
            'rounds'     => $rounds,
            'cutover_at' => $cutoverAt?->toIso8601String(),
        ];

        $migration->updateQuietly(['options' => json_encode($options)]);

        return $migration->fresh();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // EVACUATION (a whole host)
    // ─────────────────────────────────────────────────────────────────────────

    /** Read only plan for emptying a host; see EvacuationPlacementService::plan(). */
    public static function evacuationPlan(array $input): array
    {
        self::assertOperator();

        $source = self::findComputeMember($input['source_compute_member_id']);

        return EvacuationPlacementService::plan($source, [
            'strategy'        => $input['strategy'] ?? null,
            'target_ids'      => $input['target_compute_member_ids'] ?? [],
            'ram_reserve_pct' => $input['ram_reserve_pct'] ?? null,
            'max_vms_per_host' => $input['max_vms_per_host'] ?? null,
        ]);
    }

    /** Dry run of evacuationApprove(): checks an edited plan, saves nothing; see EvacuationPlacementService::validate(). */
    public static function evacuationValidate(array $input): array
    {
        self::assertOperator();
        self::assertPlanOnHost($input);

        return EvacuationPlacementService::validate($input['assignments'], array_intersect_key($input, array_flip(['ram_reserve_pct'])));
    }

    /** Saves the approved plan as pending warm migrations; see EvacuationPlacementService::approve(). */
    public static function evacuationApprove(array $input): array
    {
        self::assertOperator();

        self::assertPlanOnHost($input);

        return EvacuationPlacementService::approve($input['assignments'], array_intersect_key(
            $input,
            array_flip(['ram_reserve_pct', 'rounds', 'cutover_at'])
        ));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // TRIGGER
    // ─────────────────────────────────────────────────────────────────────────

    /** Phase 1: queues the pre-seed. The VM keeps running. Returns the action id. */
    public static function start(VirtualMachineMigrations $migration): string
    {
        self::assertOperator();
        self::assertCloudNodeScope($migration);
        self::assertWarm($migration);

        $phase = self::state($migration)['phase'] ?? 'none';

        if ($phase !== 'none') {
            throw new \InvalidArgumentException('This migration was already started (phase: ' . $phase . ').');
        }

        if (!empty(self::options($migration)['warm_running'])) {
            throw new \InvalidArgumentException('A pre-seed is already running for this migration.');
        }

        self::setOption($migration, 'warm_running', 'pre-seed');

        $action = new WarmPreSeed($migration);
        dispatch($action);

        return $action->getActionId();
    }

    /** Phase 2 right now (the downtime). Needs a finished pre-seed. Returns the action id. */
    public static function cutoverNow(VirtualMachineMigrations $migration): string
    {
        self::assertOperator();
        self::assertCloudNodeScope($migration);
        self::assertWarm($migration);
        self::assertSeeded($migration);

        //  A manual cutover replaces whatever was scheduled: the delayed action sees no cutover time and exits.
        self::setPlanValue($migration, 'cutover_at', null);
        self::setOption($migration, 'warm_running', 'cutover');

        $action = new WarmCutover($migration, null, null);
        dispatch($action);

        return $action->getActionId();
    }

    /**
     * Moves the scheduled cutover, or clears it with null. The migration may still be seeding: the cutover is
     * then queued by the pre-seed once it is done.
     */
    public static function reschedule(VirtualMachineMigrations $migration, ?Carbon $cutoverAt): ?string
    {
        self::assertOperator();
        self::assertCloudNodeScope($migration);
        self::assertWarm($migration);

        $options = self::options($migration);

        if (!empty($options['warm']['final_sync_done']) || ($options['warm_running'] ?? null) === 'cutover') {
            throw new \InvalidArgumentException('The cutover already started, it cannot be rescheduled.');
        }

        if ($cutoverAt && $cutoverAt->isPast()) {
            throw new \InvalidArgumentException('cutover_at must be in the future.');
        }

        self::setPlanValue($migration, 'cutover_at', $cutoverAt?->toIso8601String());

        //  Seeded already: queue the delayed cutover now. Still seeding: WarmPreSeed queues it when it is done.
        if ($cutoverAt && (self::state($migration)['phase'] ?? '') === 'seeded') {
            $action = new WarmCutover($migration, null, null);
            $action->delay($cutoverAt);
            dispatch($action);

            return $action->getActionId();
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // AFTER / ABORT / STATUS
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Discards a pre-seed before the cutover (refused once the database was synced).
     *
     * @param bool $force abort even when a step is flagged as running (the worker died and left the flag behind)
     */
    public static function abort(VirtualMachineMigrations $migration, bool $force = false): VirtualMachineMigrations
    {
        self::assertOperator();
        self::assertCloudNodeScope($migration);
        self::assertWarm($migration);

        if (!$force && !empty(self::options($migration)['warm_running'])) {
            throw new \InvalidArgumentException('A step is running for this migration, wait until it finished before aborting (or pass force when its worker died).');
        }

        if ($force) {
            self::setOption($migration, 'warm_running', null);
        }

        (new WarmLocalDiskMigrationService())->abort($migration);

        //  A delayed cutover that is still in the queue sees this and exits.
        self::setPlanValue($migration, 'cutover_at', null);

        return $migration->fresh();
    }

    /** Removes the source snapshots once the VM is confirmed healthy on the target. */
    public static function cleanup(VirtualMachineMigrations $migration): VirtualMachineMigrations
    {
        self::assertOperator();
        self::assertCloudNodeScope($migration);
        self::assertWarm($migration);

        (new WarmLocalDiskMigrationService())->cleanup($migration);

        return $migration->fresh();
    }

    /** Progress, current step and warm state for the panel. */
    public static function status(VirtualMachineMigrations $migration): array
    {
        self::assertOperator();
        self::assertCloudNodeScope($migration);

        $options = self::options($migration);
        $warm    = $options['warm'] ?? [];

        $downtime = null;

        if (!empty($warm['cutover_started_at']) && !empty($warm['cutover_finished_at'])) {
            $downtime = Carbon::parse($warm['cutover_finished_at'])->diffInSeconds(Carbon::parse($warm['cutover_started_at']));
        }

        return [
            'migration_id'   => $migration->uuid,
            'mode'           => $options['mode'] ?? null,
            'status'         => $migration->status,
            'current_step'   => $migration->current_step,
            'progress'       => $migration->progress,
            'step_message'   => $migration->step_message,
            'error_message'  => $migration->error_message,
            'running'        => $options['warm_running'] ?? null,
            'phase'          => $warm['phase'] ?? 'none',
            'rounds_planned' => $options['warm_plan']['rounds'] ?? null,
            'rounds_done'    => $warm['rounds'] ?? 0,
            'last_sync_at'   => $warm['last_sync_at'] ?? null,
            'last_sync_bytes' => $warm['last_sync_bytes'] ?? null,
            'final_sync_done' => (bool) ($warm['final_sync_done'] ?? false),
            'cutover_at'     => $options['warm_plan']['cutover_at'] ?? null,
            'cutover_started_at'  => $warm['cutover_started_at'] ?? null,
            'cutover_finished_at' => $warm['cutover_finished_at'] ?? null,
            'downtime_seconds'    => $downtime,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // USED BY THE ACTIONS
    // ─────────────────────────────────────────────────────────────────────────

    /** Warm options of a migration, fresh from the database. */
    public static function planOf(VirtualMachineMigrations $migration): array
    {
        return self::options($migration->fresh())['warm_plan'] ?? [];
    }

    /** Marks the end of a queued step (success or failure), so the next one can be started. */
    public static function clearRunning(VirtualMachineMigrations $migration): void
    {
        self::setOption($migration, 'warm_running', null);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    // ─────────────────────────────────────────────────────────────────────────
    // SHARED GATES (also used by the cold, step-by-step routes of the controller)
    // ─────────────────────────────────────────────────────────────────────────

    /** Operator role + cloud node scope for an existing migration record. */
    public static function authorizeMigration(VirtualMachineMigrations $migration): void
    {
        self::assertOperator();
        self::assertCloudNodeScope($migration);
    }

    /** Operator role + cloud node scope for one compute member (a host that is about to be evacuated). */
    public static function authorizeComputeMember(ComputeMembers $member): void
    {
        self::assertOperator();
        self::assertCloudNodeScope(null, null, $member);
    }

    /** Operator role + cloud node scope for a migration that is about to be planned. */
    public static function authorizePlan(VirtualMachines $vm, ComputeMembers $target): void
    {
        self::assertOperator();
        self::assertCloudNodeScope(null, $vm, $target);
    }

    /** The cold step routes must not touch a warm migration: the warm jobs drive those steps themselves. */
    public static function assertColdMigration(VirtualMachineMigrations $migration): void
    {
        if ((self::options($migration)['mode'] ?? null) === 'warm') {
            throw new \InvalidArgumentException('This is a warm migration, use the /warm routes for it.');
        }
    }

    /**
     * Cold approve. Like the warm approve, the plan is computed again here from the VM and the target host; a plan
     * sent by the caller is never stored (it holds execution state that the migration service later acts on).
     *
     * @param array $options same keys as EvacuationService::proposePlan (preferred_storage_type, ...)
     */
    public static function approveCold(string $vmUuid, string $targetUuid, array $options = []): VirtualMachineMigrations
    {
        $vm     = self::findVm($vmUuid);
        $target = self::findComputeMember($targetUuid);

        self::authorizePlan($vm, $target);

        $plan = EvacuationService::proposePlan($vm, $target, $options);

        if (!$plan['is_feasible']) {
            throw new \InvalidArgumentException('The plan is not feasible: ' . implode(' | ', $plan['warnings']));
        }

        if (self::activeMigrationOf((int) $plan['vm']['id'])) {
            throw new \InvalidArgumentException('This virtual machine already has an unfinished migration.');
        }

        //  Operator roles have no create right on the migrations table; the operator and cloud scope are checked above.
        return UserHelper::withRolesCheckBypassed(fn () => EvacuationService::approvePlan($plan));
    }

    /**
     * Used by the compute member routes: every VM of the plan has to be on that host, so a plan made for one host
     * cannot be used to move VMs of another.
     */
    private static function assertPlanOnHost(array $input): void
    {
        if (empty($input['source_compute_member_id'])) {
            return;
        }

        $source = self::findComputeMember($input['source_compute_member_id']);

        self::authorizeComputeMember($source);

        foreach ($input['assignments'] as $row) {
            $vm = self::findVm($row['vm_id']);

            // Scope first, then compare: a VM of another cloud node must not tell the caller anything about itself.
            self::assertCloudNodeScope(null, $vm, $source);

            if ((int) $vm->iaas_compute_member_id !== (int) $source->id) {
                throw new \InvalidArgumentException('VM ' . $row['vm_id'] . ' is not on this host.');
            }
        }
    }

    /** Only operators move VMs between hosts (same roles that may discover hosts). */
    private static function assertOperator(): void
    {
        if (self::$consoleTrusted) {
            return;
        }

        if (!UserHelper::hasRole('datacenter-admin') && !UserHelper::hasRole('cloud-node-admin')) {
            throw new NotAllowedException('You are not allowed to migrate virtual machines.');
        }
    }

    /**
     * Operators only work on their own cloud: the cloud node of every compute member involved (the VM's source host,
     * the target host) must belong to the caller's current account. system-admin is platform-wide and skips this.
     *
     * Give either a migration (its source and target hosts are read from the record) or the VM and target host.
     */
    private static function assertCloudNodeScope(
        ?VirtualMachineMigrations $migration,
        ?VirtualMachines $vm = null,
        ?ComputeMembers $target = null
    ): void {
        if (self::$consoleTrusted || UserHelper::hasRole('system-admin')) {
            return;
        }

        //  Fail closed: every host that is involved must be known. A VM without a host (draft) or a migration with a
        //  missing source / target host used to be dropped from the list here, which left that side unchecked.
        if ($migration) {
            $ids = [$migration->source_iaas_compute_member_id, $migration->target_iaas_compute_member_id];
        } else {
            $ids = [];

            if ($vm) {
                $ids[] = $vm->iaas_compute_member_id;
            }

            if ($target) {
                $ids[] = $target->id;
            }
        }

        if (empty($ids) || in_array(null, $ids, true) || in_array('', $ids, true)) {
            throw new NotAllowedException('You are not allowed to migrate virtual machines on this cloud node.');
        }

        $accountId = UserHelper::currentAccount()?->id;

        foreach ($ids as $computeMemberId) {
            $member    = ComputeMembers::withoutGlobalScope(AuthorizationScope::class)->where('id', $computeMemberId)->first();
            $cloudNode = $member ? ComputeMembersService::getCloudNode($member) : null;

            //  A host with no resolvable cloud node, or one owned by another account, is out of scope.
            if (!$cloudNode || !$accountId || (int) $cloudNode->iam_account_id !== (int) $accountId) {
                Log::warning('[WarmMigrationPlanService] Denied: compute member id=' . $computeMemberId
                    . ' is not in a cloud node of account id=' . ($accountId ?? 'none'));

                throw new NotAllowedException('You are not allowed to migrate virtual machines on this cloud node.');
            }
        }
    }

    private static function assertWarm(VirtualMachineMigrations $migration): void
    {
        if ((self::options($migration)['mode'] ?? null) !== 'warm') {
            throw new \InvalidArgumentException('This migration is not a warm migration.');
        }
    }

    private static function assertSeeded(VirtualMachineMigrations $migration): void
    {
        if ((self::state($migration)['phase'] ?? '') !== 'seeded') {
            throw new \InvalidArgumentException('The pre-seed has not finished yet (phase: ' . (self::state($migration)['phase'] ?? 'none') . ').');
        }

        if (!empty(self::options($migration)['warm_running'])) {
            throw new \InvalidArgumentException('A step is already running for this migration.');
        }
    }

    private static function assertNfsShare(string $nfsShare): void
    {
        //  server:/path - it is put into a mount command on the hypervisors, so keep it to plain characters.
        if (!preg_match('#^[A-Za-z0-9._-]+:/[A-Za-z0-9._/-]*$#', $nfsShare)) {
            throw new \InvalidArgumentException(
                'The migration NFS share is not configured on the server (IAAS_MIGRATION_NFS_SHARE must be <server>:/<path>).'
            );
        }
    }

    private static function findVm(string $uuid): VirtualMachines
    {
        return VirtualMachines::withoutGlobalScope(AuthorizationScope::class)
            ->where('uuid', $uuid)
            ->whereNull('deleted_at')
            ->firstOrFail();
    }

    private static function findComputeMember(string $uuid): ComputeMembers
    {
        return ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
            ->where('uuid', $uuid)
            ->whereNull('deleted_at')
            ->firstOrFail();
    }

    /**
     * Storage options for the plan. A specific SR wins over everything, then an explicit type; with neither,
     * every local disk is mapped to a local SR of the same type on the target (no silent fallback to NFS).
     */
    private static function storageOptions(VirtualMachines $vm, array $input): array
    {
        if (!empty($input['target_storage_volume_id'])) {
            return ['target_storage_volume_uuid' => $input['target_storage_volume_id']];
        }

        if (!empty($input['preferred_storage_type'])) {
            return ['preferred_storage_type' => $input['preferred_storage_type']];
        }

        return self::localDiskStorageOptions($vm);
    }

    /**
     * Builds disk_storage_type options so EvacuationService maps each local disk to a matching local SR on the
     * target instead of falling back to NFS. NFS extra disks are left unforced so the plan's default matching applies.
     */
    public static function localDiskStorageOptions(VirtualMachines $vm): array
    {
        $disks = VirtualDiskImages::withoutGlobalScope(AuthorizationScope::class)
            ->withoutGlobalScope(LimitScope::class)
            ->where('iaas_virtual_machine_id', $vm->id)
            ->where('is_cdrom', false)
            ->whereNull('deleted_at')
            ->get();

        $perDiskTypes = [];

        foreach ($disks as $disk) {
            if (!$disk->iaas_storage_volume_id) {
                continue;
            }

            $sv = StorageVolumes::withoutGlobalScope(AuthorizationScope::class)
                ->where('id', $disk->iaas_storage_volume_id)
                ->first();

            if ($sv && $sv->disk_physical_type !== 'nfs') {
                $perDiskTypes[$disk->uuid] = $sv->disk_physical_type;
            }
        }

        return empty($perDiskTypes) ? [] : ['disk_storage_type' => $perDiskTypes];
    }

    /** A migration of this VM that is neither finished nor failed. */
    private static function activeMigrationOf(int $vmId): ?VirtualMachineMigrations
    {
        return VirtualMachineMigrations::withoutGlobalScope(AuthorizationScope::class)
            ->where('iaas_virtual_machine_id', $vmId)
            ->whereNotIn('status', ['completed', 'failed', 'cancelled'])
            ->whereNull('deleted_at')
            ->first();
    }

    private static function state(VirtualMachineMigrations $migration): array
    {
        return self::options($migration->fresh())['warm'] ?? [];
    }

    private static function options(VirtualMachineMigrations $migration): array
    {
        return is_array($migration->options)
            ? $migration->options
            : (json_decode($migration->options, true) ?? []);
    }

    private static function setOption(VirtualMachineMigrations $migration, string $key, mixed $value): void
    {
        $fresh   = $migration->fresh();
        $options = self::options($fresh);

        if ($value === null) {
            unset($options[$key]);
        } else {
            $options[$key] = $value;
        }

        $migration->updateQuietly(['options' => json_encode($options)]);
    }

    private static function setPlanValue(VirtualMachineMigrations $migration, string $key, mixed $value): void
    {
        $fresh   = $migration->fresh();
        $options = self::options($fresh);

        $options['warm_plan'][$key] = $value;

        $migration->updateQuietly(['options' => json_encode($options)]);

        Log::info('[WarmMigrationPlanService] migration ' . $migration->uuid . ' warm_plan.' . $key . ' = ' . json_encode($value));
    }
}
