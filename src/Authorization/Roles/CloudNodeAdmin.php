<?php

namespace NextDeveloper\IAAS\Authorization\Roles;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use NextDeveloper\Commons\Helpers\DatabaseHelper;
use NextDeveloper\IAM\Authorization\Roles\AbstractRole;
use NextDeveloper\IAM\Authorization\Roles\IAuthorizationRole;
use NextDeveloper\IAM\Authorization\Roles\RoleToElasticFilterInterface;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Helpers\UserHelper;

class CloudNodeAdmin extends AbstractRole implements IAuthorizationRole, RoleToElasticFilterInterface
{
    public const NAME = 'cloud-node-admin';

    public const LEVEL = 110;

    public const DESCRIPTION = 'Cloud node admin is the user who has highest level of access to the cloud node that '
        . 'the user and or its organization (company) owns. However this role does not have privilege to list the '
        . 'virtual machines or other resources running on this node.';

    public const DB_PREFIX = 'iaas';

    /**
     * Applies basic member role sql for Eloquent
     *
     * @param Builder $builder
     * @param Model $model
     * @return void
     */
    public function apply(Builder $builder, Model $model)
    {
        if($model->getTable() === 'iaas_customer_resources_perspective')
            return;
    }

    /**
     * ES counterpart of apply() - which, as written, applies no restriction for any
     * table regardless of its own condition (nothing follows the if/return, so this
     * role is unconditionally unrestricted). Mirrored exactly, not "fixed".
     */
    public function toElasticFilter(Model $modelInstance): ?array
    {
        return null;
    }

    public function checkPrivileges(?Users $users = null)
    {
        //return UserHelper::hasRole(self::NAME, $users);
    }

    public function checkUpdatePolicy(Model $model, Users $user): bool
    {
        if ($model->getTable() == 'iaas_accounts')
            return true;

        return parent::checkUpdatePolicy($model, $user);
    }

    public function getModule()
    {
        return 'iaas';
    }

