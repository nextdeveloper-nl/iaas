<?php

namespace NextDeveloper\IAAS\Tests\Http\Requests;

use Illuminate\Support\Facades\Validator;
use NextDeveloper\IAAS\Http\Requests\VirtualNetworkCards\VirtualNetworkCardsSetIpAddressRequest;
use Tests\TestCase;

class VirtualNetworkCardsSetIpAddressRequestTest extends TestCase
{
    private function validate(array $data): \Illuminate\Validation\Validator
    {
        $request = new VirtualNetworkCardsSetIpAddressRequest;

        return Validator::make($data, $request->rules(), $request->messages());
    }

    public function test_accepts_address_with_prefix_gateway_and_dns(): void
    {
        $this->assertTrue($this->validate([
            'ip_addr' => '192.168.10.5',
            'prefix_length' => 24,
            'gateway' => '192.168.10.1',
            'dns_nameservers' => ['1.1.1.1', '8.8.8.8'],
        ])->passes());
    }

    public function test_gateway_and_dns_are_optional(): void
    {
        $this->assertTrue($this->validate(['ip_addr' => '192.168.10.5', 'prefix_length' => 32])->passes());
    }

    public function test_rejects_bad_input(): void
    {
        $validator = $this->validate([
            'ip_addr' => '192.168.10.5/24',
            'prefix_length' => 33,
            'gateway' => 'gw',
            'dns_nameservers' => ['1.1.1.1', '1.1.1.1', 'x'],
        ]);

        $this->assertTrue($validator->fails());
        $errors = $validator->errors();
        $this->assertTrue($errors->has('ip_addr'));
        $this->assertTrue($errors->has('prefix_length'));
        $this->assertTrue($errors->has('gateway'));
        $this->assertTrue($errors->has('dns_nameservers.1'));
        $this->assertTrue($errors->has('dns_nameservers.2'));
    }

    public function test_requires_address_and_prefix(): void
    {
        $errors = $this->validate([])->errors();

        $this->assertTrue($errors->has('ip_addr'));
        $this->assertTrue($errors->has('prefix_length'));
    }
}
