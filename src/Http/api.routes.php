<?php

Route::prefix('iaas')->group(
    function () {
        Route::prefix('account-stats')->group(
            function () {
                Route::get('/', 'AccountStats\AccountStatsController@index');
                Route::get('/actions', 'AccountStats\AccountStatsController@getActions');

                Route::get('{iaas_account_stats}/tags', 'AccountStats\AccountStatsController@tags');
                Route::post('{iaas_account_stats}/tags', 'AccountStats\AccountStatsController@saveTags');
                Route::get('{iaas_account_stats}/addresses', 'AccountStats\AccountStatsController@addresses');
                Route::post('{iaas_account_stats}/addresses', 'AccountStats\AccountStatsController@saveAddresses');

                Route::get('/{iaas_account_stats}/{subObjects}', 'AccountStats\AccountStatsController@relatedObjects');
                Route::get('/{iaas_account_stats}', 'AccountStats\AccountStatsController@show');

                Route::post('/', 'AccountStats\AccountStatsController@store');
                Route::post('/{iaas_account_stats}/do/{action}', 'AccountStats\AccountStatsController@doAction');

                Route::patch('/{iaas_account_stats}', 'AccountStats\AccountStatsController@update');
                Route::delete('/{iaas_account_stats}', 'AccountStats\AccountStatsController@destroy');
            }
        );

        Route::prefix('virtual-machine-stats')->group(
            function () {
                Route::get('/', 'VirtualMachineStats\VirtualMachineStatsController@index');
                Route::get('/actions', 'VirtualMachineStats\VirtualMachineStatsController@getActions');

                Route::get('{iaas_virtual_machine_stats}/tags', 'VirtualMachineStats\VirtualMachineStatsController@tags');
                Route::post('{iaas_virtual_machine_stats}/tags', 'VirtualMachineStats\VirtualMachineStatsController@saveTags');
                Route::get('{iaas_virtual_machine_stats}/addresses', 'VirtualMachineStats\VirtualMachineStatsController@addresses');
                Route::post('{iaas_virtual_machine_stats}/addresses', 'VirtualMachineStats\VirtualMachineStatsController@saveAddresses');

                Route::get('/{iaas_virtual_machine_stats}/{subObjects}', 'VirtualMachineStats\VirtualMachineStatsController@relatedObjects');
                Route::get('/{iaas_virtual_machine_stats}', 'VirtualMachineStats\VirtualMachineStatsController@show');

                Route::post('/', 'VirtualMachineStats\VirtualMachineStatsController@store');
                Route::post('/{iaas_virtual_machine_stats}/do/{action}', 'VirtualMachineStats\VirtualMachineStatsController@doAction');

                Route::patch('/{iaas_virtual_machine_stats}', 'VirtualMachineStats\VirtualMachineStatsController@update');
                Route::delete('/{iaas_virtual_machine_stats}', 'VirtualMachineStats\VirtualMachineStatsController@destroy');
            }
        );

        Route::prefix('virtual-machines')->group(
            function () {
                Route::get('/', 'VirtualMachines\VirtualMachinesController@index');
                Route::get('/actions', 'VirtualMachines\VirtualMachinesController@getActions');

                Route::get('{iaas_virtual_machines}/tags', 'VirtualMachines\VirtualMachinesController@tags');
                Route::post('{iaas_virtual_machines}/tags', 'VirtualMachines\VirtualMachinesController@saveTags');
                Route::get('{iaas_virtual_machines}/addresses', 'VirtualMachines\VirtualMachinesController@addresses');
                Route::post('{iaas_virtual_machines}/addresses', 'VirtualMachines\VirtualMachinesController@saveAddresses');

                Route::get('/{iaas_virtual_machines}/{subObjects}', 'VirtualMachines\VirtualMachinesController@relatedObjects');
                Route::get('/{iaas_virtual_machines}', 'VirtualMachines\VirtualMachinesController@show');

                Route::post('/', 'VirtualMachines\VirtualMachinesController@store');
                Route::post('/{iaas_virtual_machines}/do/{action}', 'VirtualMachines\VirtualMachinesController@doAction');

                Route::patch('/{iaas_virtual_machines}', 'VirtualMachines\VirtualMachinesController@update');
                Route::delete('/{iaas_virtual_machines}', 'VirtualMachines\VirtualMachinesController@destroy');
            }
        );

        Route::prefix('ansible-playbook-ansible-role')->group(
            function () {
                Route::get('/', 'AnsiblePlaybookAnsibleRole\AnsiblePlaybookAnsibleRoleController@index');
                Route::get('/actions', 'AnsiblePlaybookAnsibleRole\AnsiblePlaybookAnsibleRoleController@getActions');

                Route::get('{iapar}/tags', 'AnsiblePlaybookAnsibleRole\AnsiblePlaybookAnsibleRoleController@tags');
                Route::post('{iapar}/tags', 'AnsiblePlaybookAnsibleRole\AnsiblePlaybookAnsibleRoleController@saveTags');
                Route::get('{iapar}/addresses', 'AnsiblePlaybookAnsibleRole\AnsiblePlaybookAnsibleRoleController@addresses');
                Route::post('{iapar}/addresses', 'AnsiblePlaybookAnsibleRole\AnsiblePlaybookAnsibleRoleController@saveAddresses');

                Route::get('/{iapar}/{subObjects}', 'AnsiblePlaybookAnsibleRole\AnsiblePlaybookAnsibleRoleController@relatedObjects');
                Route::get('/{iapar}', 'AnsiblePlaybookAnsibleRole\AnsiblePlaybookAnsibleRoleController@show');

                Route::post('/', 'AnsiblePlaybookAnsibleRole\AnsiblePlaybookAnsibleRoleController@store');
                Route::post('/{iapar}/do/{action}', 'AnsiblePlaybookAnsibleRole\AnsiblePlaybookAnsibleRoleController@doAction');

                Route::patch('/{iapar}', 'AnsiblePlaybookAnsibleRole\AnsiblePlaybookAnsibleRoleController@update');
                Route::delete('/{iapar}', 'AnsiblePlaybookAnsibleRole\AnsiblePlaybookAnsibleRoleController@destroy');
            }
        );

        Route::prefix('health-checks')->group(
            function () {
                Route::get('/', 'HealthChecks\HealthChecksController@index');
                Route::get('/actions', 'HealthChecks\HealthChecksController@getActions');

                Route::get('{iaas_health_checks}/tags', 'HealthChecks\HealthChecksController@tags');
                Route::post('{iaas_health_checks}/tags', 'HealthChecks\HealthChecksController@saveTags');
                Route::get('{iaas_health_checks}/addresses', 'HealthChecks\HealthChecksController@addresses');
                Route::post('{iaas_health_checks}/addresses', 'HealthChecks\HealthChecksController@saveAddresses');

                Route::get('/{iaas_health_checks}/{subObjects}', 'HealthChecks\HealthChecksController@relatedObjects');
                Route::get('/{iaas_health_checks}', 'HealthChecks\HealthChecksController@show');

                Route::post('/', 'HealthChecks\HealthChecksController@store');
                Route::post('/{iaas_health_checks}/do/{action}', 'HealthChecks\HealthChecksController@doAction');

                Route::patch('/{iaas_health_checks}', 'HealthChecks\HealthChecksController@update');
                Route::delete('/{iaas_health_checks}', 'HealthChecks\HealthChecksController@destroy');
            }
        );

        Route::prefix('ansible-playbook-executions')->group(
            function () {
                Route::get('/', 'AnsiblePlaybookExecutions\AnsiblePlaybookExecutionsController@index');
                Route::get('/actions', 'AnsiblePlaybookExecutions\AnsiblePlaybookExecutionsController@getActions');

                Route::get('{iaas_ansible_playbook_executions}/tags', 'AnsiblePlaybookExecutions\AnsiblePlaybookExecutionsController@tags');
                Route::post('{iaas_ansible_playbook_executions}/tags', 'AnsiblePlaybookExecutions\AnsiblePlaybookExecutionsController@saveTags');
                Route::get('{iaas_ansible_playbook_executions}/addresses', 'AnsiblePlaybookExecutions\AnsiblePlaybookExecutionsController@addresses');
                Route::post('{iaas_ansible_playbook_executions}/addresses', 'AnsiblePlaybookExecutions\AnsiblePlaybookExecutionsController@saveAddresses');

                Route::get('/{iaas_ansible_playbook_executions}/{subObjects}', 'AnsiblePlaybookExecutions\AnsiblePlaybookExecutionsController@relatedObjects');
                Route::get('/{iaas_ansible_playbook_executions}', 'AnsiblePlaybookExecutions\AnsiblePlaybookExecutionsController@show');

                Route::post('/', 'AnsiblePlaybookExecutions\AnsiblePlaybookExecutionsController@store');
                Route::post('/{iaas_ansible_playbook_executions}/do/{action}', 'AnsiblePlaybookExecutions\AnsiblePlaybookExecutionsController@doAction');

                Route::patch('/{iaas_ansible_playbook_executions}', 'AnsiblePlaybookExecutions\AnsiblePlaybookExecutionsController@update');
                Route::delete('/{iaas_ansible_playbook_executions}', 'AnsiblePlaybookExecutions\AnsiblePlaybookExecutionsController@destroy');
            }
        );

        Route::prefix('ansible-playbooks')->group(
            function () {
                Route::get('/', 'AnsiblePlaybooks\AnsiblePlaybooksController@index');
                Route::get('/actions', 'AnsiblePlaybooks\AnsiblePlaybooksController@getActions');

                Route::get('{iaas_ansible_playbooks}/tags', 'AnsiblePlaybooks\AnsiblePlaybooksController@tags');
                Route::post('{iaas_ansible_playbooks}/tags', 'AnsiblePlaybooks\AnsiblePlaybooksController@saveTags');
                Route::get('{iaas_ansible_playbooks}/addresses', 'AnsiblePlaybooks\AnsiblePlaybooksController@addresses');
                Route::post('{iaas_ansible_playbooks}/addresses', 'AnsiblePlaybooks\AnsiblePlaybooksController@saveAddresses');

                Route::get('/{iaas_ansible_playbooks}/{subObjects}', 'AnsiblePlaybooks\AnsiblePlaybooksController@relatedObjects');
                Route::get('/{iaas_ansible_playbooks}', 'AnsiblePlaybooks\AnsiblePlaybooksController@show');

                Route::post('/', 'AnsiblePlaybooks\AnsiblePlaybooksController@store');
                Route::post('/{iaas_ansible_playbooks}/do/{action}', 'AnsiblePlaybooks\AnsiblePlaybooksController@doAction');

                Route::patch('/{iaas_ansible_playbooks}', 'AnsiblePlaybooks\AnsiblePlaybooksController@update');
                Route::delete('/{iaas_ansible_playbooks}', 'AnsiblePlaybooks\AnsiblePlaybooksController@destroy');
            }
        );

        Route::prefix('ansible-roles')->group(
            function () {
                Route::get('/', 'AnsibleRoles\AnsibleRolesController@index');
                Route::get('/actions', 'AnsibleRoles\AnsibleRolesController@getActions');

                Route::get('{iaas_ansible_roles}/tags', 'AnsibleRoles\AnsibleRolesController@tags');
                Route::post('{iaas_ansible_roles}/tags', 'AnsibleRoles\AnsibleRolesController@saveTags');
                Route::get('{iaas_ansible_roles}/addresses', 'AnsibleRoles\AnsibleRolesController@addresses');
                Route::post('{iaas_ansible_roles}/addresses', 'AnsibleRoles\AnsibleRolesController@saveAddresses');

                Route::get('/{iaas_ansible_roles}/{subObjects}', 'AnsibleRoles\AnsibleRolesController@relatedObjects');
                Route::get('/{iaas_ansible_roles}', 'AnsibleRoles\AnsibleRolesController@show');

                Route::post('/', 'AnsibleRoles\AnsibleRolesController@store');
                Route::post('/{iaas_ansible_roles}/do/{action}', 'AnsibleRoles\AnsibleRolesController@doAction');

                Route::patch('/{iaas_ansible_roles}', 'AnsibleRoles\AnsibleRolesController@update');
                Route::delete('/{iaas_ansible_roles}', 'AnsibleRoles\AnsibleRolesController@destroy');
            }
        );

        Route::prefix('ansible-servers')->group(
            function () {
                Route::get('/', 'AnsibleServers\AnsibleServersController@index');
                Route::get('/actions', 'AnsibleServers\AnsibleServersController@getActions');

                Route::get('{iaas_ansible_servers}/tags', 'AnsibleServers\AnsibleServersController@tags');
                Route::post('{iaas_ansible_servers}/tags', 'AnsibleServers\AnsibleServersController@saveTags');
                Route::get('{iaas_ansible_servers}/addresses', 'AnsibleServers\AnsibleServersController@addresses');
                Route::post('{iaas_ansible_servers}/addresses', 'AnsibleServers\AnsibleServersController@saveAddresses');

                Route::get('/{iaas_ansible_servers}/{subObjects}', 'AnsibleServers\AnsibleServersController@relatedObjects');
                Route::get('/{iaas_ansible_servers}', 'AnsibleServers\AnsibleServersController@show');

                Route::post('/', 'AnsibleServers\AnsibleServersController@store');
                Route::post('/{iaas_ansible_servers}/do/{action}', 'AnsibleServers\AnsibleServersController@doAction');

                Route::patch('/{iaas_ansible_servers}', 'AnsibleServers\AnsibleServersController@update');
                Route::delete('/{iaas_ansible_servers}', 'AnsibleServers\AnsibleServersController@destroy');
            }
        );

        Route::prefix('ansible-system-playbook-executions')->group(
            function () {
                Route::get('/', 'AnsibleSystemPlaybookExecutions\AnsibleSystemPlaybookExecutionsController@index');
                Route::get('/actions', 'AnsibleSystemPlaybookExecutions\AnsibleSystemPlaybookExecutionsController@getActions');

                Route::get('{iaspe}/tags', 'AnsibleSystemPlaybookExecutions\AnsibleSystemPlaybookExecutionsController@tags');
                Route::post('{iaspe}/tags', 'AnsibleSystemPlaybookExecutions\AnsibleSystemPlaybookExecutionsController@saveTags');
                Route::get('{iaspe}/addresses', 'AnsibleSystemPlaybookExecutions\AnsibleSystemPlaybookExecutionsController@addresses');
                Route::post('{iaspe}/addresses', 'AnsibleSystemPlaybookExecutions\AnsibleSystemPlaybookExecutionsController@saveAddresses');

                Route::get('/{iaspe}/{subObjects}', 'AnsibleSystemPlaybookExecutions\AnsibleSystemPlaybookExecutionsController@relatedObjects');
                Route::get('/{iaspe}', 'AnsibleSystemPlaybookExecutions\AnsibleSystemPlaybookExecutionsController@show');

                Route::post('/', 'AnsibleSystemPlaybookExecutions\AnsibleSystemPlaybookExecutionsController@store');
                Route::post('/{iaspe}/do/{action}', 'AnsibleSystemPlaybookExecutions\AnsibleSystemPlaybookExecutionsController@doAction');

                Route::patch('/{iaspe}', 'AnsibleSystemPlaybookExecutions\AnsibleSystemPlaybookExecutionsController@update');
                Route::delete('/{iaspe}', 'AnsibleSystemPlaybookExecutions\AnsibleSystemPlaybookExecutionsController@destroy');
            }
        );

        Route::prefix('ansible-system-playbooks')->group(
            function () {
                Route::get('/', 'AnsibleSystemPlaybooks\AnsibleSystemPlaybooksController@index');
                Route::get('/actions', 'AnsibleSystemPlaybooks\AnsibleSystemPlaybooksController@getActions');

                Route::get('{iaas_ansible_system_playbooks}/tags', 'AnsibleSystemPlaybooks\AnsibleSystemPlaybooksController@tags');
                Route::post('{iaas_ansible_system_playbooks}/tags', 'AnsibleSystemPlaybooks\AnsibleSystemPlaybooksController@saveTags');
                Route::get('{iaas_ansible_system_playbooks}/addresses', 'AnsibleSystemPlaybooks\AnsibleSystemPlaybooksController@addresses');
                Route::post('{iaas_ansible_system_playbooks}/addresses', 'AnsibleSystemPlaybooks\AnsibleSystemPlaybooksController@saveAddresses');

                Route::get('/{iaas_ansible_system_playbooks}/{subObjects}', 'AnsibleSystemPlaybooks\AnsibleSystemPlaybooksController@relatedObjects');
                Route::get('/{iaas_ansible_system_playbooks}', 'AnsibleSystemPlaybooks\AnsibleSystemPlaybooksController@show');

                Route::post('/', 'AnsibleSystemPlaybooks\AnsibleSystemPlaybooksController@store');
                Route::post('/{iaas_ansible_system_playbooks}/do/{action}', 'AnsibleSystemPlaybooks\AnsibleSystemPlaybooksController@doAction');

                Route::patch('/{iaas_ansible_system_playbooks}', 'AnsibleSystemPlaybooks\AnsibleSystemPlaybooksController@update');
                Route::delete('/{iaas_ansible_system_playbooks}', 'AnsibleSystemPlaybooks\AnsibleSystemPlaybooksController@destroy');
            }
        );

        Route::prefix('ansible-system-plays')->group(
            function () {
                Route::get('/', 'AnsibleSystemPlays\AnsibleSystemPlaysController@index');
                Route::get('/actions', 'AnsibleSystemPlays\AnsibleSystemPlaysController@getActions');

                Route::get('{iaas_ansible_system_plays}/tags', 'AnsibleSystemPlays\AnsibleSystemPlaysController@tags');
                Route::post('{iaas_ansible_system_plays}/tags', 'AnsibleSystemPlays\AnsibleSystemPlaysController@saveTags');
                Route::get('{iaas_ansible_system_plays}/addresses', 'AnsibleSystemPlays\AnsibleSystemPlaysController@addresses');
                Route::post('{iaas_ansible_system_plays}/addresses', 'AnsibleSystemPlays\AnsibleSystemPlaysController@saveAddresses');

                Route::get('/{iaas_ansible_system_plays}/{subObjects}', 'AnsibleSystemPlays\AnsibleSystemPlaysController@relatedObjects');
                Route::get('/{iaas_ansible_system_plays}', 'AnsibleSystemPlays\AnsibleSystemPlaysController@show');

                Route::post('/', 'AnsibleSystemPlays\AnsibleSystemPlaysController@store');
                Route::post('/{iaas_ansible_system_plays}/do/{action}', 'AnsibleSystemPlays\AnsibleSystemPlaysController@doAction');

                Route::patch('/{iaas_ansible_system_plays}', 'AnsibleSystemPlays\AnsibleSystemPlaysController@update');
                Route::delete('/{iaas_ansible_system_plays}', 'AnsibleSystemPlays\AnsibleSystemPlaysController@destroy');
            }
        );

        Route::prefix('accounts')->group(
            function () {
                Route::get('/', 'Accounts\AccountsController@index');
                Route::get('/actions', 'Accounts\AccountsController@getActions');

                Route::get('{iaas_accounts}/tags', 'Accounts\AccountsController@tags');
                Route::post('{iaas_accounts}/tags', 'Accounts\AccountsController@saveTags');
                Route::get('{iaas_accounts}/addresses', 'Accounts\AccountsController@addresses');
                Route::post('{iaas_accounts}/addresses', 'Accounts\AccountsController@saveAddresses');

                Route::get('/{iaas_accounts}/{subObjects}', 'Accounts\AccountsController@relatedObjects');
                Route::get('/{iaas_accounts}', 'Accounts\AccountsController@show');

                Route::post('/', 'Accounts\AccountsController@store');
                Route::post('/{iaas_accounts}/do/{action}', 'Accounts\AccountsController@doAction');

                Route::patch('/{iaas_accounts}', 'Accounts\AccountsController@update');
                Route::delete('/{iaas_accounts}', 'Accounts\AccountsController@destroy');
            }
        );

        Route::prefix('backup-job-replications')->group(
            function () {
                Route::get('/', 'BackupJobReplications\BackupJobReplicationsController@index');
                Route::get('/actions', 'BackupJobReplications\BackupJobReplicationsController@getActions');

                Route::get('{iaas_backup_job_replications}/tags', 'BackupJobReplications\BackupJobReplicationsController@tags');
                Route::post('{iaas_backup_job_replications}/tags', 'BackupJobReplications\BackupJobReplicationsController@saveTags');
                Route::get('{iaas_backup_job_replications}/addresses', 'BackupJobReplications\BackupJobReplicationsController@addresses');
                Route::post('{iaas_backup_job_replications}/addresses', 'BackupJobReplications\BackupJobReplicationsController@saveAddresses');

                Route::get('/{iaas_backup_job_replications}/{subObjects}', 'BackupJobReplications\BackupJobReplicationsController@relatedObjects');
                Route::get('/{iaas_backup_job_replications}', 'BackupJobReplications\BackupJobReplicationsController@show');

                Route::post('/', 'BackupJobReplications\BackupJobReplicationsController@store');
                Route::post('/{iaas_backup_job_replications}/do/{action}', 'BackupJobReplications\BackupJobReplicationsController@doAction');

                Route::patch('/{iaas_backup_job_replications}', 'BackupJobReplications\BackupJobReplicationsController@update');
                Route::delete('/{iaas_backup_job_replications}', 'BackupJobReplications\BackupJobReplicationsController@destroy');
            }
        );

        Route::prefix('compute-member-devices')->group(
            function () {
                Route::get('/', 'ComputeMemberDevices\ComputeMemberDevicesController@index');
                Route::get('/actions', 'ComputeMemberDevices\ComputeMemberDevicesController@getActions');

                Route::get('{iaas_compute_member_devices}/tags', 'ComputeMemberDevices\ComputeMemberDevicesController@tags');
                Route::post('{iaas_compute_member_devices}/tags', 'ComputeMemberDevices\ComputeMemberDevicesController@saveTags');
                Route::get('{iaas_compute_member_devices}/addresses', 'ComputeMemberDevices\ComputeMemberDevicesController@addresses');
                Route::post('{iaas_compute_member_devices}/addresses', 'ComputeMemberDevices\ComputeMemberDevicesController@saveAddresses');

                Route::get('/{iaas_compute_member_devices}/{subObjects}', 'ComputeMemberDevices\ComputeMemberDevicesController@relatedObjects');
                Route::get('/{iaas_compute_member_devices}', 'ComputeMemberDevices\ComputeMemberDevicesController@show');

                Route::post('/', 'ComputeMemberDevices\ComputeMemberDevicesController@store');
                Route::post('/{iaas_compute_member_devices}/do/{action}', 'ComputeMemberDevices\ComputeMemberDevicesController@doAction');

                Route::patch('/{iaas_compute_member_devices}', 'ComputeMemberDevices\ComputeMemberDevicesController@update');
                Route::delete('/{iaas_compute_member_devices}', 'ComputeMemberDevices\ComputeMemberDevicesController@destroy');
            }
        );

        Route::prefix('backup-jobs')->group(
            function () {
                Route::get('/', 'BackupJobs\BackupJobsController@index');
                Route::get('/actions', 'BackupJobs\BackupJobsController@getActions');

                Route::get('{iaas_backup_jobs}/tags', 'BackupJobs\BackupJobsController@tags');
                Route::post('{iaas_backup_jobs}/tags', 'BackupJobs\BackupJobsController@saveTags');
                Route::get('{iaas_backup_jobs}/addresses', 'BackupJobs\BackupJobsController@addresses');
                Route::post('{iaas_backup_jobs}/addresses', 'BackupJobs\BackupJobsController@saveAddresses');

                Route::get('/{iaas_backup_jobs}/{subObjects}', 'BackupJobs\BackupJobsController@relatedObjects');
                Route::get('/{iaas_backup_jobs}', 'BackupJobs\BackupJobsController@show');

                Route::post('/', 'BackupJobs\BackupJobsController@store');
                Route::post('/{iaas_backup_jobs}/do/{action}', 'BackupJobs\BackupJobsController@doAction');

                Route::patch('/{iaas_backup_jobs}', 'BackupJobs\BackupJobsController@update');
                Route::delete('/{iaas_backup_jobs}', 'BackupJobs\BackupJobsController@destroy');
            }
        );

        Route::prefix('backup-retention-policies')->group(
            function () {
                Route::get('/', 'BackupRetentionPolicies\BackupRetentionPoliciesController@index');
                Route::get('/actions', 'BackupRetentionPolicies\BackupRetentionPoliciesController@getActions');

                Route::get('{iaas_backup_retention_policies}/tags', 'BackupRetentionPolicies\BackupRetentionPoliciesController@tags');
                Route::post('{iaas_backup_retention_policies}/tags', 'BackupRetentionPolicies\BackupRetentionPoliciesController@saveTags');
                Route::get('{iaas_backup_retention_policies}/addresses', 'BackupRetentionPolicies\BackupRetentionPoliciesController@addresses');
                Route::post('{iaas_backup_retention_policies}/addresses', 'BackupRetentionPolicies\BackupRetentionPoliciesController@saveAddresses');

                Route::get('/{iaas_backup_retention_policies}/{subObjects}', 'BackupRetentionPolicies\BackupRetentionPoliciesController@relatedObjects');
                Route::get('/{iaas_backup_retention_policies}', 'BackupRetentionPolicies\BackupRetentionPoliciesController@show');

                Route::post('/', 'BackupRetentionPolicies\BackupRetentionPoliciesController@store');
                Route::post('/{iaas_backup_retention_policies}/do/{action}', 'BackupRetentionPolicies\BackupRetentionPoliciesController@doAction');

                Route::patch('/{iaas_backup_retention_policies}', 'BackupRetentionPolicies\BackupRetentionPoliciesController@update');
                Route::delete('/{iaas_backup_retention_policies}', 'BackupRetentionPolicies\BackupRetentionPoliciesController@destroy');
            }
        );

        Route::prefix('datacenters')->group(
            function () {
                Route::get('/', 'Datacenters\DatacentersController@index');
                Route::get('/actions', 'Datacenters\DatacentersController@getActions');

                Route::get('{iaas_datacenters}/tags', 'Datacenters\DatacentersController@tags');
                Route::post('{iaas_datacenters}/tags', 'Datacenters\DatacentersController@saveTags');
                Route::get('{iaas_datacenters}/addresses', 'Datacenters\DatacentersController@addresses');
                Route::post('{iaas_datacenters}/addresses', 'Datacenters\DatacentersController@saveAddresses');

                Route::get('/{iaas_datacenters}/{subObjects}', 'Datacenters\DatacentersController@relatedObjects');
                Route::get('/{iaas_datacenters}', 'Datacenters\DatacentersController@show');

                Route::post('/', 'Datacenters\DatacentersController@store');
                Route::post('/{iaas_datacenters}/do/{action}', 'Datacenters\DatacentersController@doAction');

                Route::patch('/{iaas_datacenters}', 'Datacenters\DatacentersController@update');
                Route::delete('/{iaas_datacenters}', 'Datacenters\DatacentersController@destroy');
            }
        );

        //  Bring-your-own Vultr API key. Declared before the cloud-nodes group so 'vultr' is
        //  never captured as a {iaas_cloud_nodes} id.
        Route::prefix('cloud-nodes/vultr')->group(
            function () {
                Route::post('/connect', 'CloudNodes\VultrCloudNodesController@connect');
                Route::delete('/{iaas_cloud_nodes}', 'CloudNodes\VultrCloudNodesController@disconnect');
            }
        );

        //  Read-only host discovery for the New cloud node wizard (XenServer / XCP-ng). Declared before
        //  the generic cloud-nodes group so "discover-hosts" is not taken as a {iaas_cloud_nodes} id.
        Route::post('cloud-nodes/discover-hosts', 'CloudNodes\DiscoverHostsController@discover')
            ->middleware('throttle:20,1');

        //  Bring-your-own Hetzner Cloud API token (read-only). Same ordering rule as Vultr above.
        Route::prefix('cloud-nodes/hetzner')->group(
            function () {
                Route::post('/locations', 'CloudNodes\HetznerCloudNodesController@locations');
                Route::post('/connect', 'CloudNodes\HetznerCloudNodesController@connect');
                Route::delete('/{iaas_cloud_nodes}', 'CloudNodes\HetznerCloudNodesController@disconnect');
            }
        );

        //  Bring-your-own DigitalOcean API token (read-only). Same ordering rule as Vultr above.
        Route::prefix('cloud-nodes/digitalocean')->group(
            function () {
                Route::post('/locations', 'CloudNodes\DigitalOceanCloudNodesController@locations');
                Route::post('/connect', 'CloudNodes\DigitalOceanCloudNodesController@connect');
                Route::delete('/{iaas_cloud_nodes}', 'CloudNodes\DigitalOceanCloudNodesController@disconnect');
            }
        );

        Route::prefix('cloud-nodes')->group(
            function () {
                Route::get('/', 'CloudNodes\CloudNodesController@index');
                Route::get('/actions', 'CloudNodes\CloudNodesController@getActions');

                Route::get('{iaas_cloud_nodes}/tags', 'CloudNodes\CloudNodesController@tags');
                Route::post('{iaas_cloud_nodes}/tags', 'CloudNodes\CloudNodesController@saveTags');
                Route::get('{iaas_cloud_nodes}/addresses', 'CloudNodes\CloudNodesController@addresses');
                Route::post('{iaas_cloud_nodes}/addresses', 'CloudNodes\CloudNodesController@saveAddresses');

                Route::get('/{iaas_cloud_nodes}/{subObjects}', 'CloudNodes\CloudNodesController@relatedObjects');
                Route::get('/{iaas_cloud_nodes}', 'CloudNodes\CloudNodesController@show');

                Route::post('/', 'CloudNodes\CloudNodesController@store');
                Route::post('/{iaas_cloud_nodes}/do/{action}', 'CloudNodes\CloudNodesController@doAction');

                Route::patch('/{iaas_cloud_nodes}', 'CloudNodes\CloudNodesController@update');
                Route::delete('/{iaas_cloud_nodes}', 'CloudNodes\CloudNodesController@destroy');
            }
        );

        Route::prefix('storage-pools')->group(
            function () {
                Route::get('/', 'StoragePools\StoragePoolsController@index');
                Route::get('/actions', 'StoragePools\StoragePoolsController@getActions');

                Route::get('{iaas_storage_pools}/tags', 'StoragePools\StoragePoolsController@tags');
                Route::post('{iaas_storage_pools}/tags', 'StoragePools\StoragePoolsController@saveTags');
                Route::get('{iaas_storage_pools}/addresses', 'StoragePools\StoragePoolsController@addresses');
                Route::post('{iaas_storage_pools}/addresses', 'StoragePools\StoragePoolsController@saveAddresses');

                Route::get('/{iaas_storage_pools}/{subObjects}', 'StoragePools\StoragePoolsController@relatedObjects');
                Route::get('/{iaas_storage_pools}', 'StoragePools\StoragePoolsController@show');

                Route::post('/', 'StoragePools\StoragePoolsController@store');
                Route::post('/{iaas_storage_pools}/do/{action}', 'StoragePools\StoragePoolsController@doAction');

                Route::patch('/{iaas_storage_pools}', 'StoragePools\StoragePoolsController@update');
                Route::delete('/{iaas_storage_pools}', 'StoragePools\StoragePoolsController@destroy');
            }
        );

        Route::prefix('storage-members')->group(
            function () {
                Route::get('/', 'StorageMembers\StorageMembersController@index');
                Route::get('/actions', 'StorageMembers\StorageMembersController@getActions');

                Route::get('{iaas_storage_members}/tags', 'StorageMembers\StorageMembersController@tags');
                Route::post('{iaas_storage_members}/tags', 'StorageMembers\StorageMembersController@saveTags');
                Route::get('{iaas_storage_members}/addresses', 'StorageMembers\StorageMembersController@addresses');
                Route::post('{iaas_storage_members}/addresses', 'StorageMembers\StorageMembersController@saveAddresses');

                Route::get('/{iaas_storage_members}/{subObjects}', 'StorageMembers\StorageMembersController@relatedObjects');
                Route::get('/{iaas_storage_members}', 'StorageMembers\StorageMembersController@show');

                Route::post('/', 'StorageMembers\StorageMembersController@store');
                Route::post('/{iaas_storage_members}/do/{action}', 'StorageMembers\StorageMembersController@doAction');

                Route::patch('/{iaas_storage_members}', 'StorageMembers\StorageMembersController@update');
                Route::delete('/{iaas_storage_members}', 'StorageMembers\StorageMembersController@destroy');
            }
        );

        Route::prefix('network-pools')->group(
            function () {
                Route::get('/', 'NetworkPools\NetworkPoolsController@index');
                Route::get('/actions', 'NetworkPools\NetworkPoolsController@getActions');

                Route::get('{iaas_network_pools}/tags', 'NetworkPools\NetworkPoolsController@tags');
                Route::post('{iaas_network_pools}/tags', 'NetworkPools\NetworkPoolsController@saveTags');
                Route::get('{iaas_network_pools}/addresses', 'NetworkPools\NetworkPoolsController@addresses');
                Route::post('{iaas_network_pools}/addresses', 'NetworkPools\NetworkPoolsController@saveAddresses');

                Route::get('/{iaas_network_pools}/{subObjects}', 'NetworkPools\NetworkPoolsController@relatedObjects');
                Route::get('/{iaas_network_pools}', 'NetworkPools\NetworkPoolsController@show');

                Route::post('/', 'NetworkPools\NetworkPoolsController@store');
                Route::post('/{iaas_network_pools}/do/{action}', 'NetworkPools\NetworkPoolsController@doAction');

                Route::patch('/{iaas_network_pools}', 'NetworkPools\NetworkPoolsController@update');
                Route::delete('/{iaas_network_pools}', 'NetworkPools\NetworkPoolsController@destroy');
            }
        );

        Route::prefix('compute-members')->group(
            function () {
                Route::get('/', 'ComputeMembers\ComputeMembersController@index');
                Route::get('/actions', 'ComputeMembers\ComputeMembersController@getActions');

                Route::get('{iaas_compute_members}/tags', 'ComputeMembers\ComputeMembersController@tags');
                Route::post('{iaas_compute_members}/tags', 'ComputeMembers\ComputeMembersController@saveTags');
                Route::get('{iaas_compute_members}/addresses', 'ComputeMembers\ComputeMembersController@addresses');
                Route::post('{iaas_compute_members}/addresses', 'ComputeMembers\ComputeMembersController@saveAddresses');

                Route::get('/{iaas_compute_members}/{subObjects}', 'ComputeMembers\ComputeMembersController@relatedObjects');
                Route::get('/{iaas_compute_members}', 'ComputeMembers\ComputeMembersController@show');

                Route::post('/', 'ComputeMembers\ComputeMembersController@store');
                Route::post('/{iaas_compute_members}/do/{action}', 'ComputeMembers\ComputeMembersController@doAction');

                // Evacuation of this host: find a plan (read only), then approve the edited plan (pending warm migrations only)
                Route::post('/{iaas_compute_members}/evacuation-plan', 'ComputeMembers\ComputeMembersController@evacuationPlan');
                Route::post('/{iaas_compute_members}/evacuation-validate', 'ComputeMembers\ComputeMembersController@evacuationValidate');
                Route::post('/{iaas_compute_members}/evacuation-approve', 'ComputeMembers\ComputeMembersController@evacuationApprove');

                Route::patch('/{iaas_compute_members}', 'ComputeMembers\ComputeMembersController@update');
                Route::delete('/{iaas_compute_members}', 'ComputeMembers\ComputeMembersController@destroy');
            }
        );

        Route::prefix('network-members')->group(
            function () {
                Route::get('/', 'NetworkMembers\NetworkMembersController@index');
                Route::get('/actions', 'NetworkMembers\NetworkMembersController@getActions');

                Route::get('{iaas_network_members}/tags', 'NetworkMembers\NetworkMembersController@tags');
                Route::post('{iaas_network_members}/tags', 'NetworkMembers\NetworkMembersController@saveTags');
                Route::get('{iaas_network_members}/addresses', 'NetworkMembers\NetworkMembersController@addresses');
                Route::post('{iaas_network_members}/addresses', 'NetworkMembers\NetworkMembersController@saveAddresses');

                Route::get('/{iaas_network_members}/{subObjects}', 'NetworkMembers\NetworkMembersController@relatedObjects');
                Route::get('/{iaas_network_members}', 'NetworkMembers\NetworkMembersController@show');

                Route::post('/', 'NetworkMembers\NetworkMembersController@store');
                Route::post('/{iaas_network_members}/do/{action}', 'NetworkMembers\NetworkMembersController@doAction');

                Route::patch('/{iaas_network_members}', 'NetworkMembers\NetworkMembersController@update');
                Route::delete('/{iaas_network_members}', 'NetworkMembers\NetworkMembersController@destroy');
            }
        );

        Route::prefix('compute-pools')->group(
            function () {
                Route::get('/', 'ComputePools\ComputePoolsController@index');
                Route::get('/actions', 'ComputePools\ComputePoolsController@getActions');

                Route::get('{iaas_compute_pools}/tags', 'ComputePools\ComputePoolsController@tags');
                Route::post('{iaas_compute_pools}/tags', 'ComputePools\ComputePoolsController@saveTags');
                Route::get('{iaas_compute_pools}/addresses', 'ComputePools\ComputePoolsController@addresses');
                Route::post('{iaas_compute_pools}/addresses', 'ComputePools\ComputePoolsController@saveAddresses');

                Route::get('/{iaas_compute_pools}/{subObjects}', 'ComputePools\ComputePoolsController@relatedObjects');
                Route::get('/{iaas_compute_pools}', 'ComputePools\ComputePoolsController@show');

                Route::post('/', 'ComputePools\ComputePoolsController@store');
                Route::post('/{iaas_compute_pools}/do/{action}', 'ComputePools\ComputePoolsController@doAction');

                Route::patch('/{iaas_compute_pools}', 'ComputePools\ComputePoolsController@update');
                Route::delete('/{iaas_compute_pools}', 'ComputePools\ComputePoolsController@destroy');
            }
        );

        Route::prefix('compute-member-network-interfaces')->group(
            function () {
                Route::get('/', 'ComputeMemberNetworkInterfaces\ComputeMemberNetworkInterfacesController@index');
                Route::get('/actions', 'ComputeMemberNetworkInterfaces\ComputeMemberNetworkInterfacesController@getActions');

                Route::get('{icmni}/tags', 'ComputeMemberNetworkInterfaces\ComputeMemberNetworkInterfacesController@tags');
                Route::post('{icmni}/tags', 'ComputeMemberNetworkInterfaces\ComputeMemberNetworkInterfacesController@saveTags');
                Route::get('{icmni}/addresses', 'ComputeMemberNetworkInterfaces\ComputeMemberNetworkInterfacesController@addresses');
                Route::post('{icmni}/addresses', 'ComputeMemberNetworkInterfaces\ComputeMemberNetworkInterfacesController@saveAddresses');

                Route::get('/{icmni}/{subObjects}', 'ComputeMemberNetworkInterfaces\ComputeMemberNetworkInterfacesController@relatedObjects');
                Route::get('/{icmni}', 'ComputeMemberNetworkInterfaces\ComputeMemberNetworkInterfacesController@show');

                Route::post('/', 'ComputeMemberNetworkInterfaces\ComputeMemberNetworkInterfacesController@store');
                Route::post('/{icmni}/do/{action}', 'ComputeMemberNetworkInterfaces\ComputeMemberNetworkInterfacesController@doAction');

                Route::patch('/{icmni}', 'ComputeMemberNetworkInterfaces\ComputeMemberNetworkInterfacesController@update');
                Route::delete('/{icmni}', 'ComputeMemberNetworkInterfaces\ComputeMemberNetworkInterfacesController@destroy');
            }
        );

        Route::prefix('compute-member-stats')->group(
            function () {
                Route::get('/', 'ComputeMemberStats\ComputeMemberStatsController@index');
                Route::get('/actions', 'ComputeMemberStats\ComputeMemberStatsController@getActions');

                Route::get('{iaas_compute_member_stats}/tags', 'ComputeMemberStats\ComputeMemberStatsController@tags');
                Route::post('{iaas_compute_member_stats}/tags', 'ComputeMemberStats\ComputeMemberStatsController@saveTags');
                Route::get('{iaas_compute_member_stats}/addresses', 'ComputeMemberStats\ComputeMemberStatsController@addresses');
                Route::post('{iaas_compute_member_stats}/addresses', 'ComputeMemberStats\ComputeMemberStatsController@saveAddresses');

                Route::get('/{iaas_compute_member_stats}/{subObjects}', 'ComputeMemberStats\ComputeMemberStatsController@relatedObjects');
                Route::get('/{iaas_compute_member_stats}', 'ComputeMemberStats\ComputeMemberStatsController@show');

                Route::post('/', 'ComputeMemberStats\ComputeMemberStatsController@store');
                Route::post('/{iaas_compute_member_stats}/do/{action}', 'ComputeMemberStats\ComputeMemberStatsController@doAction');

                Route::patch('/{iaas_compute_member_stats}', 'ComputeMemberStats\ComputeMemberStatsController@update');
                Route::delete('/{iaas_compute_member_stats}', 'ComputeMemberStats\ComputeMemberStatsController@destroy');
            }
        );

        Route::prefix('env-var-group-vars')->group(
            function () {
                Route::get('/', 'EnvVarGroupVars\EnvVarGroupVarsController@index');
                Route::get('/actions', 'EnvVarGroupVars\EnvVarGroupVarsController@getActions');

                Route::get('{iaas_env_var_group_vars}/tags', 'EnvVarGroupVars\EnvVarGroupVarsController@tags');
                Route::post('{iaas_env_var_group_vars}/tags', 'EnvVarGroupVars\EnvVarGroupVarsController@saveTags');
                Route::get('{iaas_env_var_group_vars}/addresses', 'EnvVarGroupVars\EnvVarGroupVarsController@addresses');
                Route::post('{iaas_env_var_group_vars}/addresses', 'EnvVarGroupVars\EnvVarGroupVarsController@saveAddresses');

                Route::get('/{iaas_env_var_group_vars}/{subObjects}', 'EnvVarGroupVars\EnvVarGroupVarsController@relatedObjects');
                Route::get('/{iaas_env_var_group_vars}', 'EnvVarGroupVars\EnvVarGroupVarsController@show');

                Route::post('/', 'EnvVarGroupVars\EnvVarGroupVarsController@store');
                Route::post('/{iaas_env_var_group_vars}/do/{action}', 'EnvVarGroupVars\EnvVarGroupVarsController@doAction');

                Route::patch('/{iaas_env_var_group_vars}', 'EnvVarGroupVars\EnvVarGroupVarsController@update');
                Route::delete('/{iaas_env_var_group_vars}', 'EnvVarGroupVars\EnvVarGroupVarsController@destroy');
            }
        );

        Route::prefix('dhcp-servers')->group(
            function () {
                Route::get('/', 'DhcpServers\DhcpServersController@index');
                Route::get('/actions', 'DhcpServers\DhcpServersController@getActions');

                Route::get('{iaas_dhcp_servers}/tags', 'DhcpServers\DhcpServersController@tags');
                Route::post('{iaas_dhcp_servers}/tags', 'DhcpServers\DhcpServersController@saveTags');
                Route::get('{iaas_dhcp_servers}/addresses', 'DhcpServers\DhcpServersController@addresses');
                Route::post('{iaas_dhcp_servers}/addresses', 'DhcpServers\DhcpServersController@saveAddresses');

                Route::get('/{iaas_dhcp_servers}/{subObjects}', 'DhcpServers\DhcpServersController@relatedObjects');
                Route::get('/{iaas_dhcp_servers}', 'DhcpServers\DhcpServersController@show');

                Route::post('/', 'DhcpServers\DhcpServersController@store');
                Route::post('/{iaas_dhcp_servers}/do/{action}', 'DhcpServers\DhcpServersController@doAction');

                Route::patch('/{iaas_dhcp_servers}', 'DhcpServers\DhcpServersController@update');
                Route::delete('/{iaas_dhcp_servers}', 'DhcpServers\DhcpServersController@destroy');
            }
        );

        Route::prefix('compute-member-storage-volumes')->group(
            function () {
                Route::get('/', 'ComputeMemberStorageVolumes\ComputeMemberStorageVolumesController@index');
                Route::get('/actions', 'ComputeMemberStorageVolumes\ComputeMemberStorageVolumesController@getActions');

                Route::get('{icmsv}/tags', 'ComputeMemberStorageVolumes\ComputeMemberStorageVolumesController@tags');
                Route::post('{icmsv}/tags', 'ComputeMemberStorageVolumes\ComputeMemberStorageVolumesController@saveTags');
                Route::get('{icmsv}/addresses', 'ComputeMemberStorageVolumes\ComputeMemberStorageVolumesController@addresses');
                Route::post('{icmsv}/addresses', 'ComputeMemberStorageVolumes\ComputeMemberStorageVolumesController@saveAddresses');

                Route::get('/{icmsv}/{subObjects}', 'ComputeMemberStorageVolumes\ComputeMemberStorageVolumesController@relatedObjects');
                Route::get('/{icmsv}', 'ComputeMemberStorageVolumes\ComputeMemberStorageVolumesController@show');

                Route::post('/', 'ComputeMemberStorageVolumes\ComputeMemberStorageVolumesController@store');
                Route::post('/{icmsv}/do/{action}', 'ComputeMemberStorageVolumes\ComputeMemberStorageVolumesController@doAction');

                Route::patch('/{icmsv}', 'ComputeMemberStorageVolumes\ComputeMemberStorageVolumesController@update');
                Route::delete('/{icmsv}', 'ComputeMemberStorageVolumes\ComputeMemberStorageVolumesController@destroy');
            }
        );

        Route::prefix('compute-member-tasks')->group(
            function () {
                Route::get('/', 'ComputeMemberTasks\ComputeMemberTasksController@index');
                Route::get('/actions', 'ComputeMemberTasks\ComputeMemberTasksController@getActions');

                Route::get('{iaas_compute_member_tasks}/tags', 'ComputeMemberTasks\ComputeMemberTasksController@tags');
                Route::post('{iaas_compute_member_tasks}/tags', 'ComputeMemberTasks\ComputeMemberTasksController@saveTags');
                Route::get('{iaas_compute_member_tasks}/addresses', 'ComputeMemberTasks\ComputeMemberTasksController@addresses');
                Route::post('{iaas_compute_member_tasks}/addresses', 'ComputeMemberTasks\ComputeMemberTasksController@saveAddresses');

                Route::get('/{iaas_compute_member_tasks}/{subObjects}', 'ComputeMemberTasks\ComputeMemberTasksController@relatedObjects');
                Route::get('/{iaas_compute_member_tasks}', 'ComputeMemberTasks\ComputeMemberTasksController@show');

                Route::post('/', 'ComputeMemberTasks\ComputeMemberTasksController@store');
                Route::post('/{iaas_compute_member_tasks}/do/{action}', 'ComputeMemberTasks\ComputeMemberTasksController@doAction');

                Route::patch('/{iaas_compute_member_tasks}', 'ComputeMemberTasks\ComputeMemberTasksController@update');
                Route::delete('/{iaas_compute_member_tasks}', 'ComputeMemberTasks\ComputeMemberTasksController@destroy');
            }
        );

        Route::prefix('storage-volumes')->group(
            function () {
                Route::get('/', 'StorageVolumes\StorageVolumesController@index');
                Route::get('/actions', 'StorageVolumes\StorageVolumesController@getActions');

                Route::get('{iaas_storage_volumes}/tags', 'StorageVolumes\StorageVolumesController@tags');
                Route::post('{iaas_storage_volumes}/tags', 'StorageVolumes\StorageVolumesController@saveTags');
                Route::get('{iaas_storage_volumes}/addresses', 'StorageVolumes\StorageVolumesController@addresses');
                Route::post('{iaas_storage_volumes}/addresses', 'StorageVolumes\StorageVolumesController@saveAddresses');

                Route::get('/{iaas_storage_volumes}/{subObjects}', 'StorageVolumes\StorageVolumesController@relatedObjects');
                Route::get('/{iaas_storage_volumes}', 'StorageVolumes\StorageVolumesController@show');

                Route::post('/', 'StorageVolumes\StorageVolumesController@store');
                Route::post('/{iaas_storage_volumes}/do/{action}', 'StorageVolumes\StorageVolumesController@doAction');

                Route::patch('/{iaas_storage_volumes}', 'StorageVolumes\StorageVolumesController@update');
                Route::delete('/{iaas_storage_volumes}', 'StorageVolumes\StorageVolumesController@destroy');
            }
        );

        Route::prefix('compute-member-events')->group(
            function () {
                Route::get('/', 'ComputeMemberEvents\ComputeMemberEventsController@index');
                Route::get('/actions', 'ComputeMemberEvents\ComputeMemberEventsController@getActions');

                Route::get('{iaas_compute_member_events}/tags', 'ComputeMemberEvents\ComputeMemberEventsController@tags');
                Route::post('{iaas_compute_member_events}/tags', 'ComputeMemberEvents\ComputeMemberEventsController@saveTags');
                Route::get('{iaas_compute_member_events}/addresses', 'ComputeMemberEvents\ComputeMemberEventsController@addresses');
                Route::post('{iaas_compute_member_events}/addresses', 'ComputeMemberEvents\ComputeMemberEventsController@saveAddresses');

                Route::get('/{iaas_compute_member_events}/{subObjects}', 'ComputeMemberEvents\ComputeMemberEventsController@relatedObjects');
                Route::get('/{iaas_compute_member_events}', 'ComputeMemberEvents\ComputeMemberEventsController@show');

                Route::post('/', 'ComputeMemberEvents\ComputeMemberEventsController@store');
                Route::post('/{iaas_compute_member_events}/do/{action}', 'ComputeMemberEvents\ComputeMemberEventsController@doAction');

                Route::patch('/{iaas_compute_member_events}', 'ComputeMemberEvents\ComputeMemberEventsController@update');
                Route::delete('/{iaas_compute_member_events}', 'ComputeMemberEvents\ComputeMemberEventsController@destroy');
            }
        );

        Route::prefix('compute-member-metrics')->group(
            function () {
                Route::get('/', 'ComputeMemberMetrics\ComputeMemberMetricsController@index');
                Route::get('/actions', 'ComputeMemberMetrics\ComputeMemberMetricsController@getActions');

                Route::get('{iaas_compute_member_metrics}/tags', 'ComputeMemberMetrics\ComputeMemberMetricsController@tags');
                Route::post('{iaas_compute_member_metrics}/tags', 'ComputeMemberMetrics\ComputeMemberMetricsController@saveTags');
                Route::get('{iaas_compute_member_metrics}/addresses', 'ComputeMemberMetrics\ComputeMemberMetricsController@addresses');
                Route::post('{iaas_compute_member_metrics}/addresses', 'ComputeMemberMetrics\ComputeMemberMetricsController@saveAddresses');

                Route::get('/{iaas_compute_member_metrics}/{subObjects}', 'ComputeMemberMetrics\ComputeMemberMetricsController@relatedObjects');
                Route::get('/{iaas_compute_member_metrics}', 'ComputeMemberMetrics\ComputeMemberMetricsController@show');

                Route::post('/', 'ComputeMemberMetrics\ComputeMemberMetricsController@store');
                Route::post('/{iaas_compute_member_metrics}/do/{action}', 'ComputeMemberMetrics\ComputeMemberMetricsController@doAction');

                Route::patch('/{iaas_compute_member_metrics}', 'ComputeMemberMetrics\ComputeMemberMetricsController@update');
                Route::delete('/{iaas_compute_member_metrics}', 'ComputeMemberMetrics\ComputeMemberMetricsController@destroy');
            }
        );

        Route::prefix('ip-address-history')->group(
            function () {
                Route::get('/', 'IpAddressHistory\IpAddressHistoryController@index');
                Route::get('/actions', 'IpAddressHistory\IpAddressHistoryController@getActions');

                Route::get('{iaas_ip_address_history}/tags', 'IpAddressHistory\IpAddressHistoryController@tags');
                Route::post('{iaas_ip_address_history}/tags', 'IpAddressHistory\IpAddressHistoryController@saveTags');
                Route::get('{iaas_ip_address_history}/addresses', 'IpAddressHistory\IpAddressHistoryController@addresses');
                Route::post('{iaas_ip_address_history}/addresses', 'IpAddressHistory\IpAddressHistoryController@saveAddresses');

                Route::get('/{iaas_ip_address_history}/{subObjects}', 'IpAddressHistory\IpAddressHistoryController@relatedObjects');
                Route::get('/{iaas_ip_address_history}', 'IpAddressHistory\IpAddressHistoryController@show');

                Route::post('/', 'IpAddressHistory\IpAddressHistoryController@store');
                Route::post('/{iaas_ip_address_history}/do/{action}', 'IpAddressHistory\IpAddressHistoryController@doAction');

                Route::patch('/{iaas_ip_address_history}', 'IpAddressHistory\IpAddressHistoryController@update');
                Route::delete('/{iaas_ip_address_history}', 'IpAddressHistory\IpAddressHistoryController@destroy');
            }
        );

        Route::prefix('network-member-devices')->group(
            function () {
                Route::get('/', 'NetworkMemberDevices\NetworkMemberDevicesController@index');
                Route::get('/actions', 'NetworkMemberDevices\NetworkMemberDevicesController@getActions');

                Route::get('{iaas_network_member_devices}/tags', 'NetworkMemberDevices\NetworkMemberDevicesController@tags');
                Route::post('{iaas_network_member_devices}/tags', 'NetworkMemberDevices\NetworkMemberDevicesController@saveTags');
                Route::get('{iaas_network_member_devices}/addresses', 'NetworkMemberDevices\NetworkMemberDevicesController@addresses');
                Route::post('{iaas_network_member_devices}/addresses', 'NetworkMemberDevices\NetworkMemberDevicesController@saveAddresses');

                Route::get('/{iaas_network_member_devices}/{subObjects}', 'NetworkMemberDevices\NetworkMemberDevicesController@relatedObjects');
                Route::get('/{iaas_network_member_devices}', 'NetworkMemberDevices\NetworkMemberDevicesController@show');

                Route::post('/', 'NetworkMemberDevices\NetworkMemberDevicesController@store');
                Route::post('/{iaas_network_member_devices}/do/{action}', 'NetworkMemberDevices\NetworkMemberDevicesController@doAction');

                Route::patch('/{iaas_network_member_devices}', 'NetworkMemberDevices\NetworkMemberDevicesController@update');
                Route::delete('/{iaas_network_member_devices}', 'NetworkMemberDevices\NetworkMemberDevicesController@destroy');
            }
        );

        Route::prefix('networks')->group(
            function () {
                Route::get('/', 'Networks\NetworksController@index');
                Route::get('/actions', 'Networks\NetworksController@getActions');

                Route::get('{iaas_networks}/tags', 'Networks\NetworksController@tags');
                Route::post('{iaas_networks}/tags', 'Networks\NetworksController@saveTags');
                Route::get('{iaas_networks}/addresses', 'Networks\NetworksController@addresses');
                Route::post('{iaas_networks}/addresses', 'Networks\NetworksController@saveAddresses');

                Route::get('/{iaas_networks}/{subObjects}', 'Networks\NetworksController@relatedObjects');
                Route::get('/{iaas_networks}', 'Networks\NetworksController@show');

                Route::post('/', 'Networks\NetworksController@store');
                Route::post('/{iaas_networks}/do/{action}', 'Networks\NetworksController@doAction');

                Route::patch('/{iaas_networks}', 'Networks\NetworksController@update');
                Route::delete('/{iaas_networks}', 'Networks\NetworksController@destroy');
            }
        );

        Route::prefix('env-var-groups')->group(
            function () {
                Route::get('/', 'EnvVarGroups\EnvVarGroupsController@index');
                Route::get('/actions', 'EnvVarGroups\EnvVarGroupsController@getActions');

                Route::get('{iaas_env_var_groups}/tags', 'EnvVarGroups\EnvVarGroupsController@tags');
                Route::post('{iaas_env_var_groups}/tags', 'EnvVarGroups\EnvVarGroupsController@saveTags');
                Route::get('{iaas_env_var_groups}/addresses', 'EnvVarGroups\EnvVarGroupsController@addresses');
                Route::post('{iaas_env_var_groups}/addresses', 'EnvVarGroups\EnvVarGroupsController@saveAddresses');

                Route::get('/{iaas_env_var_groups}/{subObjects}', 'EnvVarGroups\EnvVarGroupsController@relatedObjects');
                Route::get('/{iaas_env_var_groups}', 'EnvVarGroups\EnvVarGroupsController@show');

                Route::post('/', 'EnvVarGroups\EnvVarGroupsController@store');
                Route::post('/{iaas_env_var_groups}/do/{action}', 'EnvVarGroups\EnvVarGroupsController@doAction');

                Route::patch('/{iaas_env_var_groups}', 'EnvVarGroups\EnvVarGroupsController@update');
                Route::delete('/{iaas_env_var_groups}', 'EnvVarGroups\EnvVarGroupsController@destroy');
            }
        );

        Route::prefix('gateways')->group(
            function () {
                Route::get('/', 'Gateways\GatewaysController@index');
                Route::get('/actions', 'Gateways\GatewaysController@getActions');

                Route::get('{iaas_gateways}/tags', 'Gateways\GatewaysController@tags');
                Route::post('{iaas_gateways}/tags', 'Gateways\GatewaysController@saveTags');
                Route::get('{iaas_gateways}/addresses', 'Gateways\GatewaysController@addresses');
                Route::post('{iaas_gateways}/addresses', 'Gateways\GatewaysController@saveAddresses');

                Route::get('{iaas_gateways}/health', 'Gateways\GatewaysController@health');


                //  Configuration document (gateway.json, schema v1) - see docs/gateways/gateway-config-schema.md.
                //  {path} walks the document, e.g. dhcp/servers/dh-0001/static_mappings/sm-0002.
                Route::get('{iaas_gateways}/config', 'Gateways\GatewayConfigurationController@show');
                Route::put('{iaas_gateways}/config', 'Gateways\GatewayConfigurationController@replace');
                Route::get('{iaas_gateways}/config/{path}', 'Gateways\GatewayConfigurationController@node')->where('path', '.+');
                Route::post('{iaas_gateways}/config/{path}', 'Gateways\GatewayConfigurationController@store')->where('path', '.+');
                Route::put('{iaas_gateways}/config/{path}', 'Gateways\GatewayConfigurationController@update')->where('path', '.+');
                Route::patch('{iaas_gateways}/config/{path}', 'Gateways\GatewayConfigurationController@patch')->where('path', '.+');
                Route::delete('{iaas_gateways}/config/{path}', 'Gateways\GatewayConfigurationController@destroy')->where('path', '.+');


                Route::get('/{iaas_gateways}/{subObjects}', 'Gateways\GatewaysController@relatedObjects');
                Route::get('/{iaas_gateways}', 'Gateways\GatewaysController@show');

                Route::post('/', 'Gateways\GatewaysController@store');
                Route::post('/{iaas_gateways}/do/{action}', 'Gateways\GatewaysController@doAction');

                Route::patch('/{iaas_gateways}', 'Gateways\GatewaysController@update');
                Route::delete('/{iaas_gateways}', 'Gateways\GatewaysController@destroy');
            }
        );

        Route::prefix('licences')->group(
            function () {
                Route::get('/', 'Licences\LicencesController@index');
                Route::get('/actions', 'Licences\LicencesController@getActions');

                Route::get('{iaas_licences}/tags', 'Licences\LicencesController@tags');
                Route::post('{iaas_licences}/tags', 'Licences\LicencesController@saveTags');
                Route::get('{iaas_licences}/addresses', 'Licences\LicencesController@addresses');
                Route::post('{iaas_licences}/addresses', 'Licences\LicencesController@saveAddresses');

                Route::get('/{iaas_licences}/{subObjects}', 'Licences\LicencesController@relatedObjects');
                Route::get('/{iaas_licences}', 'Licences\LicencesController@show');

                Route::post('/', 'Licences\LicencesController@store');
                Route::post('/{iaas_licences}/do/{action}', 'Licences\LicencesController@doAction');

                Route::patch('/{iaas_licences}', 'Licences\LicencesController@update');
                Route::delete('/{iaas_licences}', 'Licences\LicencesController@destroy');
            }
        );

        Route::prefix('monitoring-instances')->group(
            function () {
                Route::get('/', 'MonitoringInstances\MonitoringInstancesController@index');
                Route::get('/actions', 'MonitoringInstances\MonitoringInstancesController@getActions');

                Route::get('{iaas_monitoring_instances}/tags', 'MonitoringInstances\MonitoringInstancesController@tags');
                Route::post('{iaas_monitoring_instances}/tags', 'MonitoringInstances\MonitoringInstancesController@saveTags');
                Route::get('{iaas_monitoring_instances}/addresses', 'MonitoringInstances\MonitoringInstancesController@addresses');
                Route::post('{iaas_monitoring_instances}/addresses', 'MonitoringInstances\MonitoringInstancesController@saveAddresses');

                Route::get('/{iaas_monitoring_instances}/{subObjects}', 'MonitoringInstances\MonitoringInstancesController@relatedObjects');
                Route::get('/{iaas_monitoring_instances}', 'MonitoringInstances\MonitoringInstancesController@show');

                Route::post('/', 'MonitoringInstances\MonitoringInstancesController@store');
                Route::post('/{iaas_monitoring_instances}/do/{action}', 'MonitoringInstances\MonitoringInstancesController@doAction');

                Route::patch('/{iaas_monitoring_instances}', 'MonitoringInstances\MonitoringInstancesController@update');
                Route::delete('/{iaas_monitoring_instances}', 'MonitoringInstances\MonitoringInstancesController@destroy');
            }
        );

        Route::prefix('ip-addresses')->group(
            function () {
                Route::get('/', 'IpAddresses\IpAddressesController@index');
                Route::get('/actions', 'IpAddresses\IpAddressesController@getActions');

                Route::get('{iaas_ip_addresses}/tags', 'IpAddresses\IpAddressesController@tags');
                Route::post('{iaas_ip_addresses}/tags', 'IpAddresses\IpAddressesController@saveTags');
                Route::get('{iaas_ip_addresses}/addresses', 'IpAddresses\IpAddressesController@addresses');
                Route::post('{iaas_ip_addresses}/addresses', 'IpAddresses\IpAddressesController@saveAddresses');

                Route::get('/{iaas_ip_addresses}/{subObjects}', 'IpAddresses\IpAddressesController@relatedObjects');
                Route::get('/{iaas_ip_addresses}', 'IpAddresses\IpAddressesController@show');

                Route::post('/', 'IpAddresses\IpAddressesController@store');
                Route::post('/{iaas_ip_addresses}/do/{action}', 'IpAddresses\IpAddressesController@doAction');

                Route::patch('/{iaas_ip_addresses}', 'IpAddresses\IpAddressesController@update');
                Route::delete('/{iaas_ip_addresses}', 'IpAddresses\IpAddressesController@destroy');
            }
        );

        Route::prefix('virtual-disk-images')->group(
            function () {
                Route::get('/', 'VirtualDiskImages\VirtualDiskImagesController@index');
                Route::get('/actions', 'VirtualDiskImages\VirtualDiskImagesController@getActions');

                Route::get('{iaas_virtual_disk_images}/tags', 'VirtualDiskImages\VirtualDiskImagesController@tags');
                Route::post('{iaas_virtual_disk_images}/tags', 'VirtualDiskImages\VirtualDiskImagesController@saveTags');
                Route::get('{iaas_virtual_disk_images}/addresses', 'VirtualDiskImages\VirtualDiskImagesController@addresses');
                Route::post('{iaas_virtual_disk_images}/addresses', 'VirtualDiskImages\VirtualDiskImagesController@saveAddresses');

                Route::get('/{iaas_virtual_disk_images}/{subObjects}', 'VirtualDiskImages\VirtualDiskImagesController@relatedObjects');
                Route::get('/{iaas_virtual_disk_images}', 'VirtualDiskImages\VirtualDiskImagesController@show');

                Route::post('/', 'VirtualDiskImages\VirtualDiskImagesController@store');
                Route::post('/{iaas_virtual_disk_images}/do/{action}', 'VirtualDiskImages\VirtualDiskImagesController@doAction');

                Route::patch('/{iaas_virtual_disk_images}', 'VirtualDiskImages\VirtualDiskImagesController@update');
                Route::delete('/{iaas_virtual_disk_images}', 'VirtualDiskImages\VirtualDiskImagesController@destroy');
            }
        );

        Route::prefix('storage-member-stats')->group(
            function () {
                Route::get('/', 'StorageMemberStats\StorageMemberStatsController@index');
                Route::get('/actions', 'StorageMemberStats\StorageMemberStatsController@getActions');

                Route::get('{iaas_storage_member_stats}/tags', 'StorageMemberStats\StorageMemberStatsController@tags');
                Route::post('{iaas_storage_member_stats}/tags', 'StorageMemberStats\StorageMemberStatsController@saveTags');
                Route::get('{iaas_storage_member_stats}/addresses', 'StorageMemberStats\StorageMemberStatsController@addresses');
                Route::post('{iaas_storage_member_stats}/addresses', 'StorageMemberStats\StorageMemberStatsController@saveAddresses');

                Route::get('/{iaas_storage_member_stats}/{subObjects}', 'StorageMemberStats\StorageMemberStatsController@relatedObjects');
                Route::get('/{iaas_storage_member_stats}', 'StorageMemberStats\StorageMemberStatsController@show');

                Route::post('/', 'StorageMemberStats\StorageMemberStatsController@store');
                Route::post('/{iaas_storage_member_stats}/do/{action}', 'StorageMemberStats\StorageMemberStatsController@doAction');

                Route::patch('/{iaas_storage_member_stats}', 'StorageMemberStats\StorageMemberStatsController@update');
                Route::delete('/{iaas_storage_member_stats}', 'StorageMemberStats\StorageMemberStatsController@destroy');
            }
        );

        Route::prefix('network-stats')->group(
            function () {
                Route::get('/', 'NetworkStats\NetworkStatsController@index');
                Route::get('/actions', 'NetworkStats\NetworkStatsController@getActions');

                Route::get('{iaas_network_stats}/tags', 'NetworkStats\NetworkStatsController@tags');
                Route::post('{iaas_network_stats}/tags', 'NetworkStats\NetworkStatsController@saveTags');
                Route::get('{iaas_network_stats}/addresses', 'NetworkStats\NetworkStatsController@addresses');
                Route::post('{iaas_network_stats}/addresses', 'NetworkStats\NetworkStatsController@saveAddresses');

                Route::get('/{iaas_network_stats}/{subObjects}', 'NetworkStats\NetworkStatsController@relatedObjects');
                Route::get('/{iaas_network_stats}', 'NetworkStats\NetworkStatsController@show');

                Route::post('/', 'NetworkStats\NetworkStatsController@store');
                Route::post('/{iaas_network_stats}/do/{action}', 'NetworkStats\NetworkStatsController@doAction');

                Route::patch('/{iaas_network_stats}', 'NetworkStats\NetworkStatsController@update');
                Route::delete('/{iaas_network_stats}', 'NetworkStats\NetworkStatsController@destroy');
            }
        );

        Route::prefix('storage-volume-stats')->group(
            function () {
                Route::get('/', 'StorageVolumeStats\StorageVolumeStatsController@index');
                Route::get('/actions', 'StorageVolumeStats\StorageVolumeStatsController@getActions');

                Route::get('{iaas_storage_volume_stats}/tags', 'StorageVolumeStats\StorageVolumeStatsController@tags');
                Route::post('{iaas_storage_volume_stats}/tags', 'StorageVolumeStats\StorageVolumeStatsController@saveTags');
                Route::get('{iaas_storage_volume_stats}/addresses', 'StorageVolumeStats\StorageVolumeStatsController@addresses');
                Route::post('{iaas_storage_volume_stats}/addresses', 'StorageVolumeStats\StorageVolumeStatsController@saveAddresses');

                Route::get('/{iaas_storage_volume_stats}/{subObjects}', 'StorageVolumeStats\StorageVolumeStatsController@relatedObjects');
                Route::get('/{iaas_storage_volume_stats}', 'StorageVolumeStats\StorageVolumeStatsController@show');

                Route::post('/', 'StorageVolumeStats\StorageVolumeStatsController@store');
                Route::post('/{iaas_storage_volume_stats}/do/{action}', 'StorageVolumeStats\StorageVolumeStatsController@doAction');

                Route::patch('/{iaas_storage_volume_stats}', 'StorageVolumeStats\StorageVolumeStatsController@update');
                Route::delete('/{iaas_storage_volume_stats}', 'StorageVolumeStats\StorageVolumeStatsController@destroy');
            }
        );

        Route::prefix('repository-images')->group(
            function () {
                Route::get('/', 'RepositoryImages\RepositoryImagesController@index');
                Route::get('/actions', 'RepositoryImages\RepositoryImagesController@getActions');

                Route::get('{iaas_repository_images}/tags', 'RepositoryImages\RepositoryImagesController@tags');
                Route::post('{iaas_repository_images}/tags', 'RepositoryImages\RepositoryImagesController@saveTags');
                Route::get('{iaas_repository_images}/addresses', 'RepositoryImages\RepositoryImagesController@addresses');
                Route::post('{iaas_repository_images}/addresses', 'RepositoryImages\RepositoryImagesController@saveAddresses');

                Route::get('/{iaas_repository_images}/{subObjects}', 'RepositoryImages\RepositoryImagesController@relatedObjects');
                Route::get('/{iaas_repository_images}', 'RepositoryImages\RepositoryImagesController@show');

                Route::post('/', 'RepositoryImages\RepositoryImagesController@store');
                Route::post('/{iaas_repository_images}/do/{action}', 'RepositoryImages\RepositoryImagesController@doAction');

                Route::patch('/{iaas_repository_images}', 'RepositoryImages\RepositoryImagesController@update');
                Route::delete('/{iaas_repository_images}', 'RepositoryImages\RepositoryImagesController@destroy');
            }
        );

        Route::prefix('storage-member-devices')->group(
            function () {
                Route::get('/', 'StorageMemberDevices\StorageMemberDevicesController@index');
                Route::get('/actions', 'StorageMemberDevices\StorageMemberDevicesController@getActions');

                Route::get('{iaas_storage_member_devices}/tags', 'StorageMemberDevices\StorageMemberDevicesController@tags');
                Route::post('{iaas_storage_member_devices}/tags', 'StorageMemberDevices\StorageMemberDevicesController@saveTags');
                Route::get('{iaas_storage_member_devices}/addresses', 'StorageMemberDevices\StorageMemberDevicesController@addresses');
                Route::post('{iaas_storage_member_devices}/addresses', 'StorageMemberDevices\StorageMemberDevicesController@saveAddresses');

                Route::get('/{iaas_storage_member_devices}/{subObjects}', 'StorageMemberDevices\StorageMemberDevicesController@relatedObjects');
                Route::get('/{iaas_storage_member_devices}', 'StorageMemberDevices\StorageMemberDevicesController@show');

                Route::post('/', 'StorageMemberDevices\StorageMemberDevicesController@store');
                Route::post('/{iaas_storage_member_devices}/do/{action}', 'StorageMemberDevices\StorageMemberDevicesController@doAction');

                Route::patch('/{iaas_storage_member_devices}', 'StorageMemberDevices\StorageMemberDevicesController@update');
                Route::delete('/{iaas_storage_member_devices}', 'StorageMemberDevices\StorageMemberDevicesController@destroy');
            }
        );

        Route::prefix('virtual-machine-backups')->group(
            function () {
                Route::get('/', 'VirtualMachineBackups\VirtualMachineBackupsController@index');
                Route::get('/actions', 'VirtualMachineBackups\VirtualMachineBackupsController@getActions');

                Route::get('{iaas_virtual_machine_backups}/tags', 'VirtualMachineBackups\VirtualMachineBackupsController@tags');
                Route::post('{iaas_virtual_machine_backups}/tags', 'VirtualMachineBackups\VirtualMachineBackupsController@saveTags');
                Route::get('{iaas_virtual_machine_backups}/addresses', 'VirtualMachineBackups\VirtualMachineBackupsController@addresses');
                Route::post('{iaas_virtual_machine_backups}/addresses', 'VirtualMachineBackups\VirtualMachineBackupsController@saveAddresses');

                Route::get('/{iaas_virtual_machine_backups}/{subObjects}', 'VirtualMachineBackups\VirtualMachineBackupsController@relatedObjects');
                Route::get('/{iaas_virtual_machine_backups}', 'VirtualMachineBackups\VirtualMachineBackupsController@show');

                Route::post('/', 'VirtualMachineBackups\VirtualMachineBackupsController@store');
                Route::post('/{iaas_virtual_machine_backups}/do/{action}', 'VirtualMachineBackups\VirtualMachineBackupsController@doAction');

                Route::patch('/{iaas_virtual_machine_backups}', 'VirtualMachineBackups\VirtualMachineBackupsController@update');
                Route::delete('/{iaas_virtual_machine_backups}', 'VirtualMachineBackups\VirtualMachineBackupsController@destroy');
            }
        );

        Route::prefix('network-members-interfaces')->group(
            function () {
                Route::get('/', 'NetworkMembersInterfaces\NetworkMembersInterfacesController@index');
                Route::get('/actions', 'NetworkMembersInterfaces\NetworkMembersInterfacesController@getActions');

                Route::get('{iaas_network_members_interfaces}/tags', 'NetworkMembersInterfaces\NetworkMembersInterfacesController@tags');
                Route::post('{iaas_network_members_interfaces}/tags', 'NetworkMembersInterfaces\NetworkMembersInterfacesController@saveTags');
                Route::get('{iaas_network_members_interfaces}/addresses', 'NetworkMembersInterfaces\NetworkMembersInterfacesController@addresses');
                Route::post('{iaas_network_members_interfaces}/addresses', 'NetworkMembersInterfaces\NetworkMembersInterfacesController@saveAddresses');

                Route::get('/{iaas_network_members_interfaces}/{subObjects}', 'NetworkMembersInterfaces\NetworkMembersInterfacesController@relatedObjects');
                Route::get('/{iaas_network_members_interfaces}', 'NetworkMembersInterfaces\NetworkMembersInterfacesController@show');

                Route::post('/', 'NetworkMembersInterfaces\NetworkMembersInterfacesController@store');
                Route::post('/{iaas_network_members_interfaces}/do/{action}', 'NetworkMembersInterfaces\NetworkMembersInterfacesController@doAction');

                Route::patch('/{iaas_network_members_interfaces}', 'NetworkMembersInterfaces\NetworkMembersInterfacesController@update');
                Route::delete('/{iaas_network_members_interfaces}', 'NetworkMembersInterfaces\NetworkMembersInterfacesController@destroy');
            }
        );

        Route::prefix('ssh-public-key-virtual-machines')->group(
            function () {
                Route::get('/', 'SshPublicKeyVirtualMachines\SshPublicKeyVirtualMachinesController@index');
                Route::get('/actions', 'SshPublicKeyVirtualMachines\SshPublicKeyVirtualMachinesController@getActions');

                Route::get('{ispkvm}/tags', 'SshPublicKeyVirtualMachines\SshPublicKeyVirtualMachinesController@tags');
                Route::post('{ispkvm}/tags', 'SshPublicKeyVirtualMachines\SshPublicKeyVirtualMachinesController@saveTags');
                Route::get('{ispkvm}/addresses', 'SshPublicKeyVirtualMachines\SshPublicKeyVirtualMachinesController@addresses');
                Route::post('{ispkvm}/addresses', 'SshPublicKeyVirtualMachines\SshPublicKeyVirtualMachinesController@saveAddresses');

                Route::get('/{ispkvm}/{subObjects}', 'SshPublicKeyVirtualMachines\SshPublicKeyVirtualMachinesController@relatedObjects');
                Route::get('/{ispkvm}', 'SshPublicKeyVirtualMachines\SshPublicKeyVirtualMachinesController@show');

                Route::post('/', 'SshPublicKeyVirtualMachines\SshPublicKeyVirtualMachinesController@store');
                Route::post('/{ispkvm}/do/{action}', 'SshPublicKeyVirtualMachines\SshPublicKeyVirtualMachinesController@doAction');

                Route::patch('/{ispkvm}', 'SshPublicKeyVirtualMachines\SshPublicKeyVirtualMachinesController@update');
                Route::delete('/{ispkvm}', 'SshPublicKeyVirtualMachines\SshPublicKeyVirtualMachinesController@destroy');
            }
        );

        Route::prefix('network-pool-stats')->group(
            function () {
                Route::get('/', 'NetworkPoolStats\NetworkPoolStatsController@index');
                Route::get('/actions', 'NetworkPoolStats\NetworkPoolStatsController@getActions');

                Route::get('{iaas_network_pool_stats}/tags', 'NetworkPoolStats\NetworkPoolStatsController@tags');
                Route::post('{iaas_network_pool_stats}/tags', 'NetworkPoolStats\NetworkPoolStatsController@saveTags');
                Route::get('{iaas_network_pool_stats}/addresses', 'NetworkPoolStats\NetworkPoolStatsController@addresses');
                Route::post('{iaas_network_pool_stats}/addresses', 'NetworkPoolStats\NetworkPoolStatsController@saveAddresses');

                Route::get('/{iaas_network_pool_stats}/{subObjects}', 'NetworkPoolStats\NetworkPoolStatsController@relatedObjects');
                Route::get('/{iaas_network_pool_stats}', 'NetworkPoolStats\NetworkPoolStatsController@show');

                Route::post('/', 'NetworkPoolStats\NetworkPoolStatsController@store');
                Route::post('/{iaas_network_pool_stats}/do/{action}', 'NetworkPoolStats\NetworkPoolStatsController@doAction');

                Route::patch('/{iaas_network_pool_stats}', 'NetworkPoolStats\NetworkPoolStatsController@update');
                Route::delete('/{iaas_network_pool_stats}', 'NetworkPoolStats\NetworkPoolStatsController@destroy');
            }
        );

        Route::prefix('virtual-disk-image-stats')->group(
            function () {
                Route::get('/', 'VirtualDiskImageStats\VirtualDiskImageStatsController@index');
                Route::get('/actions', 'VirtualDiskImageStats\VirtualDiskImageStatsController@getActions');

                Route::get('{iaas_virtual_disk_image_stats}/tags', 'VirtualDiskImageStats\VirtualDiskImageStatsController@tags');
                Route::post('{iaas_virtual_disk_image_stats}/tags', 'VirtualDiskImageStats\VirtualDiskImageStatsController@saveTags');
                Route::get('{iaas_virtual_disk_image_stats}/addresses', 'VirtualDiskImageStats\VirtualDiskImageStatsController@addresses');
                Route::post('{iaas_virtual_disk_image_stats}/addresses', 'VirtualDiskImageStats\VirtualDiskImageStatsController@saveAddresses');

                Route::get('/{iaas_virtual_disk_image_stats}/{subObjects}', 'VirtualDiskImageStats\VirtualDiskImageStatsController@relatedObjects');
                Route::get('/{iaas_virtual_disk_image_stats}', 'VirtualDiskImageStats\VirtualDiskImageStatsController@show');

                Route::post('/', 'VirtualDiskImageStats\VirtualDiskImageStatsController@store');
                Route::post('/{iaas_virtual_disk_image_stats}/do/{action}', 'VirtualDiskImageStats\VirtualDiskImageStatsController@doAction');

                Route::patch('/{iaas_virtual_disk_image_stats}', 'VirtualDiskImageStats\VirtualDiskImageStatsController@update');
                Route::delete('/{iaas_virtual_disk_image_stats}', 'VirtualDiskImageStats\VirtualDiskImageStatsController@destroy');
            }
        );

        Route::prefix('repositories')->group(
            function () {
                Route::get('/', 'Repositories\RepositoriesController@index');
                Route::get('/actions', 'Repositories\RepositoriesController@getActions');

                Route::get('{iaas_repositories}/tags', 'Repositories\RepositoriesController@tags');
                Route::post('{iaas_repositories}/tags', 'Repositories\RepositoriesController@saveTags');
                Route::get('{iaas_repositories}/addresses', 'Repositories\RepositoriesController@addresses');
                Route::post('{iaas_repositories}/addresses', 'Repositories\RepositoriesController@saveAddresses');

                Route::get('/{iaas_repositories}/{subObjects}', 'Repositories\RepositoriesController@relatedObjects');
                Route::get('/{iaas_repositories}', 'Repositories\RepositoriesController@show');

                Route::post('/', 'Repositories\RepositoriesController@store');
                Route::post('/{iaas_repositories}/do/{action}', 'Repositories\RepositoriesController@doAction');

                Route::patch('/{iaas_repositories}', 'Repositories\RepositoriesController@update');
                Route::delete('/{iaas_repositories}', 'Repositories\RepositoriesController@destroy');
            }
        );

        Route::prefix('virtual-network-cards')->group(
            function () {
                Route::get('/', 'VirtualNetworkCards\VirtualNetworkCardsController@index');
                Route::get('/actions', 'VirtualNetworkCards\VirtualNetworkCardsController@getActions');

                Route::get('{iaas_virtual_network_cards}/tags', 'VirtualNetworkCards\VirtualNetworkCardsController@tags');
                Route::post('{iaas_virtual_network_cards}/tags', 'VirtualNetworkCards\VirtualNetworkCardsController@saveTags');
                Route::get('{iaas_virtual_network_cards}/addresses', 'VirtualNetworkCards\VirtualNetworkCardsController@addresses');
                Route::post('{iaas_virtual_network_cards}/addresses', 'VirtualNetworkCards\VirtualNetworkCardsController@saveAddresses');
                Route::post('{iaas_virtual_network_cards}/ip-address', 'VirtualNetworkCards\VirtualNetworkCardsController@setIpAddress');

                Route::get('/{iaas_virtual_network_cards}/{subObjects}', 'VirtualNetworkCards\VirtualNetworkCardsController@relatedObjects');
                Route::get('/{iaas_virtual_network_cards}', 'VirtualNetworkCards\VirtualNetworkCardsController@show');

                Route::post('/', 'VirtualNetworkCards\VirtualNetworkCardsController@store');
                Route::post('/{iaas_virtual_network_cards}/do/{action}', 'VirtualNetworkCards\VirtualNetworkCardsController@doAction');

                Route::patch('/{iaas_virtual_network_cards}', 'VirtualNetworkCards\VirtualNetworkCardsController@update');
                Route::delete('/{iaas_virtual_network_cards}', 'VirtualNetworkCards\VirtualNetworkCardsController@destroy');
            }
        );

        Route::prefix('virtual-machine-cpu-alerts')->group(
            function () {
                Route::get('/', 'VirtualMachineCpuAlerts\VirtualMachineCpuAlertsController@index');
                Route::get('/actions', 'VirtualMachineCpuAlerts\VirtualMachineCpuAlertsController@getActions');

                Route::get('{iaas_virtual_machine_cpu_alerts}/tags', 'VirtualMachineCpuAlerts\VirtualMachineCpuAlertsController@tags');
                Route::post('{iaas_virtual_machine_cpu_alerts}/tags', 'VirtualMachineCpuAlerts\VirtualMachineCpuAlertsController@saveTags');
                Route::get('{iaas_virtual_machine_cpu_alerts}/addresses', 'VirtualMachineCpuAlerts\VirtualMachineCpuAlertsController@addresses');
                Route::post('{iaas_virtual_machine_cpu_alerts}/addresses', 'VirtualMachineCpuAlerts\VirtualMachineCpuAlertsController@saveAddresses');

                Route::get('/{iaas_virtual_machine_cpu_alerts}/{subObjects}', 'VirtualMachineCpuAlerts\VirtualMachineCpuAlertsController@relatedObjects');
                Route::get('/{iaas_virtual_machine_cpu_alerts}', 'VirtualMachineCpuAlerts\VirtualMachineCpuAlertsController@show');

                Route::post('/', 'VirtualMachineCpuAlerts\VirtualMachineCpuAlertsController@store');
                Route::post('/{iaas_virtual_machine_cpu_alerts}/do/{action}', 'VirtualMachineCpuAlerts\VirtualMachineCpuAlertsController@doAction');

                Route::patch('/{iaas_virtual_machine_cpu_alerts}', 'VirtualMachineCpuAlerts\VirtualMachineCpuAlertsController@update');
                Route::delete('/{iaas_virtual_machine_cpu_alerts}', 'VirtualMachineCpuAlerts\VirtualMachineCpuAlertsController@destroy');
            }
        );

        Route::prefix('virtual-machine-cpu-hourly-stats')->group(
            function () {
                Route::get('/', 'VirtualMachineCpuHourlyStats\VirtualMachineCpuHourlyStatsController@index');
                Route::get('/actions', 'VirtualMachineCpuHourlyStats\VirtualMachineCpuHourlyStatsController@getActions');

                Route::get('{ivmchs}/tags', 'VirtualMachineCpuHourlyStats\VirtualMachineCpuHourlyStatsController@tags');
                Route::post('{ivmchs}/tags', 'VirtualMachineCpuHourlyStats\VirtualMachineCpuHourlyStatsController@saveTags');
                Route::get('{ivmchs}/addresses', 'VirtualMachineCpuHourlyStats\VirtualMachineCpuHourlyStatsController@addresses');
                Route::post('{ivmchs}/addresses', 'VirtualMachineCpuHourlyStats\VirtualMachineCpuHourlyStatsController@saveAddresses');

                Route::get('/{ivmchs}/{subObjects}', 'VirtualMachineCpuHourlyStats\VirtualMachineCpuHourlyStatsController@relatedObjects');
                Route::get('/{ivmchs}', 'VirtualMachineCpuHourlyStats\VirtualMachineCpuHourlyStatsController@show');

                Route::post('/', 'VirtualMachineCpuHourlyStats\VirtualMachineCpuHourlyStatsController@store');
                Route::post('/{ivmchs}/do/{action}', 'VirtualMachineCpuHourlyStats\VirtualMachineCpuHourlyStatsController@doAction');

                Route::patch('/{ivmchs}', 'VirtualMachineCpuHourlyStats\VirtualMachineCpuHourlyStatsController@update');
                Route::delete('/{ivmchs}', 'VirtualMachineCpuHourlyStats\VirtualMachineCpuHourlyStatsController@destroy');
            }
        );

        Route::prefix('virtual-machine-cpu-metrics-agg')->group(
            function () {
                Route::get('/', 'VirtualMachineCpuMetricsAgg\VirtualMachineCpuMetricsAggController@index');
                Route::get('/actions', 'VirtualMachineCpuMetricsAgg\VirtualMachineCpuMetricsAggController@getActions');

                Route::get('{ivmcma}/tags', 'VirtualMachineCpuMetricsAgg\VirtualMachineCpuMetricsAggController@tags');
                Route::post('{ivmcma}/tags', 'VirtualMachineCpuMetricsAgg\VirtualMachineCpuMetricsAggController@saveTags');
                Route::get('{ivmcma}/addresses', 'VirtualMachineCpuMetricsAgg\VirtualMachineCpuMetricsAggController@addresses');
                Route::post('{ivmcma}/addresses', 'VirtualMachineCpuMetricsAgg\VirtualMachineCpuMetricsAggController@saveAddresses');

                Route::get('/{ivmcma}/{subObjects}', 'VirtualMachineCpuMetricsAgg\VirtualMachineCpuMetricsAggController@relatedObjects');
                Route::get('/{ivmcma}', 'VirtualMachineCpuMetricsAgg\VirtualMachineCpuMetricsAggController@show');

                Route::post('/', 'VirtualMachineCpuMetricsAgg\VirtualMachineCpuMetricsAggController@store');
                Route::post('/{ivmcma}/do/{action}', 'VirtualMachineCpuMetricsAgg\VirtualMachineCpuMetricsAggController@doAction');

                Route::patch('/{ivmcma}', 'VirtualMachineCpuMetricsAgg\VirtualMachineCpuMetricsAggController@update');
                Route::delete('/{ivmcma}', 'VirtualMachineCpuMetricsAgg\VirtualMachineCpuMetricsAggController@destroy');
            }
        );

        Route::prefix('virtual-network-card-stats')->group(
            function () {
                Route::get('/', 'VirtualNetworkCardStats\VirtualNetworkCardStatsController@index');
                Route::get('/actions', 'VirtualNetworkCardStats\VirtualNetworkCardStatsController@getActions');

                Route::get('{iaas_virtual_network_card_stats}/tags', 'VirtualNetworkCardStats\VirtualNetworkCardStatsController@tags');
                Route::post('{iaas_virtual_network_card_stats}/tags', 'VirtualNetworkCardStats\VirtualNetworkCardStatsController@saveTags');
                Route::get('{iaas_virtual_network_card_stats}/addresses', 'VirtualNetworkCardStats\VirtualNetworkCardStatsController@addresses');
                Route::post('{iaas_virtual_network_card_stats}/addresses', 'VirtualNetworkCardStats\VirtualNetworkCardStatsController@saveAddresses');

                Route::get('/{iaas_virtual_network_card_stats}/{subObjects}', 'VirtualNetworkCardStats\VirtualNetworkCardStatsController@relatedObjects');
                Route::get('/{iaas_virtual_network_card_stats}', 'VirtualNetworkCardStats\VirtualNetworkCardStatsController@show');

                Route::post('/', 'VirtualNetworkCardStats\VirtualNetworkCardStatsController@store');
                Route::post('/{iaas_virtual_network_card_stats}/do/{action}', 'VirtualNetworkCardStats\VirtualNetworkCardStatsController@doAction');

                Route::patch('/{iaas_virtual_network_card_stats}', 'VirtualNetworkCardStats\VirtualNetworkCardStatsController@update');
                Route::delete('/{iaas_virtual_network_card_stats}', 'VirtualNetworkCardStats\VirtualNetworkCardStatsController@destroy');
            }
        );

        Route::prefix('virtual-machine-env-vars')->group(
            function () {
                Route::get('/', 'VirtualMachineEnvVars\VirtualMachineEnvVarsController@index');
                Route::get('/actions', 'VirtualMachineEnvVars\VirtualMachineEnvVarsController@getActions');

                Route::get('{iaas_virtual_machine_env_vars}/tags', 'VirtualMachineEnvVars\VirtualMachineEnvVarsController@tags');
                Route::post('{iaas_virtual_machine_env_vars}/tags', 'VirtualMachineEnvVars\VirtualMachineEnvVarsController@saveTags');
                Route::get('{iaas_virtual_machine_env_vars}/addresses', 'VirtualMachineEnvVars\VirtualMachineEnvVarsController@addresses');
                Route::post('{iaas_virtual_machine_env_vars}/addresses', 'VirtualMachineEnvVars\VirtualMachineEnvVarsController@saveAddresses');

                Route::get('/{iaas_virtual_machine_env_vars}/{subObjects}', 'VirtualMachineEnvVars\VirtualMachineEnvVarsController@relatedObjects');
                Route::get('/{iaas_virtual_machine_env_vars}', 'VirtualMachineEnvVars\VirtualMachineEnvVarsController@show');

                Route::post('/', 'VirtualMachineEnvVars\VirtualMachineEnvVarsController@store');
                Route::post('/{iaas_virtual_machine_env_vars}/do/{action}', 'VirtualMachineEnvVars\VirtualMachineEnvVarsController@doAction');

                Route::patch('/{iaas_virtual_machine_env_vars}', 'VirtualMachineEnvVars\VirtualMachineEnvVarsController@update');
                Route::delete('/{iaas_virtual_machine_env_vars}', 'VirtualMachineEnvVars\VirtualMachineEnvVarsController@destroy');
            }
        );

        Route::prefix('virtual-machine-env-var-groups')->group(
            function () {
                Route::get('/', 'VirtualMachineEnvVarGroups\VirtualMachineEnvVarGroupsController@index');
                Route::get('/actions', 'VirtualMachineEnvVarGroups\VirtualMachineEnvVarGroupsController@getActions');

                Route::get('{ivmevg}/tags', 'VirtualMachineEnvVarGroups\VirtualMachineEnvVarGroupsController@tags');
                Route::post('{ivmevg}/tags', 'VirtualMachineEnvVarGroups\VirtualMachineEnvVarGroupsController@saveTags');
                Route::get('{ivmevg}/addresses', 'VirtualMachineEnvVarGroups\VirtualMachineEnvVarGroupsController@addresses');
                Route::post('{ivmevg}/addresses', 'VirtualMachineEnvVarGroups\VirtualMachineEnvVarGroupsController@saveAddresses');

                Route::get('/{ivmevg}/{subObjects}', 'VirtualMachineEnvVarGroups\VirtualMachineEnvVarGroupsController@relatedObjects');
                Route::get('/{ivmevg}', 'VirtualMachineEnvVarGroups\VirtualMachineEnvVarGroupsController@show');

                Route::post('/', 'VirtualMachineEnvVarGroups\VirtualMachineEnvVarGroupsController@store');
                Route::post('/{ivmevg}/do/{action}', 'VirtualMachineEnvVarGroups\VirtualMachineEnvVarGroupsController@doAction');

                Route::patch('/{ivmevg}', 'VirtualMachineEnvVarGroups\VirtualMachineEnvVarGroupsController@update');
                Route::delete('/{ivmevg}', 'VirtualMachineEnvVarGroups\VirtualMachineEnvVarGroupsController@destroy');
            }
        );

        Route::prefix('virtual-machine-metrics')->group(
            function () {
                Route::get('/', 'VirtualMachineMetrics\VirtualMachineMetricsController@index');
                Route::get('/actions', 'VirtualMachineMetrics\VirtualMachineMetricsController@getActions');

                Route::get('{iaas_virtual_machine_metrics}/tags', 'VirtualMachineMetrics\VirtualMachineMetricsController@tags');
                Route::post('{iaas_virtual_machine_metrics}/tags', 'VirtualMachineMetrics\VirtualMachineMetricsController@saveTags');
                Route::get('{iaas_virtual_machine_metrics}/addresses', 'VirtualMachineMetrics\VirtualMachineMetricsController@addresses');
                Route::post('{iaas_virtual_machine_metrics}/addresses', 'VirtualMachineMetrics\VirtualMachineMetricsController@saveAddresses');

                Route::get('/{iaas_virtual_machine_metrics}/{subObjects}', 'VirtualMachineMetrics\VirtualMachineMetricsController@relatedObjects');
                Route::get('/{iaas_virtual_machine_metrics}', 'VirtualMachineMetrics\VirtualMachineMetricsController@show');

                Route::post('/', 'VirtualMachineMetrics\VirtualMachineMetricsController@store');
                Route::post('/{iaas_virtual_machine_metrics}/do/{action}', 'VirtualMachineMetrics\VirtualMachineMetricsController@doAction');

                Route::patch('/{iaas_virtual_machine_metrics}', 'VirtualMachineMetrics\VirtualMachineMetricsController@update');
                Route::delete('/{iaas_virtual_machine_metrics}', 'VirtualMachineMetrics\VirtualMachineMetricsController@destroy');
            }
        );

        Route::prefix('customer-resources-perspective')->group(
            function () {
                Route::get('/', 'CustomerResourcesPerspective\CustomerResourcesPerspectiveController@index');
                Route::get('/actions', 'CustomerResourcesPerspective\CustomerResourcesPerspectiveController@getActions');

                Route::get('{icrp}/tags', 'CustomerResourcesPerspective\CustomerResourcesPerspectiveController@tags');
                Route::post('{icrp}/tags', 'CustomerResourcesPerspective\CustomerResourcesPerspectiveController@saveTags');
                Route::get('{icrp}/addresses', 'CustomerResourcesPerspective\CustomerResourcesPerspectiveController@addresses');
                Route::post('{icrp}/addresses', 'CustomerResourcesPerspective\CustomerResourcesPerspectiveController@saveAddresses');

                Route::get('/{icrp}/{subObjects}', 'CustomerResourcesPerspective\CustomerResourcesPerspectiveController@relatedObjects');
                Route::get('/{icrp}', 'CustomerResourcesPerspective\CustomerResourcesPerspectiveController@show');

                Route::post('/', 'CustomerResourcesPerspective\CustomerResourcesPerspectiveController@store');
                Route::post('/{icrp}/do/{action}', 'CustomerResourcesPerspective\CustomerResourcesPerspectiveController@doAction');

                Route::patch('/{icrp}', 'CustomerResourcesPerspective\CustomerResourcesPerspectiveController@update');
                Route::delete('/{icrp}', 'CustomerResourcesPerspective\CustomerResourcesPerspectiveController@destroy');
            }
        );

        Route::prefix('account-current-stats')->group(
            function () {
                Route::get('/', 'AccountCurrentStats\AccountCurrentStatsController@index');
                Route::get('/actions', 'AccountCurrentStats\AccountCurrentStatsController@getActions');

                Route::get('{iaas_account_current_stats}/tags', 'AccountCurrentStats\AccountCurrentStatsController@tags');
                Route::post('{iaas_account_current_stats}/tags', 'AccountCurrentStats\AccountCurrentStatsController@saveTags');
                Route::get('{iaas_account_current_stats}/addresses', 'AccountCurrentStats\AccountCurrentStatsController@addresses');
                Route::post('{iaas_account_current_stats}/addresses', 'AccountCurrentStats\AccountCurrentStatsController@saveAddresses');

                Route::get('/{iaas_account_current_stats}/{subObjects}', 'AccountCurrentStats\AccountCurrentStatsController@relatedObjects');
                Route::get('/{iaas_account_current_stats}', 'AccountCurrentStats\AccountCurrentStatsController@show');

                Route::post('/', 'AccountCurrentStats\AccountCurrentStatsController@store');
                Route::post('/{iaas_account_current_stats}/do/{action}', 'AccountCurrentStats\AccountCurrentStatsController@doAction');

                Route::patch('/{iaas_account_current_stats}', 'AccountCurrentStats\AccountCurrentStatsController@update');
                Route::delete('/{iaas_account_current_stats}', 'AccountCurrentStats\AccountCurrentStatsController@destroy');
            }
        );

        Route::prefix('account-hourly-stats')->group(
            function () {
                Route::get('/', 'AccountHourlyStats\AccountHourlyStatsController@index');
                Route::get('/actions', 'AccountHourlyStats\AccountHourlyStatsController@getActions');

                Route::get('{iaas_account_hourly_stats}/tags', 'AccountHourlyStats\AccountHourlyStatsController@tags');
                Route::post('{iaas_account_hourly_stats}/tags', 'AccountHourlyStats\AccountHourlyStatsController@saveTags');
                Route::get('{iaas_account_hourly_stats}/addresses', 'AccountHourlyStats\AccountHourlyStatsController@addresses');
                Route::post('{iaas_account_hourly_stats}/addresses', 'AccountHourlyStats\AccountHourlyStatsController@saveAddresses');

                Route::get('/{iaas_account_hourly_stats}/{subObjects}', 'AccountHourlyStats\AccountHourlyStatsController@relatedObjects');
                Route::get('/{iaas_account_hourly_stats}', 'AccountHourlyStats\AccountHourlyStatsController@show');

                Route::post('/', 'AccountHourlyStats\AccountHourlyStatsController@store');
                Route::post('/{iaas_account_hourly_stats}/do/{action}', 'AccountHourlyStats\AccountHourlyStatsController@doAction');

                Route::patch('/{iaas_account_hourly_stats}', 'AccountHourlyStats\AccountHourlyStatsController@update');
                Route::delete('/{iaas_account_hourly_stats}', 'AccountHourlyStats\AccountHourlyStatsController@destroy');
            }
        );

        Route::prefix('vm-hourly-stats')->group(
            function () {
                Route::get('/', 'VmHourlyStats\VmHourlyStatsController@index');
                Route::get('/actions', 'VmHourlyStats\VmHourlyStatsController@getActions');

                Route::get('{iaas_vm_hourly_stats}/tags', 'VmHourlyStats\VmHourlyStatsController@tags');
                Route::post('{iaas_vm_hourly_stats}/tags', 'VmHourlyStats\VmHourlyStatsController@saveTags');
                Route::get('{iaas_vm_hourly_stats}/addresses', 'VmHourlyStats\VmHourlyStatsController@addresses');
                Route::post('{iaas_vm_hourly_stats}/addresses', 'VmHourlyStats\VmHourlyStatsController@saveAddresses');

                Route::get('/{iaas_vm_hourly_stats}/{subObjects}', 'VmHourlyStats\VmHourlyStatsController@relatedObjects');
                Route::get('/{iaas_vm_hourly_stats}', 'VmHourlyStats\VmHourlyStatsController@show');

                Route::post('/', 'VmHourlyStats\VmHourlyStatsController@store');
                Route::post('/{iaas_vm_hourly_stats}/do/{action}', 'VmHourlyStats\VmHourlyStatsController@doAction');

                Route::patch('/{iaas_vm_hourly_stats}', 'VmHourlyStats\VmHourlyStatsController@update');
                Route::delete('/{iaas_vm_hourly_stats}', 'VmHourlyStats\VmHourlyStatsController@destroy');
            }
        );

        Route::prefix('active-alarms-perspective')->group(
            function () {
                Route::get('/', 'ActiveAlarmsPerspective\ActiveAlarmsPerspectiveController@index');
                Route::get('/actions', 'ActiveAlarmsPerspective\ActiveAlarmsPerspectiveController@getActions');

                Route::get('{iaas_active_alarms_perspective}/tags', 'ActiveAlarmsPerspective\ActiveAlarmsPerspectiveController@tags');
                Route::post('{iaas_active_alarms_perspective}/tags', 'ActiveAlarmsPerspective\ActiveAlarmsPerspectiveController@saveTags');
                Route::get('{iaas_active_alarms_perspective}/addresses', 'ActiveAlarmsPerspective\ActiveAlarmsPerspectiveController@addresses');
                Route::post('{iaas_active_alarms_perspective}/addresses', 'ActiveAlarmsPerspective\ActiveAlarmsPerspectiveController@saveAddresses');

                Route::get('/{iaas_active_alarms_perspective}/{subObjects}', 'ActiveAlarmsPerspective\ActiveAlarmsPerspectiveController@relatedObjects');
                Route::get('/{iaas_active_alarms_perspective}', 'ActiveAlarmsPerspective\ActiveAlarmsPerspectiveController@show');

                Route::post('/', 'ActiveAlarmsPerspective\ActiveAlarmsPerspectiveController@store');
                Route::post('/{iaas_active_alarms_perspective}/do/{action}', 'ActiveAlarmsPerspective\ActiveAlarmsPerspectiveController@doAction');

                Route::patch('/{iaas_active_alarms_perspective}', 'ActiveAlarmsPerspective\ActiveAlarmsPerspectiveController@update');
                Route::delete('/{iaas_active_alarms_perspective}', 'ActiveAlarmsPerspective\ActiveAlarmsPerspectiveController@destroy');
            }
        );

        Route::prefix('cloud-node-hourly-stats')->group(
            function () {
                Route::get('/', 'CloudNodeHourlyStats\CloudNodeHourlyStatsController@index');
                Route::get('/actions', 'CloudNodeHourlyStats\CloudNodeHourlyStatsController@getActions');

                Route::get('{iaas_cloud_node_hourly_stats}/tags', 'CloudNodeHourlyStats\CloudNodeHourlyStatsController@tags');
                Route::post('{iaas_cloud_node_hourly_stats}/tags', 'CloudNodeHourlyStats\CloudNodeHourlyStatsController@saveTags');
                Route::get('{iaas_cloud_node_hourly_stats}/addresses', 'CloudNodeHourlyStats\CloudNodeHourlyStatsController@addresses');
                Route::post('{iaas_cloud_node_hourly_stats}/addresses', 'CloudNodeHourlyStats\CloudNodeHourlyStatsController@saveAddresses');

                Route::get('/{iaas_cloud_node_hourly_stats}/{subObjects}', 'CloudNodeHourlyStats\CloudNodeHourlyStatsController@relatedObjects');
                Route::get('/{iaas_cloud_node_hourly_stats}', 'CloudNodeHourlyStats\CloudNodeHourlyStatsController@show');

                Route::post('/', 'CloudNodeHourlyStats\CloudNodeHourlyStatsController@store');
                Route::post('/{iaas_cloud_node_hourly_stats}/do/{action}', 'CloudNodeHourlyStats\CloudNodeHourlyStatsController@doAction');

                Route::patch('/{iaas_cloud_node_hourly_stats}', 'CloudNodeHourlyStats\CloudNodeHourlyStatsController@update');
                Route::delete('/{iaas_cloud_node_hourly_stats}', 'CloudNodeHourlyStats\CloudNodeHourlyStatsController@destroy');
            }
        );

        Route::prefix('cloud-node-daily-stats')->group(
            function () {
                Route::get('/', 'CloudNodeDailyStats\CloudNodeDailyStatsController@index');
                Route::get('/actions', 'CloudNodeDailyStats\CloudNodeDailyStatsController@getActions');

                Route::get('{iaas_cloud_node_daily_stats}/tags', 'CloudNodeDailyStats\CloudNodeDailyStatsController@tags');
                Route::post('{iaas_cloud_node_daily_stats}/tags', 'CloudNodeDailyStats\CloudNodeDailyStatsController@saveTags');
                Route::get('{iaas_cloud_node_daily_stats}/addresses', 'CloudNodeDailyStats\CloudNodeDailyStatsController@addresses');
                Route::post('{iaas_cloud_node_daily_stats}/addresses', 'CloudNodeDailyStats\CloudNodeDailyStatsController@saveAddresses');

                Route::get('/{iaas_cloud_node_daily_stats}/{subObjects}', 'CloudNodeDailyStats\CloudNodeDailyStatsController@relatedObjects');
                Route::get('/{iaas_cloud_node_daily_stats}', 'CloudNodeDailyStats\CloudNodeDailyStatsController@show');

                Route::post('/', 'CloudNodeDailyStats\CloudNodeDailyStatsController@store');
                Route::post('/{iaas_cloud_node_daily_stats}/do/{action}', 'CloudNodeDailyStats\CloudNodeDailyStatsController@doAction');

                Route::patch('/{iaas_cloud_node_daily_stats}', 'CloudNodeDailyStats\CloudNodeDailyStatsController@update');
                Route::delete('/{iaas_cloud_node_daily_stats}', 'CloudNodeDailyStats\CloudNodeDailyStatsController@destroy');
            }
        );

        Route::prefix('cloud-nodes-performance')->group(
            function () {
                Route::get('/', 'CloudNodesPerformance\CloudNodesPerformanceController@index');
                Route::get('/actions', 'CloudNodesPerformance\CloudNodesPerformanceController@getActions');

                Route::get('{iaas_cloud_nodes_performance}/tags', 'CloudNodesPerformance\CloudNodesPerformanceController@tags');
                Route::post('{iaas_cloud_nodes_performance}/tags', 'CloudNodesPerformance\CloudNodesPerformanceController@saveTags');
                Route::get('{iaas_cloud_nodes_performance}/addresses', 'CloudNodesPerformance\CloudNodesPerformanceController@addresses');
                Route::post('{iaas_cloud_nodes_performance}/addresses', 'CloudNodesPerformance\CloudNodesPerformanceController@saveAddresses');

                Route::get('/{iaas_cloud_nodes_performance}/{subObjects}', 'CloudNodesPerformance\CloudNodesPerformanceController@relatedObjects');
                Route::get('/{iaas_cloud_nodes_performance}', 'CloudNodesPerformance\CloudNodesPerformanceController@show');

                Route::post('/', 'CloudNodesPerformance\CloudNodesPerformanceController@store');
                Route::post('/{iaas_cloud_nodes_performance}/do/{action}', 'CloudNodesPerformance\CloudNodesPerformanceController@doAction');

                Route::patch('/{iaas_cloud_nodes_performance}', 'CloudNodesPerformance\CloudNodesPerformanceController@update');
                Route::delete('/{iaas_cloud_nodes_performance}', 'CloudNodesPerformance\CloudNodesPerformanceController@destroy');
            }
        );

        Route::prefix('cloud-nodes-perspective')->group(
            function () {
                Route::get('/', 'CloudNodesPerspective\CloudNodesPerspectiveController@index');
                Route::get('/actions', 'CloudNodesPerspective\CloudNodesPerspectiveController@getActions');

                Route::get('{iaas_cloud_nodes_perspective}/tags', 'CloudNodesPerspective\CloudNodesPerspectiveController@tags');
                Route::post('{iaas_cloud_nodes_perspective}/tags', 'CloudNodesPerspective\CloudNodesPerspectiveController@saveTags');
                Route::get('{iaas_cloud_nodes_perspective}/addresses', 'CloudNodesPerspective\CloudNodesPerspectiveController@addresses');
                Route::post('{iaas_cloud_nodes_perspective}/addresses', 'CloudNodesPerspective\CloudNodesPerspectiveController@saveAddresses');

                Route::get('/{iaas_cloud_nodes_perspective}/{subObjects}', 'CloudNodesPerspective\CloudNodesPerspectiveController@relatedObjects');
                Route::get('/{iaas_cloud_nodes_perspective}', 'CloudNodesPerspective\CloudNodesPerspectiveController@show');

                Route::post('/', 'CloudNodesPerspective\CloudNodesPerspectiveController@store');
                Route::post('/{iaas_cloud_nodes_perspective}/do/{action}', 'CloudNodesPerspective\CloudNodesPerspectiveController@doAction');

                Route::patch('/{iaas_cloud_nodes_perspective}', 'CloudNodesPerspective\CloudNodesPerspectiveController@update');
                Route::delete('/{iaas_cloud_nodes_perspective}', 'CloudNodesPerspective\CloudNodesPerspectiveController@destroy');
            }
        );

        Route::prefix('compute-member-storage-volumes-perspective')->group(
            function () {
                Route::get('/', 'ComputeMemberStorageVolumesPerspective\ComputeMemberStorageVolumesPerspectiveController@index');
                Route::get('/actions', 'ComputeMemberStorageVolumesPerspective\ComputeMemberStorageVolumesPerspectiveController@getActions');

                Route::get('{icmsvp}/tags', 'ComputeMemberStorageVolumesPerspective\ComputeMemberStorageVolumesPerspectiveController@tags');
                Route::post('{icmsvp}/tags', 'ComputeMemberStorageVolumesPerspective\ComputeMemberStorageVolumesPerspectiveController@saveTags');
                Route::get('{icmsvp}/addresses', 'ComputeMemberStorageVolumesPerspective\ComputeMemberStorageVolumesPerspectiveController@addresses');
                Route::post('{icmsvp}/addresses', 'ComputeMemberStorageVolumesPerspective\ComputeMemberStorageVolumesPerspectiveController@saveAddresses');

                Route::get('/{icmsvp}/{subObjects}', 'ComputeMemberStorageVolumesPerspective\ComputeMemberStorageVolumesPerspectiveController@relatedObjects');
                Route::get('/{icmsvp}', 'ComputeMemberStorageVolumesPerspective\ComputeMemberStorageVolumesPerspectiveController@show');

                Route::post('/', 'ComputeMemberStorageVolumesPerspective\ComputeMemberStorageVolumesPerspectiveController@store');
                Route::post('/{icmsvp}/do/{action}', 'ComputeMemberStorageVolumesPerspective\ComputeMemberStorageVolumesPerspectiveController@doAction');

                Route::patch('/{icmsvp}', 'ComputeMemberStorageVolumesPerspective\ComputeMemberStorageVolumesPerspectiveController@update');
                Route::delete('/{icmsvp}', 'ComputeMemberStorageVolumesPerspective\ComputeMemberStorageVolumesPerspectiveController@destroy');
            }
        );

        Route::prefix('compute-members-perspective')->group(
            function () {
                Route::get('/', 'ComputeMembersPerspective\ComputeMembersPerspectiveController@index');
                Route::get('/actions', 'ComputeMembersPerspective\ComputeMembersPerspectiveController@getActions');

                Route::get('{iaas_compute_members_perspective}/tags', 'ComputeMembersPerspective\ComputeMembersPerspectiveController@tags');
                Route::post('{iaas_compute_members_perspective}/tags', 'ComputeMembersPerspective\ComputeMembersPerspectiveController@saveTags');
                Route::get('{iaas_compute_members_perspective}/addresses', 'ComputeMembersPerspective\ComputeMembersPerspectiveController@addresses');
                Route::post('{iaas_compute_members_perspective}/addresses', 'ComputeMembersPerspective\ComputeMembersPerspectiveController@saveAddresses');

                Route::get('/{iaas_compute_members_perspective}/{subObjects}', 'ComputeMembersPerspective\ComputeMembersPerspectiveController@relatedObjects');
                Route::get('/{iaas_compute_members_perspective}', 'ComputeMembersPerspective\ComputeMembersPerspectiveController@show');

                Route::post('/', 'ComputeMembersPerspective\ComputeMembersPerspectiveController@store');
                Route::post('/{iaas_compute_members_perspective}/do/{action}', 'ComputeMembersPerspective\ComputeMembersPerspectiveController@doAction');

                Route::patch('/{iaas_compute_members_perspective}', 'ComputeMembersPerspective\ComputeMembersPerspectiveController@update');
                Route::delete('/{iaas_compute_members_perspective}', 'ComputeMembersPerspective\ComputeMembersPerspectiveController@destroy');
            }
        );

        Route::prefix('compute-pools-perspective')->group(
            function () {
                Route::get('/', 'ComputePoolsPerspective\ComputePoolsPerspectiveController@index');
                Route::get('/actions', 'ComputePoolsPerspective\ComputePoolsPerspectiveController@getActions');

                Route::get('{iaas_compute_pools_perspective}/tags', 'ComputePoolsPerspective\ComputePoolsPerspectiveController@tags');
                Route::post('{iaas_compute_pools_perspective}/tags', 'ComputePoolsPerspective\ComputePoolsPerspectiveController@saveTags');
                Route::get('{iaas_compute_pools_perspective}/addresses', 'ComputePoolsPerspective\ComputePoolsPerspectiveController@addresses');
                Route::post('{iaas_compute_pools_perspective}/addresses', 'ComputePoolsPerspective\ComputePoolsPerspectiveController@saveAddresses');

                Route::get('/{iaas_compute_pools_perspective}/{subObjects}', 'ComputePoolsPerspective\ComputePoolsPerspectiveController@relatedObjects');
                Route::get('/{iaas_compute_pools_perspective}', 'ComputePoolsPerspective\ComputePoolsPerspectiveController@show');

                Route::post('/', 'ComputePoolsPerspective\ComputePoolsPerspectiveController@store');
                Route::post('/{iaas_compute_pools_perspective}/do/{action}', 'ComputePoolsPerspective\ComputePoolsPerspectiveController@doAction');

                Route::patch('/{iaas_compute_pools_perspective}', 'ComputePoolsPerspective\ComputePoolsPerspectiveController@update');
                Route::delete('/{iaas_compute_pools_perspective}', 'ComputePoolsPerspective\ComputePoolsPerspectiveController@destroy');
            }
        );

        Route::prefix('datacenters-perspective')->group(
            function () {
                Route::get('/', 'DatacentersPerspective\DatacentersPerspectiveController@index');
                Route::get('/actions', 'DatacentersPerspective\DatacentersPerspectiveController@getActions');

                Route::get('{iaas_datacenters_perspective}/tags', 'DatacentersPerspective\DatacentersPerspectiveController@tags');
                Route::post('{iaas_datacenters_perspective}/tags', 'DatacentersPerspective\DatacentersPerspectiveController@saveTags');
                Route::get('{iaas_datacenters_perspective}/addresses', 'DatacentersPerspective\DatacentersPerspectiveController@addresses');
                Route::post('{iaas_datacenters_perspective}/addresses', 'DatacentersPerspective\DatacentersPerspectiveController@saveAddresses');

                Route::get('/{iaas_datacenters_perspective}/{subObjects}', 'DatacentersPerspective\DatacentersPerspectiveController@relatedObjects');
                Route::get('/{iaas_datacenters_perspective}', 'DatacentersPerspective\DatacentersPerspectiveController@show');

                Route::post('/', 'DatacentersPerspective\DatacentersPerspectiveController@store');
                Route::post('/{iaas_datacenters_perspective}/do/{action}', 'DatacentersPerspective\DatacentersPerspectiveController@doAction');

                Route::patch('/{iaas_datacenters_perspective}', 'DatacentersPerspective\DatacentersPerspectiveController@update');
                Route::delete('/{iaas_datacenters_perspective}', 'DatacentersPerspective\DatacentersPerspectiveController@destroy');
            }
        );

        Route::prefix('health-checks-performance')->group(
            function () {
                Route::get('/', 'HealthChecksPerformance\HealthChecksPerformanceController@index');
                Route::get('/actions', 'HealthChecksPerformance\HealthChecksPerformanceController@getActions');

                Route::get('{iaas_health_checks_performance}/tags', 'HealthChecksPerformance\HealthChecksPerformanceController@tags');
                Route::post('{iaas_health_checks_performance}/tags', 'HealthChecksPerformance\HealthChecksPerformanceController@saveTags');
                Route::get('{iaas_health_checks_performance}/addresses', 'HealthChecksPerformance\HealthChecksPerformanceController@addresses');
                Route::post('{iaas_health_checks_performance}/addresses', 'HealthChecksPerformance\HealthChecksPerformanceController@saveAddresses');

                Route::get('/{iaas_health_checks_performance}/{subObjects}', 'HealthChecksPerformance\HealthChecksPerformanceController@relatedObjects');
                Route::get('/{iaas_health_checks_performance}', 'HealthChecksPerformance\HealthChecksPerformanceController@show');

                Route::post('/', 'HealthChecksPerformance\HealthChecksPerformanceController@store');
                Route::post('/{iaas_health_checks_performance}/do/{action}', 'HealthChecksPerformance\HealthChecksPerformanceController@doAction');

                Route::patch('/{iaas_health_checks_performance}', 'HealthChecksPerformance\HealthChecksPerformanceController@update');
                Route::delete('/{iaas_health_checks_performance}', 'HealthChecksPerformance\HealthChecksPerformanceController@destroy');
            }
        );

        Route::prefix('kpi-performance')->group(
            function () {
                Route::get('/', 'KpiPerformance\KpiPerformanceController@index');
                Route::get('/actions', 'KpiPerformance\KpiPerformanceController@getActions');

                Route::get('{iaas_kpi_performance}/tags', 'KpiPerformance\KpiPerformanceController@tags');
                Route::post('{iaas_kpi_performance}/tags', 'KpiPerformance\KpiPerformanceController@saveTags');
                Route::get('{iaas_kpi_performance}/addresses', 'KpiPerformance\KpiPerformanceController@addresses');
                Route::post('{iaas_kpi_performance}/addresses', 'KpiPerformance\KpiPerformanceController@saveAddresses');

                Route::get('/{iaas_kpi_performance}/{subObjects}', 'KpiPerformance\KpiPerformanceController@relatedObjects');
                Route::get('/{iaas_kpi_performance}', 'KpiPerformance\KpiPerformanceController@show');

                Route::post('/', 'KpiPerformance\KpiPerformanceController@store');
                Route::post('/{iaas_kpi_performance}/do/{action}', 'KpiPerformance\KpiPerformanceController@doAction');

                Route::patch('/{iaas_kpi_performance}', 'KpiPerformance\KpiPerformanceController@update');
                Route::delete('/{iaas_kpi_performance}', 'KpiPerformance\KpiPerformanceController@destroy');
            }
        );

        Route::prefix('largest-tenants-perspective')->group(
            function () {
                Route::get('/', 'LargestTenantsPerspective\LargestTenantsPerspectiveController@index');
                Route::get('/actions', 'LargestTenantsPerspective\LargestTenantsPerspectiveController@getActions');

                Route::get('{iaas_largest_tenants_perspective}/tags', 'LargestTenantsPerspective\LargestTenantsPerspectiveController@tags');
                Route::post('{iaas_largest_tenants_perspective}/tags', 'LargestTenantsPerspective\LargestTenantsPerspectiveController@saveTags');
                Route::get('{iaas_largest_tenants_perspective}/addresses', 'LargestTenantsPerspective\LargestTenantsPerspectiveController@addresses');
                Route::post('{iaas_largest_tenants_perspective}/addresses', 'LargestTenantsPerspective\LargestTenantsPerspectiveController@saveAddresses');

                Route::get('/{iaas_largest_tenants_perspective}/{subObjects}', 'LargestTenantsPerspective\LargestTenantsPerspectiveController@relatedObjects');
                Route::get('/{iaas_largest_tenants_perspective}', 'LargestTenantsPerspective\LargestTenantsPerspectiveController@show');

                Route::post('/', 'LargestTenantsPerspective\LargestTenantsPerspectiveController@store');
                Route::post('/{iaas_largest_tenants_perspective}/do/{action}', 'LargestTenantsPerspective\LargestTenantsPerspectiveController@doAction');

                Route::patch('/{iaas_largest_tenants_perspective}', 'LargestTenantsPerspective\LargestTenantsPerspectiveController@update');
                Route::delete('/{iaas_largest_tenants_perspective}', 'LargestTenantsPerspective\LargestTenantsPerspectiveController@destroy');
            }
        );

        Route::prefix('network-members-perspective')->group(
            function () {
                Route::get('/', 'NetworkMembersPerspective\NetworkMembersPerspectiveController@index');
                Route::get('/actions', 'NetworkMembersPerspective\NetworkMembersPerspectiveController@getActions');

                Route::get('{iaas_network_members_perspective}/tags', 'NetworkMembersPerspective\NetworkMembersPerspectiveController@tags');
                Route::post('{iaas_network_members_perspective}/tags', 'NetworkMembersPerspective\NetworkMembersPerspectiveController@saveTags');
                Route::get('{iaas_network_members_perspective}/addresses', 'NetworkMembersPerspective\NetworkMembersPerspectiveController@addresses');
                Route::post('{iaas_network_members_perspective}/addresses', 'NetworkMembersPerspective\NetworkMembersPerspectiveController@saveAddresses');

                Route::get('/{iaas_network_members_perspective}/{subObjects}', 'NetworkMembersPerspective\NetworkMembersPerspectiveController@relatedObjects');
                Route::get('/{iaas_network_members_perspective}', 'NetworkMembersPerspective\NetworkMembersPerspectiveController@show');

                Route::post('/', 'NetworkMembersPerspective\NetworkMembersPerspectiveController@store');
                Route::post('/{iaas_network_members_perspective}/do/{action}', 'NetworkMembersPerspective\NetworkMembersPerspectiveController@doAction');

                Route::patch('/{iaas_network_members_perspective}', 'NetworkMembersPerspective\NetworkMembersPerspectiveController@update');
                Route::delete('/{iaas_network_members_perspective}', 'NetworkMembersPerspective\NetworkMembersPerspectiveController@destroy');
            }
        );

        Route::prefix('network-pools-perspective')->group(
            function () {
                Route::get('/', 'NetworkPoolsPerspective\NetworkPoolsPerspectiveController@index');
                Route::get('/actions', 'NetworkPoolsPerspective\NetworkPoolsPerspectiveController@getActions');

                Route::get('{iaas_network_pools_perspective}/tags', 'NetworkPoolsPerspective\NetworkPoolsPerspectiveController@tags');
                Route::post('{iaas_network_pools_perspective}/tags', 'NetworkPoolsPerspective\NetworkPoolsPerspectiveController@saveTags');
                Route::get('{iaas_network_pools_perspective}/addresses', 'NetworkPoolsPerspective\NetworkPoolsPerspectiveController@addresses');
                Route::post('{iaas_network_pools_perspective}/addresses', 'NetworkPoolsPerspective\NetworkPoolsPerspectiveController@saveAddresses');

                Route::get('/{iaas_network_pools_perspective}/{subObjects}', 'NetworkPoolsPerspective\NetworkPoolsPerspectiveController@relatedObjects');
                Route::get('/{iaas_network_pools_perspective}', 'NetworkPoolsPerspective\NetworkPoolsPerspectiveController@show');

                Route::post('/', 'NetworkPoolsPerspective\NetworkPoolsPerspectiveController@store');
                Route::post('/{iaas_network_pools_perspective}/do/{action}', 'NetworkPoolsPerspective\NetworkPoolsPerspectiveController@doAction');

                Route::patch('/{iaas_network_pools_perspective}', 'NetworkPoolsPerspective\NetworkPoolsPerspectiveController@update');
                Route::delete('/{iaas_network_pools_perspective}', 'NetworkPoolsPerspective\NetworkPoolsPerspectiveController@destroy');
            }
        );

        Route::prefix('networks-perspective')->group(
            function () {
                Route::get('/', 'NetworksPerspective\NetworksPerspectiveController@index');
                Route::get('/actions', 'NetworksPerspective\NetworksPerspectiveController@getActions');

                Route::get('{iaas_networks_perspective}/tags', 'NetworksPerspective\NetworksPerspectiveController@tags');
                Route::post('{iaas_networks_perspective}/tags', 'NetworksPerspective\NetworksPerspectiveController@saveTags');
                Route::get('{iaas_networks_perspective}/addresses', 'NetworksPerspective\NetworksPerspectiveController@addresses');
                Route::post('{iaas_networks_perspective}/addresses', 'NetworksPerspective\NetworksPerspectiveController@saveAddresses');

                Route::get('/{iaas_networks_perspective}/{subObjects}', 'NetworksPerspective\NetworksPerspectiveController@relatedObjects');
                Route::get('/{iaas_networks_perspective}', 'NetworksPerspective\NetworksPerspectiveController@show');

                Route::post('/', 'NetworksPerspective\NetworksPerspectiveController@store');
                Route::post('/{iaas_networks_perspective}/do/{action}', 'NetworksPerspective\NetworksPerspectiveController@doAction');

                Route::patch('/{iaas_networks_perspective}', 'NetworksPerspective\NetworksPerspectiveController@update');
                Route::delete('/{iaas_networks_perspective}', 'NetworksPerspective\NetworksPerspectiveController@destroy');
            }
        );

        Route::prefix('repositories-perspective')->group(
            function () {
                Route::get('/', 'RepositoriesPerspective\RepositoriesPerspectiveController@index');
                Route::get('/actions', 'RepositoriesPerspective\RepositoriesPerspectiveController@getActions');

                Route::get('{iaas_repositories_perspective}/tags', 'RepositoriesPerspective\RepositoriesPerspectiveController@tags');
                Route::post('{iaas_repositories_perspective}/tags', 'RepositoriesPerspective\RepositoriesPerspectiveController@saveTags');
                Route::get('{iaas_repositories_perspective}/addresses', 'RepositoriesPerspective\RepositoriesPerspectiveController@addresses');
                Route::post('{iaas_repositories_perspective}/addresses', 'RepositoriesPerspective\RepositoriesPerspectiveController@saveAddresses');

                Route::get('/{iaas_repositories_perspective}/{subObjects}', 'RepositoriesPerspective\RepositoriesPerspectiveController@relatedObjects');
                Route::get('/{iaas_repositories_perspective}', 'RepositoriesPerspective\RepositoriesPerspectiveController@show');

                Route::post('/', 'RepositoriesPerspective\RepositoriesPerspectiveController@store');
                Route::post('/{iaas_repositories_perspective}/do/{action}', 'RepositoriesPerspective\RepositoriesPerspectiveController@doAction');

                Route::patch('/{iaas_repositories_perspective}', 'RepositoriesPerspective\RepositoriesPerspectiveController@update');
                Route::delete('/{iaas_repositories_perspective}', 'RepositoriesPerspective\RepositoriesPerspectiveController@destroy');
            }
        );

        Route::prefix('repository-images-perspective')->group(
            function () {
                Route::get('/', 'RepositoryImagesPerspective\RepositoryImagesPerspectiveController@index');
                Route::get('/actions', 'RepositoryImagesPerspective\RepositoryImagesPerspectiveController@getActions');

                Route::get('{irip}/tags', 'RepositoryImagesPerspective\RepositoryImagesPerspectiveController@tags');
                Route::post('{irip}/tags', 'RepositoryImagesPerspective\RepositoryImagesPerspectiveController@saveTags');
                Route::get('{irip}/addresses', 'RepositoryImagesPerspective\RepositoryImagesPerspectiveController@addresses');
                Route::post('{irip}/addresses', 'RepositoryImagesPerspective\RepositoryImagesPerspectiveController@saveAddresses');

                Route::get('/{irip}/{subObjects}', 'RepositoryImagesPerspective\RepositoryImagesPerspectiveController@relatedObjects');
                Route::get('/{irip}', 'RepositoryImagesPerspective\RepositoryImagesPerspectiveController@show');

                Route::post('/', 'RepositoryImagesPerspective\RepositoryImagesPerspectiveController@store');
                Route::post('/{irip}/do/{action}', 'RepositoryImagesPerspective\RepositoryImagesPerspectiveController@doAction');

                Route::patch('/{irip}', 'RepositoryImagesPerspective\RepositoryImagesPerspectiveController@update');
                Route::delete('/{irip}', 'RepositoryImagesPerspective\RepositoryImagesPerspectiveController@destroy');
            }
        );

        Route::prefix('storage-members-perspective')->group(
            function () {
                Route::get('/', 'StorageMembersPerspective\StorageMembersPerspectiveController@index');
                Route::get('/actions', 'StorageMembersPerspective\StorageMembersPerspectiveController@getActions');

                Route::get('{iaas_storage_members_perspective}/tags', 'StorageMembersPerspective\StorageMembersPerspectiveController@tags');
                Route::post('{iaas_storage_members_perspective}/tags', 'StorageMembersPerspective\StorageMembersPerspectiveController@saveTags');
                Route::get('{iaas_storage_members_perspective}/addresses', 'StorageMembersPerspective\StorageMembersPerspectiveController@addresses');
                Route::post('{iaas_storage_members_perspective}/addresses', 'StorageMembersPerspective\StorageMembersPerspectiveController@saveAddresses');

                Route::get('/{iaas_storage_members_perspective}/{subObjects}', 'StorageMembersPerspective\StorageMembersPerspectiveController@relatedObjects');
                Route::get('/{iaas_storage_members_perspective}', 'StorageMembersPerspective\StorageMembersPerspectiveController@show');

                Route::post('/', 'StorageMembersPerspective\StorageMembersPerspectiveController@store');
                Route::post('/{iaas_storage_members_perspective}/do/{action}', 'StorageMembersPerspective\StorageMembersPerspectiveController@doAction');

                Route::patch('/{iaas_storage_members_perspective}', 'StorageMembersPerspective\StorageMembersPerspectiveController@update');
                Route::delete('/{iaas_storage_members_perspective}', 'StorageMembersPerspective\StorageMembersPerspectiveController@destroy');
            }
        );

        Route::prefix('storage-pools-perspective')->group(
            function () {
                Route::get('/', 'StoragePoolsPerspective\StoragePoolsPerspectiveController@index');
                Route::get('/actions', 'StoragePoolsPerspective\StoragePoolsPerspectiveController@getActions');

                Route::get('{iaas_storage_pools_perspective}/tags', 'StoragePoolsPerspective\StoragePoolsPerspectiveController@tags');
                Route::post('{iaas_storage_pools_perspective}/tags', 'StoragePoolsPerspective\StoragePoolsPerspectiveController@saveTags');
                Route::get('{iaas_storage_pools_perspective}/addresses', 'StoragePoolsPerspective\StoragePoolsPerspectiveController@addresses');
                Route::post('{iaas_storage_pools_perspective}/addresses', 'StoragePoolsPerspective\StoragePoolsPerspectiveController@saveAddresses');

                Route::get('/{iaas_storage_pools_perspective}/{subObjects}', 'StoragePoolsPerspective\StoragePoolsPerspectiveController@relatedObjects');
                Route::get('/{iaas_storage_pools_perspective}', 'StoragePoolsPerspective\StoragePoolsPerspectiveController@show');

                Route::post('/', 'StoragePoolsPerspective\StoragePoolsPerspectiveController@store');
                Route::post('/{iaas_storage_pools_perspective}/do/{action}', 'StoragePoolsPerspective\StoragePoolsPerspectiveController@doAction');

                Route::patch('/{iaas_storage_pools_perspective}', 'StoragePoolsPerspective\StoragePoolsPerspectiveController@update');
                Route::delete('/{iaas_storage_pools_perspective}', 'StoragePoolsPerspective\StoragePoolsPerspectiveController@destroy');
            }
        );

        Route::prefix('storage-volumes-perspective')->group(
            function () {
                Route::get('/', 'StorageVolumesPerspective\StorageVolumesPerspectiveController@index');
                Route::get('/actions', 'StorageVolumesPerspective\StorageVolumesPerspectiveController@getActions');

                Route::get('{iaas_storage_volumes_perspective}/tags', 'StorageVolumesPerspective\StorageVolumesPerspectiveController@tags');
                Route::post('{iaas_storage_volumes_perspective}/tags', 'StorageVolumesPerspective\StorageVolumesPerspectiveController@saveTags');
                Route::get('{iaas_storage_volumes_perspective}/addresses', 'StorageVolumesPerspective\StorageVolumesPerspectiveController@addresses');
                Route::post('{iaas_storage_volumes_perspective}/addresses', 'StorageVolumesPerspective\StorageVolumesPerspectiveController@saveAddresses');

                Route::get('/{iaas_storage_volumes_perspective}/{subObjects}', 'StorageVolumesPerspective\StorageVolumesPerspectiveController@relatedObjects');
                Route::get('/{iaas_storage_volumes_perspective}', 'StorageVolumesPerspective\StorageVolumesPerspectiveController@show');

                Route::post('/', 'StorageVolumesPerspective\StorageVolumesPerspectiveController@store');
                Route::post('/{iaas_storage_volumes_perspective}/do/{action}', 'StorageVolumesPerspective\StorageVolumesPerspectiveController@doAction');

                Route::patch('/{iaas_storage_volumes_perspective}', 'StorageVolumesPerspective\StorageVolumesPerspectiveController@update');
                Route::delete('/{iaas_storage_volumes_perspective}', 'StorageVolumesPerspective\StorageVolumesPerspectiveController@destroy');
            }
        );

        Route::prefix('virtual-machine-backups-perspective')->group(
            function () {
                Route::get('/', 'VirtualMachineBackupsPerspective\VirtualMachineBackupsPerspectiveController@index');
                Route::get('/actions', 'VirtualMachineBackupsPerspective\VirtualMachineBackupsPerspectiveController@getActions');

                Route::get('{ivmbp}/tags', 'VirtualMachineBackupsPerspective\VirtualMachineBackupsPerspectiveController@tags');
                Route::post('{ivmbp}/tags', 'VirtualMachineBackupsPerspective\VirtualMachineBackupsPerspectiveController@saveTags');
                Route::get('{ivmbp}/addresses', 'VirtualMachineBackupsPerspective\VirtualMachineBackupsPerspectiveController@addresses');
                Route::post('{ivmbp}/addresses', 'VirtualMachineBackupsPerspective\VirtualMachineBackupsPerspectiveController@saveAddresses');

                Route::get('/{ivmbp}/{subObjects}', 'VirtualMachineBackupsPerspective\VirtualMachineBackupsPerspectiveController@relatedObjects');
                Route::get('/{ivmbp}', 'VirtualMachineBackupsPerspective\VirtualMachineBackupsPerspectiveController@show');

                Route::post('/', 'VirtualMachineBackupsPerspective\VirtualMachineBackupsPerspectiveController@store');
                Route::post('/{ivmbp}/do/{action}', 'VirtualMachineBackupsPerspective\VirtualMachineBackupsPerspectiveController@doAction');

                Route::patch('/{ivmbp}', 'VirtualMachineBackupsPerspective\VirtualMachineBackupsPerspectiveController@update');
                Route::delete('/{ivmbp}', 'VirtualMachineBackupsPerspective\VirtualMachineBackupsPerspectiveController@destroy');
            }
        );

        Route::prefix('virtual-machines-perspective')->group(
            function () {
                Route::get('/', 'VirtualMachinesPerspective\VirtualMachinesPerspectiveController@index');
                Route::get('/actions', 'VirtualMachinesPerspective\VirtualMachinesPerspectiveController@getActions');

                Route::get('{ivmp}/tags', 'VirtualMachinesPerspective\VirtualMachinesPerspectiveController@tags');
                Route::post('{ivmp}/tags', 'VirtualMachinesPerspective\VirtualMachinesPerspectiveController@saveTags');
                Route::get('{ivmp}/addresses', 'VirtualMachinesPerspective\VirtualMachinesPerspectiveController@addresses');
                Route::post('{ivmp}/addresses', 'VirtualMachinesPerspective\VirtualMachinesPerspectiveController@saveAddresses');

                Route::get('/{ivmp}/{subObjects}', 'VirtualMachinesPerspective\VirtualMachinesPerspectiveController@relatedObjects');
                Route::get('/{ivmp}', 'VirtualMachinesPerspective\VirtualMachinesPerspectiveController@show');

                Route::post('/', 'VirtualMachinesPerspective\VirtualMachinesPerspectiveController@store');
                Route::post('/{ivmp}/do/{action}', 'VirtualMachinesPerspective\VirtualMachinesPerspectiveController@doAction');

                Route::patch('/{ivmp}', 'VirtualMachinesPerspective\VirtualMachinesPerspectiveController@update');
                Route::delete('/{ivmp}', 'VirtualMachinesPerspective\VirtualMachinesPerspectiveController@destroy');
            }
        );

        Route::prefix('vm-backup-heatmap-by-cloud')->group(
            function () {
                Route::get('/', 'VmBackupHeatmapByCloud\VmBackupHeatmapByCloudController@index');
                Route::get('/actions', 'VmBackupHeatmapByCloud\VmBackupHeatmapByCloudController@getActions');

                Route::get('{iaas_vm_backup_heatmap_by_cloud}/tags', 'VmBackupHeatmapByCloud\VmBackupHeatmapByCloudController@tags');
                Route::post('{iaas_vm_backup_heatmap_by_cloud}/tags', 'VmBackupHeatmapByCloud\VmBackupHeatmapByCloudController@saveTags');
                Route::get('{iaas_vm_backup_heatmap_by_cloud}/addresses', 'VmBackupHeatmapByCloud\VmBackupHeatmapByCloudController@addresses');
                Route::post('{iaas_vm_backup_heatmap_by_cloud}/addresses', 'VmBackupHeatmapByCloud\VmBackupHeatmapByCloudController@saveAddresses');

                Route::get('/{iaas_vm_backup_heatmap_by_cloud}/{subObjects}', 'VmBackupHeatmapByCloud\VmBackupHeatmapByCloudController@relatedObjects');
                Route::get('/{iaas_vm_backup_heatmap_by_cloud}', 'VmBackupHeatmapByCloud\VmBackupHeatmapByCloudController@show');

                Route::post('/', 'VmBackupHeatmapByCloud\VmBackupHeatmapByCloudController@store');
                Route::post('/{iaas_vm_backup_heatmap_by_cloud}/do/{action}', 'VmBackupHeatmapByCloud\VmBackupHeatmapByCloudController@doAction');

                Route::patch('/{iaas_vm_backup_heatmap_by_cloud}', 'VmBackupHeatmapByCloud\VmBackupHeatmapByCloudController@update');
                Route::delete('/{iaas_vm_backup_heatmap_by_cloud}', 'VmBackupHeatmapByCloud\VmBackupHeatmapByCloudController@destroy');
            }
        );

        Route::prefix('virtual-network-cards-perspective')->group(
            function () {
                Route::get('/', 'VirtualNetworkCardsPerspective\VirtualNetworkCardsPerspectiveController@index');
                Route::get('/actions', 'VirtualNetworkCardsPerspective\VirtualNetworkCardsPerspectiveController@getActions');

                Route::get('{ivncp}/tags', 'VirtualNetworkCardsPerspective\VirtualNetworkCardsPerspectiveController@tags');
                Route::post('{ivncp}/tags', 'VirtualNetworkCardsPerspective\VirtualNetworkCardsPerspectiveController@saveTags');
                Route::get('{ivncp}/addresses', 'VirtualNetworkCardsPerspective\VirtualNetworkCardsPerspectiveController@addresses');
                Route::post('{ivncp}/addresses', 'VirtualNetworkCardsPerspective\VirtualNetworkCardsPerspectiveController@saveAddresses');

                Route::get('/{ivncp}/{subObjects}', 'VirtualNetworkCardsPerspective\VirtualNetworkCardsPerspectiveController@relatedObjects');
                Route::get('/{ivncp}', 'VirtualNetworkCardsPerspective\VirtualNetworkCardsPerspectiveController@show');

                Route::post('/', 'VirtualNetworkCardsPerspective\VirtualNetworkCardsPerspectiveController@store');
                Route::post('/{ivncp}/do/{action}', 'VirtualNetworkCardsPerspective\VirtualNetworkCardsPerspectiveController@doAction');

                Route::patch('/{ivncp}', 'VirtualNetworkCardsPerspective\VirtualNetworkCardsPerspectiveController@update');
                Route::delete('/{ivncp}', 'VirtualNetworkCardsPerspective\VirtualNetworkCardsPerspectiveController@destroy');
            }
        );

        Route::prefix('vm-backup-heatmap')->group(
            function () {
                Route::get('/', 'VmBackupHeatmap\VmBackupHeatmapController@index');
                Route::get('/actions', 'VmBackupHeatmap\VmBackupHeatmapController@getActions');

                Route::get('{iaas_vm_backup_heatmap}/tags', 'VmBackupHeatmap\VmBackupHeatmapController@tags');
                Route::post('{iaas_vm_backup_heatmap}/tags', 'VmBackupHeatmap\VmBackupHeatmapController@saveTags');
                Route::get('{iaas_vm_backup_heatmap}/addresses', 'VmBackupHeatmap\VmBackupHeatmapController@addresses');
                Route::post('{iaas_vm_backup_heatmap}/addresses', 'VmBackupHeatmap\VmBackupHeatmapController@saveAddresses');

                Route::get('/{iaas_vm_backup_heatmap}/{subObjects}', 'VmBackupHeatmap\VmBackupHeatmapController@relatedObjects');
                Route::get('/{iaas_vm_backup_heatmap}', 'VmBackupHeatmap\VmBackupHeatmapController@show');

                Route::post('/', 'VmBackupHeatmap\VmBackupHeatmapController@store');
                Route::post('/{iaas_vm_backup_heatmap}/do/{action}', 'VmBackupHeatmap\VmBackupHeatmapController@doAction');

                Route::patch('/{iaas_vm_backup_heatmap}', 'VmBackupHeatmap\VmBackupHeatmapController@update');
                Route::delete('/{iaas_vm_backup_heatmap}', 'VmBackupHeatmap\VmBackupHeatmapController@destroy');
            }
        );

        Route::prefix('vm-backup-per-account-stats')->group(
            function () {
                Route::get('/', 'VmBackupPerAccountStats\VmBackupPerAccountStatsController@index');
                Route::get('/actions', 'VmBackupPerAccountStats\VmBackupPerAccountStatsController@getActions');

                Route::get('{iaas_vm_backup_per_account_stats}/tags', 'VmBackupPerAccountStats\VmBackupPerAccountStatsController@tags');
                Route::post('{iaas_vm_backup_per_account_stats}/tags', 'VmBackupPerAccountStats\VmBackupPerAccountStatsController@saveTags');
                Route::get('{iaas_vm_backup_per_account_stats}/addresses', 'VmBackupPerAccountStats\VmBackupPerAccountStatsController@addresses');
                Route::post('{iaas_vm_backup_per_account_stats}/addresses', 'VmBackupPerAccountStats\VmBackupPerAccountStatsController@saveAddresses');

                Route::get('/{iaas_vm_backup_per_account_stats}/{subObjects}', 'VmBackupPerAccountStats\VmBackupPerAccountStatsController@relatedObjects');
                Route::get('/{iaas_vm_backup_per_account_stats}', 'VmBackupPerAccountStats\VmBackupPerAccountStatsController@show');

                Route::post('/', 'VmBackupPerAccountStats\VmBackupPerAccountStatsController@store');
                Route::post('/{iaas_vm_backup_per_account_stats}/do/{action}', 'VmBackupPerAccountStats\VmBackupPerAccountStatsController@doAction');

                Route::patch('/{iaas_vm_backup_per_account_stats}', 'VmBackupPerAccountStats\VmBackupPerAccountStatsController@update');
                Route::delete('/{iaas_vm_backup_per_account_stats}', 'VmBackupPerAccountStats\VmBackupPerAccountStatsController@destroy');
            }
        );

        Route::prefix('vm-backup-heatmap-by-cloud-stats')->group(
            function () {
                Route::get('/', 'VmBackupHeatmapByCloudStats\VmBackupHeatmapByCloudStatsController@index');
                Route::get('/actions', 'VmBackupHeatmapByCloudStats\VmBackupHeatmapByCloudStatsController@getActions');

                Route::get('{ivbhbcs}/tags', 'VmBackupHeatmapByCloudStats\VmBackupHeatmapByCloudStatsController@tags');
                Route::post('{ivbhbcs}/tags', 'VmBackupHeatmapByCloudStats\VmBackupHeatmapByCloudStatsController@saveTags');
                Route::get('{ivbhbcs}/addresses', 'VmBackupHeatmapByCloudStats\VmBackupHeatmapByCloudStatsController@addresses');
                Route::post('{ivbhbcs}/addresses', 'VmBackupHeatmapByCloudStats\VmBackupHeatmapByCloudStatsController@saveAddresses');

                Route::get('/{ivbhbcs}/{subObjects}', 'VmBackupHeatmapByCloudStats\VmBackupHeatmapByCloudStatsController@relatedObjects');
                Route::get('/{ivbhbcs}', 'VmBackupHeatmapByCloudStats\VmBackupHeatmapByCloudStatsController@show');

                Route::post('/', 'VmBackupHeatmapByCloudStats\VmBackupHeatmapByCloudStatsController@store');
                Route::post('/{ivbhbcs}/do/{action}', 'VmBackupHeatmapByCloudStats\VmBackupHeatmapByCloudStatsController@doAction');

                Route::patch('/{ivbhbcs}', 'VmBackupHeatmapByCloudStats\VmBackupHeatmapByCloudStatsController@update');
                Route::delete('/{ivbhbcs}', 'VmBackupHeatmapByCloudStats\VmBackupHeatmapByCloudStatsController@destroy');
            }
        );

        Route::prefix('vm-backup-heatmap-stats')->group(
            function () {
                Route::get('/', 'VmBackupHeatmapStats\VmBackupHeatmapStatsController@index');
                Route::get('/actions', 'VmBackupHeatmapStats\VmBackupHeatmapStatsController@getActions');

                Route::get('{iaas_vm_backup_heatmap_stats}/tags', 'VmBackupHeatmapStats\VmBackupHeatmapStatsController@tags');
                Route::post('{iaas_vm_backup_heatmap_stats}/tags', 'VmBackupHeatmapStats\VmBackupHeatmapStatsController@saveTags');
                Route::get('{iaas_vm_backup_heatmap_stats}/addresses', 'VmBackupHeatmapStats\VmBackupHeatmapStatsController@addresses');
                Route::post('{iaas_vm_backup_heatmap_stats}/addresses', 'VmBackupHeatmapStats\VmBackupHeatmapStatsController@saveAddresses');

                Route::get('/{iaas_vm_backup_heatmap_stats}/{subObjects}', 'VmBackupHeatmapStats\VmBackupHeatmapStatsController@relatedObjects');
                Route::get('/{iaas_vm_backup_heatmap_stats}', 'VmBackupHeatmapStats\VmBackupHeatmapStatsController@show');

                Route::post('/', 'VmBackupHeatmapStats\VmBackupHeatmapStatsController@store');
                Route::post('/{iaas_vm_backup_heatmap_stats}/do/{action}', 'VmBackupHeatmapStats\VmBackupHeatmapStatsController@doAction');

                Route::patch('/{iaas_vm_backup_heatmap_stats}', 'VmBackupHeatmapStats\VmBackupHeatmapStatsController@update');
                Route::delete('/{iaas_vm_backup_heatmap_stats}', 'VmBackupHeatmapStats\VmBackupHeatmapStatsController@destroy');
            }
        );

        Route::prefix('vm-backup-jobs-perspective')->group(
            function () {
                Route::get('/', 'VmBackupJobsPerspective\VmBackupJobsPerspectiveController@index');
                Route::get('/actions', 'VmBackupJobsPerspective\VmBackupJobsPerspectiveController@getActions');

                Route::get('{iaas_vm_backup_jobs_perspective}/tags', 'VmBackupJobsPerspective\VmBackupJobsPerspectiveController@tags');
                Route::post('{iaas_vm_backup_jobs_perspective}/tags', 'VmBackupJobsPerspective\VmBackupJobsPerspectiveController@saveTags');
                Route::get('{iaas_vm_backup_jobs_perspective}/addresses', 'VmBackupJobsPerspective\VmBackupJobsPerspectiveController@addresses');
                Route::post('{iaas_vm_backup_jobs_perspective}/addresses', 'VmBackupJobsPerspective\VmBackupJobsPerspectiveController@saveAddresses');

                Route::get('/{iaas_vm_backup_jobs_perspective}/{subObjects}', 'VmBackupJobsPerspective\VmBackupJobsPerspectiveController@relatedObjects');
                Route::get('/{iaas_vm_backup_jobs_perspective}', 'VmBackupJobsPerspective\VmBackupJobsPerspectiveController@show');

                Route::post('/', 'VmBackupJobsPerspective\VmBackupJobsPerspectiveController@store');
                Route::post('/{iaas_vm_backup_jobs_perspective}/do/{action}', 'VmBackupJobsPerspective\VmBackupJobsPerspectiveController@doAction');

                Route::patch('/{iaas_vm_backup_jobs_perspective}', 'VmBackupJobsPerspective\VmBackupJobsPerspectiveController@update');
                Route::delete('/{iaas_vm_backup_jobs_perspective}', 'VmBackupJobsPerspective\VmBackupJobsPerspectiveController@destroy');
            }
        );

        Route::prefix('vm-backup-stats')->group(
            function () {
                Route::get('/', 'VmBackupStats\VmBackupStatsController@index');
                Route::get('/actions', 'VmBackupStats\VmBackupStatsController@getActions');

                Route::get('{iaas_vm_backup_stats}/tags', 'VmBackupStats\VmBackupStatsController@tags');
                Route::post('{iaas_vm_backup_stats}/tags', 'VmBackupStats\VmBackupStatsController@saveTags');
                Route::get('{iaas_vm_backup_stats}/addresses', 'VmBackupStats\VmBackupStatsController@addresses');
                Route::post('{iaas_vm_backup_stats}/addresses', 'VmBackupStats\VmBackupStatsController@saveAddresses');

                Route::get('/{iaas_vm_backup_stats}/{subObjects}', 'VmBackupStats\VmBackupStatsController@relatedObjects');
                Route::get('/{iaas_vm_backup_stats}', 'VmBackupStats\VmBackupStatsController@show');

                Route::post('/', 'VmBackupStats\VmBackupStatsController@store');
                Route::post('/{iaas_vm_backup_stats}/do/{action}', 'VmBackupStats\VmBackupStatsController@doAction');

                Route::patch('/{iaas_vm_backup_stats}', 'VmBackupStats\VmBackupStatsController@update');
                Route::delete('/{iaas_vm_backup_stats}', 'VmBackupStats\VmBackupStatsController@destroy');
            }
        );

        Route::prefix('vm-daily-stats')->group(
            function () {
                Route::get('/', 'VmDailyStats\VmDailyStatsController@index');
                Route::get('/actions', 'VmDailyStats\VmDailyStatsController@getActions');

                Route::get('{iaas_vm_daily_stats}/tags', 'VmDailyStats\VmDailyStatsController@tags');
                Route::post('{iaas_vm_daily_stats}/tags', 'VmDailyStats\VmDailyStatsController@saveTags');
                Route::get('{iaas_vm_daily_stats}/addresses', 'VmDailyStats\VmDailyStatsController@addresses');
                Route::post('{iaas_vm_daily_stats}/addresses', 'VmDailyStats\VmDailyStatsController@saveAddresses');

                Route::get('/{iaas_vm_daily_stats}/{subObjects}', 'VmDailyStats\VmDailyStatsController@relatedObjects');
                Route::get('/{iaas_vm_daily_stats}', 'VmDailyStats\VmDailyStatsController@show');

                Route::post('/', 'VmDailyStats\VmDailyStatsController@store');
                Route::post('/{iaas_vm_daily_stats}/do/{action}', 'VmDailyStats\VmDailyStatsController@doAction');

                Route::patch('/{iaas_vm_daily_stats}', 'VmDailyStats\VmDailyStatsController@update');
                Route::delete('/{iaas_vm_daily_stats}', 'VmDailyStats\VmDailyStatsController@destroy');
            }
        );

        // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

        Route::prefix('virtual-machines')->group(
            function () {
                Route::get('/{iaas_virtual_machines}/agent/operations', 'VirtualMachines\VirtualMachineAgentCommandsController@index');
                Route::get('/{iaas_virtual_machines}/agent/commands', 'VirtualMachines\VirtualMachineAgentCommandsController@commands');
                Route::post('/{iaas_virtual_machines}/agent/{operation}', 'VirtualMachines\VirtualMachineAgentCommandsController@run');
                Route::post('/{iaas_virtual_machines}/agent/{operation}/sync', 'VirtualMachines\VirtualMachineAgentCommandsController@send');
            }
        );

        Route::prefix('virtual-machine-migrations')->group(
            function () {
                Route::get('/', 'VirtualMachineMigrations\VirtualMachineMigrationsController@index');
                Route::get('/actions', 'VirtualMachineMigrations\VirtualMachineMigrationsController@getActions');

                Route::get('{iaas_virtual_machine_migrations}/tags', 'VirtualMachineMigrations\VirtualMachineMigrationsController@tags');
                Route::post('{iaas_virtual_machine_migrations}/tags', 'VirtualMachineMigrations\VirtualMachineMigrationsController@saveTags');
                Route::get('{iaas_virtual_machine_migrations}/addresses', 'VirtualMachineMigrations\VirtualMachineMigrationsController@addresses');
                Route::post('{iaas_virtual_machine_migrations}/addresses', 'VirtualMachineMigrations\VirtualMachineMigrationsController@saveAddresses');

                // ── Warm migration status (before the generic /{id}/{subObjects} route, which would take it) ──
                Route::get('/{iaas_virtual_machine_migrations}/warm', 'VirtualMachineMigrations\VirtualMachineMigrationsController@warmStatus');

                Route::get('/{iaas_virtual_machine_migrations}/{subObjects}', 'VirtualMachineMigrations\VirtualMachineMigrationsController@relatedObjects');
                Route::get('/{iaas_virtual_machine_migrations}', 'VirtualMachineMigrations\VirtualMachineMigrationsController@show');

                Route::post('/', 'VirtualMachineMigrations\VirtualMachineMigrationsController@store');
                Route::post('/{iaas_virtual_machine_migrations}/do/{action}', 'VirtualMachineMigrations\VirtualMachineMigrationsController@doAction');

                Route::patch('/{iaas_virtual_machine_migrations}', 'VirtualMachineMigrations\VirtualMachineMigrationsController@update');
                Route::delete('/{iaas_virtual_machine_migrations}', 'VirtualMachineMigrations\VirtualMachineMigrationsController@destroy');

                // ── Evacuation plan ───────────────────────────────────────────────
                Route::post('/propose', 'VirtualMachineMigrations\VirtualMachineMigrationsController@propose');
                Route::post('/approve', 'VirtualMachineMigrations\VirtualMachineMigrationsController@approve');

                // ── Step-by-step migration execution ──────────────────────────────
                Route::post('/{iaas_virtual_machine_migrations}/pre-flight',       'VirtualMachineMigrations\VirtualMachineMigrationsController@preFlightChecks');
                Route::post('/{iaas_virtual_machine_migrations}/collect-metadata', 'VirtualMachineMigrations\VirtualMachineMigrationsController@collectMetadata');
                Route::post('/{iaas_virtual_machine_migrations}/coalesce-vhd',     'VirtualMachineMigrations\VirtualMachineMigrationsController@coalesceVhd');
                Route::post('/{iaas_virtual_machine_migrations}/shutdown',         'VirtualMachineMigrations\VirtualMachineMigrationsController@shutdown');
                Route::post('/{iaas_virtual_machine_migrations}/copy-vhd',         'VirtualMachineMigrations\VirtualMachineMigrationsController@copyVhd');
                Route::post('/{iaas_virtual_machine_migrations}/rescan-sr',        'VirtualMachineMigrations\VirtualMachineMigrationsController@rescanSr');
                Route::post('/{iaas_virtual_machine_migrations}/recreate-vm',      'VirtualMachineMigrations\VirtualMachineMigrationsController@recreateVm');
                Route::post('/{iaas_virtual_machine_migrations}/validate',         'VirtualMachineMigrations\VirtualMachineMigrationsController@validateMigration');
                Route::post('/{iaas_virtual_machine_migrations}/sync-db',          'VirtualMachineMigrations\VirtualMachineMigrationsController@syncDb');
                Route::post('/{iaas_virtual_machine_migrations}/start-vm',         'VirtualMachineMigrations\VirtualMachineMigrationsController@startVm');
                Route::post('/{iaas_virtual_machine_migrations}/run',              'VirtualMachineMigrations\VirtualMachineMigrationsController@run');

                // ── Warm migration: plan, schedule, trigger (the work runs in queued actions) ─────
                Route::post('/warm/propose', 'VirtualMachineMigrations\VirtualMachineMigrationsController@warmPropose');
                Route::post('/warm/approve', 'VirtualMachineMigrations\VirtualMachineMigrationsController@warmApprove');
                // Evacuation: find a plan for a whole host (read only), then approve the edited plan (pending records only)
                Route::post('/warm/evacuation-plan', 'VirtualMachineMigrations\VirtualMachineMigrationsController@warmEvacuationPlan');
                Route::post('/warm/evacuation-validate', 'VirtualMachineMigrations\VirtualMachineMigrationsController@warmEvacuationValidate');
                Route::post('/warm/evacuation-approve', 'VirtualMachineMigrations\VirtualMachineMigrationsController@warmEvacuationApprove');
                Route::post('/{iaas_virtual_machine_migrations}/warm/start',      'VirtualMachineMigrations\VirtualMachineMigrationsController@warmStart');
                Route::post('/{iaas_virtual_machine_migrations}/warm/cutover',    'VirtualMachineMigrations\VirtualMachineMigrationsController@warmCutover');
                Route::post('/{iaas_virtual_machine_migrations}/warm/reschedule', 'VirtualMachineMigrations\VirtualMachineMigrationsController@warmReschedule');
                Route::post('/{iaas_virtual_machine_migrations}/warm/abort',      'VirtualMachineMigrations\VirtualMachineMigrationsController@warmAbort');
                Route::post('/{iaas_virtual_machine_migrations}/warm/cleanup',    'VirtualMachineMigrations\VirtualMachineMigrationsController@warmCleanup');
            }
        );

        Route::prefix('registries')->group(
            function () {
                Route::get('/{repo}/containers', [\NextDeveloper\IAAS\Http\Controllers\RepositoryImages\DockerContainersController::class, 'index']);
                Route::get('/{repo}/containers/{image}/tags', [\NextDeveloper\IAAS\Http\Controllers\RepositoryImages\DockerContainersController::class, 'tagsIndex']);
                Route::get('/{repo}/diagnostics', [\NextDeveloper\IAAS\Http\Controllers\RepositoryImages\DockerContainersController::class, 'diagnostics']);

                Route::delete('/{repo}/containers/{image}/tags/{tag}', [\NextDeveloper\IAAS\Http\Controllers\RepositoryImages\DockerContainersController::class, 'destroy']);
            }
        );

        Route::get('/configurations/dhcp-servers/{server}', [\NextDeveloper\IAAS\Http\Controllers\DhcpServers\DhcpServersConfigurationController::class, 'show']);
        Route::get('/console/{iaas_virtual_machines}', [\NextDeveloper\IAAS\Http\Controllers\VirtualMachines\VirtualMachinesConsoleController::class, 'getConsoleData']);

        Route::get('/metrics/{uuid}', [\NextDeveloper\IAAS\Http\Controllers\VirtualMachines\VirtualMachinesMetricsController::class, 'index']);
        Route::get('/metrics/{uuid}/{metric}', [\NextDeveloper\IAAS\Http\Controllers\VirtualMachines\VirtualMachinesMetricsController::class, 'getMetrics']);

        Route::post('/events', [\NextDeveloper\IAAS\Http\Controllers\ComputeMembers\ComputeMemberEventsController::class, 'store']);
    }
);

