<?php

namespace NextDeveloper\IAAS\Http\Requests\CloudNodes;

use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

/**
 * Validates the "discover hosts" payload for the New cloud node wizard. Work is in
 * HostDiscoveryService. Credentials are only used for the live SSH session and never stored.
 */
class DiscoverHostsRequest extends AbstractFormRequest
{
    public function rules()
    {
        return [
            //  virtualization support is checked in the service so unsupported values get a
            //  dedicated error code instead of a generic validation error.
            'virtualization' => 'required|string',
            //  hostname OR ip_addr is enough; a CIDR suffix ("10.0.0.5/24") is tolerated and stripped.
            'hostname'       => 'required_without:ip_addr|nullable|string|max:255',
            'ip_addr'        => 'required_without:hostname|nullable|string|max:255',
            'ssh_username'   => 'required|string',
            'ssh_password'   => 'required|string',
            'ssh_port'       => 'nullable|integer|min:1|max:65535',
            //  Optional pin: a host_key_fingerprint returned by an earlier discovery. When sent, the
            //  password is only transmitted if the host presents exactly this key.
            'expected_host_key_fingerprint' => 'nullable|string|max:255',
            //  Optional pins for the other pool members, keyed by member ip_addr:
            //  { "10.0.0.2": "SHA256:...", ... }. See HostDiscoveryService.
            'expected_member_fingerprints'   => 'nullable|array',
            'expected_member_fingerprints.*' => 'string|max:255',
        ];
    }
}
