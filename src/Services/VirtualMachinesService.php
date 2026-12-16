<?php

namespace NextDeveloper\IAAS\Services;

use App\Helpers\Http\ResponseHelper;
use DateTime;
use DateTimeZone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use NextDeveloper\Commons\Database\GlobalScopes\LimitScope;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\Commons\Exceptions\NotFoundException;
use NextDeveloper\Communication\Helpers\Communicate;
use NextDeveloper\Events\Services\Events;
use NextDeveloper\IAAS\Actions\VirtualMachines\Commit;
use NextDeveloper\IAAS\Actions\VirtualMachines\Delete;
use NextDeveloper\IAAS\Contracts\ConsoleCapableInterface;
use NextDeveloper\IAAS\Actions\DhcpServers\UpdateConfiguration as UpdateDhcpConfiguration;
use NextDeveloper\IAAS\Database\Filters\VirtualMachinesQueryFilter;
use NextDeveloper\IAAS\Database\Models\Accounts as IaasAccounts;
use NextDeveloper\IAAS\Database\Models\CloudNodes;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Database\Models\ComputePools;
use NextDeveloper\IAAS\Database\Models\IpAddresses;
use NextDeveloper\IAAS\Database\Models\Networks;
use NextDeveloper\IAAS\Database\Models\Repositories;
use NextDeveloper\IAAS\Database\Models\RepositoryImages;
use NextDeveloper\IAAS\Database\Models\VirtualDiskImages;
use NextDeveloper\IAAS\Database\Models\VirtualMachineMetrics;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAAS\Database\Models\VirtualMachinesPerspective;
use NextDeveloper\IAAS\Database\Models\VirtualNetworkCards;
use NextDeveloper\IAAS\Exceptions\CannotCreateVirtualMachine;
use NextDeveloper\IAAS\Exceptions\CannotFindAvailableResourceException;
use NextDeveloper\IAAS\Exceptions\CannotUpdateResourcesException;
use NextDeveloper\IAAS\Helpers\IaasHelper;
use NextDeveloper\IAAS\Helpers\ResourceCalculationHelper;
use GuzzleHttp\Client;
use NextDeveloper\IAAS\Jobs\VirtualMachines\GenerateCloudInitImage;
use NextDeveloper\IAAS\ResourceLimiters\SimpleLimiter;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractVirtualMachinesService;
use NextDeveloper\IAAS\Services\Hypervisors\VirtualMachineManager;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\ComputeMemberXenService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\VirtualMachinesXenService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\VirtualNetworkCardsXenService;
use NextDeveloper\IAM\Database\Models\Accounts;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * This class is responsible from managing the data for VirtualMachines
 *
 * Class VirtualMachinesService.
 *
 * @package NextDeveloper\IAAS\Database\Models
 */
class VirtualMachinesService extends AbstractVirtualMachinesService
{

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    //  How long after a VM transitions to 'halted' we still treat an agent ping as a stale,
    //  in-flight last gasp rather than proof the shutdown didn't take. See haltedAtCacheKey().
    public const HALT_PING_GRACE_SECONDS = 120;

    public static function haltedAtCacheKey(string $uuid): string
    {
        return "iaas:vm:halted-at:{$uuid}";
    }

    public static function get(?VirtualMachinesQueryFilter $filter = null, array $params = []): Collection|\Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        // If filtering by a specific IAM account, verify that account has an iaas_accounts
        // record. Without one the account is not provisioned for IAAS and should see no VMs.
        $iamAccountIdParam = request()->get('iamAccountId');

        if ($iamAccountIdParam) {
            $iamAccount = \NextDeveloper\IAM\Database\Models\Accounts::where('uuid', $iamAccountIdParam)->first();

            $hasIaasAccount = $iamAccount && IaasAccounts::withoutGlobalScopes()
                ->where('iam_account_id', $iamAccount->id)
                ->exists();

            if (!$hasIaasAccount) {
                return new Collection();
            }
        }

