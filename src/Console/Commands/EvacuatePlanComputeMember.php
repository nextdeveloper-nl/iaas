<?php

namespace NextDeveloper\IAAS\Console\Commands;

use Illuminate\Console\Command;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Services\Hypervisors\EvacuationPlacementService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\WarmMigrationPlanService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Finds a plan to empty one compute member and, after the admin reviewed (and maybe edited) it, saves it as pending
 * warm migrations.
 *
 *   # 1. Find and list the plan. Read only, nothing is saved.
 *   php artisan leo:evacuate-plan --source-id=<uuid> [--strategy=spread|pack] [--target-id=<uuid> ...] [--ram-reserve=10]
 *
 *   # 2. Same plan as JSON, to edit (move a VM to another host, remove a VM) in a file.
 *   php artisan leo:evacuate-plan --source-id=<uuid> --format=json > plan.json
 *
 *   # 3. Approve: the pairs of the file are checked again as a whole and saved as pending warm migrations.
 *   #    Nothing is started; start them afterwards (leo:migrate-local-vm-warm --step=run, or the /warm/start route).
 *   php artisan leo:evacuate-plan --approve --plan-file=plan.json [--rounds=2]
 *
 * The command only calls EvacuationPlacementService; all the logic lives there.
 */
class EvacuatePlanComputeMember extends Command
{
    protected $signature = 'leo:evacuate-plan
        {--source-id= : UUID of the ComputeMember to evacuate (plan)}
        {--target-id=* : Only use these ComputeMembers as targets (default: every usable host of the cloud node)}
        {--strategy=spread : spread (even free RAM) or pack (fill the busiest host first)}
        {--ram-reserve=10 : Percent of the RAM of every target that stays free}
        {--max-vms-per-host= : Hard cap of VMs per target (default: soft even share for spread, none for pack)}
        {--format=table : table or json}
        {--validate : Check the (edited) plan of --plan-file and print the result, save nothing}
        {--approve : Save the plan of --plan-file as pending warm migrations}
        {--plan-file= : JSON file written by --format=json (approve)}
        {--rounds= : Delta rounds of the warm migrations (approve)}';

    protected $description = 'Plan the evacuation of a compute member over the other hosts of its cloud node, then approve it as pending warm migrations';

