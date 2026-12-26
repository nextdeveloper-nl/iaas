<?php

namespace NextDeveloper\IAAS\Services\Hypervisors\XenServer;

use Illuminate\Support\Facades\Log;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Database\Models\StorageVolumes;
use NextDeveloper\IAAS\Database\Models\VirtualMachineMigrations;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;

/**
 * Warm (snapshot + delta) local-disk-to-local-disk VM migration for XenServer 8.2.
 *
 * The cold flow (LocalDiskMigrationService) shuts the VM down first and then moves every byte, so the
 * downtime grows with the disk size. The warm flow moves the bulk of the data while the VM keeps running:
 *
 *   PHASE 1 — pre-seed (source VM stays RUNNING, can be done days ahead, repeatable)
 *     seed        xe vm-snapshot (disk-only) on the source, export the snapshot to the NFS share,
 *                 import it on the target as a new, HALTED VM. The source snapshot is kept: it is the
 *                 "base" the next diff is computed against.
 *     sync        (optional, repeatable) new snapshot, export only the blocks changed since the base
 *                 (xe vdi-export base=), apply them onto the target VDIs (xe vdi-import onto the
 *                 existing VDI), drop the old base. Each round shrinks the final delta.
 *
 *   PHASE 2 — cutover (the only downtime)
 *     shutdown    clean shutdown of the source VM
 *     final-sync  last diff, applied onto the target VDIs
 *     recreate-vm / validate / sync-db / start-vm
 *                 identical to the cold flow (VIFs are created on the target networks, DB records
 *                 are cloned, the VM is started on the target)
 *
 *   AFTER — cleanup (once the VM is confirmed healthy on the target) drops the source snapshots.
 *           abort (before cutover) drops the target VM and the source snapshots.
 *
 * The source VM is never written to — only snapshots are added to it — and it stays halted but intact
 * after the cutover, so a failed cutover is rolled back by simply starting it again.
 * The target VM is NEVER started before the cutover (same IPs as the source).
 *
 * State lives in migration.options.warm:
 *   phase                none | seeded | done
 *   seed_snapshot_uuid   snapshot VM taken by seed (cleared once it is replaced by a sync round)
 *   base_snapshot_uuid   snapshot VM on the source the next diff is computed against
 *   disks                { <vbd userdevice>: { source_vdi, base_vdi, target_vdi } }
 *   rounds               number of completed delta rounds (the final sync counts)
 *   final_sync_done      true once the delta taken after the shutdown is applied
 *   cutover_started_at / cutover_finished_at   downtime window
 *
 * UNVERIFIED ASSUMPTIONS (check with a throw-away VM on a test host pair before real use):
 *   1. `xe vdi-import uuid=<existing vdi> format=vhd` applies a differencing VHD (made with
 *      `xe vdi-export base=`) onto the existing VDI.
 *   2. An XVA made by `xe snapshot-export-to-template` imports as a template that
 *      `xe vm-param-set is-a-template=false` turns into a normal VM.
 */
class WarmLocalDiskMigrationService
{
    /** Name prefixes that tell the two copies apart in the hypervisor while a migration is open. */
    private const SOURCE_PREFIX = 'mig-source-';
    private const TARGET_PREFIX = 'mig-target-';

    private LocalDiskMigrationService $base;

    public function __construct()
    {
        $this->base = new LocalDiskMigrationService();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PHASE 1 — PRE-SEED
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Same checks as the cold flow (SSH, VM, target SR + space, NFS share). The "SR is a locally attached
     * EXT/LVM SR" path checks only make sense for local SRs, so they run only for a source/target volume whose
     * disk_physical_type is 'local'; an NFS or other shared SR is verified by the free-space check alone.
     */
    public function preFlightChecks(VirtualMachineMigrations $migration): void
    {
        [, , , $targetSv] = $this->resolve($migration);

        $sourceSv = StorageVolumes::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $migration->source_iaas_storage_volume_id)->firstOrFail();

        $this->base->preFlightChecks(
            $migration,
            $sourceSv->disk_physical_type === 'local',
            $targetSv->disk_physical_type === 'local'
        );
    }