        if (self::isElasticReadEnabled()) {
            try {
                return self::getFromElastic($filter, $params);
            } catch (\Throwable $e) {
                Log::error('[VirtualMachinesService::get] Elasticsearch read failed, falling back to DB', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return parent::get($filter, $params);
    }

    public static function isElasticReadEnabled(): bool
    {
        return (bool) config('iaas.elasticsearch.virtual_machines.read_enabled', false);
    }

    /**
     * ES-backed counterpart of AbstractVirtualMachinesService::get() - same pagination
     * contract (no 'paginate' key in $params means "return everything", matching the
     * DB path's unbounded $model->get()), same filter param names (via
     * VirtualMachinesElasticQueryTranslator), same tenant scoping (via
     * ElasticAuthorizationScopeResolver) - so the Controller and ResponsableFactory
     * need no changes to consume either path.
     */
    private static function getFromElastic(?VirtualMachinesQueryFilter $filter, array $params): Collection|\Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $translator = new \NextDeveloper\IAAS\Elasticsearch\VirtualMachinesElasticQueryTranslator(request());
        $translated = $translator->translate();

        $authFilter = (new \NextDeveloper\IAM\Database\Scopes\ElasticAuthorizationScopeResolver())
            ->resolve(new VirtualMachines());

        $query = $translated['query'];

        if ($authFilter !== null) {
            if (isset($query['bool'])) {
                $query['bool']['filter'][] = $authFilter;
            } else {
                //  $query was match_all (no filter params given) - wrap it so the
                //  mandatory auth filter still applies.
                $query = ['bool' => ['must' => [$query], 'filter' => [$authFilter]]];
            }
        }

        $enablePaginate = array_key_exists('paginate', $params);
        $perPage = config('commons.pagination.per_page') ?: 20;

        if (array_key_exists('per_page', $params)) {
            $perPage = intval($params['per_page']) ?: 20;
        }

        $page = array_key_exists('page', $params) ? (int) $params['page'] : 1;

        if ($enablePaginate) {
            $from = ($page - 1) * $perPage;
            $size = $perPage;
        } else {
            //  No 'paginate' param does NOT mean "unbounded" - LimitScope (a second
            //  global scope, applied unconditionally, independent of 'paginate') caps
            //  every DB query at $model->perPage (20) rows unless the request passes
            //  ?rowCount=N or ?rowCount=all. Mirrored here from request() directly,
            //  matching LimitScope's own read source rather than $params, since this
            //  can be called from non-HTTP contexts where $params wouldn't have it.
            $rowCount = request()->get('rowCount');

            if ($rowCount === 'all') {
                //  ES has no true unbounded fetch without scroll/search_after, so this
                //  is capped at the default index.max_result_window (10k) - a known
                //  limit, see docs/elasticsearch/plan.md section 5.
                $from = 0;
                $size = 10000;
            } elseif ($rowCount !== null) {
                $from = 0;
                $size = (int) $rowCount;
            } else {
                $from = 0;
                $size = (new VirtualMachines())->getPerPage();
            }
        }

        $body = [
            'query' => $query,
            'from' => $from,
            'size' => $size,
            'track_total_hits' => true,
        ];

        if (!empty($translated['sort'])) {
            $body['sort'] = $translated['sort'];
        }

        $client = app(\Elastic\Elasticsearch\Client::class);
        $index = config('elasticsearch.index_prefix', 'leo') . '_iaas_virtual_machines';

        $response = $client->search(['index' => $index, 'body' => $body]);

        $items = collect($response['hits']['hits'] ?? [])
            ->map(fn ($hit) => self::hydrateFromElasticSource($hit['_source']));

        $collection = new Collection($items->all());

        if ($enablePaginate) {
            $total = $response['hits']['total']['value'] ?? $collection->count();

            return new \Illuminate\Pagination\LengthAwarePaginator($collection, $total, $perPage, $page);
        }

        return $collection;
    }

    /**
     * Rehydrates a real VirtualMachines instance from an ES _source array, remapping
     * the couple of fields that don't round-trip through newFromBuilder() as-is - see
     * VirtualMachinesElasticDocumentBuilder for what's actually stored.
     */
    private static function hydrateFromElasticSource(array $source): VirtualMachines
    {
        //  The ES document's 'id' field is the VM's public uuid; Eloquent's own 'id'
        //  attribute needs the internal bigint instead, stored separately as
        //  _internal_id specifically so this rehydration can restore it.
        $source['uuid'] = $source['id'];
        $source['id'] = $source['_internal_id'];
        unset($source['_internal_id']);

        //  Same story for the 9 FK columns: the ES document stores them under their
        //  real column name as the related object's UUID (needed by the query
        //  translator/authorization resolver for filtering), but resolveForeignKeyFields()
        //  (shared with the DB-path transformer, see AbstractVirtualMachinesTransformer)
        //  expects the model's actual attribute to be the internal bigint id -
        //  restore that from the "_"-prefixed companion field, same pattern as id above.
        foreach ([
            'iaas_cloud_node_id', 'iaas_compute_member_id', 'iam_account_id', 'iam_user_id',
            'template_id', 'common_domain_id', 'iaas_repository_image_id',
            'iaas_compute_pool_id', 'backup_repository_id',
        ] as $fkField) {
            $source[$fkField] = $source['_' . $fkField] ?? null;
            unset($source['_' . $fkField]);
        }

        //  These are stored in ES as native JSON (the client encodes/decodes
        //  automatically), but the model's array cast expects to receive a raw JSON
        //  *string* to decode on access, matching what the Postgres driver hands it -
        //  re-encode before hydrating so the cast round-trips correctly.
        foreach (['available_operations', 'current_operations', 'blocked_operations', 'console_data', 'features', 'hypervisor_data', 'tokens'] as $jsonField) {
            if (array_key_exists($jsonField, $source) && $source[$jsonField] !== null) {
                $source[$jsonField] = json_encode($source[$jsonField]);
            }
        }

        //  Same story for tags, but the raw format TextArray::get() expects is a
        //  Postgres array-literal string, not JSON.
        if (array_key_exists('tags', $source) && is_array($source['tags'])) {
            $source['tags'] = '{' . implode(',', array_map(
                fn ($v) => '"' . str_replace('"', '\\"', (string) $v) . '"',
                $source['tags']
            )) . '}';
        }

        return (new VirtualMachines())->newFromBuilder($source);
    }

    public static function getOwnerAccount(VirtualMachines $vm): ?Accounts
    {
        return UserHelper::getAccountById($vm->iam_account_id);
    }

    public static function getOwner(VirtualMachines $vm): ?Users
    {
        return UserHelper::getUserWithId($vm->iam_user_id);
    }

    public static function getCdrom(VirtualMachines $vm): ?VirtualDiskImages
    {
        return VirtualDiskImages::withoutGlobalScope(AuthorizationScope::class)
            ->where('iaas_virtual_machine_id', $vm->id)
            ->where('is_cdrom', true)
            ->first();
    }

    public static function getAvailableMetrics(VirtualMachines $vm)
    {
        $metrics = VirtualMachineMetrics::withoutGlobalScopes()
            ->select('parameter')
            ->distinct()
            ->where('iaas_virtual_machine_id', $vm->id)
            ->pluck('parameter');

        return $metrics;
    }

    public static function getMetrics(VirtualMachines $vm, $metric)
    {
        if ($metric == 'cpu')
            return self::getCpuMetrics($vm);

        if ($metric == 'ram')
            return self::getRamMetrics($vm);

        $values = VirtualMachineMetrics::withoutGlobalScopes()
            ->select(['value', 'timestamp'])
            ->where('iaas_virtual_machine_id', $vm->id)
            ->where('parameter', $metric)
            ->orderBy('created_at', 'desc')
            ->take(30)
            ->get();

        if (Str::contains($metric, 'cpu')) {
            $values = $values->map(function ($item) {
                //  We are converting the CPU percentage to a number between 0 and 1
                $item->value = $item->value * 100;
                return $item;
            });
        }

        if ($metric == 'memory_target' || $metric == 'memory') {
            $values = $values->map(function ($item) {
                //  We are converting the memory target to MB
                $item->value = $item->value / 1024 / 1024;
                return $item;
            });
        }

        if (Str::startsWith($metric, 'vif')) {
            $values = $values->map(function ($item) {
                //  We are converting the network traffic to kBits
                $item->value = $item->value / 1024;
                return $item;
            });
        }

        return $values->toArray();
    }

    public static function getRamMetrics(VirtualMachines $vm)
    {
        $values = VirtualMachineMetrics::withoutGlobalScopes()
            ->select(['parameter', 'value', 'timestamp'])
            ->where('iaas_virtual_machine_id', $vm->id)
            ->whereIn('parameter', ['memory', 'memory_target'])
            ->orderBy('created_at', 'desc')
            ->take(30) //  We are taking 30 values for each CPU
            ->get();

        $ramSeries = [];

        foreach ($values as $value) {
            $ramSeries[$value->parameter][] = [
                'timestamp' => $value->timestamp->timestamp,
                'value' => $value->value * 100 //  We are converting the CPU percentage to a number between 0 and 1
            ];
        }

        return self::convertToApexChartData($ramSeries);
    }

    public static function getCpuMetrics(VirtualMachines $vm)
    {
        $cpuCount = $vm->cpu;
        $availableCpus = range(0, $cpuCount - 1);

        foreach ($availableCpus as &$cpu) {
            $cpu = 'cpu' . $cpu;
        }

        $values = VirtualMachineMetrics::withoutGlobalScopes()
            ->select(['parameter', 'value', 'timestamp'])
            ->where('iaas_virtual_machine_id', $vm->id)
            ->whereIn('parameter', $availableCpus)
            ->orderBy('created_at', 'desc')
            ->take($cpuCount * 30) //  We are taking 30 values for each CPU
            ->get();

        $cpuSeries = [];

        foreach ($values as $value) {
            $cpuSeries[$value->parameter][] = [
                'timestamp' => $value->timestamp->timestamp,
                'value' => $value->value * 100 //  We are converting the CPU percentage to a number between 0 and 1
            ];
        }

        return self::convertToApexChartData($cpuSeries);
    }

    /**
     *
     *
     * @param VirtualMachines $vm
     * @return RepositoryImages|null
     */
    public static function getRepositoryImage(VirtualMachines $vm): ?RepositoryImages
    {
        return RepositoryImages::withoutGlobalScopes()->where('id', $vm->iaas_repository_image_id)->first();
    }

    public static function convertToApexChartData($rawData)
    {
        $result = [];
        $timezone = new DateTimeZone('Europe/Istanbul');

        foreach ($rawData as $cpu => $points) {
            $series = array_map(function ($p) use ($timezone) {
                $dt = new DateTime('@' . $p['timestamp']);
                $dt->setTimezone($timezone);

                return [
                    'x' => $dt->format('c'), // ISO 8601 in UTC
                    'y' => ceil($p['value'])
                ];
            }, array_reverse($points)); // Reverse to oldest-to-newest

            $result[] = [
                'name' => $cpu,
                'data' => $series
            ];
        }

        return $result;
    }


    public static function getVirtualMachineByHypervisorUuid($uuid): ?VirtualMachines
    {
        $vm = VirtualMachines::withoutGlobalScope(AuthorizationScope::class)
            ->where('hypervisor_uuid', $uuid)
            ->first();

        return $vm;
    }

    public static function create(array $data)
    {
        //  Here we check if we are hitting the limits
        $hasLimits = (new SimpleLimiter(IaasHelper::currentAccount()))->hasLimitForRam($data['ram']);

        if (!$hasLimits) {
            throw new CannotCreateVirtualMachine('You reached to limits of your account. You cannot have more ram in your account. Please consult to sales teams.');
        }

        //  Getting the actual amount of ram
        $data['ram'] = ResourceCalculationHelper::getActualRam($data['ram']);

        if (
            (UserHelper::hasRole('cloud-node-admin') || UserHelper::hasRole('datacenter-admin')) ||
            array_key_exists('cpu', $data)
        ) {
            //  We are doing nothing here because we assume that the cloud node admin or datacenter admin knows
            //  what they are doing.
        } else {
            //  Asking the appropriate number of CPU per ram.
            $data['cpu'] = ResourceCalculationHelper::getCpuPerRam(
                ram: $data['ram'],
                //  We will be adding this parameter later to get the actual CPU size for compute pool
                cp: null
            );
        }

        //  Finding and attaching cloud node id
        if (array_key_exists('iaas_compute_pool_id', $data)) {
            $computePool = null;

            if (Str::isUuid($data['iaas_compute_pool_id'])) {
                $computePool = ComputePools::where('uuid', $data['iaas_compute_pool_id'])->first();
            } else {
                $computePool = ComputePools::where('id', $data['iaas_compute_pool_id'])->first();
            }

            $cloudNode = CloudNodes::withoutGlobalScope(AuthorizationScope::class)
                ->where('id', $computePool->iaas_cloud_node_id)
                ->first();

            $data['iaas_cloud_node_id'] = $cloudNode->id;
        }

        //  So with this setup, we set our maximum available ram to 2048 GB
        $data['ram'] = ResourceCalculationHelper::getRamInMb($data['ram']);

        //  Generate a unique API key for the VM agent on every new VM creation
        $data['agent_api_key'] = Str::random(64);

        if (array_key_exists('service_roles', $data)) {
            $existingFeatures = is_array($data['features'] ?? null) ? $data['features'] : [];

            $data['features'] = array_merge($existingFeatures, [
                'service_roles' => AnsibleRolesService::resolveForVirtualMachine($data['service_roles']),
            ]);

            unset($data['service_roles']);
        }

        return parent::create($data);
    }

    /**
     * @param \NextDeveloper\IAM\Database\Models\Accounts $account
     * @return Collection
     */
    public static function getVirtualMachines(Accounts $account): Collection
    {
        return VirtualMachines::withoutGlobalScope(AuthorizationScope::class)
            ->withoutGlobalScope(LimitScope::class)
            ->where('iam_account_id', $account->id)
            ->get();
    }

    public static function getVirtualDiskImages(VirtualMachines $vm): Collection
    {
        return VirtualDiskImages::withoutGlobalScope(AuthorizationScope::class)
            ->withoutGlobalScope(LimitScope::class)
            ->where('iaas_virtual_machine_id', $vm->id)
            ->get();
    }

    public static function getVirtualNetworkCards(VirtualMachines $vm): Collection
    {
        return VirtualNetworkCards::withoutGlobalScope(AuthorizationScope::class)
            ->withoutGlobalScope(LimitScope::class)
            ->where('iaas_virtual_machine_id', $vm->id)
            ->get();
    }

    public static function getComputeMember(VirtualMachines $vm): ?ComputeMembers
    {
        return ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $vm->iaas_compute_member_id)
            ->first();
    }

