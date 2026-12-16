<?php

namespace NextDeveloper\IAAS\Jobs\VirtualMachines;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use NextDeveloper\IAAS\Contracts\ConfigurationIsoCapableInterface;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAAS\Services\Hypervisors\VirtualMachineManager;
use NextDeveloper\IAAS\Services\Hypervisors\Vultr\VultrDriver;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\VirtualMachinesXenService;
use NextDeveloper\IAM\Helpers\UserHelper;

class GenerateCloudInitImage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private $vm;

    public function __construct(VirtualMachines $vm)
    {
        $this->vm = $vm;

        $this->queue = 'iaas-config';
    }

    public function handle()
    {
        UserHelper::setAdminAsCurrentUser();

        $driver = app(VirtualMachineManager::class)->getAdapter($this->vm);

        // Vultr (API-managed cloud) has no configuration ISO. PATCHing password/hostname on a
        // Vultr VM only records the value in our DB (Vultr never exposes the root password),
        // so there is nothing to regenerate and the Xen fallback below must not run.
        if ($driver instanceof VultrDriver) {
            return;
        }

        if ($driver instanceof ConfigurationIsoCapableInterface) {
            $driver->regenerateConfigurationIso($this->vm);
        } else {
            VirtualMachinesXenService::updateConfigurationIso($this->vm);
        }
    }
}
