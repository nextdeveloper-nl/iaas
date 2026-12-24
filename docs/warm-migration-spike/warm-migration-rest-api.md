# Warm migration over the REST API

Plan, schedule and trigger a warm VM migration (snapshot copy while the VM runs, then only the delta during the
downtime) without logging into a container. It does the same as `php artisan leo:migrate-local-vm-warm`; the copy
itself runs in queued actions, never inside the HTTP request.

All routes are under `/iaas/virtual-machine-migrations` and need the `datacenter-admin` or `cloud-node-admin` role. An operator can only move VMs inside their own cloud: the cloud node of the VM's current host and of the target host must belong to the caller's current account (`system-admin` is not limited). Otherwise the call is refused with "You are not allowed to migrate virtual machines on this cloud node."
Ids in request bodies are UUIDs and are named `*_id`.

## Flow

```
propose  ->  approve (optional cutover_at)  ->  start  ->  [rounds run, VM keeps running]  ->  cutover  ->  cleanup
                                                                   ^ by itself at cutover_at, or call /warm/cutover
```

| Call | Purpose |
|------|---------|
| `POST /warm/propose` | Dry plan, no database change. |
| `POST /warm/approve` | Creates the warm migration record. Nothing is copied yet. |
| `POST /{id}/warm/start` | Phase 1: seed + delta rounds (the VM keeps running). Returns `action_id`. |
| `POST /{id}/warm/cutover` | Phase 2 now: shutdown, final delta, start on the target (the downtime). Returns `action_id`. |
| `POST /{id}/warm/reschedule` | Move or clear (`null`) the planned cutover time. |
| `GET  /{id}/warm` | Progress, phase, rounds, planned cutover time, downtime when finished. |
| `POST /{id}/warm/abort` | Discard a pre-seed (target VM + snapshots). Refused after the database sync. `force: true` clears a step flag left by a dead worker. |
| `POST /{id}/warm/cleanup` | Remove the source snapshots after the VM is confirmed healthy on the target. |

## Example

```http
POST /iaas/virtual-machine-migrations/warm/propose
{ "vm_id": "<vm uuid>", "target_compute_member_id": "<compute member uuid>", "target_storage_volume_id": "<sr uuid, optional>" }
```
Returns the plan. Check `is_feasible` and `warnings`.

```http
POST /iaas/virtual-machine-migrations/warm/approve
{ "vm_id": "<vm uuid>", "target_compute_member_id": "<compute member uuid>", "target_storage_volume_id": "<sr uuid, optional>",
  "rounds": 2, "cutover_at": "2026-12-24T02:00:00+03:00" }
```
The plan is computed again on the server from these ids and is never taken from the request. It is refused when it is
not feasible. `rounds` (default 2) is the number of delta rounds after the seed; `cutover_at` is optional and must be
in the future. The NFS share is not sent by the client; it is fixed in server config (`IAAS_MIGRATION_NFS_SHARE`).

```http
POST /iaas/virtual-machine-migrations/<migration id>/warm/start
GET  /iaas/virtual-machine-migrations/<migration id>/warm
```

## Scheduled cutover

* The cutover is queued by the pre-seed when it finishes, delayed until `cutover_at`.
* It only runs if the migration still has that very time, is `seeded` and no other step runs. Rescheduling, clearing
  the time, a manual cutover or an abort leaves the old delayed action with nothing to do.
* If the pre-seed finishes **after** `cutover_at`, the VM is not shut down by itself: `step_message` says so and the
  operator calls `/warm/cutover` or `/warm/reschedule`.

## Queue

`WarmPreSeed` and `WarmCutover` can run for hours. The default queue connections use `retry_after = 3900`, so a
longer job would be handed to a second worker and the migration would run twice. They therefore have their own queue:

* connection `redis-migration` in the main project's `config/queue.php`: queue `iaas-migration`, `retry_after = 25000`
  (above the 6 h action timeout);
* a supervisor program `iaas-migration` (`queue:work redis-migration --queue=iaas-migration --timeout=21600`).

The actions use it when that connection exists **and** the default queue connection is redis. Otherwise (local sync or
database queue, or a deployment without the connection) they run on the normal `iaas` queue.

A deploy that restarts the container while a migration step runs interrupts it. The step flag stays set; use
`abort` with `force: true` and start again. Avoid deploying during a migration.

## Cold step-by-step routes

The older cold routes (`/propose`, `/approve`, `/{id}/pre-flight`, `/collect-metadata`, `/coalesce-vhd`, `/shutdown`,
`/copy-vhd`, `/rescan-sr`, `/recreate-vm`, `/validate`, `/sync-db`, `/start-vm`, `/run`) use the same gate as the warm
routes: operator role and own cloud node. They refuse a migration whose mode is `warm`. The cold `/approve` still
takes `plan`, but only `plan.vm.uuid` and `plan.target_compute_member.uuid` are read: the plan is computed again on
the server (optional top-level `options` as in `/propose`).
