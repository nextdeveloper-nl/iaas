<?php

namespace NextDeveloper\IAAS\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use NextDeveloper\Commons\Helpers\StateHelper;
use NextDeveloper\IAAS\Actions\DhcpServers\UpdateConfiguration;
use NextDeveloper\IAAS\Actions\VirtualNetworkCards\Attach;
use NextDeveloper\IAAS\Actions\VirtualMachines\RegenerateConfigurationImage;
use NextDeveloper\IAAS\Actions\VirtualNetworkCards\Detach;
use NextDeveloper\IAAS\Database\Models\DhcpServers;
use NextDeveloper\IAAS\Database\Models\IpAddresses;
use NextDeveloper\IAAS\Database\Models\Networks;
use NextDeveloper\IAAS\Database\Models\VirtualMachines;
use NextDeveloper\IAAS\Database\Models\VirtualNetworkCards;
use NextDeveloper\IAAS\Services\AbstractServices\AbstractVirtualNetworkCardsService;
use NextDeveloper\IAAS\Services\Hypervisors\XenServer\VirtualNetworkCardsXenService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * This class is responsible from managing the data for VirtualNetworkCards
 *
 * Class VirtualNetworkCardsService.
 *
 * @package NextDeveloper\IAAS\Database\Models
 */
class VirtualNetworkCardsService extends AbstractVirtualNetworkCardsService
{

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    public static function create($data)
    {
        $vm = null;

        if(!array_key_exists('iaas_virtual_machine_id', $data)) {
            Log::error(__METHOD__ . ' | I have a network card creation request without a VM id. ' .
                'I cannot allow that. Sorry.');

            return null;
        }

        if(!array_key_exists('iaas_virtual_machine_id', $data)) {
            return null;
        }

        if(Str::isUuid($data['iaas_virtual_machine_id']))
            $vm = VirtualMachines::where('uuid', $data['iaas_virtual_machine_id'])->first();
        else
            $vm = VirtualMachines::where('id', $data['iaas_virtual_machine_id'])->first();

        if(!$vm) {
            // @todo: We need to take a look at this part again because it seems like not logical.
            // Why we are trying to find the virtual machine without AuthorizationScope?

            //  If we still cannot find the virtual machine, this means that either this machine is deleted in the database
            //  or the virtual machine is not owned by the executer
            if(Str::isUuid($data['iaas_virtual_machine_id'])) {
                $vm = VirtualMachines::withoutGlobalScopes()
                    ->where('uuid', $data['iaas_virtual_machine_id'])
                    ->first();
            }
            else {
                $vm = VirtualMachines::withoutGlobalScopes()
                    ->where('id', $data['iaas_virtual_machine_id'])
                    ->first();
            }
        }

        if(!$vm) {
            Log::error(__METHOD__ . ' | So I have a data to create virtual network card with ' .
                'data below. But I cannot find the VM. This is kind of weird, ' .
                'that is why I am putting the data here too;' . print_r($data, true));

            Log::error(__METHOD__ . ' | Highly likely the VM is in the database but it is set as ' .
                'deleted. We may need to revive the VM.');

            return null;
        }

        $vifs = VirtualNetworkCards::where('iaas_virtual_machine_id', $vm->id)->get();

        foreach ($vifs as $vif) {
            if(array_key_exists('mac_addr', $data)) {
                if($vif->mac_addr === $data['mac_addr'] && $vif->iaas_virtual_machine_id === $vm->id) {
                    return $vif;
                }
            }
        }

        //  We need to create a unique device number for the new VIF
        if(!array_key_exists('device_number', $data)) {
            $data['device_number']  =  count($vifs);
        }

        $vif = parent::create($data);

        (new Attach($vif))->handle();

        return $vif;
    }

    public static function getIpAddresses(VirtualNetworkCards $card) : Collection
    {
        return IpAddresses::withoutGlobalScope(AuthorizationScope::class)
            ->where('iaas_virtual_network_card_id', $card->id)
            ->get();
    }

