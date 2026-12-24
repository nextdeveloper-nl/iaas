# Warm VM migration: how the UI drives it

For UI developers. This explains what a warm migration is, which calls the UI makes, what to show at each point and
what can go wrong. The technical call reference is in [warm-migration-rest-api.md](warm-migration-rest-api.md).

## 1. What the customer and the operator need to understand

A normal (cold) migration shuts the VM down, copies everything, and starts it on the new host. The downtime is as long
as the copy: minutes to hours.

A **warm** migration copies the disks **while the VM keeps running**, repeats the copy a few times so only small
changes are left, and only then shuts the VM down for the last small copy and the start on the new host. The downtime
is about a minute, no matter how big the disks are.

Two phases, which the UI should show as two clearly different stages:

| Phase | VM state | Duration | UI wording |
|-------|----------|----------|------------|
| 1. Preparing (pre-seed) | Running, no interruption | minutes to hours (disk size) | "Copying data, your server keeps running" |
| 2. Cutover | **Stopped** | about 1 minute | "Switching to the new host, server is restarting" |

The old VM is never written to. It stays on the old host, stopped and renamed `mig-source-<name>`, until an operator
cleans up. The IP addresses and MAC addresses stay the same.

Only platform operators (`datacenter-admin` or `cloud-node-admin` roles) can use these calls. Other users get 403. Operators also only see and move VMs on their own cloud nodes (the source and target hosts must belong to the operator's account), so offer only target hosts of that cloud.

## 2. The screens

### A. Plan (new migration dialog)
Inputs: VM, target host (compute member), optional target storage (SR), and then: NFS share, number of delta rounds,
cutover time.

1. When the operator picks VM + target host (+ storage), call **propose**. Nothing is saved.
   `POST /iaas/virtual-machine-migrations/warm/propose`
   ```json
   { "vm_id": "<vm uuid>", "target_compute_member_id": "<host uuid>", "target_storage_volume_id": "<sr uuid, optional>" }
   ```
   Response: the plan. Show it before the operator confirms:
   - `is_feasible` (false = disable the confirm button) and `warnings` (list them, they explain why).
   - `vm`, `source_compute_member`, `target_compute_member` (name, free RAM).
   - `total_disk_size` in bytes (tell the operator how much will be copied).
   - `storage_mapping`: each disk, its source volume, its target volume, `match_confidence`.
   - `network_mapping`: each NIC and the network it lands on, `match_confidence`.
   When no storage is chosen, each local disk goes to a local SR of the same type on the target. To put everything on
   one storage, send `target_storage_volume_id`. To choose by type, send `preferred_storage_type` (for example `ssd`).

2. When the operator confirms, call **approve**. It saves the migration, still without copying anything. Send the
   same ids as for propose, not the plan: the server computes the plan again and refuses it if it is no longer feasible.
   `POST /iaas/virtual-machine-migrations/warm/approve`
   ```json
   {
     "vm_id": "<vm uuid>",
     "target_compute_member_id": "<host uuid>",
     "target_storage_volume_id": "<sr uuid, optional>",
     "rounds": 2,
     "cutover_at": "2026-12-24T02:00:00+03:00"
   }
   ```
   - There is no NFS field: the share is fixed on the server (`IAAS_MIGRATION_NFS_SHARE`). If it is not set, approve
     answers with an error that says so.
   - `rounds`: how many extra copy rounds before the cutover (default 2, 0 to 20). More rounds = smaller last copy =
     shorter downtime, but a longer phase 1.
   - `cutover_at`: optional, ISO 8601, must be in the future. With it the platform shuts the VM down and switches by
     itself at that time. Without it the operator presses a button.
   Response: the migration object. Keep its `uuid`: every later call uses it as `{id}`.
   Errors (HTTP 422/500 with a message): not feasible (the warnings are in the message), VM already has an unfinished
   migration, bad `nfs_share`, `cutover_at` in the past. Show the message as is.

### B. Start (the migration page, state "planned")
Button **Start preparing**: `POST /iaas/virtual-machine-migrations/{id}/warm/start` returns `{ "action_id": "..." }`.
It returns at once, the copy runs in the background. The VM is not touched. Refused if it was already started.

### C. Progress (the same page while phase 1 runs)
Poll `GET /iaas/virtual-machine-migrations/{id}/warm` every 5 to 10 seconds. Stop polling when `running` is `null`
and the state is final (see the table below).

```json
{
  "migration_id": "…", "mode": "warm",
  "status": "in-progress", "current_step": "…", "progress": 45, "step_message": "…", "error_message": null,
  "running": "pre-seed",
  "phase": "none | seeded | done",
  "rounds_planned": 2, "rounds_done": 1,
  "last_sync_at": "…", "last_sync_bytes": 82000000,
  "final_sync_done": false,
  "cutover_at": "2026-12-24T02:00:00+03:00",
  "cutover_started_at": null, "cutover_finished_at": null, "downtime_seconds": null
}
```

Show: a progress bar from `progress`, the text `step_message`, and `rounds_done / rounds_planned`. Do not hard-code
the `current_step` values, show `step_message`. `last_sync_bytes` is the size of the last delta: show it, it tells the
operator that the cutover will be short (for example "last change: 82 MB").

### D. Ready (phase 1 finished, cutover not started)
`phase = "seeded"` and `running = null`. Show: "Data is on the new host. Switching will stop the server for about a
minute."
- If `cutover_at` is set: show the countdown and a **Change time** button.
- Button **Switch now**: `POST /iaas/virtual-machine-migrations/{id}/warm/cutover`, returns `{ "action_id": "..." }`.
  Ask for a confirmation ("the VM will be stopped").
- Button **Change time**: `POST …/{id}/warm/reschedule` with `{ "cutover_at": "<new time>" }`, or `{ "cutover_at": null }` to remove the
  schedule. The response contains the fresh status.
- If the copy finished **after** the planned time, the platform does not shut the VM down by itself. `step_message`
  tells so ("Pre-seed finished after the planned cutover time…"). Show it as a warning and let the operator choose
  Switch now or Change time.

### E. Cutover (downtime)
`running = "cutover"`. Show a prominent "VM is stopped, switching" state and keep polling every 2 to 3 seconds.
Normal length: about a minute.

### F. Done
`phase = "done"` or `status = "completed"` and `cutover_finished_at` set. Show `downtime_seconds` ("downtime: 64 s") and
the new host. The VM is running on the target; the old copy is stopped on the source host and the panel shows the old
VM row as `migrated`.

Then the operator checks the VM and presses **Clean up**: `POST …/{id}/warm/cleanup`. It removes the leftover snapshots
on the source host. Until then the old stopped VM stays as a fallback.

## 3. Cancelling and failing

- **Abort**: `POST …/{id}/warm/abort`. Allowed any time before the database was switched (during phase 1, while
  "ready", or after a failed cutover that stopped before that point). It removes the copy on the target and the
  snapshots, and the source VM gets its normal name back. The migration then shows `status = "failed"` with
  `error_message = "Warm migration aborted before cutover"`: show that as "Cancelled", not as an error. Abort does
  **not** start the source VM. If the cutover had already stopped it, tell the operator to start it from the VM page.
  Show the button as **Cancel migration** with a confirmation.
  Once the VM runs on the target, abort is refused (message: "Database records were already synced…"). There is no
  rollback button yet.
- If a step is flagged as running but the worker died, abort answers "a step is running…". Offer **Force abort**:
  send `{ "force": true }`. Only show it when the migration looks stuck (no `progress` change for a long time).
- **Failure**: `status = "failed"` and `error_message` has the reason. Show the message, keep the buttons that are
  still valid: **Abort** always; **Start** again if `phase = "none"`; **Switch now** again if `phase = "seeded"`.
  If a cutover failed after the VM was stopped, the old VM is stopped but intact on the source host. The operator
  can start it again from the normal VM page, or press Switch now once the cause is fixed.

## 4. Which buttons to show

| Migration state | `phase` | `running` | `status` | Buttons |
|-----------------|---------|-----------|----------|---------|
| Planned | `none` | null | pending | Start, Cancel |
| Preparing | `none` | `pre-seed` | in progress | (progress), Cancel* |
| Ready | `seeded` | null | in progress | Switch now, Change time, Cancel |
| Switching | `seeded` | `cutover` | in progress | (progress only) |
| Done | `done` or final sync done | null | completed | Clean up |
| Failed | any | null | failed | Cancel, plus Start/Switch now as above |

\* Cancel while `running` is set needs `force` (see above); the first click may be answered with "a step is running".

## 5. Rules of thumb

- Use a **throwaway VM first**. Never test on a customer VM.
- One migration per VM at a time. The plan call or approve call says so when there is an unfinished one.
- All times are ISO 8601 with the time zone offset. Show them in the operator's time zone.
- Calls that start work (`start`, `cutover`) answer immediately with an `action_id`; the result is only visible by
  polling the status call. Do not wait for the HTTP call to finish the work.
- Show `step_message` and `error_message` exactly as the API returns them: they are written for operators.
