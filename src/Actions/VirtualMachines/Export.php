<?php

namespace NextDeveloper\IAAS\Actions\VirtualMachines;

use NextDeveloper\Commons\Actions\AbstractAction;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\Events\Services\Events;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Database\Models\Repositories;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAAS\Contracts\BackupCapableInterface;
use NextDeveloper\IAAS\Contracts\ExportCapableInterface;
use NextDeveloper\IAAS\Contracts\ProvisioningCapableInterface;
use NextDeveloper\IAAS\Contracts\SnapshotCapableInterface;
use NextDeveloper\IAAS\Exceptions\CannotContinueException;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\ComputeMemberXenService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\VirtualMachinesXenService;
use NextDeveloper\IAAS\Services\Hypervisors\VirtualMachineManager;
use NextDeveloper\IAAS\Services\RepositoryImagesService;
use NextDeveloper\IAAS\Services\VirtualMachinesService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * This action exports a virtual machine to a machine image repository and registers the
 * resulting export as a new RepositoryImages record, so it shows up in the machine image
 * repository list and can be used to launch new virtual machines.
 *
 * The export works like a backup: the original VM is never exported directly (so it can keep
 * running). We snapshot it, convert the snapshot to a VM, clone that, delete the snapshot,
 * strip every network card from the clone (so no network/IP configuration leaks into the
 * image), export the clone and finally delete the clone.
 *
 * Merged from the former ExportAsMachineImage action.
 */
class Export extends AbstractAction
{
    public const EVENTS = [
        'exporting:NextDeveloper\IAAS\VirtualMachines',
        'exported:NextDeveloper\IAAS\VirtualMachines',
        'export-failed:NextDeveloper\IAAS\VirtualMachines'
    ];

    public const PARAMS = [
        'iaas_repository_id'    =>  'required|exists:iaas_repositories,uuid',
        //  The name and description are asked before the export so that different exports of the
        //  same virtual machine can be told apart in the machine image repository list.
        'name'                  =>  'required|string',
        'description'           =>  'nullable|string',
        'is_public'             =>  'nullable|boolean',
    ];

    /**
     * @var Repositories
     */
    private $repository;

    /**
     * @var ComputeMembers
     */
    private $computeMember;

    public function __construct(VirtualMachines $vm, $params)
    {
        $this->model = $vm;

        $this->queue = 'iaas';

        parent::__construct($params);

        //  Using $this->params instead of the constructor argument because AbstractAction
        //  unwraps the "do" action request payload (it may arrive wrapped as $params[0]).
        $this->repository = Repositories::where('uuid', $this->params['iaas_repository_id'])->first();

        //  Validation should catch this, but we never want a null pointer on the permission check.
        if(!$this->repository)
            throw new CannotContinueException('The given repository could not be found.');

        //  Security: a public repository is readable by everyone, it must not be writable by everyone.
        //  Exports are only allowed into repositories owned by the current account.
        if($this->repository->iam_account_id != UserHelper::currentAccount()->id)
            throw new NotAllowedException('This repository does not belong to your account. That is why' .
                ' you cannot export the virtual machine to this repository as a machine image.');

        //  The original VM is not exported directly, a clone of it is. That is why the VM does not
        //  need to be halted, but it has to exist on the hypervisor.
        if(!$this->model->hypervisor_uuid || $this->model->is_snapshot)
            throw new CannotContinueException('This virtual machine cannot be exported.');

        $this->computeMember = ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $this->model->iaas_compute_member_id)
            ->first();

        //  The repository is mounted on the compute member via NFS using its local_ip_addr,
        //  so it has to live on the same cloud node as the virtual machine we are exporting.
        $cloudNode = VirtualMachinesService::getCloudPool($this->model);

