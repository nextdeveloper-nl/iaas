<?php

namespace NextDeveloper\IAAS\Services\Hypervisors;

use NextDeveloper\Commons\Database\GlobalScopes\LimitScope;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Database\Models\ComputeMemberStorageVolumes;
use NextDeveloper\IAAS\Database\Models\ComputePools;
use NextDeveloper\IAAS\Database\Models\StorageVolumes;
use NextDeveloper\IAAS\Database\Models\VirtualDiskImages;
use NextDeveloper\IAAS\Database\Models\VirtualMachineMigrations;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAAS\Services\ComputeMembersService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\WarmMigrationPlanService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use Illuminate\Support\Facades\Schema;

/**
 * Decides which VM of an evacuated compute member goes to which other compute member.
 *
 * Two steps, both used by the admin flow "find the plan -> review / edit -> approve":
 *
 *   plan()     read only. Walks the VMs of the source host and puts each one on a host of the same cloud node.
 *              Nothing is saved, the result is only a proposal that the admin can change.
 *   approve()  takes the (possibly edited) list of vm -> target pairs, checks it again as a whole and creates one
 *              pending warm VirtualMachineMigrations record per pair (through WarmMigrationPlanService::approve).
 *              It does NOT start any copy; the admin starts the migrations afterwards.
 *
 * The per VM storage / network mapping and the feasibility of one VM on one host stay in
 * EvacuationService::proposePlan. This class adds what that one cannot know: the capacity that earlier VMs of the
 * same run already took on a host (passed to proposePlan as the 'reserved' option).
 *
 * Strategies:
 *   spread  keep the free RAM of the targets as even as possible (the host with the most free RAM after the move wins)
 *   pack    fill the busiest host that still fits (same idea as UtilizeComputeMembers), keeps other hosts idle
 */
class EvacuationPlacementService
{
    public const STRATEGY_SPREAD = 'spread';

    public const STRATEGY_PACK = 'pack';

    /** Percent of the RAM of every target that is never given away, so a host is not filled to the last MB. */
    public const DEFAULT_RAM_RESERVE_PCT = 10;

    /** XenServer names the control domain (dom0) of every host like this; it is the host itself, not a guest. */
    public const CONTROL_DOMAIN_PREFIX = 'Control domain on host';

    /** Hosts that go through the full proposePlan check per VM and pass. The ranking decides which ones. */
    private const MAX_HOSTS_CHECKED_PER_VM = 6;