    public function allowedOperations() :array
    {
        $data = [
            'iaas_vm_backup_heatmap_by_cloud_stats:read',
            'iaas_vm_backup_heatmap_stats:read',
            'iaas_largest_tenants_perspective:read',
            'iaas_kpi_performance:read',
            'iaas_cloud_nodes_performance:read',
            'iaas_active_alarms_perspective:read',
            'iaas_vm_hourly_stats:read',
            'iaas_account_hourly_stats:read',
            'iaas_account_current_stats:read',
            'iaas_cloud_node_daily_stats:read',
            'iaas_vm_daily_stats:read',

            'iaas_customer_resources_perspective:read',

            //  Operators see the migrations of the VMs they move (list, show, warm migration status in the panel).
            //  Read only on purpose: migrations are created and changed through the migration service/API
            //  (warm/approve and the step calls), not by writing the table, so there is no create/update/delete here.
            'iaas_virtual_machine_migrations:read',

            'iaas_cloud_nodes:read',
            'iaas_cloud_nodes:update',
            'iaas_cloud_nodes:create',
            'iaas_cloud_nodes:delete',

            'iaas_compute_members:read',
            'iaas_compute_members:create',
            'iaas_compute_members:update',
            'iaas_compute_members:delete',

            'iaas_compute_pools:read',
            'iaas_compute_pools:create',
            'iaas_compute_pools:update',
            'iaas_compute_pools:delete',

            'iaas_network_pools:read',
            'iaas_network_pools:create',
            'iaas_network_pools:update',
            'iaas_network_pools:delete',

            'iaas_storage_pools:read',
            'iaas_storage_pools:create',
            'iaas_storage_pools:update',
            'iaas_storage_pools:delete',

            'iaas_storage_volumes:read',
            'iaas_storage_volumes:create',
            'iaas_storage_volumes:update',
            'iaas_storage_volumes:delete',

            'iaas_networks:read',
            'iaas_networks:create',
            'iaas_networks:update',
            'iaas_networks:delete',

            'iaas_virtual_machines:read',
            'iaas_virtual_machines:create',
            'iaas_virtual_machines:update',
            'iaas_virtual_machines:delete',

            'iaas_virtual_machine_backups:read',
            'iaas_virtual_machine_backups:create',
            'iaas_virtual_machine_backups:update',
            'iaas_virtual_machine_backups:delete',
            'iaas_virtual_machine_backups:restore',

            'iaas_virtual_disk_images:read',
            'iaas_virtual_disk_images:create',
            'iaas_virtual_disk_images:update',
            'iaas_virtual_disk_images:delete',

            'iaas_virtual_network_cards:read',
            'iaas_virtual_network_cards:create',
            'iaas_virtual_network_cards:update',
            'iaas_virtual_network_cards:delete',

            'iaas_compute_member_network_interfaces:read',
            'iaas_compute_member_network_interfaces:create',
            'iaas_compute_member_network_interfaces:update',
            'iaas_compute_member_network_interfaces:delete',

            'iaas_network_members_interfaces:read',
            'iaas_network_members_interfaces:create',
            'iaas_network_members_interfaces:update',
            'iaas_network_members_interfaces:delete',

            'iaas_compute_member_tasks:read',
            'iaas_compute_member_tasks:create',
            'iaas_compute_member_tasks:update',
            'iaas_compute_member_tasks:delete',

            'iaas_compute_member_storage_volumes:read',
            'iaas_compute_member_storage_volumes:create',
            'iaas_compute_member_storage_volumes:update',
            'iaas_compute_member_storage_volumes:delete',

            'iaas_compute_member_storage_volumes_perspective:read',
            'iaas_compute_member_storage_volumes_perspective:create',
            'iaas_compute_member_storage_volumes_perspective:update',
            'iaas_compute_member_storage_volumes_perspective:delete',

            'iaas_compute_member_network_interfaces:read',
            'iaas_compute_member_network_interfaces:create',
            'iaas_compute_member_network_interfaces:update',
            'iaas_compute_member_network_interfaces:delete',

            'iaas_compute_member_metrics:read',
            'iaas_compute_member_metrics:create',
            'iaas_compute_member_metrics:update',
            'iaas_compute_member_metrics:delete',

            'iaas_compute_member_events:read',
            'iaas_compute_member_events:create',
            'iaas_compute_member_events:update',
            'iaas_compute_member_events:delete',

            'iaas_compute_member_devices:read',
            'iaas_compute_member_devices:create',
            'iaas_compute_member_devices:update',
            'iaas_compute_member_devices:delete',

            'iaas_network_members:read',
            'iaas_network_members:create',
            'iaas_network_members:update',
            'iaas_network_members:delete',

            'iaas_network_members_interfaces:read',
            'iaas_network_members_interfaces:create',
            'iaas_network_members_interfaces:update',
            'iaas_network_members_interfaces:delete',

            'iaas_storage_members:read',
            'iaas_storage_members:create',
            'iaas_storage_members:update',
            'iaas_storage_members:delete',

            'iaas_ip_addresses:read',
            'iaas_ip_addresses:create',
            'iaas_ip_addresses:update',
            'iaas_ip_addresses:delete',

            'iaas_dhcp_servers:read',
            'iaas_dhcp_servers:create',
            'iaas_dhcp_servers:update',
            'iaas_dhcp_servers:delete',

            'iaas_repositories:read',
            'iaas_repositories:create',
            'iaas_repositories:update',
            'iaas_repositories:delete',

            'iaas_repository_images:read',
            'iaas_repository_images:create',
            'iaas_repository_images:update',
            'iaas_repository_images:delete',

            'iaas_backup_retention_policies:read',
            'iaas_backup_retention_policies:create',
            'iaas_backup_retention_policies:update',
            'iaas_backup_retention_policies:delete',

            'iaas_backup_jobs:read',
            'iaas_backup_jobs:create',
            'iaas_backup_jobs:update',
            'iaas_backup_jobs:delete',

            'iaas_backup_job_replications:read',
            'iaas_backup_job_replications:create',
            'iaas_backup_job_replications:update',
            'iaas_backup_job_replications:delete',
        ];

        return array_merge($data, (new CloudResourceOwner())->allowedOperations());
    }

    public function getLevel(): int
    {
        return self::LEVEL;
    }

    public function getDescription(): string
    {
        return self::DESCRIPTION;
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function canBeApplied($column)
    {
        if(self::DB_PREFIX === '*') {
            return true;
        }

        if(Str::startsWith($column, self::DB_PREFIX)) {
            return true;
        }

        return false;
    }

    public function getDbPrefix()
    {
        return self::DB_PREFIX;
    }

    public function checkRules(Users $users): bool
    {
        // TODO: Implement checkRules() method.
    }
}
