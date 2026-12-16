<?php

namespace NextDeveloper\IAAS\Console\Commands;

use Illuminate\Console\Command;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Database\Models\StorageVolumes;
use NextDeveloper\IAAS\Database\Models\VirtualDiskImages;
use NextDeveloper\IAAS\Database\Models\VirtualMachineMigrations;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAAS\Services\Hypervisors\EvacuationService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\WarmLocalDiskMigrationService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Warm (snapshot + delta) local-disk VM migration, step by step or fully automatic.
 *
 * Phase 1 (VM keeps running): seed the target from a snapshot, optionally sync deltas.
 * Phase 2 (downtime): shutdown, copy only the final delta, recreate VIFs, validate, DB sync, start.
 * See WarmLocalDiskMigrationService for the design and its unverified assumptions.
 *
 *   # Choose the destination exactly like the cold command
 *   php artisan leo:migrate-local-vm-warm --step=propose --vm-id=<vm-uuid> --target-id=<compute-member-uuid> [--storage-type=... | --target-sr-id=<storage-volume-uuid>]
 *   php artisan leo:migrate-local-vm-warm --step=approve --vm-id=<vm-uuid> --target-id=<cm-uuid> --nfs-share=<server>:/<path>
 *
 *   # Manual, phase 1 (source VM stays running)
 *   php artisan leo:migrate-local-vm-warm --step=pre-flight       --migration-id=<uuid>
 *   php artisan leo:migrate-local-vm-warm --step=collect-metadata --migration-id=<uuid>
 *   php artisan leo:migrate-local-vm-warm --step=seed             --migration-id=<uuid>
 *   php artisan leo:migrate-local-vm-warm --step=sync             --migration-id=<uuid>   (repeat as often as wanted)
 *
 *   # Manual, phase 2 (downtime starts at shutdown)
 *   php artisan leo:migrate-local-vm-warm --step=shutdown         --migration-id=<uuid>
 *   php artisan leo:migrate-local-vm-warm --step=final-sync       --migration-id=<uuid>
 *   php artisan leo:migrate-local-vm-warm --step=recreate-vm      --migration-id=<uuid>
 *   php artisan leo:migrate-local-vm-warm --step=validate         --migration-id=<uuid>
 *   php artisan leo:migrate-local-vm-warm --step=sync-db          --migration-id=<uuid>
 *   php artisan leo:migrate-local-vm-warm --step=start-vm         --migration-id=<uuid>
 *
 *   # After the VM is confirmed healthy on the target / to discard a pre-seed
 *   php artisan leo:migrate-local-vm-warm --step=cleanup          --migration-id=<uuid>
 *   php artisan leo:migrate-local-vm-warm --step=abort            --migration-id=<uuid>
 *
 *   # Automatic
 *   php artisan leo:migrate-local-vm-warm --step=pre-seed --migration-id=<uuid> [--rounds=2]   (phase 1 only)
 *   php artisan leo:migrate-local-vm-warm --step=cutover  --migration-id=<uuid>                (phase 2 only)
 *   php artisan leo:migrate-local-vm-warm --step=run      --migration-id=<uuid> [--rounds=2]   (both, back to back)
 *
 *   php artisan leo:migrate-local-vm-warm --step=status   --migration-id=<uuid>
 */
class MigrateLocalVirtualMachineWarm extends Command
{
    use StreamsMigrationLogs;

    protected $signature = 'leo:migrate-local-vm-warm
        {--step= : propose, approve, pre-flight, collect-metadata, seed, sync, shutdown, final-sync, recreate-vm, validate, sync-db, start-vm, cleanup, abort, pre-seed, cutover, run, status}
        {--vm-id= : UUID of the VirtualMachine (propose, approve)}
        {--target-id= : UUID of the target ComputeMember (propose, approve)}
        {--migration-id= : UUID of an existing VirtualMachineMigrations record (all other steps)}
        {--storage-type= : Preferred target storage type for propose/approve (e.g. local, lvm, ssd)}
        {--target-sr-id= : UUID of the storage volume (SR) on the target host to put ALL disks on (propose/approve); wins over --storage-type}
        {--nfs-share= : NFS share (server:/path) mounted on both hosts for the snapshot export and the deltas (default: IAAS_MIGRATION_NFS_SHARE)}
        {--rounds=0 : For pre-seed and run: number of delta rounds after the seed, before the cutover}
        {--yes : Skip the confirmation prompts (run, cutover, abort, cleanup)}';

