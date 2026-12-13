<?php

namespace NextDeveloper\IAAS\Actions\VirtualMachines;

use Illuminate\Support\Str;
use NextDeveloper\Commons\Actions\AbstractAction;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\Events\Services\Events;
use NextDeveloper\IAAS\Database\Models\CloudNodes;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Database\Models\Repositories;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAAS\Contracts\ExportCapableInterface;
use NextDeveloper\IAAS\Contracts\ProvisioningCapableInterface;
use NextDeveloper\IAAS\Exceptions\CannotContinueException;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\ComputeMemberXenService;
use NextDeveloper\IAAS\Services\Hypervisors\VirtualMachineManager;
use NextDeveloper\IAAS\Services\RepositoryImagesService;
use NextDeveloper\IAAS\Services\VirtualMachinesService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * This action converts the virtual machine into a template
 */
class ConvertToTemplate extends AbstractAction
{
    public const EVENTS = [
        'converting-to-template:NextDeveloper\IAAS\VirtualMachines',
        'converted-to-template:NextDeveloper\IAAS\VirtualMachines',
        'conversion-failed:NextDeveloper\IAAS\VirtualMachines'
    ];

    public const PARAMS = [
        'iaas_repository_id'    =>  'required|exists:iaas_repositories,uuid'
    ];

    /**
     * @var Repositories
     */
    private $repository;

    public function __construct(VirtualMachines $vm, $params)
    {
        $this->model = $vm;

        $this->queue = 'iaas';

        $params = $params[0];

        parent::__construct($params);

        $cloudNode = VirtualMachinesService::getCloudPool($vm);

        $this->repository = Repositories::where('iaas_cloud_node_id', $cloudNode->id)
            ->where('is_backup_repository', false)
            ->first();

        if($this->repository->is_public == false && $this->repository->iam_account_id != UserHelper::currentAccount()->id)
            throw new NotAllowedException('This repository is not public nor its yours. That is why' .
                ' you cannot export the virtual machine to this repository.');

        if($this->model->status != 'halted')
            throw new CannotContinueException('You can only export a halted virtual machine. Make sure' .
                ' that you need to shutdown this virtual machine before taking an export. Or you can basicly' .
                ' take snapshot, convert that into a proper virtual machine and then export. Beware that' .
                ' this approach requires exactly the same resource, with this VM and a snapshot which' .
                ' may increase you invoice. If you select this approach, make sure that you delete new' .
                ' virtual machine and snapshot after export.');
    }

    public function handle()
    {
        $this->setProgress(0, 'Conversion to template is started.');

        if($this->model->is_lost) {
            $this->setFinished('Unfortunately this vm is lost, that is why we cannot continue.');
            return;
        }

        if($this->model->deleted_at != null) {
            $this->setFinished('I cannot complete this process because the VM is already deleted');
            return;
        }

        $this->model = app(VirtualMachineManager::class)->sync($this->model);

        if(!$this->model->hypervisor_data || !array_key_exists('power-state', $this->model->hypervisor_data)) {
            //  The hypervisor did not return a usable power-state, so this VM's state
            //  cannot be trusted right now. HealthCheck (which used to investigate this
            //  further) has been retired - flag it for manual investigation instead of
            //  dispatching a no-op job.
            $this->model->update([
                'status'    =>  'checking-health'
            ]);

            $this->setFinishedWithError('Could not determine the virtual machine\'s state after this operation. It has been marked for manual investigation.');

            return;
        }

        if($this->model->status != 'halted') {
            $this->setFinishedWithError('We cannot convert the virtual machine to template. It is not halted.');
            Events::fire('conversion-failed:NextDeveloper\IAAS\VirtualMachines', $this->model);
            return;
        }

        $this->setProgress(20, 'Conversion checks made. Everything is fine, going for export.');

        $computeMember = ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $this->model->iaas_compute_member_id)
            ->first();

        $this->setProgress(40, 'Mounting the repository.');

        $provisioningDriver = app(VirtualMachineManager::class)->getAdapter($this->model);

        $isMounted = $provisioningDriver instanceof ProvisioningCapableInterface
            ? $provisioningDriver->mountRepository($computeMember, $this->repository)
            : ComputeMemberXenService::mountVmRepository($computeMember, $this->repository);

        if(!$isMounted) {
            $this->setFinishedWithError('We cannot mount the given repository, that is why we cannot' .
                ' convert this virtual machine into a template.');
            Events::fire('conversion-failed:NextDeveloper\IAAS\VirtualMachines', $this->model);
            return;
        }

        $this->setProgress(60, 'Exporting the virtual machine. This will take a while. Please wait.');

        $driver = app(VirtualMachineManager::class)->getAdapter($this->model);
        $templateName = $driver instanceof ExportCapableInterface
            ? $driver->exportToRepository($this->model, $this->repository)
            : null;

        if(!$templateName || !Str::isUuid($templateName)) {
            $this->setFinishedWithError('We cannot export the virtual machine to the given repository.');
            Events::fire('conversion-failed:NextDeveloper\IAAS\VirtualMachines', $this->model);
            return;
        }

        $this->setProgress(80, 'Creating the template records.');

        $image = RepositoryImagesService::create([
            'name'          =>  $this->model->name,
            'description'   =>  $this->model->description,
            'filename'      =>  $templateName . '.pvm',
            'path'          =>  $this->repository->vm_path . '/' . $templateName . '.pvm',
            'default_username'  =>  $this->model->username,
            //  The old expression (!is_null(...) ?? decrypt(...)) stored a boolean instead of the password.
            //  getRawPasswordById() is what the backup and export flows use.
            'default_password'  =>  VirtualMachinesService::getRawPasswordById($this->model->id),
            //  is_iso has to be set explicitly: the column defaults to true, which made templates show up
            //  as ISOs and disappear from the is_iso=false machine image list.
            'is_iso'    =>  false,
            //  is_public has to be set explicitly too: it defaults to true, and this image now carries the
            //  VM credentials, so it must not be public unless somebody makes it public on purpose.
            'is_public' =>  false,
            'is_virtual_machine_image'     =>  true,
            'os'        =>  $this->model->os,
            'distro'    =>  $this->model->distro,
            'version'   =>  $this->model->version,
            'release_version'   =>  1,
            'supported_virtualizations'  => [
                $computeMember->hypervisor_model
            ],
            'iaas_repository_id'    =>  $this->repository->id,
            'cpu'   =>  $this->model->cpu,
            //  VirtualMachines.ram is stored in MB, but the image ram is in GB.
            'ram'   =>  max(1, (int) round($this->model->ram / 1024)),
            'iaas_virtual_machine_id'   =>  $this->model->id,
        ]);

        $this->setProgress(90, 'Unmounting the repository.');

        if ($provisioningDriver instanceof ProvisioningCapableInterface) {
            $provisioningDriver->unmountRepository($computeMember, $this->repository);
        } else {
            ComputeMemberXenService::unmountVmRepository($computeMember, $this->repository);
        }

        $this->setProgress(100, 'Virtual machine exported');
    }
}