    public function collectSourceMetadata(VirtualMachineMigrations $migration): array
    {
        return $this->base->collectSourceMetadata($migration);
    }

    /**
     * Snapshot the running source VM, export the snapshot to the NFS share and import it on the target as a
     * halted VM. Idempotent on retry: the snapshot and a finished export are remembered in options.warm.
     */
    public function seed(VirtualMachineMigrations $migration): void
    {
        $migration->refresh();
        $options = $this->options($migration);
        $warm    = $options['warm'] ?? [];

        if (($warm['phase'] ?? 'none') !== 'none' && !empty($warm['phase'])) {
            throw new \Exception('This migration is already seeded (phase: ' . $warm['phase'] . ').');
        }

        if (empty($options['source_metadata']['disks'])) {
            throw new \Exception('No source metadata found. Run collectSourceMetadata before seed.');
        }

        [$source, $target, $vm, $targetSv] = $this->resolve($migration);
        $nfsShare = $this->nfsShare($options);

        $mountPoint = $this->mountPoint($migration);
        $file       = $mountPoint . '/' . $migration->uuid . '.seed.xva';

        $migration->updateQuietly(['status' => 'in-progress', 'started_at' => $migration->started_at ?? now()]);
        $this->updateStep($migration, 'warm-seed', 20, 'Snapshotting running VM on source');

        // ── 1. Snapshot the running VM (disk-only, crash-consistent). Kept as the diff base. ──────
        if (empty($warm['seed_snapshot_uuid'])) {
            $snapUuid = $this->snapshotVm($vm->hypervisor_uuid, 'warm-' . $migration->uuid . '-seed', $source);

            $warm['seed_snapshot_uuid'] = $snapUuid;
            $warm['base_snapshot_uuid'] = $snapUuid;
            $options['warm']            = $warm;
            $this->save($migration, $options);
        }

        $mountedOn = [];

        try {
            // ── 2. Export the snapshot (skipped when a previous run finished it) ──────────────────
            if (empty($warm['export_done'])) {
                LocalDiskMigrationService::mountNfs($nfsShare, $mountPoint, $source);
                $mountedOn[] = $source;

                $this->updateStep($migration, 'warm-seed', 30, 'Exporting snapshot to ' . $nfsShare);

                $result = LocalDiskMigrationService::performCommand(
                    'xe snapshot-export-to-template snapshot-uuid=' . escapeshellarg($warm['seed_snapshot_uuid'])
                    . ' filename=' . escapeshellarg($file),
                    $source
                );

                if (LocalDiskMigrationService::remoteFileSize($file, $source) === null) {
                    LocalDiskMigrationService::performCommand('rm -f ' . escapeshellarg($file), $source);

                    throw new \Exception(
                        'snapshot-export-to-template did not produce ' . $file . ' on ' . $source->name
                        . '. ' . $this->cmdOutput($result) . ' — check free space on the NFS share.'
                    );
                }

                $warm['export_done'] = true;
                $options['warm']     = $warm;
                $this->save($migration, $options);
            }

            // ── 3. Import on the target ───────────────────────────────────────────────────────────
            LocalDiskMigrationService::mountNfs($nfsShare, $mountPoint, $target);
            $mountedOn[] = $target;

            if (LocalDiskMigrationService::remoteFileSize($file, $target) === null) {
                throw new \Exception('Export file ' . $file . ' is not visible on ' . $target->name
                    . ' — check that both hosts mount the same share (' . $nfsShare . ').');
            }

            $this->updateStep($migration, 'warm-seed', 50, 'Importing seed on ' . $target->name);

            // No --preserve: the imported VM gets its OWN uuid. With --preserve it kept the source VM's uuid, which made
            // the import fail when an old copy of that VM was still on the target ("would create a duplicate vm") and
            // left two DB rows with one hypervisor_uuid (one VM's delete or scan hit the other). The VIFs are
            // recreated with the source MACs in recreateVmOnTarget(), so MAC preservation is not needed here.
            $result = LocalDiskMigrationService::performCommand(
                'xe vm-import filename=' . escapeshellarg($file)
                . ' sr-uuid=' . escapeshellarg($targetSv->hypervisor_uuid),
                $target
            );

            $targetVmUuid = $this->lastLine($result['output'] ?? '');

            if (!$this->isUuid($targetVmUuid)) {
                throw new \Exception('vm-import did not return a valid UUID. ' . $this->cmdOutput($result)
                    . ' — re-run seed to retry the import (the export file is kept on the share).');
            }

            // A snapshot export imports as a template. Turn it into a VM and give it the source VM's name.
            LocalDiskMigrationService::performCommand(
                'xe vm-param-set uuid=' . escapeshellarg($targetVmUuid) . ' is-a-template=false', $target
            );
            // Until the cutover the target VM is a halted shadow of the source: mig-target-<name> keeps it apart from
            // the live VM of the same name. recreateVmOnTarget() gives it its real name back.
            $this->setVmName($targetVmUuid, self::TARGET_PREFIX . $this->vmName($options, $vm), $target);

            LocalDiskMigrationService::performCommand('rm -f ' . escapeshellarg($file), $target);

            $options['target_vm_uuid'] = $targetVmUuid;
            $this->save($migration, $options);
        } finally {
            foreach ($mountedOn as $host) {
                LocalDiskMigrationService::performCommand(LocalDiskMigrationService::nfsUnmountCommand($mountPoint), $host);
            }
        }

        // ── 4. Map source VDI → base snapshot VDI → target VDI per disk (by VBD userdevice) ─────
        $this->updateStep($migration, 'warm-seed', 80, 'Mapping disks');

        $this->base->rescanTargetSr($migration);      // writes options.vdi_uuid_map (source VDI → target VDI)

        $migration->refresh();
        $options = $this->options($migration);

        $snapByDevice   = $this->vdisByDevice($warm['seed_snapshot_uuid'], $source);
        $targetByDevice = $this->vdisByDevice($targetVmUuid, $target);

        $disks = [];

        foreach ($options['source_metadata']['disks'] as $disk) {
            $dev = trim($disk['vbd_userdevice'] ?? '');

            if ($dev === '' || !isset($snapByDevice[$dev], $targetByDevice[$dev])) {
                // Say WHICH side lacks the disk and what was found, so the failure can be diagnosed without guessing.
                throw new \Exception('Disk with VBD device "' . $dev . '" (VDI ' . $disk['vdi_uuid'] . ') is missing on '
                    . (!isset($snapByDevice[$dev]) ? 'the seed snapshot ' . $warm['seed_snapshot_uuid'] : '')
                    . (!isset($snapByDevice[$dev]) && !isset($targetByDevice[$dev]) ? ' and on ' : '')
                    . (!isset($targetByDevice[$dev]) ? 'the target VM ' . $targetVmUuid : '')
                    . '. Devices found — snapshot: ' . json_encode($snapByDevice)
                    . ', target: ' . json_encode($targetByDevice) . '.');
            }

            $disks[$dev] = [
                'source_vdi' => $disk['vdi_uuid'],
                'base_vdi'   => $snapByDevice[$dev],
                'target_vdi' => $targetByDevice[$dev],
            ];
        }

        $warm['disks']          = $disks;
        $warm['phase']          = 'seeded';
        $warm['rounds']         = 0;
        $warm['seeded_at']      = now()->toIso8601String();
        $warm['export_done']    = false;
        $options['warm']        = $warm;
        $this->save($migration, $options);

        $this->updateStep($migration, 'warm-seeded', 85,
            'Seeded: target VM ' . $targetVmUuid . ' (halted), ' . count($disks) . ' disk(s). Source VM still running.');

        Log::info('[WarmLocalDiskMigrationService]' . LocalDiskMigrationService::logTag() . ' ' . __FUNCTION__ . ' | seeded target VM ' . $targetVmUuid);
    }