    public static function getConnectedNetwork(VirtualNetworkCards $card) : Networks
    {
        return Networks::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $card->iaas_network_id)
            ->first();
    }

    public static function assignIpToCard(string $ip, VirtualNetworkCards $card)
    {
        $ipAddress = IpAddressesService::create([
            'iaas_virtual_network_card_id'  =>  $card->id,
            'iaas_network_id'   =>  $card->iaas_network_id,
            'ip_addr'   =>  $ip
        ]);

        //  Here we check if the network had DHCP server, if it has we need to trigger the DHCP configuration also
        $network = Networks::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $card->iaas_network_id)
            ->first();

        if($network->iaas_dhcp_server_id) {
            $dhcpServer = DhcpServers::withoutGlobalScope(AuthorizationScope::class)
                ->where('id', $network->iaas_dhcp_server_id)
                ->first();

            if($dhcpServer) {
                dispatch(new UpdateConfiguration($dhcpServer));
            } else {
                Log::warning(__METHOD__ . ' | I wanted to update the dhcp configuration, and according ' .
                    'to the records I should have a DHCP server but now I dont see it. Maybe we need to update ' .
                    'the DHCP server information.');

                StateHelper::setState(
                    $network,
                    'dhcp-server',
                    'Cannot find the dhcp server. I cannot update the dhcp configuration.',
                    StateHelper::STATE_WARNING
                );
            }
        }

        VirtualNetworkCardsXenService::setIpv4Allowed($card);
        VirtualNetworkCardsXenService::setLockingState($card, VirtualNetworkCardsXenService::LOCKED);

        return $ipAddress;
    }

    public static function delete($id)
    {
        $vif = VirtualNetworkCards::where('uuid', $id)->first();

        if ($vif) {
            (new Detach($vif))->handle();
        }

        return parent::delete($id);
    }


    /**
     * Roles that may enter an address on any network card, not only on their own account's
     * networks (support / operations).
     */
    public const MANUAL_IP_ADMIN_ROLES = ['datacenter-admin', 'cloud-node-admin'];

    /**
     * Records, by hand, the address a VM's network card really uses (leo4#1550).
     *
     * Used when the platform does not know the address: typically a customer-owned network
     * whose range the platform does not manage. Without a record the config-drive metadata has
     * an empty ip_list for the card, and older VM agents removed the customer's static IP on
     * every boot. With a record the agent re-applies exactly this address, mask, gateway and DNS.
     *
     * - Allowed to the card's account when the network belongs to that account, or to
     *   MANUAL_IP_ADMIN_ROLES.
     * - On a network with a CIDR the address must be inside it; on one without, any IPv4 is
     *   accepted. It must not be used by another card on the same network.
     * - A previous hand-entered address of this card is replaced; a platform-allocated one
     *   (prefix_length NULL) is never touched, the request is refused instead.
     * - gateway / dns_nameservers, when given, are stored on the network, so they apply to every
     *   card on that network.
     * - The Xen VIF is not locked to the address (unlike assignIpToCard): a mistyped address must
     *   not cut the VM off.
     * - The configuration image is regenerated so the next boot picks the address up.
     *
     * @param  array{ip_addr: string, prefix_length: int, gateway?: ?string, dns_nameservers?: ?array<int, string>}  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function setManualIpAddress(VirtualNetworkCards $card, array $data): IpAddresses
    {
        if (!Schema::hasColumn('iaas_ip_addresses', 'prefix_length')) {
            throw new \RuntimeException('iaas_ip_addresses.prefix_length is missing; run ' .
                'database/sql/2026_12_17_iaas_ip_addresses_prefix_length.sql first.');
        }

        $network = Networks::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $card->iaas_network_id)
            ->first();

        if (!$network) {
            throw ValidationException::withMessages([
                'ip_addr' => 'This network card is not connected to a network.',
            ]);
        }

        if (!self::canManageAnyNetworkAddress()) {
            $accountId = (int) UserHelper::currentAccount()?->id;

            if ((int) $card->iam_account_id !== $accountId || (int) $network->iam_account_id !== $accountId) {
                throw new AuthorizationException('You can set the IP address only on a network that belongs ' .
                    'to your account. Please contact support for other networks.');
            }
        }

        $ip = $data['ip_addr'];
        $prefixLength = (int) $data['prefix_length'];
        $gateway = $data['gateway'] ?? null;
        $dnsNameservers = $data['dns_nameservers'] ?? null;

        $errors = self::manualIpAddressErrors($network->cidr, $ip, $prefixLength, $gateway);

        $usedByAnotherCard = IpAddresses::withoutGlobalScope(AuthorizationScope::class)
            ->where('iaas_network_id', $network->id)
            ->where('ip_addr', $ip . '/32')
            ->whereNotNull('iaas_virtual_network_card_id')
            ->where('iaas_virtual_network_card_id', '!=', $card->id)
            ->exists();

        if ($usedByAnotherCard) {
            $errors['ip_addr'] = 'This IP address is already used by another network card on this network.';
        }

        $platformAddresses = IpAddresses::withoutGlobalScope(AuthorizationScope::class)
            ->where('iaas_virtual_network_card_id', $card->id)
            ->whereNull('prefix_length')
            ->pluck('ip_addr');

        if ($platformAddresses->isNotEmpty()) {
            $errors['ip_addr'] = 'This network card already has an address managed by the platform (' .
                $platformAddresses->implode(', ') . '). It cannot be replaced by hand.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $ipAddress = DB::transaction(function () use ($card, $network, $ip, $prefixLength, $gateway, $dnsNameservers) {
            IpAddresses::withoutGlobalScope(AuthorizationScope::class)
                ->where('iaas_virtual_network_card_id', $card->id)
                ->whereNotNull('prefix_length')
                ->get()
                ->each(fn (IpAddresses $previous) => $previous->delete());

            $ipAddress = IpAddresses::create([
                'ip_addr'                       => $ip . '/32',
                'prefix_length'                 => $prefixLength,
                'iaas_network_id'               => $network->id,
                'iaas_virtual_network_card_id'  => $card->id,
                'iam_account_id'                => $card->iam_account_id,
                'iam_user_id'                   => UserHelper::me()?->id,
            ]);

            $networkChanges = [];

            if ($gateway) {
                $networkChanges['gateway_ip_addr'] = $gateway;
            }

            if ($dnsNameservers) {
                $networkChanges['dns_nameservers'] = array_map(fn ($ns) => $ns . '/32', array_values($dnsNameservers));
            }

            if ($networkChanges) {
                $network->update($networkChanges);
            }

            return $ipAddress;
        });

        $vm = VirtualMachines::withoutGlobalScope(AuthorizationScope::class)
            ->where('id', $card->iaas_virtual_machine_id)
            ->first();

        if ($vm && !$vm->is_lost) {
            dispatch(new RegenerateConfigurationImage($vm));
        }

        return $ipAddress->fresh();
    }

    /**
     * Validation of a hand-entered address that needs no database: returns field => message.
     *
     * @return array<string, string>
     */
    public static function manualIpAddressErrors(?string $networkCidr, string $ip, int $prefixLength, ?string $gateway): array
    {
        $errors = [];

        if ($networkCidr && !IpAddressesService::isInsideCidr($ip, $networkCidr)) {
            $errors['ip_addr'] = 'The IP address must be inside the network range ' . $networkCidr . '.';
        }

        if ($gateway) {
            if ($gateway === $ip) {
                $errors['gateway'] = 'The gateway cannot be the same as the IP address.';
            } elseif ($prefixLength < 32 && !IpAddressesService::isInsideCidr($gateway, $ip . '/' . $prefixLength)) {
                $errors['gateway'] = 'The gateway must be inside ' . $ip . '/' . $prefixLength . '.';
            }
        }

        return $errors;
    }

    private static function canManageAnyNetworkAddress(): bool
    {
        foreach (self::MANUAL_IP_ADMIN_ROLES as $role) {
            if (UserHelper::hasRole($role)) {
                return true;
            }
        }

        return false;
    }
}
