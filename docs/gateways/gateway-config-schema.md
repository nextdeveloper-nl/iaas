# Gateway configuration document (schema v1)

One vendor-neutral document describes the whole desired state of a firewall. The platform keeps it in
`Gateways.gateway_data`, writes it to the firewall VM's config ISO as `gateway.json`, and pushes every
change to the running agent over NATS. The firewall agent (pfSense, StratumFW, ...) translates it into
its own backend; the platform never produces a different document per vendor.

- Schema: `schemas/gateway-config.v1.json` (structure) + `GatewayConfigurationValidator` (references).
- Full example: leo's `docs/firewall/gateway-config.sample.json`.
- Built by `GatewayConfigurationService::build()`, edited through `GatewayConfigurationEditor`.

## How it reaches the firewall

| When | How |
|---|---|
| First boot | `VirtualMachinesXenService::updateConfigurationIso()` adds `gateway.json` to the config ISO of every VM whose image has `os = 'firewall'`. Other VMs never get it. |
| Any later change | `GatewaysObserver` sees `gateway_data` change, bumps `gateway.revision` and queues `Jobs\Gateways\PushGatewayConfiguration`, which sends the document to the agent as `firewall.config.apply` (`{revision, config}`). |
| Reading back | the agent also allows `firewall.config.get`. |

Agent contract (every firewall agent): read `gateway.json` at boot; handle `firewall.config.apply` by
diffing the document against the live config **by entity id** (add new ids, update changed ones, delete
ids that are gone); ignore a `revision` it has already applied; reject or ignore sections its backend
cannot do.

## Document shape

```
schema_version  "1.0"
gateway         { uuid, revision, generated_at }     owned by the platform, ignored in requests
system          hostname, domain, timezone, dns_servers, ntp_servers, syslog, snmp, admin_access{ssh,webui}
interfaces[]    id, role(wan|lan|opt), nic, vlan, mtu, ipv4{mode,address,gateway}
routes[]
users           groups[], accounts[]
firewall        aliases[], schedules[], rules[], rate_limits[]
nat             outbound{mode}, port_forwards[], one_to_one[]
dhcp            servers[]{..., static_mappings[]}, dns_resolver{host_overrides[], domain_overrides[]}
certificates    authorities[], certificates[], acme[]
vpn             wireguard[]{..., peers[]}, openvpn{servers[], client_export}, ipsec[]{..., phase2[]}
load_balancer   enabled, frontends[]{..., rules[]}, backends[]{..., servers[]}
proxy           forward{enabled, interfaces, port, transparent, acls[], cache}
security        ids_ips, geo_block, ssh_bruteforce_protection
ha              enabled, virtual_ips[], config_sync
```

Every section is optional. Unknown keys are rejected (`additionalProperties: false`), so a typo is an
error, not silently ignored. If an agent needs a field the schema lacks, add it to the schema.

### Rules that apply everywhere

- **Entity ids.** Every list entry has a `uuid` (`id` for `interfaces`): letters, digits, `.`, `_`, `-`,
  at most 64 characters. Ids are unique across the *whole* document and never reused for a different
  thing - they are how the agent tells an edit from a delete + create.
- **References are by id** - an account's `groups`, a rule's `schedule`, an OpenVPN server's
  `certificate`/`ca`, a frontend's `ssl.certificate`/`default_backend`/`rules[].backend`, a WireGuard
  peer's `user`, a certificate's `ca`/`acme`. Aliases are referenced by name as `alias:<name>`
  (`source`, `destination`, ports, `admin_access.*.allowed_sources`); `rate_limits[].overload_alias`
  uses the bare name. A dangling reference is a validation error.
- **Interfaces** named by a rule, NAT entry, DHCP server, proxy, IDS or virtual IP must be one of the
  document's `interfaces[].id` or a built-in: `wan`, `lan`, `any`, `openvpn`, `wireguard`, `ipsec`.
  `nic` is the zero-based index of the VM's virtual network card; the agent maps it to its device name.