        if($this->repository->iaas_cloud_node_id != $cloudNode->id)
            throw new CannotContinueException('The given repository does not belong to the cloud node' .
                ' this virtual machine lives on. Please select a machine image repository on the same' .
                ' cloud node.');
    }

    public function handle()
    {
        $this->setProgress(0, 'Export of virtual machine as a machine image started');
        Events::fire('exporting:NextDeveloper\IAAS\VirtualMachines', $this->model);

        if($this->model->is_lost) {
            $this->setFinishedWithError('Unfortunately this vm is lost, that is why we cannot continue.');
            Events::fire('export-failed:NextDeveloper\IAAS\VirtualMachines', $this->model);
            return;
        }

        if($this->model->deleted_at != null) {
            $this->setFinishedWithError('I cannot complete this process because the VM is already deleted');
            Events::fire('export-failed:NextDeveloper\IAAS\VirtualMachines', $this->model);
            return;
        }

        $vmDriver = app(VirtualMachineManager::class)->getAdapter($this->model);

        if(!$vmDriver instanceof BackupCapableInterface || !$vmDriver instanceof ExportCapableInterface) {
            $this->setFinishedWithError('The hypervisor of this virtual machine does not support exporting.');
            Events::fire('export-failed:NextDeveloper\IAAS\VirtualMachines', $this->model);
            return;
        }

        $provisioningDriver = $vmDriver;
        $snapshot = null;
        $clonedVm = null;
        $isMounted = false;

        try {
            //  1. Snapshot of the original VM, this is what makes the export safe on a running VM.
            $this->setProgress(10, 'Taking a snapshot of the virtual machine.');

            $snapshotResult = $vmDriver->takeSnapshotRaw($this->model);

            if(!empty($snapshotResult['error']) || empty($snapshotResult['output']))
                throw new \RuntimeException('Failed to take snapshot for export: ' . json_encode($snapshotResult));

            $snapshot = $this->createDisposableVm('export-snapshot-', $snapshotResult['output']);

            $vmDriver->fixVmName($snapshot);

            //  2. Snapshot -> VM, then clone it. We clone the converted snapshot, not the original.
            $this->setProgress(30, 'Cloning the virtual machine.');

            $snapshotDriver = app(VirtualMachineManager::class)->getAdapter($snapshot);

            if(!$snapshotDriver instanceof SnapshotCapableInterface)
                throw new \RuntimeException('The hypervisor driver cannot convert snapshots to virtual machines.');

            $snapshotDriver->convertSnapshotToVm($snapshot);

            $cloneResult = $vmDriver->cloneVmRaw($snapshot);

            if(empty($cloneResult['output']))
                throw new \RuntimeException('Failed to clone VM for export: ' . json_encode($cloneResult));

            $clonedVm = $this->createDisposableVm('export-clone-', $cloneResult['output']);

            //  The snapshot is not needed anymore.
            $this->destroyDisposableVm($snapshot);
            $snapshot = null;

            $vmDriver->fixVmName($clonedVm);

            //  3. Strip the network cards of the clone so the image carries no network/IP configuration.
            $this->setProgress(45, 'Removing the network cards of the cloned virtual machine.');

            $vmDriver->stripAllNetworkCards($clonedVm);

            //  4. Mount the repository and export the clone.
            $this->setProgress(55, 'Mounting the machine image repository on the compute member.');

            $isMounted = $provisioningDriver instanceof ProvisioningCapableInterface
                ? $provisioningDriver->mountRepository($this->computeMember, $this->repository)
                : ComputeMemberXenService::mountVmRepository($this->computeMember, $this->repository);

            if(!$isMounted)
                throw new \RuntimeException('Cannot mount the repository ' . $this->repository->uuid);

            $this->setProgress(60, 'Exporting the virtual machine. This will take a while. Please wait.');

            $exportedUuid = $vmDriver->exportToRepository($clonedVm, $this->repository);

            //  A driver without a real export result must not produce a RepositoryImages record
            //  pointing at a file that does not exist.
            if(!$exportedUuid)
                throw new \RuntimeException('The hypervisor driver did not return an exported image.');

            $this->setProgress(85, 'Registering the machine image in the repository list.');

            $isPublic = (bool) ($this->params['is_public'] ?? false);

            //  This is what makes the export show up in the machine image repository list.
            $image = RepositoryImagesService::create([
                'name'                  =>  $this->params['name'],
                'description'           =>  $this->params['description'] ?? $this->model->description,
                'filename'              =>  $exportedUuid . '.pvm',
                'path'                  =>  $this->repository->vm_path . '/' . $exportedUuid . '.pvm',
                //  Security: never copy the VM credentials into a public image, everyone could read them.
                'default_username'      =>  $isPublic ? null : $this->model->username,
                'default_password'      =>  $isPublic ? null : VirtualMachinesService::getRawPasswordById($this->model->id),
                //  is_iso has to be set explicitly: the column defaults to true, which made exported
                //  images show up as ISOs and disappear from the is_iso=false machine image list.
                'is_iso'                =>  false,
                'is_virtual_machine_image'  =>  true,
                'is_public'             =>  $isPublic,
                'os'                    =>  $this->model->os,
                'distro'                =>  $this->model->distro,
                'version'               =>  $this->model->version,
                'release_version'       =>  1,
                'supported_virtualizations' => [
                    $this->computeMember->hypervisor_model
                ],
                'iaas_repository_id'    =>  $this->repository->id,
                'cpu'                   =>  $this->model->cpu,
                //  VirtualMachines.ram is stored in MB, but the image ram is in GB.
                'ram'                   =>  max(1, (int) round($this->model->ram / 1024)),
                'iaas_virtual_machine_id'   =>  $this->model->id,
            ]);

            //  Computing the actual file size/hash of the exported image on disk.
            RepositoryImagesService::updateRepoSize($image);
        } catch (\Throwable $e) {
            //  Security: the full exception goes to the log only, the user gets a generic message.
            Log::error('[Export] Export of VM ' . $this->model->uuid . ' failed: ' . $e->getMessage(), ['exception' => $e]);

            $this->cleanup($provisioningDriver, $isMounted, $snapshot, $clonedVm);

            Events::fire('export-failed:NextDeveloper\IAAS\VirtualMachines', $this->model);
            $this->setFinishedWithError('Export failed. Please contact support if this keeps happening.');
            return;
        }

        //  5. Cleaning up: unmount the repository and delete the disposable clone.
        $this->setProgress(95, 'Cleaning up.');
        $this->cleanup($provisioningDriver, $isMounted, $snapshot, $clonedVm);

        $this->setStateData('repository_image', $image->fresh());

        Events::fire('exported:NextDeveloper\IAAS\VirtualMachines', $this->model);
        $this->setProgress(100, 'Virtual machine exported as a machine image and added to the' .
            ' machine image repository list.');
    }

    /**
     * Creates the DB object of a disposable (snapshot / clone) VM that only lives for the export.
     */
    private function createDisposableVm(string $prefix, string $hypervisorUuid): VirtualMachines
    {
        return VirtualMachinesService::create([
            //  Security: fixVmName() puts this name into a shell command on the compute member, so the
            //  disposable VMs get a fixed, generated name instead of one derived from the user's VM name.
            'name'                  =>  $prefix . Str::uuid()->toString(),
            'hypervisor_uuid'       =>  $hypervisorUuid,
            'is_snapshot'           =>  true,
            'is_draft'              =>  false,
            'os'                    =>  $this->model->os,
            'distro'                =>  $this->model->distro,
            'version'               =>  $this->model->version,
            'status'                =>  'halted',
            'cpu'                   =>  $this->model->cpu,
            'ram'                   =>  $this->model->ram,
            'auto_backup_interval'  =>  'none',
            'auto_backup_time'      =>  'none',
            'iaas_compute_pool_id'  =>  $this->model->iaas_compute_pool_id,
            'iaas_compute_member_id'    =>  $this->model->iaas_compute_member_id,
            'iaas_cloud_node_id'    =>  $this->model->iaas_cloud_node_id
        ]);
    }

    /**
     * Destroys a disposable VM on the hypervisor and removes its DB object.
     */
    private function destroyDisposableVm(VirtualMachines $vm): void
    {
        $driver = app(VirtualMachineManager::class)->getAdapter($vm);

        $driver ? $driver->delete($vm) : VirtualMachinesXenService::destroyVm($vm);

        $vm->delete();
    }

    /**
     * Unmounts the repository and deletes the disposable VMs, without ever throwing, so a cleanup
     * problem can neither hide the real result nor leave the others undone.
     */
    private function cleanup($provisioningDriver, bool $isMounted, ?VirtualMachines $snapshot, ?VirtualMachines $clonedVm): void
    {
        foreach ([$clonedVm, $snapshot] as $vm) {
            if(!$vm)
                continue;

            try {
                $this->destroyDisposableVm($vm);
            } catch (\Throwable $e) {
                Log::error('[Export] Cannot delete the disposable VM ' . $vm->uuid . ': ' . $e->getMessage());
            }
        }

        if(!$isMounted)
            return;

        try {
            $this->unmountRepository($provisioningDriver);
        } catch (\Throwable $e) {
            Log::error('[Export] Cannot unmount the repository ' . $this->repository->uuid . ': ' . $e->getMessage());
        }
    }

    /**
     * Unmounts the repository from the compute member, using the driver when it supports it.
     */
    private function unmountRepository($provisioningDriver): void
    {
        if ($provisioningDriver instanceof ProvisioningCapableInterface) {
            $provisioningDriver->unmountRepository($this->computeMember, $this->repository);
        } else {
            ComputeMemberXenService::unmountVmRepository($this->computeMember, $this->repository);
        }
    }
}