    // ─────────────────────────────────────────────────────────────────────────
    // PLAN (read only)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @param array $options strategy (spread|pack), target_ids (optional compute member uuids; empty = every host of
     *                       the cloud node), ram_reserve_pct, max_vms_per_host (optional). Without it, spread uses a
     *                       soft cap (about an even share; a VM that fits nowhere under the cap is placed without it,
     *                       with a warning), pack uses none. With it, the cap is hard.
     */
    public static function plan(ComputeMembers $source, array $options = []): array
    {
        $strategy   = self::strategy($options);
        $reservePct = self::reservePct($options);

        // Operator + cloud node gate on the host itself, before anything is read, also when it has no VM. The
        // candidates are in the same cloud node, so this covers them too.
        WarmMigrationPlanService::authorizeComputeMember($source);

        // The control domain (dom0) is the host itself: it cannot be migrated and is not part of the plan.
        [$vms, $excluded] = self::vmsOf($source);

        $ledger = self::buildLedger($source, $options['target_ids'] ?? [], $reservePct);

        // Hardest first: VMs with local disks have fewer hosts they can go to, then the biggest RAM first.
        $items = $vms->map(fn (VirtualMachines $vm) => [
            'vm'      => $vm,
            'options' => WarmMigrationPlanService::localDiskStorageOptions($vm),
        ])->sort(function ($a, $b) {
            $localA = !empty($a['options']) ? 1 : 0;
            $localB = !empty($b['options']) ? 1 : 0;

            return [$localB, $b['vm']->ram, $a['vm']->id] <=> [$localA, $a['vm']->ram, $b['vm']->id];
        })->values();

        $assignments  = [];
        $unplaceable  = [];

        // Per host cap. Explicit = hard. Default for spread = soft: about an even share over the hosts that have
        // room for an average VM. Pack has no default cap.
        $explicitCap = isset($options['max_vms_per_host']) ? max(1, (int) $options['max_vms_per_host']) : null;
        $cap         = $explicitCap;

        if ($cap === null && $strategy === self::STRATEGY_SPREAD && $vms->isNotEmpty()) {
            $avgRamGb = $vms->avg('ram') / 1024;
            $roomy    = collect($ledger)->filter(fn ($e) => $e['free_ram_gb'] >= $avgRamGb)->count();
            $cap      = (int) ceil($vms->count() / max(1, $roomy));
        }

        foreach ($items as $item) {
            $result = self::place($item['vm'], $item['options'], $ledger, $strategy, null, $cap);

            // Soft cap: nothing fit under it, so try again without it.
            if (!$result['plan'] && $cap !== null && $explicitCap === null) {
                $result = self::place($item['vm'], $item['options'], $ledger, $strategy, null, null);

                if ($result['plan']) {
                    $result['plan']['warnings'][] = 'Placed above the even-share cap of ' . $cap . ' VMs per host: no other host could take it.';
                }
            }

            if ($result['plan']) {
                $assignments[] = self::assignmentRow($item['vm'], $item['options'], $result['target'], $result['plan']);
            } else {
                $unplaceable[] = [
                    'vm'      => self::vmRow($item['vm'], $item['options']),
                    'reasons' => $result['reasons'],
                ];
            }
        }

        return [
            'source_compute_member' => ['id' => $source->uuid, 'name' => $source->name],
            'strategy'              => $strategy,
            'ram_reserve_pct'       => $reservePct,
            'is_complete'           => empty($unplaceable) && !$vms->isEmpty(),
            'vm_count'              => $vms->count(),
            'max_vms_per_host'      => $cap,
            'cap_is_hard'           => $explicitCap !== null,
            'excluded'              => $excluded,
            'assignments'           => $assignments,
            'unplaceable'           => $unplaceable,
            'hosts'                 => self::hostsSummary($ledger),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // APPROVE (creates the pending migration records)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Checks an edited plan without saving anything: the dry run of approve().
     *
     * Use it after every edit (a VM moved to another host, a VM dropped) to see what would happen. Every row is
     * answered on its own (its storage / network mapping, or why it does not fit), and the whole list is checked
     * together on one ledger, so a host that cannot hold all the VMs sent to it shows up as a problem on the rows
     * that no longer fit. Hosts after the edit are listed too.
     *
     * @param array $pairs   [ ['vm_id' => uuid, 'target_compute_member_id' => uuid], ... ]
     * @param array $options ram_reserve_pct
     * @return array is_valid, rows[] (vm, target, ok, problems, storage_mapping, network_mapping, warnings), hosts[]
     */
    public static function validate(array $pairs, array $options = []): array
    {
        return self::check($pairs, $options)['report'];
    }

    /**
     * Validates the whole (edited) plan, then creates the pending warm migrations.
     *
     * Same check as validate(); an invalid plan is refused as a whole, before anything is written. Only the VM id and
     * the target id of each pair are read from the caller; mappings are computed again (WarmMigrationPlanService::approve
     * does the same) because the stored plan is later acted on by the migration service.
     *
     * @param array $pairs   [ ['vm_id' => uuid, 'target_compute_member_id' => uuid], ... ]
     * @param array $options ram_reserve_pct, rounds, cutover_at (passed to the warm approve)
     * @return array ['created' => [...], 'skipped' => [...]]
     * @throws \InvalidArgumentException when the plan as a whole does not fit
     */
    public static function approve(array $pairs, array $options = []): array
    {
        $check = self::check($pairs, $options);

        if (!$check['report']['is_valid']) {
            $problems = [];

            foreach ($check['report']['rows'] as $row) {
                foreach ($row['problems'] as $problem) {
                    $problems[] = ($row['vm']['name'] ?? $row['vm']['id']) . ' -> ' . ($row['target']['name'] ?? $row['target']['id']) . ': ' . $problem;
                }
            }

            throw new \InvalidArgumentException('The plan does not fit: ' . implode(' || ', $problems));
        }

        // Create the pending warm migrations. Nothing is started here.
        $created = [];
        $skipped = [];

        foreach ($check['resolved'] as $row) {
            try {
                $migration = WarmMigrationPlanService::approve(array_filter([
                    'vm_id'                    => $row['vm']->uuid,
                    'target_compute_member_id' => $row['target']->uuid,
                    'rounds'                   => $options['rounds'] ?? null,
                    'cutover_at'               => $options['cutover_at'] ?? null,
                ], fn ($v) => $v !== null));

                $created[] = [
                    'migration_id' => $migration->uuid,
                    'vm_id'        => $row['vm']->uuid,
                    'vm_name'      => $row['vm']->name,
                    'target'       => $row['target']->name,
                ];
            } catch (\Throwable $e) {
                //  e.g. the VM already has an unfinished migration; the rest of the plan is still created.
                $skipped[] = [
                    'vm_id'   => $row['vm']->uuid,
                    'vm_name' => $row['vm']->name,
                    'reason'  => $e->getMessage(),
                ];
            }
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * The shared check of validate() and approve().
     *
     * @return array ['report' => the validate() answer, 'resolved' => [['vm' =>, 'target' =>], ...] of the rows that resolved]
     */
    private static function check(array $pairs, array $options): array
    {
        if (empty($pairs)) {
            throw new \InvalidArgumentException('The plan has no VM.');
        }

        $reservePct = self::reservePct($options);

        // 1. Resolve every row on its own. A problem in one row does not stop the others from being checked.
        $rows     = [];
        $resolved = [];
        $seen     = [];

        foreach ($pairs as $pair) {
            $vmUuid     = $pair['vm_id'] ?? null;
            $targetUuid = $pair['target_compute_member_id'] ?? null;
            $row        = ['vm' => ['id' => $vmUuid], 'target' => ['id' => $targetUuid], 'ok' => false, 'problems' => []];

            try {
                if (!$vmUuid || !$targetUuid) {
                    throw new \InvalidArgumentException('The row needs vm_id and target_compute_member_id.');
                }

                if (isset($seen[$vmUuid])) {
                    throw new \InvalidArgumentException('The VM is in the plan more than once.');
                }

                $seen[$vmUuid] = true;

                $vm     = VirtualMachines::withoutGlobalScope(AuthorizationScope::class)
                    ->withoutGlobalScope(LimitScope::class)->where('uuid', $vmUuid)->whereNull('deleted_at')->first();
                $target = ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
                    ->withoutGlobalScope(LimitScope::class)->where('uuid', $targetUuid)->whereNull('deleted_at')->first();

                if (!$vm || !$target) {
                    throw new \InvalidArgumentException(!$vm ? 'VM not found.' : 'Target compute member not found.');
                }

                // Operator + cloud node gate first, before names or any other detail of the records are put in the
                // answer. A failure is not a row problem: it stops the whole call.
                WarmMigrationPlanService::authorizePlan($vm, $target);

                $row['vm']     = ['id' => $vm->uuid, 'name' => $vm->name];
                $row['target'] = ['id' => $target->uuid, 'name' => $target->name];

                if (self::isControlDomain($vm)) {
                    throw new \InvalidArgumentException('This is the control domain of its host and cannot be migrated.');
                }

                if (self::isMigratedOut($vm)) {
                    throw new \InvalidArgumentException('This VM was already migrated away; this is only its old record.');
                }

                if ((int) $target->id === (int) $vm->iaas_compute_member_id) {
                    throw new \InvalidArgumentException('The VM is already on this host.');
                }

                $resolved[] = ['vm' => $vm, 'target' => $target, 'index' => count($rows)];
            } catch (\NextDeveloper\Commons\Exceptions\NotAllowedException $e) {
                throw $e;
            } catch (\InvalidArgumentException $e) {
                $row['problems'][] = $e->getMessage();
            }

            $rows[] = $row;
        }

        // 2. Check the resolved rows together on one ledger of the cloud node of the first VM's host.
        $hosts = [];

        if (!empty($resolved)) {
            $firstSource = ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
                ->withoutGlobalScope(LimitScope::class)
                ->where('id', $resolved[0]['vm']->iaas_compute_member_id)->firstOrFail();

            $targetUuids = collect($resolved)->map(fn ($r) => $r['target']->uuid)->unique()->values()->all();

            try {
                $ledger = self::buildLedger($firstSource, $targetUuids, $reservePct, false);

                foreach ($resolved as $r) {
                    $vmOptions = WarmMigrationPlanService::localDiskStorageOptions($r['vm']);
                    $result    = self::place($r['vm'], $vmOptions, $ledger, self::STRATEGY_SPREAD, $r['target']->id, null);

                    if ($result['plan']) {
                        $rows[$r['index']]['ok']              = true;
                        $rows[$r['index']]['storage_mapping'] = $result['plan']['storage_mapping'];
                        $rows[$r['index']]['network_mapping'] = $result['plan']['network_mapping'];
                        $rows[$r['index']]['warnings']        = $result['plan']['warnings'];
                    } else {
                        $rows[$r['index']]['problems'] = array_merge($rows[$r['index']]['problems'], $result['reasons']);
                    }
                }

                $hosts = self::hostsSummary($ledger);
            } catch (\InvalidArgumentException $e) {
                // A target that is not usable (other cloud node, down, in maintenance) fails every row sent to it.
                foreach ($resolved as $r) {
                    $rows[$r['index']]['problems'][] = $e->getMessage();
                }
            }
        }

        return [
            'report'   => [
                'is_valid' => collect($rows)->every(fn ($r) => $r['ok'] && empty($r['problems'])),
                'rows'     => $rows,
                'hosts'    => $hosts,
            ],
            'resolved' => $resolved,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PLACEMENT
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Finds a host for one VM and books its capacity on the ledger.
     *
     * @param int|null $onlyTargetId when set, only this host is tried (used to check an admin edit)
     * @return array ['plan' => proposePlan result|null, 'target' => ledger entry|null, 'reasons' => string[]]
     */
    private static function place(VirtualMachines $vm, array $storageOptions, array &$ledger, string $strategy, ?int $onlyTargetId, ?int $cap): array
    {
        $vmRamGb = $vm->ram / 1024;
        $reasons = [];
        $ranked  = [];

        // Disks of the VM, read once, for the cheap storage pre check below.
        $disks = self::forcedDisks($vm, $storageOptions);

        foreach ($ledger as $id => $entry) {
            if ($onlyTargetId !== null && $id !== $onlyTargetId) {
                continue;
            }

            if ($cap !== null && $entry['incoming'] >= $cap) {
                $reasons[] = $entry['member']->name . ': already has ' . $entry['incoming'] . ' VMs of this plan (cap ' . $cap . ')';
                continue;
            }

            $freeRam = $entry['member']->total_ram !== null ? $entry['free_ram_gb'] : null;

            if ($freeRam !== null && $vmRamGb > $freeRam) {
                $reasons[] = $entry['member']->name . ': not enough free RAM (need ' . round($vmRamGb, 1)
                    . ' GB, free ' . round($freeRam, 1) . ' GB after reserve)';
                continue;
            }

            if ($entry['cpu_headroom'] !== null && $vm->cpu > $entry['cpu_headroom']) {
                $reasons[] = $entry['member']->name . ': not enough CPU headroom (need ' . $vm->cpu
                    . ', free ' . $entry['cpu_headroom'] . ')';
                continue;
            }

            // Cheap storage check from the preloaded SR list; saves the many queries of proposePlan on hosts that
            // cannot take the disks anyway.
            if ($why = self::storageMisfit($disks, $entry)) {
                $reasons[] = $entry['member']->name . ': ' . $why;
                continue;
            }

            $totalRam = max(1, (float) $entry['member']->total_ram);
            $after    = ($entry['free_ram_gb'] - $vmRamGb) / $totalRam;

            // spread: most free RAM left wins. pack: least free RAM left (that still fits) wins.
            $ranked[] = ['id' => $id, 'score' => $strategy === self::STRATEGY_SPREAD ? -$after : $after, 'vms' => $entry['incoming']];
        }

        usort($ranked, fn ($a, $b) => [$a['score'], $a['vms'], $a['id']] <=> [$b['score'], $b['vms'], $b['id']]);

        $checked = 0;

        foreach ($ranked as $candidate) {
            // Only the best few hosts get the full (slow) check; the ranking already ordered them.
            if ($checked++ >= self::MAX_HOSTS_CHECKED_PER_VM) {
                break;
            }

            $entry = $ledger[$candidate['id']];

            // The real check: storage mapping, networks and feasibility, with what earlier VMs already reserved.
            $plan = EvacuationService::proposePlan($vm, $entry['member'], array_merge($storageOptions, [
                'reserved' => ['ram_gb' => $entry['reserved_ram_gb'], 'hdd_gb' => $entry['reserved_hdd_gb']],
            ]));

            if (!$plan['is_feasible']) {
                $reasons[] = $entry['member']->name . ': ' . implode(' ', $plan['warnings']);
                continue;
            }

            // Book it.
            $ledger[$candidate['id']]['free_ram_gb']     -= $vmRamGb;
            $ledger[$candidate['id']]['reserved_ram_gb'] += $vmRamGb;
            $ledger[$candidate['id']]['incoming']++;

            if ($ledger[$candidate['id']]['cpu_headroom'] !== null) {
                $ledger[$candidate['id']]['cpu_headroom'] -= (int) $vm->cpu;
            }

            foreach ($plan['storage_mapping'] as $map) {
                $volumeId = $map['target_storage_volume']['id'] ?? null;

                if ($volumeId) {
                    $ledger[$candidate['id']]['reserved_hdd_gb'][$volumeId] =
                        ($ledger[$candidate['id']]['reserved_hdd_gb'][$volumeId] ?? 0) + $map['disk']['size_gb'];
                }
            }

            return ['plan' => $plan, 'target' => $ledger[$candidate['id']], 'reasons' => []];
        }

        if (empty($reasons)) {
            $reasons[] = 'No candidate host.';
        }

        return ['plan' => null, 'target' => null, 'reasons' => $reasons];
    }

    /**
     * Capacity of every candidate host, in memory. free_ram is in GB, like ComputeMembers->free_ram.
     *
     * @param bool $excludeSource true (plan): the host being evacuated is not a candidate. approve passes false: the
     *                            targets are named there, and each pair is checked against its own VM's host
     */
    private static function buildLedger(ComputeMembers $source, array $targetUuids, int $reservePct, bool $excludeSource = true): array
    {
        $cloudNode = ComputeMembersService::getCloudNode($source);

        if (!$cloudNode) {
            throw new \InvalidArgumentException('The compute member has no cloud node, no target can be found.');
        }

        $poolIds = ComputePools::withoutGlobalScope(AuthorizationScope::class)
            ->withoutGlobalScope(LimitScope::class)
            ->where('iaas_cloud_node_id', $cloudNode->id)
            ->whereNull('deleted_at')
            ->pluck('id');

        $query = ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
            ->withoutGlobalScope(LimitScope::class)
            ->whereIn('iaas_compute_pool_id', $poolIds)
            ->where('is_alive', true)
            // A host in maintenance never receives VMs; NULL (unset) stays eligible, like UtilizeComputeMembers.
            ->where(function ($q) {
                $q->where('is_in_maintenance', false)->orWhereNull('is_in_maintenance');
            })
            ->whereNull('deleted_at');

        if ($excludeSource) {
            $query->where('id', '!=', $source->id);
        }

        if (!empty($targetUuids)) {
            $query->whereIn('uuid', $targetUuids);
        }

        $members = $query->orderBy('id')->get();

        // Named targets that are not usable (other cloud node, dead, in maintenance) are an error, not a silent skip.
        $missing = array_diff($targetUuids, $members->pluck('uuid')->all());

        if (!empty($missing)) {
            throw new \InvalidArgumentException(
                'These compute members are not usable targets in cloud node "' . $cloudNode->name . '" (unknown, other cloud node, down or in maintenance): '
                . implode(', ', $missing)
            );
        }

        // Storage volumes (SRs) of all candidate hosts, in two queries instead of two per host and VM.
        $links = ComputeMemberStorageVolumes::withoutGlobalScope(AuthorizationScope::class)
            ->withoutGlobalScope(LimitScope::class)
            ->whereIn('iaas_compute_member_id', $members->pluck('id'))
            ->whereNull('deleted_at')
            ->get(['iaas_compute_member_id', 'iaas_storage_volume_id']);

        $volumesById = StorageVolumes::withoutGlobalScope(AuthorizationScope::class)
            ->withoutGlobalScope(LimitScope::class)
            ->whereIn('id', $links->pluck('iaas_storage_volume_id')->unique())
            ->where('is_storage', true)
            ->whereNull('deleted_at')
            ->get()
            ->keyBy('id');

        $ledger = [];

        foreach ($members as $member) {
            $total   = (float) $member->total_ram;
            $reserve = round($total * $reservePct / 100, 2);

            // Overbooking: vCPU limit = physical cpu * ratio. Unknown values mean no CPU check.
            $cpuHeadroom = null;

            if ($member->total_cpu && $member->max_overbooking_ratio) {
                $cpuHeadroom = $member->total_cpu * $member->max_overbooking_ratio - (int) $member->used_cpu;
            }

            $ledger[$member->id] = [
                'member'          => $member,
                'free_ram_before' => (float) $member->free_ram,
                // The reserve is booked up front, so it is also subtracted inside proposePlan.
                'free_ram_gb'     => (float) $member->free_ram - $reserve,
                'reserved_ram_gb' => $reserve,
                'reserve_gb'      => $reserve,
                'reserved_hdd_gb' => [],
                'volumes'         => $links->where('iaas_compute_member_id', $member->id)
                    ->map(fn ($l) => $volumesById->get($l->iaas_storage_volume_id))
                    ->filter()
                    ->map(fn ($v) => ['id' => $v->id, 'type' => $v->disk_physical_type, 'free' => (float) $v->free_hdd])
                    ->values()->all(),
                'cpu_headroom'    => $cpuHeadroom,
                'incoming'        => 0,
                'vm_count'        => VirtualMachines::withoutGlobalScope(AuthorizationScope::class)
            ->withoutGlobalScope(LimitScope::class)
                    ->where('iaas_compute_member_id', $member->id)->whereNull('deleted_at')->count(),
            ];
        }

        if (empty($ledger)) {
            throw new \InvalidArgumentException('There is no usable target host in cloud node "' . $cloudNode->name . '".');
        }

        return $ledger;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // OUTPUT / HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    private static function hostsSummary(array $ledger): array
    {
        return collect($ledger)->map(fn ($e) => [
            'id'                => $e['member']->uuid,
            'name'              => $e['member']->name,
            'vm_count_before'   => $e['vm_count'],
            'incoming_vms'      => $e['incoming'],
            'free_ram_gb_before' => round($e['free_ram_before'], 1),
            // Without the headroom reserve: what is really left on the host after the plan.
            'free_ram_gb_after' => round($e['free_ram_gb'] + $e['reserve_gb'], 1),
            'total_ram_gb'      => $e['member']->total_ram,
        ])->values()->all();
    }

    /**
     * @return array [VMs to plan, rows of the VMs left out and why]
     *
     * Left out: the control domain (it is the host), VMs that were already migrated away (the migration keeps the old
     * VM record on the source host with status "migrated", it is no longer the live VM) and VMs that already have an
     * unfinished migration (approving them again would be refused anyway, and they would count twice on the targets).
     */
    private static function vmsOf(ComputeMembers $source): array
    {
        $all = VirtualMachines::withoutGlobalScope(AuthorizationScope::class)
            ->withoutGlobalScope(LimitScope::class)
            ->where('iaas_compute_member_id', $source->id)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get();

        // vm id => migration uuid, for the VMs that have a migration that is neither finished nor failed.
        $active = [];

        if ($all->isNotEmpty() && Schema::hasTable((new VirtualMachineMigrations())->getTable())) {
            $active = VirtualMachineMigrations::withoutGlobalScope(AuthorizationScope::class)
                ->withoutGlobalScope(LimitScope::class)
                ->whereIn('iaas_virtual_machine_id', $all->pluck('id'))
                ->whereNotIn('status', ['completed', 'failed', 'cancelled'])
                ->whereNull('deleted_at')
                ->pluck('uuid', 'iaas_virtual_machine_id')
                ->all();
        }

        $excluded = [];
        $planned  = collect();

        foreach ($all as $vm) {
            $reason = null;

            if (self::isControlDomain($vm)) {
                $reason = 'control domain of the host, not a guest';
            } elseif (self::isMigratedOut($vm)) {
                $reason = 'already migrated away; this is only the old record';
            } elseif (isset($active[$vm->id])) {
                $reason = 'already has an unfinished migration (' . $active[$vm->id] . ')';
            }

            if ($reason) {
                $excluded[] = ['id' => $vm->uuid, 'name' => $vm->name, 'reason' => $reason];
            } else {
                $planned->push($vm);
            }
        }

        return [$planned, $excluded];
    }

    /** The migration flags the old VM record: status "migrated" and features.migrated_out_at. */
    private static function isMigratedOut(VirtualMachines $vm): bool
    {
        $features = is_array($vm->features) ? $vm->features : (json_decode($vm->features ?? '{}', true) ?? []);

        return $vm->status === 'migrated' || !empty($features['migrated_out_at']);
    }

    private static function isControlDomain(VirtualMachines $vm): bool
    {
        return str_starts_with((string) $vm->name, self::CONTROL_DOMAIN_PREFIX);
    }

    /**
     * Disks of the VM whose target SR type is forced (local disks): [ ['size_gb' => int, 'type' => string], ... ].
     * Shared (NFS) disks are not listed, proposePlan places them freely.
     */
    private static function forcedDisks(VirtualMachines $vm, array $storageOptions): array
    {
        $forced = $storageOptions['disk_storage_type'] ?? [];

        if (empty($forced)) {
            return [];
        }

        $disks = VirtualDiskImages::withoutGlobalScope(AuthorizationScope::class)
            ->withoutGlobalScope(LimitScope::class)
            ->where('iaas_virtual_machine_id', $vm->id)
            ->where('is_cdrom', false)
            ->whereNull('deleted_at')
            ->get();

        $rows = [];

        foreach ($disks as $disk) {
            if (!isset($forced[$disk->uuid])) {
                continue;
            }

            // XenServer EXT SRs are stored as 'local' (same normalisation as proposePlan).
            $type   = $forced[$disk->uuid] === 'ext' ? 'local' : $forced[$disk->uuid];
            $rows[] = ['size_gb' => (int) ceil($disk->size / 1000 / 1000 / 1000), 'type' => $type];
        }

        return $rows;
    }

    /** Reason why the forced disks cannot go onto the SRs of this host (after what is reserved), or null. */
    private static function storageMisfit(array $disks, array $entry): ?string
    {
        $taken = [];

        foreach ($disks as $disk) {
            $found = null;

            foreach ($entry['volumes'] as $v) {
                $free = $v['free'] - ($entry['reserved_hdd_gb'][$v['id']] ?? 0) - ($taken[$v['id']] ?? 0);

                if ($v['type'] === $disk['type'] && $free >= $disk['size_gb']) {
                    $found = $v['id'];
                    break;
                }
            }

            if ($found === null) {
                return 'no "' . $disk['type'] . '" SR with ' . $disk['size_gb'] . ' GB free';
            }

            $taken[$found] = ($taken[$found] ?? 0) + $disk['size_gb'];
        }

        return null;
    }

    private static function vmRow(VirtualMachines $vm, array $storageOptions): array
    {
        return [
            'id'           => $vm->uuid,
            'name'         => $vm->name,
            'status'       => $vm->status,
            'cpu'          => $vm->cpu,
            'ram_gb'       => round($vm->ram / 1024, 2),
            'storage_kind' => empty($storageOptions) ? 'shared' : 'local',
            'account_id'   => $vm->iam_account_id,
        ];
    }

    private static function assignmentRow(VirtualMachines $vm, array $storageOptions, array $target, array $plan): array
    {
        return [
            'vm'              => self::vmRow($vm, $storageOptions),
            'target'          => ['id' => $target['member']->uuid, 'name' => $target['member']->name],
            'total_disk_size' => $plan['total_disk_size'],
            'storage_mapping' => $plan['storage_mapping'],
            'network_mapping' => $plan['network_mapping'],
            'warnings'        => $plan['warnings'],
        ];
    }

    private static function strategy(array $options): string
    {
        $strategy = $options['strategy'] ?? self::STRATEGY_SPREAD;

        if (!in_array($strategy, [self::STRATEGY_SPREAD, self::STRATEGY_PACK], true)) {
            throw new \InvalidArgumentException('strategy must be "spread" or "pack".');
        }

        return $strategy;
    }

    private static function reservePct(array $options): int
    {
        $pct = (int) ($options['ram_reserve_pct'] ?? self::DEFAULT_RAM_RESERVE_PCT);

        if ($pct < 0 || $pct > 50) {
            throw new \InvalidArgumentException('ram_reserve_pct must be between 0 and 50.');
        }

        return $pct;
    }
}