- **Addresses in rules** (`source`, `destination`, listen address): `any`, `alias:<name>`,
  `<interface>_net` / `<interface>_address`, or an IPv4 address / CIDR.
- **Secrets are never in the document.** `password_hash` must be a crypt/bcrypt hash (plaintext is
  rejected); keys and pre-shared secrets are `"generate"` (the agent creates it on the box) or
  `"ref:<path>"` (already on the box). Imported certificate PEM is public material only.
- **IPv4 only** in v1.
- **Legacy shape.** Rows that still hold `{rules: [...], nat: [...]}` are read as `firewall.rules` and
  `nat.port_forwards`; the first edit saves them in the v1 shape.

## Validation

Every save of `gateway_data` - REST edit, direct `PATCH /iaas/gateways/{ref}`, or code - is validated in
`GatewaysObserver::saving()`: first the JSON Schema, then the reference and uniqueness checks. A failure
is HTTP 422 with the messages under `gateway_data` (each prefixed with its path, such as
`$.dhcp.servers[0].static_mappings[1].mac must be a valid mac`) and nothing is stored or pushed.

## REST endpoints

All under `/iaas/gateways/{ref}`. They edit `gateway_data` only; validation, the revision bump and the
NATS push happen on save, as above.

| Method | Path | Does |
|---|---|---|
| GET | `/config` | the whole document as the agent gets it |
| PUT | `/config` | replace the whole document (`schema_version` and `gateway` in the body are ignored) |
| GET | `/config/{path}` | one node - a list, an entity or an object |
| POST | `/config/{path}` | add an entity to the list at `{path}`; an omitted id is generated; 422 on a duplicate id |
| PUT | `/config/{path}` | replace the node; for a list entry that does not exist yet, creates it with the id from the path |
| PATCH | `/config/{path}` | merge the body into an object or entity (objects merge, lists and scalars replace, `null` removes a key) |
| DELETE | `/config/{path}` | remove the entity or key; 404 if it is not there |

`{path}` walks the document, one segment per key or entity id:

```
GET    /iaas/gateways/{ref}/config/dhcp/servers
POST   /iaas/gateways/{ref}/config/dhcp/servers/dh-0001/static_mappings    {"mac":"52:54:00:aa:bb:03","ip":"10.128.0.22"}
PATCH  /iaas/gateways/{ref}/config/dhcp/servers/dh-0001                    {"lease_time_seconds":3600}
PUT    /iaas/gateways/{ref}/config/system/dns_servers                      ["9.9.9.9"]
DELETE /iaas/gateways/{ref}/config/vpn/wireguard/wg-0001/peers/wp-0002
```

Notes:

- Whether a segment is a key or an entity id comes from the schema, not from the data, so an empty list
  is never mistaken for an empty object. A path the schema does not know is a 404.
- Lists of plain values (`dns_servers`, `ntp_servers`, ...) have no ids: replace them whole with PUT.
  Single scalars (`system/timezone`) are changed with PATCH on their parent (`system`).
- Responses: POST/PUT/PATCH return `{revision, data}` (`data` is the node as saved, with its generated
  id after a POST); DELETE returns 204.
- **Concurrency:** send the revision you last read as `If-Match: <n>` (or `?revision=<n>`); if the
  configuration has moved on you get **409** instead of overwriting someone else's edit. Omit it to
  skip the check.
- These are distinct from the older driver-backed `/firewall-rules` and `/port-forwards` endpoints,
  which act on the live appliance one rule at a time. The config endpoints change the desired state,
  and the agent applies it.

## Adding a section or field

1. Add it to `schemas/gateway-config.v1.json` (keep `additionalProperties: false`). If it holds a list of
   entities, give them a `uuid`.
2. Add any cross-reference to `GatewayConfigurationValidator::referenceErrors()`.
3. Extend `docs/firewall/gateway-config.sample.json` and the agents. Keep `schema_version` at `1.0` for
   additive changes; a breaking change needs a new schema file and version the agents can recognise.