    public static function getComputePool(VirtualMachines $vm): ?ComputePools
    {
        return ComputePools::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $vm->iaas_compute_pool_id)
            ->first();
    }

    public static function getCloudPool($vm)
    {
        $computePool = self::getComputePool($vm);

        return CloudNodes::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $computePool->iaas_cloud_node_id)
            ->first();
    }

    public static function getRawPasswordById($id)
    {
        $vm = null;

        if (Str::isUuid($id))
            $vm = VirtualMachines::where('uuid', $id)->first();
        else
            $vm = VirtualMachines::where('id', $id)->first();

        return self::getRawPassword($vm);
    }

    /**
     * $vm->password is stored encrypted (see the observer that encrypts it on
     * save) - this decrypts it for anything that needs the actual plaintext
     * (cloud-init user-data, pc-meta-data.json, ...). Falls back to the raw
     * stored value (and encrypts it in place) for VMs whose password predates
     * encryption being introduced.
     */
    public static function getRawPassword(VirtualMachines $vm): ?string
    {
        try {
            $decrypted = decrypt($vm->password);

            if ($decrypted === null) {
                return $vm->password;
            }

            return $decrypted;
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            if ($e->getMessage() == 'The payload is invalid.') {
                Log::error(__METHOD__ . ' | We got the payload is invalid error. Maybe the password is not ' .
                    'encrypted for the customer. That is why I am returning the raw password');

                // Encrypt the plain-text password and save it as admin to bypass the
                // observer's permission check (the caller only has read access here).
                $rawPassword = $vm->password;

                UserHelper::runAsAdmin(function () use ($vm, $rawPassword) {
                    $vm->update([
                        // Model setter encrypts; pass plaintext (not encrypt()) to avoid double encryption.
                        'password' => $rawPassword
                    ]);
                });

                return $rawPassword;
            }

            throw $e;
        }
    }

    /**
     * Overrides the abstract doAction. The abstract version dereferences the AvailableActions row
     * and the VM without null checks, so an unregistered/retired action (e.g. health-check) or an
     * unknown VM surfaced as an HTTP 500. We now answer with a proper NotFoundException instead.
     */
    public static function doAction($objectId, $action, ...$params)
    {
        $object = VirtualMachines::where('uuid', $objectId)->first();

        if (!$object) {
            throw new NotFoundException('Cannot find the virtual machine you are trying to run the action on.');
        }

        $availableAction = \NextDeveloper\Commons\Database\Models\AvailableActions::where('name', $action)
            ->where('input', 'NextDeveloper\IAAS\VirtualMachines')
            ->first();

        if (!$availableAction || !class_exists($availableAction->class)) {
            throw new NotFoundException('Action "' . $action . '" is not available for virtual machines.');
        }

        return parent::doAction($objectId, $action, ...$params);
    }

    public static function getPasswordById($id)
    {
        return self::getRawPasswordById($id);
    }

    public static function update($id, array $data)
    {
        $vm = VirtualMachines::findByUuid($id);
        $cp = self::getComputePool($vm);

        $triggerVdiUpdate = false;
        $triggerRamUpdate = false;

        if (!$vm) {
            throw new NotFoundException('Cannot find the virtual machine you are trying to update. This ' .
                'can be because of multiple reasons but most probably vm is not there. Therefore it can be a wise ' .
                'decision to run a manual health check for this VM.');
        }

        //  A heartbeat from the agent living inside the VM is direct proof the OS is up and networked,
        //  which can only happen once the VM is actually running - draft/deploying have no agent yet,
        //  so this also resolves stale 'checking-health' or 'lost' states without needing to
        //  special-case any other status value.
        //
        //  Except 'halted': the agent's last ping is sometimes still in flight when we record the
        //  shutdown, which used to flip the VM straight back to 'running' right after the user
        //  closed it. VirtualMachinesObserver marks a short grace window (HALT_PING_GRACE_SECONDS)
        //  whenever status transitions into 'halted'; pings inside that window are treated as that
        //  stale last gasp and ignored. A ping arriving after the window means the shutdown didn't
        //  actually take and the VM is genuinely still running, so we trust it and self-correct.
        if (array_key_exists('agent_latest_ping', $data)) {
            $withinHaltGrace = $vm->status === 'halted'
                && Cache::has(self::haltedAtCacheKey($vm->uuid));

            if (!$withinHaltGrace) {
                $data['status'] = 'running';
            }
        }

        //  Sometimes ram can be null and we want to change something else with the virtual machinne
        //  like backup routine
        if (array_key_exists('ram', $data)) {
            //  $vm->ram is stored in MB, but $data['ram'] arrives in GB - compare like units or this
            //  always looks like a change and re-runs the resize checks on every PATCH that includes ram.
            $requestedRamMb = ResourceCalculationHelper::getRamInMb($data['ram']);

            if ($vm->ram != $requestedRamMb) {
                if ($vm->hypervisor_uuid) {
                    if ($vm->status != 'halted')
                        throw new CannotUpdateResourcesException('Unfortunately we cannot update the resources ' .
                            'of your virtual machine because your virtual machine is still running. Please shutdown your ' .
                            'server and try updating the resources again.');
                }

                if (
                    !(UserHelper::hasRole('cloud-node-admin') || UserHelper::hasRole('datacenter-admin'))
                ) {
                    $canUpdateRam = self::canUpdateRam($vm, $data['ram']);

                    if (!$canUpdateRam) {
                        $availableRamSizes = ResourceCalculationHelper::getAvailableRamSizes($cp);

                        throw new CannotUpdateResourcesException('We cannot update the ram and cpu because the ram ' .
                            'that you are asking to increase is either beyond our available ram or the amount of ram is not ' .
                            'in the list of available ram amounts. To fix this problem please check if the ram size is ' .
                            'within this list: ' . implode(' GB, ', $availableRamSizes) . ' GB');
                    }

                    /*  If we can update the ram, we should also take a look at the disk. Because if the server is in STAR
                    *   design we can update but if we are in ONE design we should check if we can update the disk also
                    */
                    $shouldUpdateDisk = self::shouldUpdateDiskWithRam($vm);

                    //  If we should update then I am updating the disk
                    //  Also if we should update the disk this means that the pool is ONE
                    if ($shouldUpdateDisk) {
                        //  Since this is Leo One type or pool, we cannot allow to reduce resources.
                        if ($requestedRamMb < $vm->ram) {
                            throw new CannotUpdateResourcesException('We cannot update resources of this server,' .
                                ' because the server is in Leo ONE pool where cpu, ram and disk resources are aligned with a ' .
                                'certain ratio. The problem here is that we cannot reduce the size of the disk, therefore ' .
                                'we cannot reduce the size of CPU and RAM. We are very sorry about this issue.');
                        }

                        //  @leo-pool ONE
                        //  If we came to this point this means that we have enough resources in the resource pool.
                        $cm = self::getComputeMember($vm);

                        //  If we have a compute member, this means that we should be taking a look at the CM resources.
                        //  If CM also has resource then everything is fine, we can move on.
                        if ($cm) {
                            //  Since the ram and disk are correlated in this design, we don't need to check for disk again.
                            if (!ComputeMembersService::hasRamResource($cm, $data['ram'])) {
                                throw new CannotUpdateResourcesException('We cannot update your virtual machines ' .
                                    'resources because on the host that you are using there is not enough resource. You ' .
                                    'should create a new server or you should enable migrate server option while asking for ' .
                                    'resize. But you should be aware that when you are migrating your server, you will have ' .
                                    'some downtime. Also you may not have the same hardware and your bios may change.');
                            }
                        }

                        //  This means that we have done all the checks and we are good to go for VDI update
                        $triggerVdiUpdate = true;
                    }

                    if (!$shouldUpdateDisk) {
                        //  @leo-pool STAR
                        $canUpdateDisk = self::canUpdateDisk(
                            vm: $vm,
                            toDisk: ResourceCalculationHelper::getDiskSizeAgainstRam(
                                cp: self::getComputePool($vm),
                                ram: $data['ram']
                            )
                        );

                        $availableDiskSizes = ResourceCalculationHelper::getAvailableDiskSizes(
                            cp: self::getComputePool($vm),
                            minSize: ResourceCalculationHelper::getDiskSizeAgainstRam(
                                cp: self::getComputePool($vm),
                                ram: $data['ram']
                            )
                        );

                        if (!$canUpdateDisk) {
                            throw new CannotUpdateResourcesException('We cannot update the disk. The disk you are ' .
                                'requesting either is not available or you cannot take that much. Try to ask for these ' .
                                'amounts; ' . implode(' GB, ', $availableDiskSizes) . ' GB. Or you may have requested ' .
                                'either ram to change or disk to change. If the compute pool is in one mode and you asked for ' .
                                'ram to change, then we should also change the disk.');
                        }
                    }
                }

                $triggerRamUpdate = true;
            }
        }

        if ($triggerVdiUpdate) {
            $vdi = VirtualDiskImages::withoutGlobalScope(AuthorizationScope::class)
                ->where('iaas_virtual_machine_id', $vm->id)
                ->where('device_number', 0)
                ->first();

            VirtualDiskImagesService::update($vdi->id, [
                'size' => ResourceCalculationHelper::getDiskSizeAgainstRam($cp, $data['ram'])
            ]);
        }

        if (!$triggerRamUpdate) {
            unset($data['cpu']);
            unset($data['ram']);
        } else {
            $data['cpu'] = ResourceCalculationHelper::getCpuPerRam($data['ram'], $cp);
            $data['ram'] = $requestedRamMb;
            //  Leave status alone so it keeps reflecting the VM's actual power state (halted/running)
            //  while the resize is queued. is_pending_update is the dedicated "needs a commit" signal.
            $data['is_pending_update'] = true;
        }

        if (array_key_exists('backup_repository_id', $data)) {
            $repository = Repositories::withoutGlobalScope(AuthorizationScope::class)
                ->where('uuid', $data['backup_repository_id'])
                ->first();

            if ($repository) {
                $data['backup_repository_id'] = $repository->id;
            }
        }

        if (array_key_exists('service_roles', $data)) {
            $existingFeatures = is_array($vm->features) ? $vm->features : [];

            $data['features'] = array_merge($existingFeatures, [
                'service_roles' => AnsibleRolesService::resolveForVirtualMachine($data['service_roles']),
            ]);

            unset($data['service_roles']);
        }

        $updatedVm = parent::update($id, $data);

        if (
            ($vm->post_boot_script != $updatedVm->post_boot_script) ||
            ($vm->password != $updatedVm->password) ||
            ($vm->hostname != $updatedVm->hostname) ||
            (($vm->features['service_roles'] ?? null) != ($updatedVm->features['service_roles'] ?? null))
        ) {
            dispatch(new GenerateCloudInitImage($vm));
        }

        //  Gate on the local flag set earlier in THIS call, not on the persisted status column.
        //  Status stays 'pending-update'/'updating' across unrelated writes (pings, capabilities, etc.)
        //  made while Commit is still queued/running, so checking status here would re-dispatch
        //  Commit on every one of those writes and recreate the queue flood we fixed in v1.11.69.
        if ($triggerRamUpdate) {
            dispatch(new Commit($updatedVm));
        }

        return $updatedVm;
    }

    /**
     * Persists the version reported by a VM's agent (via the 'agent.version' NATS
     * command) into the `features` JSON column under the 'agent_version' key, merging
     * so that other keys already stored there (service_roles, scan-lock, ...) are left
     * untouched. Called from HandleVmAgentEventJob::onCommandResult() once the async
     * 'agent.version' command completes.
     */
    public static function recordAgentVersion(VirtualMachines $vm, string $version): VirtualMachines
    {
        $features = is_array($vm->features) ? $vm->features : [];

        if (($features['agent_version'] ?? null) === $version) {
            return $vm;
        }

        $features['agent_version'] = $version;

        return self::update($vm->uuid, ['features' => $features]);
    }

    /**
     * If the compute pool design is in One design then we should update the disk, if it is in star design, then we
     * dont need to update the disk.
     *
     * @param VirtualMachines $vm
     * @return bool
     */
    public static function shouldUpdateDiskWithRam(VirtualMachines $vm)
    {
        $cp = self::getComputePool($vm);

        return $cp->pool_type == 'one';
    }

    public static function getPoolType(VirtualMachines $vm)
    {
        $cp = self::getComputePool($vm);

        return $cp->pool_type;
    }

    public static function canUpdateDisk(VirtualMachines $vm, $toDisk)
    {
        //  At the moment we are not letting the customer make live resource update. That is why we are checking if
        //  the VM is shutdown or not.
        if (!($vm->status == 'draft' || $vm->status == 'halted'))
            return false;

        if ($vm->iaas_compute_member_id) {
            $availableDiskSizes = ResourceCalculationHelper::getAvailableDiskSizesForComputeMember(
                cm: self::getComputeMember($vm)
            );

            return $availableDiskSizes;
        }

        return ResourceCalculationHelper::getAvailableDiskSizes(
            cp: self::getComputePool($vm)
        );
    }

    /**
     * Here we are checking if we can update the amount of ram to the given ram, according to the vm resource
     * configuration given by the administrator of this system.
     *
     * @param VirtualMachines $vm
     * @param $toRam
     * @return void
     */
    public static function canUpdateRam(VirtualMachines $vm, $toRam)
    {
        //  At the moment we are not letting the customer make live resource update. That is why we are checking if
        //  the VM is shutdown or not.
        if (!($vm->status == 'draft' || $vm->status == 'halted'))
            return false;

        //  This means that we need to check the ram because the user requested another ram
        $availableRamSizes = ResourceCalculationHelper::getAvailableRamSizes(
            cp: self::getComputePool($vm)
        );

        if (!in_array($toRam, $availableRamSizes)) {
            return false;
        }

        return true;
    }

    public static function isRunning(VirtualMachines $vm, $force = false): bool
    {
        return $vm->status == 'running';
    }

    public static function getConsoleDataWithPerspective(VirtualMachinesPerspective $vm)
    {
        return self::getConsoleData(
            VirtualMachines::withoutGlobalScope(AuthorizationScope::class)
                ->where('id', $vm->id)
                ->first()
        );
    }

    public static function getConsoleDataFromVmId($id): array
    {
        $vm = VirtualMachines::where('uuid', $id)->first();

        return self::getConsoleData($vm);
    }

    public static function getConsoleData(VirtualMachines $vm): array
    {
        if ($vm->status == 'halted' || $vm->status == 'draft') {
            return [
                'console' => 'Not available while the server is shutdown.'
            ];
        }

        $key = config('iaas.console.key');
        $iv = config('iaas.console.iv');
        $t = time();

        // Return early if console encryption is not configured
        if (empty($key) || empty($iv)) {
            return ['console' => 'Console encryption not configured (IAAS_CONSOLE_KEY / IAAS_CONSOLE_IV missing).'];
        }

        $encrypt = function ($string) use ($key, $iv) {
            $method = 'AES-256-CBC';
            $output = openssl_encrypt($string, $method, $key, true, $iv);
            return base64_encode($output);
        };

        $vm = $vm->fresh();
        $computeMember = self::getComputeMember($vm);

        if (!$vm)
            return [];

        if (!$vm->console_data) {
            $consoleParams = VirtualMachinesXenService::getConsoleParameters($vm);
            $vm->update([
                'console_data' => $consoleParams[0]
            ]);
        }

        if ($vm->status == 'draft' || $vm->status == 'halted')
            return [];

        if (!array_key_exists('uuid', $vm->console_data)) {
            return [];
        }

        $uuid = $vm->console_data['uuid'];
        $ipAddr = $computeMember->ip_addr;

        if ($computeMember->is_behind_firewall)
            $ipAddr = $computeMember->local_ip_addr;

        if (Str::contains($ipAddr, '/'))
            $ipAddr = explode('/', $ipAddr)[0];

        $password = $computeMember->ssh_username . ':' . decrypt($computeMember->ssh_password);
        $endpoint = $ipAddr . '/console?uuid=' . $uuid;

        Log::info(__METHOD__ . ' | Endpoint: ' . $endpoint);

        $data = [
            $endpoint,
            base64_encode($password),
        ];

        /**
         * HERE WE ARE CACHING THE URL IN REDIS
         */
        $consoleRedisSession = Str::random(32);

        $redis = new \Predis\Client([
            'scheme' => 'tcp',
            'host' => config('database.redis.default.host'),
            'port' => config('database.redis.default.port'),
            'password' => config('database.redis.default.password'),
            'database' => 2,
        ]);

        $redis->setex('leo:console:' . $consoleRedisSession, 30, 'http://' . $password . '@' . $endpoint);

        /** FINISHED CACHING    **/

        return [
            'data' => $encrypt(implode('|', $data)),
            't' => $t,
            'sign' => md5($key . $t . $endpoint . $key),
            'service' => $consoleRedisSession,
        ];
    }

    /**
     * Driver-dispatched entry point for VirtualMachinesConsoleController's session-ref
     * console flow. getConsoleDataWithSessionRef() below stays the XenServer-specific
     * implementation (same role as an *XenService:: method elsewhere) - dispatching
     * inside that method itself would recurse infinitely, since
     * XenServer82SshDriver::getConsoleUrl() implements ConsoleCapableInterface by
     * calling getConsoleDataWithSessionRef() internally.
     */
    public static function getConsoleSession(VirtualMachines $vm): array
    {
        $driver = app(VirtualMachineManager::class)->getAdapter($vm);

        if ($driver instanceof ConsoleCapableInterface) {
            return $driver->getConsoleUrl($vm)->extra;
        }

        return self::getConsoleDataWithSessionRef($vm);
    }

    /**
     * Returns console connection data using a fresh XenAPI session token.
     *
     * Unlike getConsoleData(), this method obtains a live session_ref from the
     * XenServer XMLRPC API and appends it to the console URL as a query parameter.
     * This is the correct approach for XenServer 8.2+ which requires an authenticated
     * session rather than HTTP Basic Auth to proxy VNC connections.
     *
     * The resulting HTTPS console URL is stored in Redis for 30 seconds.
     *
     * @param VirtualMachines $vm
     * @return array
     */
    public static function getConsoleDataWithSessionRef(VirtualMachines $vm): array
    {
        if ($vm->status == 'halted' || $vm->status == 'draft') {
            return ['console' => 'Not available while the server is shutdown.'];
        }

        $vm = $vm->fresh();

        if (!$vm) {
            return [];
        }

        if (!$vm->console_data) {
            $consoleParams = VirtualMachinesXenService::getConsoleParameters($vm);
            $vm->update(['console_data' => $consoleParams[0]]);
            $vm = $vm->fresh();
        }

        if ($vm->status == 'draft' || $vm->status == 'halted') {
            return [];
        }

        if (!array_key_exists('uuid', $vm->console_data)) {
            return [];
        }

        $computeMember = self::getComputeMember($vm);

        $ipAddr = $computeMember->is_behind_firewall
            ? $computeMember->local_ip_addr
            : $computeMember->ip_addr;

        if (Str::contains($ipAddr, '/')) {
            $ipAddr = explode('/', $ipAddr)[0];
        }

        $sessionRef = self::getXenApiSessionRef(
            $ipAddr,
            $computeMember->ssh_username,
            decrypt($computeMember->ssh_password)
        );

        if (!$sessionRef) {
            Log::error(__METHOD__ . ' | Could not obtain XenAPI session for compute member: ' . $computeMember->uuid);
            return [];
        }

        $consoleUrl = 'https://' . $ipAddr . '/console?uuid=' . $vm->console_data['uuid'] . '&session_id=' . $sessionRef;

        Log::info(__METHOD__ . ' | Console URL built for VM: ' . $vm->uuid);

        $consoleRedisSession = Str::random(32);

        $redis = new \Predis\Client([
            'scheme' => 'tcp',
            'host' => config('database.redis.default.host'),
            'port' => config('database.redis.default.port'),
            'password' => config('database.redis.default.password'),
            'database' => 2,
        ]);

        $redis->setex('leo:console:' . $consoleRedisSession, 30, $consoleUrl);

        return [
            'service' => $consoleRedisSession,
        ];
    }

    /**
     * Authenticates against the XenServer XMLRPC API and returns a session reference.
     *
     * @param string $ipAddr Compute member IP (no scheme, no port).
     * @param string $username XenServer root username.
     * @param string $password XenServer root password.
     * @return string|null     The OpaqueRef session token, or null on failure.
     */
    private static function getXenApiSessionRef(string $ipAddr, string $username, string $password): ?string
    {
        // Build the XMLRPC payload manually — ext-xmlrpc is not available in PHP 8+
        $xmlPayload = '<?xml version="1.0"?>' .
            '<methodCall>' .
            '<methodName>session.login_with_password</methodName>' .
            '<params>' .
            '<param><value><string>' . htmlspecialchars($username, ENT_XML1) . '</string></value></param>' .
            '<param><value><string>' . htmlspecialchars($password, ENT_XML1) . '</string></value></param>' .
            '<param><value><string>1.0</string></value></param>' .
            '<param><value><string>plusclouds-iaas</string></value></param>' .
            '</params>' .
            '</methodCall>';

        try {
            $client = new Client([
                'base_uri' => 'https://' . $ipAddr,
                'timeout' => 10,
                'connect_timeout' => 5,
                'verify' => false, // XenServer uses self-signed certificates
            ]);

            $response = $client->post('/RPC2', [
                'body' => $xmlPayload,
                'headers' => ['Content-Type' => 'text/xml'],
            ]);

            $xml = simplexml_load_string((string)$response->getBody());

            if (!$xml) {
                Log::error(__METHOD__ . ' | Could not parse XenAPI XMLRPC response.');
                return null;
            }

            // XenAPI wraps the result in a struct with Status and Value members
            $members = $xml->xpath('//struct/member');
            $result = [];

            foreach ($members as $member) {
                $result[(string)$member->name] = (string)$member->value->string;
            }

            if (isset($result['Status'], $result['Value']) && $result['Status'] === 'Success') {
                return $result['Value'];
            }

            Log::error(__METHOD__ . ' | XenAPI login failed. Response: ' . print_r($result, true));
            return null;

        } catch (\Throwable $e) {
            Log::error(__METHOD__ . ' | XenAPI XMLRPC call failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * This function is deprecated because it is using a wrong logic.
     *
     * @param VirtualMachines $vm
     * @return VirtualMachines|null
     */
    public static function fixUsername(VirtualMachines $vm)
    {
//        $repoImage = RepositoryImages::withoutGlobalScope(AuthorizationScope::class)->where('id', $vm->iaas_repository_image_id)->first();
//
//        Log::info('[VirtualMachineService@fixUsername] Will try to fix the username. Current username: ' . $repoImage->default_username ?? 'root');
//
//        if($vm->username)
//            return $vm;
//
//        Log::info('[VirtualMachineService@fixUsername] VM Data: ' . print_r($vm, true));
//
//        switch ($vm->os) {
//            case 'microsoft windows':
//                $vm->update(['username' => 'Administrator']);
//                break;
//            case 'linux':
//            case 'application':
//                Log::info('[VirtualMachineService@fixUsername] Fixing the username as: ' . $repoImage->default_username ?? 'root');
//                $vm->update(['username' => $repoImage->default_username ?? 'root']);
//                break;
//            default:
//                $vm->update(['username' => $repoImage->default_username ?? 'root']);
//        }

        return $vm->fresh();
    }

    /**
     * Whether this VM is the old copy of a migration: the migration services keep it (status 'migrated')
     * until its owner or an admin deletes it, and stamp features.migrated_out_at on it. Checked on the
     * features key, not on status, because hypervisor scans overwrite status with the power state.
     */
    public static function isMigratedOut(VirtualMachines $vm): bool
    {
        $features = is_array($vm->features)
            ? $vm->features
            : (json_decode($vm->features ?? '{}', true) ?? []);

        return !empty($features['migrated_out_at']);
    }

    /**
     * The cloud-init instance-id of this VM. A migrated VM is a new row with a new uuid but the same guest
     * disks, so cloud-init in the guest still knows the old id. The migration stamps that id into
     * features.cloud_instance_id, and the config ISO keeps writing it: a different id would make cloud-init
     * treat the VM as a new instance on its next boot (per-instance modules re-run, SSH host keys regenerate).
     */
    public static function getCloudInstanceId(VirtualMachines $vm): string
    {
        $features = is_array($vm->features)
            ? $vm->features
            : (json_decode($vm->features ?? '{}', true) ?? []);

        return !empty($features['cloud_instance_id']) ? (string) $features['cloud_instance_id'] : $vm->uuid;
    }

    /**
     * Picks the VirtualMachines row that a host's report of one VM uuid belongs to.
     *
     * A migration leaves two rows with the same hypervisor_uuid on purpose (xe vm-import --preserve keeps the
     * uuid): the old copy (features.migrated_out_at) and the new one. The scans used to take
     * where('hypervisor_uuid')->first(), which returned either one. On the old row the scan re-homed it to the
     * new host, moved the new VM's VIFs and VDIs onto it and force-deleted the old row's own cards.
     *
     * Preference order:
     *   1. a row on the reporting member itself: its live row, else its migrated-out row (the old VM left
     *      on the source host reports the same uuid as the new VM, and must keep matching its own row)
     *   2. a live row on another member (a VM that moved between members of one pool keeps its uuid)
     *   3. a soft-deleted row, as before, so a VM deleted in the DB but still on the host is not duplicated
     *
     * Returns null when no row exists (the caller creates one) and false when the report must be skipped:
     * only a migrated-out copy exists, on another member, so the report is the imported copy that sync-db
     * has not recorded yet.
     */
    public static function findForHostReport(string $hypervisorUuid, ComputeMembers $computeMember): VirtualMachines|false|null
    {
        $rows = VirtualMachines::withoutGlobalScopes()
            ->where('hypervisor_uuid', $hypervisorUuid)
            ->orderByDesc('id')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $active = $rows->whereNull('deleted_at');

        if ($active->isEmpty()) {
            return $rows->first();
        }

        $here = $active->where('iaas_compute_member_id', $computeMember->id);

        if ($here->isNotEmpty()) {
            return $here->first(fn (VirtualMachines $vm) => !self::isMigratedOut($vm)) ?? $here->first();
        }

        return $active->first(fn (VirtualMachines $vm) => !self::isMigratedOut($vm)) ?? false;
    }

    public static function fixHostname(VirtualMachines $vm)
    {
        if (!$vm->hostname) {
            $vm->update([
                'hostname' => Str::kebab($vm->name)
            ]);
        }

        return $vm->fresh();
    }

    public static function delete($id)
    {
        $vm = VirtualMachines::findByUuid($id);

        if (!$vm) {
            throw new NotAllowedException(
                'We cannot find the virtual machine you are trying to delete. Maybe you dont ' .
                'have the permission to delete this object?'
            );
        }

        //  Deleting a VM is a destructive, irreversible action - explicitly check ownership here
        //  instead of relying solely on AuthorizationScope filtering the lookup above.
        if ($vm->iam_account_id != UserHelper::currentAccount()->id) {
            throw new NotAllowedException(
                'You dont have the permission to delete this virtual machine.'
            );
        }

        dispatch(new Delete($vm));
    }

    public static function getPerformanceSnapshot($vm)
    {
        $cpuCount = $vm->cpu;

        $cpus = range(0, $cpuCount - 1);
        foreach ($cpus as &$cpu) {
            $cpu = 'cpu' . $cpu;
        }

        $cpuLoad = VirtualMachineMetrics::withoutGlobalScopes()
            ->select(['parameter', 'value', 'timestamp'])
            ->where('iaas_virtual_machine_id', $vm->id)
            ->whereIn('parameter', $cpus)
            ->orderBy('created_at', 'desc')
            ->take($cpuCount * 1) //  We are taking 60 values for each CPU
            ->get()
            ->toArray();

        $averageCpu = 0;
        $averageRam = 0;

        if (count($cpuLoad)) {
            $averageCpu = array_sum(array_column($cpuLoad, 'value')) / count($cpuLoad) * 100; //  Convert to percentage

            $ramLoad = VirtualMachineMetrics::withoutGlobalScopes()
                ->select(['parameter', 'value', 'timestamp'])
                ->where('iaas_virtual_machine_id', $vm->id)
                ->where('parameter', 'memory')
                ->orderBy('created_at', 'desc')
                ->take(1) //  We are taking the latest value
                ->get()
                ->toArray();

            $averageRam = $ramLoad[0]['value'] / 1024 / 1024; // Convert to MB
        }

        $vdi = VirtualDiskImages::withoutGlobalScope(AuthorizationScope::class)
            ->where('iaas_virtual_machine_id', $vm->id)
            ->where('device_number', 0)
            ->first();

        return [
            'average_cpu' => ceil($averageCpu),
            'average_ram' => ceil($averageRam),
            'disk_utilisation' => $vdi ? ceil($vdi->physical_utilisation / $vdi->size * 100) : 100,
        ];
    }

    public static function getMetadata(?VirtualMachines $vm = null): array
    {
        if (!$vm) {
            return [
                'error' => 'Virtual machine not found. Please provide a valid virtual machine instance.'
            ];
        }

        return VirtualMachinesMetadataService::getMetadata($vm);
    }

    public static function getCloudInitConfiguration($vm)
    {
        return VirtualMachinesMetadataService::getCloudInitConfiguration($vm);
    }

    public static function finalizeCommit(string $vm)
    {
        $vm = VirtualMachines::withoutGlobalScope(AuthorizationScope::class)
            ->where('uuid', $vm)
            ->first();

        UserHelper::setUserById($vm->iam_user_id);
        UserHelper::setCurrentAccountById($vm->iam_account_id);

        $vm = self::fixHypervisorUuid($vm);

        dispatch(new Commit($vm));

        return $vm;
    }

    public static function fixHypervisorUuid(VirtualMachines $vm): VirtualMachines
    {
        $computeMember = VirtualMachinesService::getComputeMember($vm);

        $uuid = ComputeMemberXenService::getVirtualMachineUuidByName($computeMember, $vm->uuid);

        UserHelper::runAsAdmin(function () use ($uuid, $vm) {
            $vm->update([
                'hypervisor_uuid' => $uuid
            ]);
        });

        return $vm->fresh();
    }

    /**
     * Generate a secure token for the given service and store it in the VM's tokens map.
     * If a token already exists for that service it will be rotated.
     *
     * @param VirtualMachines $vm
     * @param string $service e.g. 'vnc', 'rdp', 'custom_service'
     * @param int $length Token length in bytes (default 32)
     * @return string           The generated token
     */
    public static function generateToken(VirtualMachines $vm, string $service, int $length = 32): string
    {
        $token = Str::random($length);

        $tokens = $vm->tokens ?? [];
        $tokens[$service] = $token;

        UserHelper::runAsAdmin(function () use ($vm, $tokens) {
            $vm->update(['tokens' => $tokens]);
        });

        return $token;
    }

    /**
     * Retrieve the token for the given service, or null if it does not exist.
     *
     * @param VirtualMachines $vm
     * @param string $service
     * @return string|null
     */
    public static function getToken(VirtualMachines $vm, string $service): ?string
    {
        return $vm->tokens[$service] ?? null;
    }

    /**
     * Revoke (remove) the token for the given service.
     *
     * @param VirtualMachines $vm
     * @param string $service
     * @return void
     */
    public static function revokeToken(VirtualMachines $vm, string $service): void
    {
        $tokens = $vm->tokens ?? [];

        if (!array_key_exists($service, $tokens)) {
            return;
        }

        unset($tokens[$service]);

        UserHelper::runAsAdmin(function () use ($vm, $tokens) {
            $vm->update(['tokens' => $tokens]);
        });
    }

    /**
     * When a VM with local disk is migrated by hand (xe vm-export/vm-import between hosts,
     * outside of leo:migrate-local-vm), the operator sets the imported VM's name-label to the
     * original VM's uuid to dodge a name-label collision with the still-registered old VM.
     * ScanVirtualMachines then creates a fresh orphan record for it (matched by the new
     * hypervisor_uuid, not by uuid), since it has no way to know it's the same server.
     *
     * This finds those (orphan, target) pairs: an orphan VM whose name is itself a uuid, and a
     * different VM whose uuid equals that name.
     *
     * Uses withoutGlobalScopes() (not just AuthorizationScope) because VirtualMachines also
     * registers Commons\LimitScope, which silently caps unscoped queries at $perPage (20) rows -
     * same reason ScanVirtualMachines::scanXenVirtualMachines() and DetectIpCollisions strip it.
     * Without this, a production table with more than 20 VMs would never reach the orphan row.
     *
     * @return \Illuminate\Support\Collection<int, array{orphan: VirtualMachines, target: VirtualMachines}>
     */
    public static function findMigratedLocalDiskVmCandidates(): \Illuminate\Support\Collection
    {
        $orphans = VirtualMachines::withoutGlobalScopes()
            ->get()
            ->filter(fn ($vm) => Str::isUuid($vm->name));

        $pairs = collect();

        foreach ($orphans as $orphan) {
            $target = VirtualMachines::withoutGlobalScopes()
                ->where('uuid', $orphan->name)
                ->where('id', '!=', $orphan->id)
                ->first();

            if ($target) {
                $pairs->push(['orphan' => $orphan, 'target' => $target]);
            }
        }

        return $pairs;
    }

    /**
     * Repoints $target (the original VM record - keeps its uuid/id, name, password, ownership,
     * etc. so every other subsystem keyed to it - disks, network cards, DNS, billing - keeps
     * working) onto the hypervisor object that $orphan was auto-created for, then merges
     * $orphan's disks/network cards onto $target's and removes the now-redundant $orphan record.
     *
     * The old VM object on the source host is intentionally left untouched - it's up to the
     * operator to remove it by hand once the migration is confirmed good.
     *
     * @param VirtualMachines $orphan the auto-created record pointing at the newly imported VM
     * @param VirtualMachines $target the original VM record, to be repointed
     * @return VirtualMachines the refreshed target record
     */
    public static function mergeMigratedLocalDiskVm(VirtualMachines $orphan, VirtualMachines $target): VirtualMachines
    {
        UserHelper::runAsAdmin(function () use ($orphan, $target) {
            //  Hand the hypervisor-derived fields that ScanVirtualMachines normally maintains
            //  over to the target - this is the same field set ScanVirtualMachines would have
            //  updated had it matched this hypervisor VM to $target by hypervisor_uuid.
            $target->updateQuietly([
                'domain_type'            => $orphan->domain_type,
                'cpu'                    => $orphan->cpu,
                'ram'                    => $orphan->ram,
                'status'                 => $orphan->status,
                'available_operations'   => $orphan->available_operations,
                'current_operations'     => $orphan->current_operations,
                'blocked_operations'     => $orphan->blocked_operations,
                'hypervisor_uuid'        => $orphan->hypervisor_uuid,
                'hypervisor_data'        => $orphan->hypervisor_data,
                'is_draft'               => false,
                'is_lost'                => false,
                'iaas_compute_member_id' => $orphan->iaas_compute_member_id,
                'iaas_cloud_node_id'     => $orphan->iaas_cloud_node_id,
                'iaas_compute_pool_id'   => $orphan->iaas_compute_pool_id,
            ]);

            self::mergeMigratedDisks($orphan, $target);
            self::mergeMigratedNetworkCards($orphan, $target);

            $orphan->fresh()->deleteQuietly();
        });

        Log::info('[VirtualMachinesService::mergeMigratedLocalDiskVm] Repointed ' . $target->uuid .
            ' onto the hypervisor object formerly tracked as orphan ' . $orphan->uuid .
            ' (hypervisor_uuid ' . $orphan->hypervisor_uuid . ')');

        return $target->fresh();
    }

    /**
     * Merges $orphan's disk records onto $target's: where $target already has a disk at the same
     * device_number (the common case - same server, same disk layout), the target disk row is
     * updated with the orphan's (freshly imported) hypervisor identity and the orphan's row is
     * discarded. Otherwise the orphan's disk is simply repointed onto $target.
     */
    private static function mergeMigratedDisks(VirtualMachines $orphan, VirtualMachines $target): void
    {
        $orphanDisks = VirtualDiskImages::withoutGlobalScopes()
            ->where('iaas_virtual_machine_id', $orphan->id)
            ->get();

        foreach ($orphanDisks as $orphanDisk) {
            $targetDisk = VirtualDiskImages::withoutGlobalScopes()
                ->where('iaas_virtual_machine_id', $target->id)
                ->where('device_number', $orphanDisk->device_number)
                ->first();

            if ($targetDisk) {
                $targetDisk->updateQuietly([
                    'size'                   => $orphanDisk->size,
                    'physical_utilisation'   => $orphanDisk->physical_utilisation,
                    'iaas_storage_volume_id' => $orphanDisk->iaas_storage_volume_id,
                    'is_cdrom'               => $orphanDisk->is_cdrom,
                    'hypervisor_uuid'        => $orphanDisk->hypervisor_uuid,
                    'hypervisor_data'        => $orphanDisk->hypervisor_data,
                    'vbd_hypervisor_uuid'    => $orphanDisk->vbd_hypervisor_uuid,
                    'vbd_hypervisor_data'    => $orphanDisk->vbd_hypervisor_data,
                ]);

                $orphanDisk->forceDelete();
            } else {
                $orphanDisk->updateQuietly([
                    'iaas_virtual_machine_id' => $target->id,
                    'iam_account_id'          => $target->iam_account_id,
                    'iam_user_id'             => $target->iam_user_id,
                    'name'                    => $orphanDisk->is_cdrom ? 'CDROM' : 'Disk of: ' . $target->name,
                ]);
            }
        }
    }

    /**
     * Merges $orphan's network card records onto $target's, matched by device_number - same
     * approach as mergeMigratedDisks(). Since the newly imported VIF gets a fresh hypervisor
     * object (and usually a new mac_addr), any ip already bound to the surviving VIF row (via
     * IpAddresses.iaas_virtual_network_card_id, which is untouched here since we update rows in
     * place rather than cloning them) needs its ipv4-allowed/locking-mode re-applied against the
     * *new* hypervisor object, and the network's DHCP config regenerated so its fixed-address
     * stanza points at the new mac. Mirrors the steps
     * LocalDiskMigrationService::syncDatabaseRecords() takes after cloning a VIF.
     */
    private static function mergeMigratedNetworkCards(VirtualMachines $orphan, VirtualMachines $target): void
    {
        $orphanVifs = VirtualNetworkCards::withoutGlobalScopes()
            ->where('iaas_virtual_machine_id', $orphan->id)
            ->get();

        $dhcpServersSeen = [];

        foreach ($orphanVifs as $orphanVif) {
            $targetVif = VirtualNetworkCards::withoutGlobalScopes()
                ->where('iaas_virtual_machine_id', $target->id)
                ->where('device_number', $orphanVif->device_number)
                ->first();

            if ($targetVif) {
                $hypervisorObjectChanged = $targetVif->hypervisor_uuid !== $orphanVif->hypervisor_uuid;

                $targetVif->updateQuietly([
                    'mac_addr'        => $orphanVif->mac_addr,
                    'iaas_network_id' => $orphanVif->iaas_network_id,
                    'hypervisor_uuid' => $orphanVif->hypervisor_uuid,
                    'hypervisor_data' => $orphanVif->hypervisor_data,
                    'status'          => $orphanVif->status,
                ]);

                $orphanVif->forceDelete();

                $vif = $targetVif->fresh();
            } else {
                $hypervisorObjectChanged = true;

                $orphanVif->updateQuietly([
                    'iaas_virtual_machine_id' => $target->id,
                    'iam_account_id'          => $target->iam_account_id,
                    'iam_user_id'             => $target->iam_user_id,
                ]);

                $vif = $orphanVif->fresh();
            }

            if (!$hypervisorObjectChanged) {
                continue;
            }

            $ipAddresses = IpAddresses::withoutGlobalScopes()
                ->where('iaas_virtual_network_card_id', $vif->id)
                ->whereNull('deleted_at')
                ->get();

            if ($ipAddresses->isEmpty()) {
                continue;
            }

            try {
                VirtualNetworkCardsXenService::setIpv4Allowed($vif);
                VirtualNetworkCardsXenService::setLockingState($vif, VirtualNetworkCardsXenService::LOCKED);

                Log::info('[VirtualMachinesService::mergeMigratedNetworkCards] Applied ipv4-allowed + ' .
                    'locking-mode=locked on VIF id=' . $vif->id . ' for ' . $ipAddresses->count() . ' ip(s).');
            } catch (\Exception $e) {
                Log::error('[VirtualMachinesService::mergeMigratedNetworkCards] Failed to re-apply ' .
                    'ipv4-allowed/locking-mode on VIF id=' . $vif->id . ': ' . $e->getMessage() .
                    ' - the ip(s) may not pass traffic on the new host until this is fixed manually.');
            }

            if ($vif->iaas_network_id && !isset($dhcpServersSeen[$vif->iaas_network_id])) {
                $dhcpServersSeen[$vif->iaas_network_id] = true;

                $network = Networks::withoutGlobalScopes()
                    ->where('id', $vif->iaas_network_id)
                    ->first();

                $dhcpServer = $network?->dhcpServers;

                if ($dhcpServer) {
                    dispatch(new UpdateDhcpConfiguration($dhcpServer));

                    Log::info('[VirtualMachinesService::mergeMigratedNetworkCards] Dispatched DHCP ' .
                        'UpdateConfiguration for network_id=' . $vif->iaas_network_id .
                        ', dhcp_server_id=' . $dhcpServer->id);
                }
            }
        }
    }

    /**
     * Marks (or unmarks) a VM as lost - the existing is_lost guards across VM actions
     * (Delete, Restart, Snapshot, Commit, ...) already refuse to operate on a lost VM,
     * so this is used to protect VMs whose compute member has become unreachable.
     */
    public static function markLost(VirtualMachines $vm, bool $isLost = true): void
    {
        if ($vm->is_lost === $isLost) {
            return;
        }

        $vm->updateAsAdministrator(['is_lost' => $isLost]);
    }
}