    protected $description = 'Warm local-disk VM migration: seed from a snapshot while the VM runs, then cut over with only the final delta';

    public function handle(): int
    {
        UserHelper::setAdminAsCurrentUser();

        // The service class names contain "MigrationService", so the shared log streamer shows them.
        $this->streamMigrationLogs();

        $step = $this->option('step');

        if (empty($step)) {
            $this->error('No --step provided. Available steps:');
            $this->printSteps();
            return self::FAILURE;
        }

        try {
            match ($step) {
                'propose'          => $this->stepPropose(),
                'approve'          => $this->stepApprove(),
                'pre-flight'       => $this->stepPreFlight(),
                'collect-metadata' => $this->stepCollectMetadata(),
                'seed'             => $this->stepSeed(),
                'sync'             => $this->stepSync(),
                'shutdown'         => $this->stepShutdown(),
                'final-sync'       => $this->stepFinalSync(),
                'recreate-vm'      => $this->stepRecreateVm(),
                'validate'         => $this->stepValidate(),
                'sync-db'          => $this->stepSyncDb(),
                'start-vm'         => $this->stepStartVm(),
                'cleanup'          => $this->stepCleanup(),
                'abort'            => $this->stepAbort(),
                'pre-seed'         => $this->stepPreSeed(),
                'cutover'          => $this->stepCutover(),
                'run'              => $this->stepRun(),
                'status'           => $this->stepStatus(),
                default            => $this->unknownStep($step),
            };
        } catch (\Throwable $e) {
            $this->newLine();
            $this->error('Step failed: ' . $e->getMessage());
            $this->line('<fg=gray>' . $e->getFile() . ':' . $e->getLine() . '</>');
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STEPS
    // ─────────────────────────────────────────────────────────────────────────

    private function service(): WarmLocalDiskMigrationService
    {
        return new WarmLocalDiskMigrationService();
    }

    private function stepPropose(): void
    {
        [$vm, $target] = $this->resolveVmAndTarget();

        $this->info('Proposing evacuation plan...');
        $this->newLine();

        $this->printPlan(EvacuationService::proposePlan($vm, $target, $this->storageOptions($vm)));
    }

    private function stepApprove(): void
    {
        [$vm, $target] = $this->resolveVmAndTarget();

        $this->info('Proposing plan...');
        $plan = EvacuationService::proposePlan($vm, $target, $this->storageOptions($vm));

        $this->newLine();
        $this->printPlan($plan);
        $this->newLine();

        if (!$plan['is_feasible']) {
            $this->error('Plan is not feasible. Fix the warnings above before approving.');
            return;
        }

        if (!$this->option('yes') && !$this->confirm('Approve this plan and create a warm migration record?', true)) {
            $this->line('Aborted.');
            return;
        }

        $migration = EvacuationService::approvePlan($plan);

        // Mark the record as warm so nobody runs the cold command on it by mistake.
        $options         = is_array($migration->options) ? $migration->options : (json_decode($migration->options, true) ?? []);
        $options['mode'] = 'warm';
        $migration->updateQuietly(['options' => json_encode($options)]);

        $this->storeNfsShare($migration);

        $this->newLine();
        $this->info('Warm migration record created.');
        $this->printMigrationSummary($migration->fresh());
        $this->nextStepHint('pre-flight', $migration->uuid);
    }

    private function stepPreFlight(): void
    {
        $migration = $this->resolveMigration();
        $this->storeNfsShare($migration);

        $this->info('[1] Pre-flight checks...');
        $this->service()->preFlightChecks($migration);

        $this->info('Pre-flight checks passed.');
        $this->nextStepHint('collect-metadata', $migration->uuid);
    }

    private function stepCollectMetadata(): void
    {
        $migration = $this->resolveMigration();

        $this->info('[2] Collecting source VM metadata...');
        $metadata = $this->service()->collectSourceMetadata($migration);

        $this->table(['Field', 'Value'], [
            ['Name',   $metadata['vm']['name_label']],
            ['vCPUs',  $metadata['vm']['vcpus_max']],
            ['Memory', round($metadata['vm']['memory_static_max'] / 1024 ** 3, 2) . ' GB'],
            ['Disks',  count($metadata['disks'])],
            ['NICs',   count($metadata['nics'])],
        ]);

        $this->nextStepHint('seed', $migration->uuid);
    }

    private function stepSeed(): void
    {
        $migration = $this->resolveMigration();
        $this->storeNfsShare($migration);

        $this->info('[3] Seeding the target from a snapshot (source VM keeps running)...');
        $this->service()->seed($migration);

        $this->info('Seeded. The target VM exists but stays HALTED until the cutover.');
        $this->printWarmState($migration);
        $this->line('Next: sync (optional, repeatable) or shutdown to start the cutover.');
        $this->nextStepHint('sync', $migration->uuid);
    }

    private function stepSync(): void
    {
        $migration = $this->resolveMigration();

        $this->info('[4] Delta round (source VM keeps running)...');
        $r = $this->service()->syncRound($migration);

        $this->info(sprintf('Round %d done: %s MB in %ds.', $r['rounds'], round($r['bytes'] / 1048576, 1), $r['seconds']));
        $this->line('When a round is small enough, start the cutover with --step=shutdown.');
    }

    private function stepShutdown(): void
    {
        $migration = $this->resolveMigration();

        $this->warn('Downtime starts now: the source VM is shut down.');
        $this->service()->shutdownSourceVm($migration);

        $this->info('Source VM halted.');
        $this->nextStepHint('final-sync', $migration->uuid);
    }

    private function stepFinalSync(): void
    {
        $migration = $this->resolveMigration();

        $this->info('[6] Final delta (source VM halted)...');
        $r = $this->service()->finalSync($migration);

        $this->info(sprintf('Final delta applied: %s MB in %ds.', round($r['bytes'] / 1048576, 1), $r['seconds']));
        $this->nextStepHint('recreate-vm', $migration->uuid);
    }

    private function stepRecreateVm(): void
    {
        $migration = $this->resolveMigration();

        $this->info('[7] Creating network interfaces on the target VM...');
        $uuid = $this->service()->recreateVmOnTarget($migration);

        $this->info('Network interfaces created on target VM ' . $uuid);
        $this->nextStepHint('validate', $migration->uuid);
    }

    private function stepValidate(): void
    {
        $migration = $this->resolveMigration();

        $this->info('[8] Post-migration validation...');
        $summary = $this->service()->postMigrationValidation($migration);

        $rows = [];
        foreach ($summary['checks'] as $name => $check) {
            $rows[] = [ucfirst($name), $check['expected'], $check['actual'], $check['pass'] ? '<fg=green>PASS</>' : '<fg=red>FAIL</>'];
        }
        $this->table(['Check', 'Expected', 'Actual', 'Result'], $rows);

        $summary['is_valid'] ? $this->info('Validation passed.') : $this->error('Validation FAILED — review before proceeding.');

        $this->nextStepHint('sync-db', $migration->uuid);
    }

    private function stepSyncDb(): void
    {
        $migration = $this->resolveMigration();

        $this->info('[9] Syncing database records to target...');
        $this->service()->syncDatabaseRecords($migration);

        $this->info('Database records synced.');
        $this->nextStepHint('start-vm', $migration->uuid);
    }

    private function stepStartVm(): void
    {
        $migration = $this->resolveMigration();

        $this->info('[10] Starting VM on the target host...');
        $this->service()->startVmOnTarget($migration);

        $this->info('VM start dispatched. Migration status: ' . $migration->fresh()->status);
        $this->line('After the VM is confirmed healthy on the target, drop the source snapshots:');
        $this->nextStepHint('cleanup', $migration->uuid);
    }

    private function stepCleanup(): void
    {
        $migration = $this->resolveMigration();

        if (!$this->option('yes') && !$this->confirm('Remove the source snapshots? (the source VM stays halted, but a delta rollback is no longer possible)', false)) {
            $this->line('Aborted.');
            return;
        }

        $this->service()->cleanup($migration);
        $this->info('Source snapshots removed.');
    }

    private function stepAbort(): void
    {
        $migration = $this->resolveMigration();

        if (!$this->option('yes') && !$this->confirm('Delete the target VM (and its disks) and the source snapshots for migration ' . $migration->uuid . '?', false)) {
            $this->line('Aborted.');
            return;
        }

        $this->service()->abort($migration);
        $this->info('Pre-seed discarded. The source VM was not touched.');
    }

    private function stepPreSeed(): void
    {
        $migration = $this->resolveMigration();
        $this->storeNfsShare($migration);

        $rounds = max(0, (int) $this->option('rounds'));

        $this->info('Phase 1: pre-flight, metadata, seed' . ($rounds ? ', ' . $rounds . ' delta round(s)' : '') . ' (source VM keeps running)...');
        $this->service()->preSeed($migration, $rounds);

        $this->info('Pre-seed complete.');
        $this->printWarmState($migration);
        $this->line('Cut over when ready:');
        $this->nextStepHint('cutover', $migration->uuid);
    }

    private function stepCutover(): void
    {
        $migration = $this->resolveMigration();

        if (!$this->option('yes') && !$this->confirm('Start the cutover? The source VM will be shut down (customer downtime).', false)) {
            $this->line('Aborted.');
            return;
        }

        $this->service()->cutover($migration);

        $this->info('Cutover complete. Status: ' . $migration->fresh()->status);
        $this->printWarmState($migration);
        $this->nextStepHint('cleanup', $migration->uuid);
    }

    private function stepRun(): void
    {
        $migration = $this->resolveMigration();

        if (!$this->option('yes') && !$this->confirm('Run seed AND cutover back to back for migration ' . $migration->uuid . '? The source VM will be shut down.', false)) {
            $this->line('Aborted.');
            return;
        }

        $this->storeNfsShare($migration);

        $this->info('Starting full warm migration...');
        $this->service()->run($migration, max(0, (int) $this->option('rounds')));

        $this->info('Migration complete. Status: ' . $migration->fresh()->status);
        $this->printWarmState($migration);
        $this->nextStepHint('cleanup', $migration->uuid);
    }

    private function stepStatus(): void
    {
        $migration = $this->resolveMigration();

        $this->printMigrationSummary($migration->fresh());
        $this->printWarmState($migration);
    }

    private function printWarmState(VirtualMachineMigrations $migration): void
    {
        $warm = $this->service()->state($migration);

        if (empty($warm)) {
            $this->line('No warm state yet.');
            return;
        }

        $rows = [];
        foreach (['phase', 'rounds', 'last_sync_at', 'last_sync_bytes', 'final_sync_done', 'base_snapshot_uuid', 'cutover_started_at', 'cutover_finished_at'] as $k) {
            $rows[] = [$k, is_bool($warm[$k] ?? null) ? ($warm[$k] ? 'yes' : 'no') : ($warm[$k] ?? '—')];
        }
        foreach ($warm['disks'] ?? [] as $dev => $d) {
            $rows[] = ['disk ' . $dev, $d['source_vdi'] . ' → ' . $d['target_vdi']];
        }

        $this->table(['Warm state', 'Value'], $rows);
    }

    /**
     * Persists --nfs-share into the migration options (the service reads options.nfs_share, then
     * falls back to config iaas.migration.nfs_share / IAAS_MIGRATION_NFS_SHARE). No-op without the flag.
     */
    private function storeNfsShare(VirtualMachineMigrations $migration): void
    {
        $nfsShare = $this->option('nfs-share');

        if (empty($nfsShare)) {
            return;
        }

        if (!str_contains($nfsShare, ':')) {
            throw new \InvalidArgumentException('--nfs-share must look like <server>:/<path>, got: ' . $nfsShare);
        }

        $fresh   = $migration->fresh();
        $options = is_array($fresh->options) ? $fresh->options : (json_decode($fresh->options, true) ?? []);

        $options['nfs_share'] = $nfsShare;

        $migration->updateQuietly(['options' => json_encode($options)]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // RESOLVERS
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Storage options for the plan. An explicit --storage-type wins: the per-disk pins from
     * buildStorageOptions() take priority over preferred_storage_type in EvacuationService, so they
     * must not be set when the operator picked the target type (otherwise --storage-type=ssd was
     * silently overridden and the disks still landed on a local SR).
     */
    private function storageOptions(VirtualMachines $vm): array
    {
        // A specific SR wins over everything: every disk goes onto that storage volume of the target host.
        if ($sr = $this->option('target-sr-id')) {
            return ['target_storage_volume_uuid' => $sr];
        }

        if ($type = $this->option('storage-type')) {
            return ['preferred_storage_type' => $type];
        }

        return $this->buildStorageOptions($vm);
    }

    /**
     * Builds disk_storage_type options so EvacuationService maps each local disk
     * to a matching local SR on the target instead of falling back to NFS.
     * NFS extra disks are left unforced so the plan's default matching applies.
     */
    private function buildStorageOptions(VirtualMachines $vm): array
    {
        $disks = VirtualDiskImages::withoutGlobalScope(AuthorizationScope::class)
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
                // Force this local disk to map to a matching local SR on the target.
                $perDiskTypes[$disk->uuid] = $sv->disk_physical_type;
            }
            // NFS extra disks: omit — plan's default type-matching handles them.
        }

        return empty($perDiskTypes) ? [] : ['disk_storage_type' => $perDiskTypes];
    }

    private function resolveVmAndTarget(): array
    {
        $vmId     = $this->option('vm-id');
        $targetId = $this->option('target-id');

        if (empty($vmId) || empty($targetId)) {
            throw new \InvalidArgumentException('Both --vm-id and --target-id are required for this step.');
        }

        $vm = VirtualMachines::withoutGlobalScope(AuthorizationScope::class)
            ->where('uuid', $vmId)
            ->whereNull('deleted_at')
            ->first();

        if (!$vm) {
            throw new \InvalidArgumentException('VirtualMachine not found with UUID: ' . $vmId);
        }

        $target = ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
            ->where('uuid', $targetId)
            ->whereNull('deleted_at')
            ->first();

        if (!$target) {
            throw new \InvalidArgumentException('ComputeMember not found with UUID: ' . $targetId);
        }

        return [$vm, $target];
    }

    private function resolveMigration(): VirtualMachineMigrations
    {
        $migrationId = $this->option('migration-id');

        if (empty($migrationId)) {
            throw new \InvalidArgumentException('--migration-id is required for this step.');
        }

        $migration = VirtualMachineMigrations::withoutGlobalScope(AuthorizationScope::class)
            ->where('uuid', $migrationId)
            ->first();

        if (!$migration) {
            throw new \InvalidArgumentException('VirtualMachineMigrations not found with UUID: ' . $migrationId);
        }

        return $migration;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // OUTPUT HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    private function printPlan(array $plan): void
    {
        $feasible = $plan['is_feasible'] ? '<fg=green>YES</>' : '<fg=red>NO</>';
        $this->line('  Feasible : ' . $feasible);
        $this->line('  VM       : ' . $plan['vm']['name'] . ' (' . $plan['vm']['uuid'] . ')');
        $this->line('  Source   : ' . $plan['source_compute_member']['name']);
        $this->line('  Target   : ' . $plan['target_compute_member']['name']
            . '  (free RAM: ' . $plan['target_compute_member']['free_ram_gb'] . ' GB)');
        $this->line('  Total disk: ' . round($plan['total_disk_size'] / 1024 / 1024 / 1024, 2) . ' GB');

        if (!empty($plan['warnings'])) {
            $this->newLine();
            $this->warn('Warnings:');
            foreach ($plan['warnings'] as $w) {
                $this->line('  ! ' . $w);
            }
        }

        $this->newLine();
        $this->line('Storage mapping:');
        foreach ($plan['storage_mapping'] as $m) {
            $target = $m['target_storage_volume']['name'] ?? 'NONE';
            $conf   = $m['match_confidence'];
            $color  = match ($conf) { 'exact' => 'green', 'compatible' => 'yellow', default => 'red' };
            $this->line(sprintf(
                '  Disk %-30s → %-30s [<fg=%s>%s</>]',
                $m['disk']['name'] . ' (' . $m['disk']['size_gb'] . ' GB)',
                $target,
                $color,
                $conf
            ));
        }

        $this->newLine();
        $this->line('Network mapping:');
        foreach ($plan['network_mapping'] as $m) {
            $target = $m['target_network']['name'] ?? 'NONE';
            $conf   = $m['match_confidence'];
            $color  = match ($conf) { 'exact' => 'green', 'name' => 'yellow', 'will_create' => 'cyan', default => 'red' };
            $this->line(sprintf(
                '  NIC  %-30s → %-30s [<fg=%s>%s</>]',
                $m['nic']['name'],
                $target,
                $color,
                $conf
            ));
        }
    }

    private function printMigrationSummary(VirtualMachineMigrations $migration): void
    {
        $this->newLine();
        $this->table(['Field', 'Value'], [
            ['Migration UUID', $migration->uuid],
            ['Status',         $migration->status],
            ['Current step',   $migration->current_step ?? '—'],
            ['Progress',       $migration->progress . '%'],
            ['Message',        $migration->step_message ?? '—'],
        ]);
    }

    private function nextStepHint(string $step, string $migrationUuid): void
    {
        $this->newLine();
        $this->line('Next step:');
        $this->line('  php artisan leo:migrate-local-vm-warm --step=' . $step . ' --migration-id=' . $migrationUuid);
    }

    private function printSteps(): void
    {
        $this->table(['Step', 'Description'], [
            ['propose',          'Propose a plan incl. the destination storage (no DB changes)'],
            ['approve',          'Approve the plan and create a warm migration record'],
            ['pre-flight',       'SSH, VM, target SR + space, SR paths, NFS share on both hosts'],
            ['collect-metadata', 'Collect VM, disk and NIC metadata from the source'],
            ['seed',             'PHASE 1: snapshot the RUNNING VM, export it, import it on the target as a halted VM'],
            ['sync',             'PHASE 1: delta round (changed blocks only); repeatable'],
            ['shutdown',         'PHASE 2: shut the source VM down (downtime starts)'],
            ['final-sync',       'PHASE 2: apply the last delta onto the target disks'],
            ['recreate-vm',      'PHASE 2: create VIFs on the target networks'],
            ['validate',         'PHASE 2: verify vCPUs, memory, disks, NICs'],
            ['sync-db',          'PHASE 2: clone DB records to the target'],
            ['start-vm',         'PHASE 2: start the VM on the target (downtime ends)'],
            ['cleanup',          'Remove the source snapshots after the VM is confirmed healthy'],
            ['abort',            'Before cutover: delete the target VM and the source snapshots'],
            ['pre-seed',         'AUTO phase 1: pre-flight, metadata, seed, --rounds delta rounds'],
            ['cutover',          'AUTO phase 2: shutdown through start-vm'],
            ['run',              'AUTO: pre-seed + cutover back to back'],
            ['status',           'Show migration progress and warm state'],
        ]);
    }

    private function unknownStep(string $step): void
    {
        $this->error('Unknown step: "' . $step . '"');
        $this->newLine();
        $this->printSteps();
    }
}
