-- leo4#1550: keep the subnet mask of an IP address entered by hand for a VM's network card.
--
-- iaas_ip_addresses.ip_addr is a `cidr` column, so it can only hold the host as /32
-- (192.168.10.5/24 is rejected: host bits set). prefix_length stores the real mask of a
-- hand-entered address; the VM metadata then emits ip_addr/prefix_length for that row.
--
-- NULL   = platform-allocated address, emitted as stored (/32), unchanged behaviour.
-- 1..32  = address entered by hand (VirtualNetworkCardsService::setManualIpAddress).
--
-- Nullable, no default, no rewrite of existing rows: safe to run online.
ALTER TABLE iaas_ip_addresses
    ADD COLUMN IF NOT EXISTS prefix_length integer NULL;

ALTER TABLE iaas_ip_addresses
    DROP CONSTRAINT IF EXISTS iaas_ip_addresses_prefix_length_check;

ALTER TABLE iaas_ip_addresses
    ADD CONSTRAINT iaas_ip_addresses_prefix_length_check
        CHECK (prefix_length IS NULL OR (prefix_length BETWEEN 1 AND 32));

COMMENT ON COLUMN iaas_ip_addresses.prefix_length IS
    'Subnet prefix of an address entered by hand for the network card (leo4#1550). NULL = platform-allocated, emitted as stored.';
