<?php

namespace NextDeveloper\IAAS\Contracts;

/**
 * Marker for drivers of provider clouds that are reached over a REST API with the customer's
 * own credentials (Vultr, Hetzner Cloud): no host to SSH into, a single logical compute member.
 * Scan / Initiate use it to skip the Xen-only host steps and only sync the logical member and
 * its VM list.
 */
interface CloudApiDriverInterface
{
}
