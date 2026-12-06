<?php

namespace NextDeveloper\IAAS\Services;

use Illuminate\Database\Eloquent\Collection;
use NextDeveloper\Commons\Database\Models\Currencies;
use NextDeveloper\IAAS\Database\Models\CloudNodes;
use NextDeveloper\IAAS\Database\Models\ComputeMembers;
use NextDeveloper\IAAS\Database\Models\ComputePools;
use NextDeveloper\IAAS\Exceptions\CannotFindAvailableResourceException;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractComputePoolsService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;

/**
 * This class is responsible from managing the data for ComputePools
 *
 * Class ComputePoolsService.
 *
 * @package NextDeveloper\IAAS\Database\Models
 */
class ComputePoolsService extends AbstractComputePoolsService
{
    // Minimum root disk size (GB) of star type virtual machines; the customer picks the actual size
    const STAR_DEFAULT_DISK_GB = 10;

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    public static function isIso27001Enabled(ComputePools $computePools) :bool
    {
        return $computePools->is_iso27001_enabled;
    }

    public static function getPricingTable(ComputePools $computePool, $minimumRam = 1) : array {
        $computeMembers = ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
            ->where('iaas_compute_pool_id', $computePool->id)
            ->orderBy('free_ram', 'desc')
            ->first();

        if(!$computeMembers)
            return [];

        $isServerAvailable = true;

        $priceTable = [];

        $currency = Currencies::where('id', $computePool->common_currency_id)->first();

        // Star pools: disk is NOT part of the package. The package returns disk 0 and its price is the ram price
        // only; the customer selects the root disk size on the panel and that disk is priced from the datacenter's
        // ssd storage pool (see the storage pool pricing endpoint). Other pools keep disk_ram_ratio * ram.
        $isStar = $computePool->pool_type == 'star';

        for($gb = 1; $gb < $computeMembers->free_ram; $gb = $gb * 2){
            $cpu = 2;

            if($gb > 2 && $gb <= 32)
                $cpu = $gb / 2;

            if($gb >= 32)
                $cpu = 8;

            if($gb < $minimumRam)
                continue;

            $priceTable[] = [
                'name'  =>  $computePool->code_name . ' ' . $gb,
                'ram'   =>  $gb,
                'cpu'   =>  $cpu,
                'disk'  =>  $isStar ? 0 : $computePool->disk_ram_ratio * $gb,
                'monthly'   =>  $computePool->price_pergb_month * $gb . ' ' . $currency->code,
                'hourly'    =>  $computePool->price_pergb * $gb . ' ' . $currency->code,
                // Numeric amounts so callers don't have to re-derive prices from the pool columns
                'monthly_amount'    =>  $computePool->price_pergb_month * $gb,
                'hourly_amount'     =>  $computePool->price_pergb * $gb
            ];

            if($gb > 1024)
                break;
        }
        /**
         * Burada free ram'i olabilecek en yüksek kapasiteli makinasına bakacağız.
         * 1 2 4 8 16 32 64 128
         */
        return $priceTable;
    }

    public static function getComputeMembers(ComputePools $pool) : Collection
    {
        return ComputeMembers::withoutGlobalScope(AuthorizationScope::class)
            ->where('iaas_compute_pool_id', $pool->id)
            ->get();
    }

    public static function getDefaultPool(CloudNodes $node) : ?ComputePools
    {
        $default = ComputePools::where('is_default', true)
            ->where('iaas_cloud_node_id', $node->id)
            ->first();

        if(!$default) {
            throw new CannotFindAvailableResourceException('There is no default ' .
                'compute pool in the cloud node: ' . $node->name . '. Please consult to your cloud provider.');
        }

        return $default;
    }
}
