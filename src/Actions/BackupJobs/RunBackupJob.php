<?php

namespace NextDeveloper\IAAS\Actions\BackupJobs;

use App\Services\IAAS\VirtualMachineServices;
use Carbon\Carbon;
use Google\Service\GKEHub\State;
use Illuminate\Support\Facades\Log;
use NextDeveloper\Commons\Actions\AbstractAction;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\Commons\Helpers\StateHelper;
use NextDeveloper\Events\Services\Events;
use NextDeveloper\IAAS\Actions\VirtualMachines\Backup;
use NextDeveloper\IAAS\Contracts\BackupCapableInterface;
use NextDeveloper\IAAS\Contracts\SnapshotCapableInterface;
use NextDeveloper\IAAS\Database\Models\Accounts;
use NextDeveloper\IAAS\Database\Models\BackupJobs;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Database\Models\Repositories;
use NextDeveloper\IAAS\Database\Models\VirtualMachineBackups;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAAS\Services\BackupJobsService;
use NextDeveloper\IAAS\Services\Backups\BackupService;
use NextDeveloper\IAAS\Services\ComputeMembersService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\ComputeMemberXenService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\VirtualMachinesXenService;
use NextDeveloper\IAAS\Services\Hypervisors\VirtualMachineManager;
use NextDeveloper\IAAS\Services\Repositories\SyncRepositoryService;
use NextDeveloper\IAAS\Services\RepositoryImagesService;
use NextDeveloper\IAAS\Services\VirtualMachinesService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;

/**
 * This class executes the backup job
 */
class RunBackupJob extends AbstractAction
{
    /**
     * Events related to enabling the service.
     */
    public const  EVENTS = [
        'backup-started:NextDeveloper\IAAS\BackupJobs',
        'backing-up:NextDeveloper\IAAS\BackupJobs',
        'backup-completed:NextDeveloper\IAAS\BackupJobs',
    ];

    public const CHECKPOINTS = [
        '0'     =>  'Starting the backup process',
        '10'    =>  'Taking the snapshot of the virtual machine',
        '20'    =>  'Snapshot is taken, creating the snapshot object.',
        '30'    =>  'Fixing the name of the snapshot.',
        '40'    =>  'Converting Snapshot to VM.',
        '50'    =>  'Cloning the VM.',
        '55'    =>  'Deleting the snapshot.',
        '60'    =>  'Fixing the cloned vm name.',
        '65'    =>  'Mounting default backup repository.',
        '75'    =>  'Removing all the VIFs of cloned VM.',
        '80'    =>  'Exporting to the default backup repository.',
        '90'    =>  'VM exported, removing the cloned VM.',
        '95'    =>  'Removed VM that was cloned.',
        '100'   =>  'Virtual machine backup finished'
    ];

    /**
     * EnableService constructor.
     *
     * @param Accounts $accounts The accounts model instance.
     * @throws NotAllowedException If the action is not allowed.
     */
    public function __construct(BackupJobs $backupJob)
    {
        $this->model = $backupJob;
        parent::__construct();
    }

    /**
     * Handles the enabling of the service.
     *
     * This method updates the account to set the service as enabled and logs the progress.
     */
    public function handle(): void
    {
        $this->setProgress(0, 'Starting for backup job: ' . $this->model->uuid);

        $backupObject = app($this->model->object_type)::where('id', $this->model->object_id)->first();

        $this->resumeFromAction();

        switch ($this->model->object_type) {
            case VirtualMachines::class:
                $this->backupVirtualMachine($backupObject);
                break;
        }

        $this->setFinished('Finished for backup job: ' . $this->model->uuid);
    }