    /**
     * One delta round: snapshot, export only the changed blocks since the base, apply them onto the target
     * VDIs, replace the base. Safe to repeat. With $final = true (VM already halted) it is the cutover sync.
     *
     * @return array{bytes:int,seconds:int,rounds:int}
     */
    public function syncRound(VirtualMachineMigrations $migration, bool $final = false): array
    {
        $migration->refresh();
        $options = $this->options($migration);
        $warm    = $options['warm'] ?? [];

        if (($warm['phase'] ?? '') !== 'seeded') {
            throw new \Exception('Migration is not seeded (phase: ' . ($warm['phase'] ?? 'none') . '). Run seed first.');
        }

        [$source, $target, $vm] = $this->resolve($migration);
        $nfsShare   = $this->nfsShare($options);
        $mountPoint = $this->mountPoint($migration);
        $round      = ((int) ($warm['rounds'] ?? 0)) + 1;
        $startedAt  = time();

        if ($final) {
            $power = trim(LocalDiskMigrationService::performCommand(
                'xe vm-param-get uuid=' . escapeshellarg($vm->hypervisor_uuid) . ' param-name=power-state', $source
            )['output'] ?? '');

            if ($power !== 'halted') {
                throw new \Exception('Final sync requires the source VM to be halted (power-state: ' . $power . ').');
            }
        }

        $this->updateStep($migration, $final ? 'warm-final-sync' : 'warm-sync', $final ? 50 : 86,
            ($final ? 'Final' : 'Round ' . $round) . ' delta: snapshotting source VM');

        $newSnap  = $this->snapshotVm($vm->hypervisor_uuid, 'warm-' . $migration->uuid . '-r' . $round, $source);
        $newByDev = $this->vdisByDevice($newSnap, $source);

        $totalBytes = 0;
        $mounted    = [];

        try {
            LocalDiskMigrationService::mountNfs($nfsShare, $mountPoint, $source);
            $mounted[] = $source;
            LocalDiskMigrationService::mountNfs($nfsShare, $mountPoint, $target);
            $mounted[] = $target;

            foreach ($warm['disks'] as $dev => $disk) {
                if (empty($newByDev[$dev])) {
                    throw new \Exception('New snapshot has no disk for device ' . $dev . '.');
                }

                $file = $mountPoint . '/' . $migration->uuid . '.dev' . $dev . '.diff.vhd';

                // Only blocks that changed between the base snapshot and the new snapshot.
                $result = LocalDiskMigrationService::performCommand(
                    'xe vdi-export uuid=' . escapeshellarg($newByDev[$dev])
                    . ' base=' . escapeshellarg($disk['base_vdi'])
                    . ' format=vhd filename=' . escapeshellarg($file),
                    $source
                );

                $size = LocalDiskMigrationService::remoteFileSize($file, $source);

                if ($size === null) {
                    throw new \Exception('vdi-export (delta) produced no file for device ' . $dev . '. ' . $this->cmdOutput($result));
                }

                $totalBytes += $size;
                $this->updateStep($migration, $final ? 'warm-final-sync' : 'warm-sync', $final ? 60 : 87,
                    'Applying ' . round($size / 1048576, 1) . ' MB delta to device ' . $dev);

                // Apply the delta onto the EXISTING target VDI (unverified assumption #1 in the class doc).
                $result = LocalDiskMigrationService::performCommand(
                    'xe vdi-import uuid=' . escapeshellarg($disk['target_vdi']) . ' format=vhd filename=' . escapeshellarg($file),
                    $target
                );

                LocalDiskMigrationService::performCommand('rm -f ' . escapeshellarg($file), $source);

                if (!empty($result['error'])) {
                    throw new \Exception('vdi-import (delta) failed for device ' . $dev . ': ' . trim($result['error']));
                }
            }
        } catch (\Throwable $e) {
            // Keep the old base. Re-applying a later diff from the old base over a half-applied round is
            // safe: the new diff is a superset of the blocks that were already written.
            $this->destroySnapshotVm($newSnap, $source);
            throw $e;
        } finally {
            foreach ($mounted as $host) {
                LocalDiskMigrationService::performCommand(LocalDiskMigrationService::nfsUnmountCommand($mountPoint), $host);
            }
        }

        // The round is complete: the new snapshot becomes the base, the old one is no longer needed.
        $oldBase = $warm['base_snapshot_uuid'] ?? null;

        foreach ($warm['disks'] as $dev => &$disk) {
            $disk['base_vdi'] = $newByDev[$dev];
        }
        unset($disk);

        $warm['base_snapshot_uuid'] = $newSnap;
        $warm['seed_snapshot_uuid'] = $newSnap;
        $warm['rounds']             = $round;
        $warm['last_sync_at']       = now()->toIso8601String();
        $warm['last_sync_bytes']    = $totalBytes;

        if ($final) {
            $warm['final_sync_done'] = true;
        }

        $options['warm'] = $warm;
        $this->save($migration, $options);

        if ($oldBase && $oldBase !== $newSnap) {
            $this->destroySnapshotVm($oldBase, $source);
        }

        $seconds = time() - $startedAt;

        $this->updateStep($migration, $final ? 'warm-final-sync' : 'warm-sync', $final ? 70 : 88,
            ($final ? 'Final' : 'Round ' . $round) . ' delta applied: ' . round($totalBytes / 1048576, 1) . ' MB in ' . $seconds . 's');

        return ['bytes' => $totalBytes, 'seconds' => $seconds, 'rounds' => $round];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PHASE 2 — CUTOVER
    // ─────────────────────────────────────────────────────────────────────────

    /** Clean shutdown of the source VM. Marks the start of the downtime window. */
    public function shutdownSourceVm(VirtualMachineMigrations $migration): void
    {
        $this->requireSeeded($migration);

        $migration->refresh();
        $options = $this->options($migration);

        if (empty($options['warm']['cutover_started_at'])) {
            $options['warm']['cutover_started_at'] = now()->toIso8601String();
            $this->save($migration, $options);
        }

        $this->base->shutdownSourceVm($migration);

        // The source is halted now and will not be the live VM any more: mark it. It is NOT renamed during the
        // pre-seed, because the platform addresses a running VM's CD drive by its name-label.
        [$source, , $vm] = $this->resolve($migration);
        $name            = $this->vmName($this->options($migration), $vm);

        $this->setVmName($vm->hypervisor_uuid, self::SOURCE_PREFIX . $name, $source);
    }

    public function finalSync(VirtualMachineMigrations $migration): array
    {
        return $this->syncRound($migration, true);
    }

    /** Creates the VIFs on the target networks (source MACs preserved, like the cold flow). */
    public function recreateVmOnTarget(VirtualMachineMigrations $migration): string
    {
        $this->requireFinalSync($migration);
        $migration->refresh();

        $targetVmUuid = $this->base->recreateVmOnTarget($migration, $this->options($migration)['vdi_uuid_map'] ?? []);

        // The target becomes the live VM: drop the mig-target- prefix before the DB records and the config ISO
        // (both read the name-label) are built.
        [, $target, $vm] = $this->resolve($migration);
        $this->setVmName($targetVmUuid, $this->vmName($this->options($migration), $vm), $target);

        return $targetVmUuid;
    }

    public function postMigrationValidation(VirtualMachineMigrations $migration): array
    {
        $this->requireFinalSync($migration);

        return $this->base->postMigrationValidation($migration);
    }

    public function syncDatabaseRecords(VirtualMachineMigrations $migration): void
    {
        $this->requireFinalSync($migration);
        $this->base->syncDatabaseRecords($migration);
    }

    public function startVmOnTarget(VirtualMachineMigrations $migration): void
    {
        $this->requireFinalSync($migration);
        $this->base->startVmOnTarget($migration);

        $migration->refresh();
        $options = $this->options($migration);

        $options['warm']['cutover_finished_at'] = now()->toIso8601String();
        $this->save($migration, $options);

        if (!empty($options['warm']['cutover_started_at'])) {
            $seconds = now()->diffInSeconds(\Carbon\Carbon::parse($options['warm']['cutover_started_at']));
            Log::info('[WarmLocalDiskMigrationService]' . LocalDiskMigrationService::logTag() . ' ' . __FUNCTION__ . ' | downtime window: ' . $seconds . 's');
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // AFTER
    // ─────────────────────────────────────────────────────────────────────────

    /** Drop the source snapshots once the VM is confirmed healthy on the target. The source VM stays halted. */
    public function cleanup(VirtualMachineMigrations $migration): void
    {
        $migration->refresh();
        $options = $this->options($migration);
        $warm    = $options['warm'] ?? [];

        if (empty($warm['final_sync_done'])) {
            throw new \Exception('Cutover has not happened — use abort to discard a pre-seed instead.');
        }

        [$source] = $this->resolve($migration);

        foreach (array_unique(array_filter([$warm['base_snapshot_uuid'] ?? null, $warm['seed_snapshot_uuid'] ?? null])) as $snap) {
            $this->destroySnapshotVm($snap, $source);
        }

        $warm['base_snapshot_uuid'] = null;
        $warm['seed_snapshot_uuid'] = null;
        $warm['phase']              = 'done';
        $options['warm']            = $warm;
        $this->save($migration, $options);

        $this->updateStep($migration, 'warm-cleanup', 100, 'Source snapshots removed');
    }

    /** Discard a pre-seed before the cutover: removes the target VM (and its disks) and the source snapshots. */
    public function abort(VirtualMachineMigrations $migration): void
    {
        $migration->refresh();
        $options = $this->options($migration);
        $warm    = $options['warm'] ?? [];

        if (!empty($options['target_vm_id'])) {
            throw new \Exception('Database records were already synced to the target — abort is no longer safe.');
        }

        [$source, $target] = $this->resolve($migration);

        if (!empty($options['target_vm_uuid'])) {
            LocalDiskMigrationService::performCommand(
                'xe vm-uninstall uuid=' . escapeshellarg($options['target_vm_uuid']) . ' force=true', $target
            );
        }

        foreach (array_unique(array_filter([$warm['base_snapshot_uuid'] ?? null, $warm['seed_snapshot_uuid'] ?? null])) as $snap) {
            $this->destroySnapshotVm($snap, $source);
        }

        // A cutover that got as far as the shutdown renamed the source: restore its real name.
        [, , $vmRow] = $this->resolve($migration);
        $this->setVmName($vmRow->hypervisor_uuid, $this->vmName($options, $vmRow), $source);

        unset($options['warm'], $options['target_vm_uuid'], $options['vdi_uuid_map']);
        $this->save($migration, $options);

        $migration->updateQuietly(['status' => 'failed', 'error_message' => 'Warm migration aborted before cutover']);
        $this->updateStep($migration, 'warm-aborted', 0, 'Target VM and source snapshots removed');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ORCHESTRATORS (fully automatic)
    // ─────────────────────────────────────────────────────────────────────────

    /** pre-flight + metadata + seed + $rounds delta rounds. Source VM keeps running. */
    public function preSeed(VirtualMachineMigrations $migration, int $rounds = 0): void
    {
        try {
            $this->preFlightChecks($migration);
            $this->collectSourceMetadata($migration);
            $this->seed($migration);

            for ($i = 0; $i < $rounds; $i++) {
                $this->syncRound($migration);
            }
        } catch (\Throwable $e) {
            $this->fail($migration, $e);
            throw $e;
        }
    }

    /** shutdown + final delta + recreate VIFs + validate + DB sync + start. The only downtime. */
    public function cutover(VirtualMachineMigrations $migration): void
    {
        try {
            $this->shutdownSourceVm($migration);
            $this->finalSync($migration);
            $this->recreateVmOnTarget($migration);

            $summary = $this->postMigrationValidation($migration);

            if (!$summary['is_valid']) {
                throw new \Exception('Post-migration validation failed: ' . json_encode($summary['checks'])
                    . ' — the source VM is halted but intact; start it again to roll back.');
            }

            $this->syncDatabaseRecords($migration);
            $this->startVmOnTarget($migration);
        } catch (\Throwable $e) {
            $this->fail($migration, $e);
            throw $e;
        }
    }

    public function run(VirtualMachineMigrations $migration, int $rounds = 0): void
    {
        $this->preSeed($migration, $rounds);
        $this->cutover($migration);
    }

    public function state(VirtualMachineMigrations $migration): array
    {
        $migration->refresh();

        return $this->options($migration)['warm'] ?? [];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    private function requireSeeded(VirtualMachineMigrations $migration): void
    {
        $migration->refresh();

        if (($this->options($migration)['warm']['phase'] ?? '') !== 'seeded') {
            throw new \Exception('Migration is not seeded. Run the seed step first.');
        }
    }

    private function requireFinalSync(VirtualMachineMigrations $migration): void
    {
        $migration->refresh();

        if (empty($this->options($migration)['warm']['final_sync_done'])) {
            throw new \Exception('The final delta has not been applied. Run shutdown and final-sync first.');
        }
    }

    private function fail(VirtualMachineMigrations $migration, \Throwable $e): void
    {
        Log::error('[WarmLocalDiskMigrationService] Migration ' . $migration->uuid . ' failed at step "'
            . $migration->current_step . '": ' . $e->getMessage());

        $migration->updateQuietly(['status' => 'failed', 'error_message' => $e->getMessage()]);
    }

    /** @return array{0:ComputeMembers,1:ComputeMembers,2:VirtualMachines,3:StorageVolumes} */
    private function resolve(VirtualMachineMigrations $migration): array
    {
        LocalDiskMigrationService::tagLogs($migration->uuid);

        $source = ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $migration->source_iaas_compute_member_id)->firstOrFail();

        $target = ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $migration->target_iaas_compute_member_id)->firstOrFail();

        $vm = VirtualMachines::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $migration->iaas_virtual_machine_id)->firstOrFail();

        $targetSv = StorageVolumes::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $migration->target_iaas_storage_volume_id)->firstOrFail();

        return [$source, $target, $vm, $targetSv];
    }

    private function options(VirtualMachineMigrations $migration): array
    {
        LocalDiskMigrationService::tagLogs($migration->uuid);

        return is_array($migration->options)
            ? $migration->options
            : (json_decode($migration->options, true) ?? []);
    }

    private function save(VirtualMachineMigrations $migration, array $options): void
    {
        $migration->updateQuietly(['options' => json_encode($options)]);
    }

    private function nfsShare(array $options): string
    {
        $share = $options['nfs_share'] ?? config('iaas.migration.nfs_share');

        if (empty($share) || !str_contains($share, ':')) {
            throw new \Exception('No NFS share configured. Pass --nfs-share=<server>:/<path> or set IAAS_MIGRATION_NFS_SHARE.');
        }

        return $share;
    }

    private function mountPoint(VirtualMachineMigrations $migration): string
    {
        return '/mnt/migration-' . $migration->uuid;
    }

    /** Disk-only snapshot of a VM (works running or halted). Returns the snapshot VM UUID. */
    private function snapshotVm(string $vmUuid, string $name, ComputeMembers $host): string
    {
        $result = LocalDiskMigrationService::performCommand(
            'xe vm-snapshot uuid=' . escapeshellarg($vmUuid) . ' new-name-label=' . escapeshellarg($name), $host
        );

        $uuid = $this->lastLine($result['output'] ?? '');

        if (!$this->isUuid($uuid)) {
            throw new \Exception('vm-snapshot did not return a valid UUID on ' . $host->name . '. ' . $this->cmdOutput($result));
        }

        Log::info('[WarmLocalDiskMigrationService]' . LocalDiskMigrationService::logTag() . ' snapshot ' . $uuid . ' of VM ' . $vmUuid . ' on ' . $host->name);

        return $uuid;
    }

    /** Best effort: a leftover snapshot must not turn a successful step into a failure. */
    private function destroySnapshotVm(string $snapUuid, ComputeMembers $host): void
    {
        // A snapshot is not a "VM" to xe: vm-uninstall answers "No matching VMs found" for it (seen on
        // XenServer 8.2, same as vm-disk-list). snapshot-uninstall removes the snapshot and its disks.
        $result = LocalDiskMigrationService::performCommand(
            'xe snapshot-uninstall uuid=' . escapeshellarg($snapUuid) . ' force=true', $host
        );

        if (!empty($result['error'])) {
            Log::warning('[WarmLocalDiskMigrationService]' . LocalDiskMigrationService::logTag() . ' could not remove snapshot ' . $snapUuid . ' on '
                . $host->name . ': ' . trim($result['error']));
        }
    }

    /**
     * VBD userdevice → VDI uuid of the real disks (CD drives skipped) of a VM or snapshot VM.
     *
     * Uses vbd-list, not vm-disk-list: vm-disk-list answers "No matching VMs found" for a snapshot VM
     * (seen on XenServer 8.2), while vbd-list works for both.
     */
    private function vdisByDevice(string $vmUuid, ComputeMembers $host): array
    {
        $result = LocalDiskMigrationService::performCommand(
            'xe vbd-list vm-uuid=' . escapeshellarg($vmUuid) . ' params=uuid,userdevice,type,vdi-uuid', $host
        );

        $map = [];

        foreach (AbstractXenService::parseListResult($result['output'] ?? '') as $vbd) {
            $dev = trim($vbd['userdevice'] ?? '');
            $vdi = trim($vbd['vdi-uuid'] ?? '');

            if (strcasecmp(trim($vbd['type'] ?? ''), 'Disk') !== 0 || $dev === '' || !$this->isUuid($vdi)) {
                continue;
            }

            $map[$dev] = $vdi;
        }

        return $map;
    }

    /** The VM's real name (the metadata is taken before any prefix is applied). */
    private function vmName(array $options, VirtualMachines $vm): string
    {
        return $options['source_metadata']['vm']['name_label'] ?? $vm->name;
    }

    /** Idempotent; a failure is logged only, because a name is cosmetic compared to the data. */
    private function setVmName(string $vmUuid, string $name, ComputeMembers $host): void
    {
        $result = LocalDiskMigrationService::performCommand(
            'xe vm-param-set uuid=' . escapeshellarg($vmUuid) . ' name-label=' . escapeshellarg($name), $host
        );

        if (!empty($result['error'])) {
            Log::warning('[WarmLocalDiskMigrationService]' . LocalDiskMigrationService::logTag() . ' could not rename VM ' . $vmUuid . ' to ' . $name . ': ' . trim($result['error']));
        }
    }

    private function lastLine(string $output): string
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($output));

        return trim((string) end($lines));
    }

    private function isUuid(string $value): bool
    {
        return (bool) preg_match('/^[0-9a-f-]{36}$/i', $value);
    }

    private function cmdOutput(array $result): string
    {
        return 'Output: ' . trim($result['output'] ?? '') . (!empty($result['error']) ? ' | Error: ' . trim($result['error']) : '');
    }

    private function updateStep(VirtualMachineMigrations $migration, string $step, int $progress, string $message): void
    {
        LocalDiskMigrationService::tagLogs($migration->uuid);

        $migration->updateQuietly(['current_step' => $step, 'progress' => $progress, 'step_message' => $message]);

        Log::info('[WarmLocalDiskMigrationService]' . LocalDiskMigrationService::logTag() . ' [' . $step . '] ' . $message);
    }
}
