<?php

namespace NextDeveloper\IAAS\Tests\Services;

use NextDeveloper\IAAS\Services\IpAddressesService;
use NextDeveloper\IAAS\Services\VirtualNetworkCardsService;
use PHPUnit\Framework\TestCase;

/**
 * Database-free checks for the hand-entered network card address (leo4#1550).
 */
class ManualIpAddressTest extends TestCase
{
    public function test_platform_address_is_emitted_as_stored(): void
    {
        $this->assertSame('185.255.172.129/32', IpAddressesService::formatMetadataAddress('185.255.172.129/32', null));
    }

    public function test_hand_entered_address_is_emitted_with_its_own_mask(): void
    {
        $this->assertSame('192.168.10.5/24', IpAddressesService::formatMetadataAddress('192.168.10.5/32', 24));
        $this->assertSame('192.168.10.5/32', IpAddressesService::formatMetadataAddress('192.168.10.5/32', 32));
    }

    public function test_is_inside_cidr(): void
    {
        $this->assertTrue(IpAddressesService::isInsideCidr('10.128.4.7', '10.128.0.0/16'));
        $this->assertFalse(IpAddressesService::isInsideCidr('10.129.0.1', '10.128.0.0/16'));
        $this->assertTrue(IpAddressesService::isInsideCidr('185.255.172.129', '185.255.172.0/22'));
        $this->assertFalse(IpAddressesService::isInsideCidr('185.255.176.1', '185.255.172.0/22'));
        $this->assertTrue(IpAddressesService::isInsideCidr('8.8.8.8', '0.0.0.0/0'));
        $this->assertFalse(IpAddressesService::isInsideCidr('not-an-ip', '10.0.0.0/8'));
    }

    public function test_unmanaged_network_accepts_any_address(): void
    {
        $this->assertSame([], VirtualNetworkCardsService::manualIpAddressErrors(null, '192.168.10.5', 24, '192.168.10.1'));
    }

    public function test_managed_network_requires_address_inside_its_range(): void
    {
        $errors = VirtualNetworkCardsService::manualIpAddressErrors('10.128.0.0/16', '192.168.10.5', 24, null);

        $this->assertArrayHasKey('ip_addr', $errors);
        $this->assertSame([], VirtualNetworkCardsService::manualIpAddressErrors('10.128.0.0/16', '10.128.3.9', 16, null));
    }

    public function test_gateway_must_be_inside_the_subnet_and_not_the_address_itself(): void
    {
        $this->assertArrayHasKey('gateway', VirtualNetworkCardsService::manualIpAddressErrors(null, '192.168.10.5', 24, '192.168.11.1'));
        $this->assertArrayHasKey('gateway', VirtualNetworkCardsService::manualIpAddressErrors(null, '192.168.10.5', 24, '192.168.10.5'));
        $this->assertSame([], VirtualNetworkCardsService::manualIpAddressErrors(null, '185.1.2.3', 32, '185.1.2.1'));
    }
}