    private function backupVirtualMachine($vm)
    {
        $vmBackup = BackupService::getPendingBackup($vm, $this->model);

        if(is_array($vmBackup))
            $vmBackup = VirtualMachineBackups::withoutGlobalScopes()->where('uuid', $vmBackup['uuid'])->first();

        if(!$vmBackup) {
            $vmBackup = BackupService::createPendingBackup($vm, $this->model);
            BackupService::setBackupState($vmBackup, 'initiated');

            $this->setStateData(
                'vm_backup',
                $vmBackup
            );
        }
        else {
            BackupService::setBackupState($vmBackup, 'restarting');
        }

        $backupStarts = Carbon::now();

        $this->setStateData('backup_starts', $backupStarts);

        if($vm->is_lost) {
            $this->setFinished('Unfortunately this vm is lost, that is why we cannot continue.');
            return;
        }

        if($vm->deleted_at != null) {
            $this->setFinished('I cannot complete this process because the VM is already deleted');
            return;
        }

        //  Converting back to latest state just incase we need to rerun this job.
        $snapshot = $this->getStateData('snapshot', null);
        $clonedVm = $this->getStateData('cloned_vm', null);
        $uuid = $this->getStateData('snapshot_uuid', null);
        $backupRepo = $this->getStateData('backup_repo', null);
        $exportPath = $this->getStateData('export_path', null);
        $backupFilename = $this->getStateData('backup_filename', null);
        $computeMember = $this->getStateData(
            key: 'compute_member',
            default: VirtualMachinesService::getComputeMember($vm)
        );

        if(is_array($snapshot)) $snapshot = VirtualMachines::withoutGlobalScope(AuthorizationScope::class)->where('uuid', $snapshot['uuid'])->first();
        if(is_array($clonedVm)) $clonedVm = VirtualMachines::withoutGlobalScope(AuthorizationScope::class)->where('uuid', $clonedVm['uuid'])->first();
        if(is_array($backupRepo)) $backupRepo = Repositories::withoutGlobalScope(AuthorizationScope::class)->where('uuid', $backupRepo['uuid'])->first();
        if(is_array($computeMember)) $computeMember = ComputeMembers::withoutGlobalScope(AuthorizationScope::class)->where('uuid', $computeMember['uuid'])->first();

        if($this->shouldRunCheckpoint(10)) {
            $driver = app(VirtualMachineManager::class)->getAdapter($vm);

            $snapshot = $driver instanceof BackupCapableInterface
                ? $driver->takeSnapshotRaw($vm)
                : VirtualMachinesXenService::takeSnapshot($vm);

            if($snapshot['error']) {
                //  There is an error - was dd($snapshot), which would have killed the whole
                //  job on any snapshot failure. Throwing instead lets the job's own error
                //  handling take over.
                throw new \RuntimeException('Failed to take snapshot for backup: ' . $snapshot['error']);
            }

            $uuid = $snapshot['output'];

            Log::info('[' . __METHOD__ . '] Taken the snapshot. The uuid of snapshot: ' . $uuid);

            $this->setProgress(10, 'Snapshot of the virtual machine is taken.');

            $this->setStateData('snapshot_uuid', $uuid);
        }

        if($this->shouldRunCheckpoint(20)) {
            $snapshot = VirtualMachinesService::create([
                'name'  =>  'Snapshot of ' . $vm->name,
                'hypervisor_uuid'   =>  $uuid,
                'is_snapshot'   =>  true,
                'is_draft'  =>  false,
                'os'    =>  $vm->os,
                'distro'    =>  $vm->distro,
                'version'   =>  $vm->version,
                'status'    =>  'halted',
                'cpu'   =>  $vm->cpu,
                'ram'   =>  $vm->ram,
                'auto_backup_interval'  =>  'none',
                'auto_backup_time'  =>  'none',
                'iaas_compute_pool_id'  =>  $vm->iaas_compute_pool_id,
                'iaas_compute_member_id'    =>  $vm->iaas_compute_member_id,
                'iaas_cloud_node_id'  =>  $vm->iaas_cloud_node_id
            ]);

            $this->setProgress(20, 'Snapshot is taken, creating the snapshot object.');

            $this->setStateData('snapshot', $snapshot);
        }

        if($this->shouldRunCheckpoint(30)) {
            $driver = app(VirtualMachineManager::class)->getAdapter($snapshot);

            $driver instanceof BackupCapableInterface
                ? $driver->fixVmName($snapshot)
                : VirtualMachinesXenService::fixName($snapshot);

            $this->setProgress(30, 'Fixed the name of the snapshot.');
        }

        if($this->shouldRunCheckpoint(40)) {
            //  Converting snapshot to VM does not require an update in VM details.
            $driver = app(VirtualMachineManager::class)->getAdapter($snapshot);

            $convertResult = $driver instanceof SnapshotCapableInterface
                ? $driver->convertSnapshotToVm($snapshot)
                : VirtualMachinesXenService::convertSnapshotToVm($snapshot);

            $this->setProgress(40, 'Converting Snapshot to VM.');
        }

        if($this->shouldRunCheckpoint(50)) {
            $driver = app(VirtualMachineManager::class)->getAdapter($snapshot);

            $cloneResponse = $driver instanceof BackupCapableInterface
                ? $driver->cloneVmRaw($snapshot)
                : VirtualMachinesXenService::cloneVm($snapshot);

            $clonedVmUuid = $cloneResponse['output'];

            Log::info('[' . __METHOD__ . '] VM is cloned, the new uuid is: ' . $clonedVmUuid);

            if(!$clonedVmUuid) {
                //  Then there must be an error - was dd($cloneResponse), same reasoning as
                //  the checkpoint-10 fix above.
                throw new \RuntimeException('Failed to clone VM for backup: ' . json_encode($cloneResponse));
            }

            $clonedVm = VirtualMachinesService::create([
                'name'  =>  'Clone of ' . $vm->name,
                'hypervisor_uuid'   =>  $clonedVmUuid,
                'is_snapshot'   =>  true,
                'is_draft'  =>  false,
                'os'    =>  $vm->os,
                'distro'    =>  $vm->distro,
                'version'   =>  $vm->version,
                'status'    =>  'halted',
                'cpu'   =>  $vm->cpu,
                'ram'   =>  $vm->ram,
                'auto_backup_interval'  =>  'none',
                'auto_backup_time'  =>  'none',
                'iaas_compute_pool_id'  =>  $vm->iaas_compute_pool_id,
                'iaas_compute_member_id'    =>  $vm->iaas_compute_member_id,
                'iaas_cloud_node_id'  =>  $vm->iaas_cloud_node_id
            ]);

            $this->setProgress(50, 'VM is cloned.');

            $this->setStateData('cloned_vm', $clonedVm);
        }

        if($this->shouldRunCheckpoint(55)) {
            //  Now we can delete the snapshot.
            $driver = app(VirtualMachineManager::class)->getAdapter($snapshot);

            $driver ? $driver->delete($snapshot) : VirtualMachinesXenService::destroyVm($snapshot);

            $snapshot->delete();

            $this->setProgress(55, 'Snapshot is deleted.');
        }

        if($this->shouldRunCheckpoint(60)) {
            $driver = app(VirtualMachineManager::class)->getAdapter($clonedVm);

            $driver instanceof BackupCapableInterface
                ? $driver->fixVmName($clonedVm)
                : VirtualMachinesXenService::fixName($clonedVm);

            $this->setProgress(60, 'Fixed the cloned vm name.');
        }

        if($this->shouldRunCheckpoint(65)) {
            $computeMember = VirtualMachinesService::getComputeMember($clonedVm);

            $backupRepo = $this->getStateData(
                key: 'backup_repo',
                default: ComputeMembersService::getDefaultBackupRepository($computeMember)
            );

            $driver = app(VirtualMachineManager::class)->getAdapterForComputeMember($computeMember);

            $driver instanceof BackupCapableInterface
                ? $driver->mountBackupRepository($computeMember, $backupRepo)
                : ComputeMemberXenService::mountRepository($computeMember, $backupRepo);

            $this->setProgress(65, 'Mounted default backup repository.');
        }

        if($this->shouldRunCheckpoint(75)) {
            $driver = app(VirtualMachineManager::class)->getAdapter($clonedVm);

            if ($driver instanceof BackupCapableInterface) {
                $driver->stripAllNetworkCards($clonedVm);
            } else {
                $vifs = VirtualMachinesXenService::getVifs($clonedVm);

                foreach ($vifs as $vif) {
                    VirtualMachinesXenService::destroyVif($clonedVm, $vif['uuid']);
                }
            }

            $this->setProgress(75, 'Removed all the VIFs of cloned VM. Starting to export it.');
        }

        if($this->shouldRunCheckpoint(80)) {
            $driver = app(VirtualMachineManager::class)->getAdapterForComputeMember($computeMember);

            $isBackupRunning = $driver instanceof BackupCapableInterface
                ? $driver->isBackupRunning($computeMember, $clonedVm->name)
                : VirtualMachinesXenService::isBackupRunning(
                    computeMember: $computeMember,
                    vmName: $clonedVm->name,
                );

            Log::debug('[RunBackupJob] The backup state fo the vmBackup: ' . $vmBackup->status);
            Log::debug('[RunBackupJob] Is backup running in background: ' . $isBackupRunning);

            //  If the backup state is running and isBackupRunning is false. Maybe the backup is already finished ?
            //  We should check this.
            if(BackupService::getBackupState($vmBackup) == 'running' && !$isBackupRunning) {
                //
            } else {
                BackupService::setBackupState($vmBackup, 'running');

                $backupFilename = $this->getStateData(
                    'backup_filename',
                    $clonedVm->uuid . '.' . (new Carbon($clonedVm->created_at))->timestamp . '.pvm'
                );

                $vmBackup->update([
                    'filename' => $backupFilename,
                ]);

                $exportPath = $this->getStateData(
                    'export_path',
                    $backupRepo->local_ip_addr . ':' . $backupRepo->vm_path . '/' . $backupFilename
                );

                Log::debug('[RunBackupJob] Is backup running on step 2: ' . $isBackupRunning);

                if(!$isBackupRunning) {
                    $this->setProgress(76, 'Backup is not running therefor I am starting ' .
                        'the backup process');
                    //  This may take up to few hours.
                    //  We need to make sure that the job does not time out.
                    $backupResult = $driver instanceof BackupCapableInterface
                        ? $driver->exportToRepositoryInBackground($clonedVm, $backupRepo, $backupFilename, $vmBackup)
                        : VirtualMachinesXenService::exportToRepositoryInBackground(
                            vm: $clonedVm,
                            repositories: $backupRepo,
                            exportName: $backupFilename,
                            vmBackup: $vmBackup
                        );
                }
            }

            $this->setProgress(80, 'Exporting VM to the repository started.');
        }

        if($this->shouldRunCheckpoint(90)) {
            //  We need to make sure that the backup state is set to backed-up.
            //  Because if we have a failure in the next steps, we still have a valid
            BackupService::setBackupState($vmBackup, 'backed-up');

            $backupEnds = Carbon::now();
            $backupDiff = $backupEnds->diffInSeconds($backupStarts);

            $this->setStateData('backup_ends', $backupEnds);
            $this->setStateData('backup_diff', $backupDiff);

            $vmBackup->update([
                'path'  =>  $exportPath,
                'filename'  =>  $backupFilename,
                'status'    =>  'backed-up',
                'backup-type'   =>  'full-backup',
                'iaas_repository_id'    =>  $backupRepo->id
            ]);

            $this->setStateData('vm_backup', $vmBackup->fresh());

            $repoImage = RepositoryImagesService::create([
                'iaas_repository_id'    =>  $backupRepo->id,
                'name'                  =>  $vm->name,
                'filename'              =>  $backupFilename,
                'path'                  =>  $exportPath,
                'is_iso'                =>  false,
                'is_public'             =>  false,
                //  VirtualMachines.ram is stored in MB, but the image ram is in GB.
                'ram'                   =>  max(1, (int) round($vm->ram / 1024)),
                'cpu'                   =>  $vm->cpu,
                'default_username'  =>  $vm->username,
                'default_password'  =>  VirtualMachinesService::getRawPasswordById($vm->id),
                'is_virtual_machine_image'     =>  true,
                'os'        =>  $vm->os,
                'distro'    =>  $vm->distro,
                'version'   =>  $vm->version,
                'iaas_virtual_machine_id'   =>  $vm->id,
                'iam_account_id'        =>  $vm->iam_account_id,
                'iam_user_id'           =>  $vm->iam_user_id
            ]);

            $this->setStateData('repo_image', $repoImage);

            //  Updating the vm backup to understand where is the image.
            //  In the future we will be removing this table (most probably)
            $vmBackup->updateQuietly([
                'iaas_repository_image_id'  =>  $repoImage->id
            ]);

            $this->setStateData('vm_backup', $vmBackup->fresh());

            RepositoryImagesService::updateRepoSize($repoImage);

            $repoImage = $repoImage->fresh();

            $vmBackup->update([
                'size'  =>  $repoImage->size,
            ]);

            $this->setProgress(90, 'VM exported. It took: ' . $backupDiff . ' seconds.');
        }

        if($this->shouldRunCheckpoint(95)) {
            Events::fire('backed-up:NextDeveloper\IAAS\VirtualMachines', $vm);

            $driver = app(VirtualMachineManager::class)->getAdapter($clonedVm);

            $driver ? $driver->delete($clonedVm) : VirtualMachinesXenService::destroyVm($clonedVm);

            $clonedVm->delete();

            $this->setProgress(95, 'Removed VM that was cloned.');
        }

        Events::fire('backup-completed:NextDeveloper\IAAS\BackupJobs', $vmBackup);
    }
}