    public function handle(): int
    {
        UserHelper::setAdminAsCurrentUser();

        try {
            // Console run: the API role gates do not apply (see WarmMigrationPlanService::asConsole).
            return WarmMigrationPlanService::asConsole(
                fn () => ($this->option('approve') || $this->option('validate')) ? $this->approve() : $this->plan()
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function plan(): int
    {
        $source = ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
            ->where('uuid', (string) $this->option('source-id'))
            ->whereNull('deleted_at')
            ->first();

        if (!$source) {
            throw new \InvalidArgumentException('--source-id is required and must be an existing ComputeMember UUID.');
        }

        $plan = EvacuationPlacementService::plan($source, [
            'strategy'        => $this->option('strategy'),
            'target_ids'      => array_filter((array) $this->option('target-id')),
            'ram_reserve_pct' => $this->option('ram-reserve'),
            'max_vms_per_host' => $this->option('max-vms-per-host'),
        ]);

        if ($this->option('format') === 'json') {
            $this->line(json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $plan['is_complete'] ? self::SUCCESS : self::FAILURE;
        }

        $this->info("Evacuating {$source->name}: {$plan['vm_count']} VM(s), strategy={$plan['strategy']}, RAM reserve={$plan['ram_reserve_pct']}%");

        $this->table(
            ['VM', 'uuid', 'RAM GB', 'cpu', 'disks', 'status', '->', 'target'],
            array_map(fn ($a) => [
                $a['vm']['name'], $a['vm']['id'], $a['vm']['ram_gb'], $a['vm']['cpu'],
                $a['vm']['storage_kind'], $a['vm']['status'], '->', $a['target']['name'],
            ], $plan['assignments'])
        );

        foreach ($plan['excluded'] as $x) {
            $this->line("left out: {$x['name']} ({$x['reason']})");
        }

        foreach ($plan['assignments'] as $a) {
            foreach ($a['warnings'] as $w) {
                if (str_contains($w, 'cap of')) {
                    $this->warn("{$a['vm']['name']}: {$w}");
                }
            }
        }

        foreach ($plan['unplaceable'] as $u) {
            $this->warn("CANNOT PLACE {$u['vm']['name']} ({$u['vm']['id']}): " . implode(' | ', $u['reasons']));
        }

        $this->table(
            ['host', 'VMs now', 'incoming', 'free GB before', 'free GB after', 'total GB'],
            array_map(fn ($h) => [
                $h['name'], $h['vm_count_before'], $h['incoming_vms'],
                $h['free_ram_gb_before'], $h['free_ram_gb_after'], $h['total_ram_gb'],
            ], $plan['hosts'])
        );

        $this->line($plan['is_complete'] ? 'The plan places every VM.' : 'The plan is NOT complete: see the VMs that cannot be placed.');

        return $plan['is_complete'] ? self::SUCCESS : self::FAILURE;
    }

    private function approve(): int
    {
        $file = (string) $this->option('plan-file');

        if ($file === '' || !is_readable($file)) {
            throw new \InvalidArgumentException('--plan-file must be a readable JSON file (see --format=json).');
        }

        $data = json_decode((string) file_get_contents($file), true);

        if (!is_array($data) || !isset($data['assignments'])) {
            throw new \InvalidArgumentException('The plan file has no "assignments".');
        }

        // Only the vm id and the target id of each row are used; the server computes the mappings again.
        $pairs = array_map(fn ($a) => [
            'vm_id'                    => $a['vm']['id'] ?? null,
            'target_compute_member_id' => $a['target']['id'] ?? null,
        ], $data['assignments']);

        $this->info(count($pairs) . ' VM(s) in the plan.');

        // Dry run: the same check approve does, printed row by row.
        if ($this->option('validate')) {
            $report = EvacuationPlacementService::validate($pairs, array_filter([
                'ram_reserve_pct' => $data['ram_reserve_pct'] ?? null,
            ], fn ($v) => $v !== null));

            foreach ($report['rows'] as $r) {
                $this->line(($r['ok'] ? 'OK    ' : 'FAIL  ') . ($r['vm']['name'] ?? $r['vm']['id']) . ' -> ' . ($r['target']['name'] ?? $r['target']['id'])
                    . ($r['problems'] ? ': ' . implode(' | ', $r['problems']) : ''));
            }

            $this->table(
                ['host', 'VMs now', 'incoming', 'free GB before', 'free GB after'],
                array_map(fn ($h) => [$h['name'], $h['vm_count_before'], $h['incoming_vms'], $h['free_ram_gb_before'], $h['free_ram_gb_after']], $report['hosts'])
            );

            $this->line($report['is_valid'] ? 'The plan is valid.' : 'The plan is NOT valid.');

            return $report['is_valid'] ? self::SUCCESS : self::FAILURE;
        }

        if (!$this->confirm('Save them as pending warm migrations? Nothing is started.', false)) {
            return self::FAILURE;
        }

        $result = EvacuationPlacementService::approve($pairs, array_filter([
            'ram_reserve_pct' => $data['ram_reserve_pct'] ?? null,
            'rounds'          => $this->option('rounds') !== null ? (int) $this->option('rounds') : null,
        ], fn ($v) => $v !== null));

        foreach ($result['created'] as $c) {
            $this->line("created {$c['migration_id']}  {$c['vm_name']} -> {$c['target']}");
        }

        foreach ($result['skipped'] as $s) {
            $this->warn("skipped {$s['vm_name']} ({$s['vm_id']}): {$s['reason']}");
        }

        return empty($result['skipped']) ? self::SUCCESS : self::FAILURE;
    }
}
