<?php

namespace NextDeveloper\IAAS\Http\Requests\VirtualNetworkCards;

use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

/**
 * Body of POST /iaas/virtual-network-cards/{ref}/ip-address: the address a VM's network card
 * really uses, entered by hand (leo4#1550). See VirtualNetworkCardsService::setManualIpAddress().
 */
class VirtualNetworkCardsSetIpAddressRequest extends AbstractFormRequest
{
    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'ip_addr' => 'required|ipv4',
            'prefix_length' => 'required|integer|between:1,32',
            'gateway' => 'nullable|ipv4',
            'dns_nameservers' => 'nullable|array|max:4',
            'dns_nameservers.*' => 'ipv4|distinct',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ip_addr.required' => 'Please enter the IP address.',
            'ip_addr.ipv4' => 'The IP address must be a valid IPv4 address.',
            'prefix_length.required' => 'Please enter the subnet prefix (for example 24 for 255.255.255.0).',
            'prefix_length.between' => 'The subnet prefix must be between 1 and 32.',
            'gateway.ipv4' => 'The gateway must be a valid IPv4 address.',
            'dns_nameservers.max' => 'You can enter at most 4 DNS servers.',
            'dns_nameservers.*.ipv4' => 'Each DNS server must be a valid IPv4 address.',
            'dns_nameservers.*.distinct' => 'The DNS servers must be different from each other.',
        ];
    }
}
