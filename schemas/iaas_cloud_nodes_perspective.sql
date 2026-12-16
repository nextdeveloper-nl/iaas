-- PostgreSQL
-- VIEW (read-only; re-run this file with CREATE OR REPLACE VIEW whenever the SELECT needs to change)
--
-- Changes (leo4#1545): the view now also exposes datacenter_id, platform/hypervisor info, host and VM
-- counts, usage percentages, connection state, last_synced_at and cloud-provider info so the panel can
-- render the /infrastructure/cloud page without extra calls.
--
-- Spend columns (spend_*) added later (leo4#1545 follow-up); re-run this file to pick them up.
--
-- IMPORTANT: new columns are appended AFTER the existing ones (CREATE OR REPLACE VIEW cannot reorder or
-- drop columns). It depends on the view iaas_cloud_nodes_performance, which must exist first.
-- Apply by hand (never via Laravel migrations).

CREATE OR REPLACE VIEW iaas_cloud_nodes_perspective AS
SELECT icn.id,
    icn.uuid,
    icn.name,
    icn.is_public,
    icn.is_alive,
    icn.is_in_maintenance,
    ( SELECT c_id.name
           FROM iaas_datacenters c_id
          WHERE c_id.id = icn.iaas_datacenter_id) AS datacenter_name,
    ( SELECT count(c_icp.id) AS count
           FROM iaas_compute_pools c_icp
          WHERE c_icp.iaas_cloud_node_id = icn.id) AS compute_pool_count,
    ( SELECT count(c_isp.id) AS count
           FROM iaas_storage_pools c_isp
          WHERE c_isp.iaas_cloud_node_id = icn.id) AS storage_pool_count,
    ( SELECT count(c_inp.id) AS count
           FROM iaas_network_pools c_inp
          WHERE c_inp.iaas_cloud_node_id = icn.id) AS network_pool_count,
    ( SELECT c_ia.name
           FROM iam_accounts c_ia
          WHERE c_ia.id = icn.iam_account_id) AS maintainer,
    ( SELECT n_ia.fullname
           FROM iam_users n_ia
          WHERE n_ia.id = icn.iam_user_id) AS responsible,
    icn.iam_user_id,
    icn.iam_account_id,
    icn.created_at,
    icn.updated_at,
    icn.deleted_at,

    -- datacenter uuid (public id) so the panel does not have to match by datacenter_name
    ( SELECT d.uuid
           FROM iaas_datacenters d
          WHERE d.id = icn.iaas_datacenter_id) AS datacenter_id,

    -- raw virtualization string of the node's default (else oldest) compute pool, e.g. "xcp-ng-8.2-ssh"
    pl.virtualization,
    -- normalized platform: "xenserver", "xcp-ng", "vultr" ... (transport suffix and version removed)
    COALESCE(
        substring(pl.virtualization from '^(.+?)-[0-9]'),
        regexp_replace(pl.virtualization, '-(api|ssh|agent)$', '')
    ) AS platform,
    -- version label taken from the virtualization string, e.g. "8.2" (NULL for API-only clouds)
    substring(pl.virtualization from '-([0-9][0-9.]*)') AS platform_version,

    -- hosts (compute members) across all compute pools of the node
    ( SELECT count(cm.id)
           FROM iaas_compute_pools cp
             JOIN iaas_compute_members cm ON cm.iaas_compute_pool_id = cp.id AND cm.deleted_at IS NULL
          WHERE cp.iaas_cloud_node_id = icn.id AND cp.deleted_at IS NULL) AS compute_member_count,

    -- VM count and usage percentages come from iaas_cloud_nodes_performance (same definitions as that endpoint)
    perf.vm_count,
    perf.compute_vcpu_pct,
    perf.memory_pct,
    perf.storage_pct,

    -- cloud provider info (only set for provider-backed nodes, today Vultr: cloud_state.provider / region)
    (icn.cloud_state::jsonb ->> 'provider') AS provider,
    (icn.cloud_state::jsonb ->> 'region') AS provider_region,
    ((icn.cloud_state::jsonb ->> 'provider') IS NOT NULL) AS is_provider_cloud,

    -- connection state: syncing | not_reachable | connected
    CASE
        -- syncing flag is ignored when older than 1 hour (a crashed sync must not show "syncing" forever)
        WHEN COALESCE((icn.cloud_state::jsonb ->> 'syncing')::boolean, false)
             AND COALESCE((icn.cloud_state::jsonb ->> 'syncing_at')::timestamptz, now()) > now() - interval '1 hour' THEN 'syncing'
        WHEN COALESCE((icn.cloud_state::jsonb ->> 'credentials_invalid')::boolean, false) THEN 'not_reachable'
        WHEN (icn.cloud_state::jsonb ->> 'last_error') IS NOT NULL THEN 'not_reachable'
        WHEN icn.is_alive = false THEN 'not_reachable'
        ELSE 'connected'
    END AS connection_state,

    -- last successful sync: provider nodes write cloud_state.last_synced_at; for hosted nodes the newest
    -- host row update is the best available proxy
    COALESCE(
        (icn.cloud_state::jsonb ->> 'last_synced_at')::timestamptz,
        ( SELECT max(cm.updated_at)
               FROM iaas_compute_pools cp
                 JOIN iaas_compute_members cm ON cm.iaas_compute_pool_id = cp.id AND cm.deleted_at IS NULL
              WHERE cp.iaas_cloud_node_id = icn.id AND cp.deleted_at IS NULL)
    ) AS last_synced_at,

    -- spend of provider nodes, written on every sync into cloud_state.spend (NULL for hosted nodes):
    -- currency, source (api | estimate | api+estimate), month to date, estimated monthly, balance.
    -- month_to_date and balance are account-wide at the provider; estimated_monthly is per node.
    (icn.cloud_state::jsonb -> 'spend' ->> 'currency') AS spend_currency,
    (icn.cloud_state::jsonb -> 'spend' ->> 'source') AS spend_source,
    (icn.cloud_state::jsonb -> 'spend' ->> 'month_to_date')::numeric AS spend_month_to_date,
    (icn.cloud_state::jsonb -> 'spend' ->> 'estimated_monthly')::numeric AS spend_estimated_monthly,
    (icn.cloud_state::jsonb -> 'spend' ->> 'balance')::numeric AS spend_balance
   FROM iaas_cloud_nodes icn
     LEFT JOIN LATERAL ( SELECT p.virtualization
               FROM iaas_compute_pools p
              WHERE p.iaas_cloud_node_id = icn.id AND p.deleted_at IS NULL
              ORDER BY p.is_default DESC NULLS LAST, p.id
             LIMIT 1) pl ON true
     LEFT JOIN iaas_cloud_nodes_performance perf ON perf.id = icn.id;
