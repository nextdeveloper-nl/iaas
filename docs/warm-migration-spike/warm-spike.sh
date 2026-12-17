#!/usr/bin/env bash
# Host-side driver for the warm migration spike test. Run it from the main project directory
# (the one with `artisan`). Use a THROWAWAY VM on a TEST host pair — never a customer or Vultr VM.
#
#   VM_ID=<vm-uuid> TARGET_ID=<target-compute-member-uuid> NFS_SHARE=server:/path \
#   [TARGET_SR_ID=<storage-volume-uuid>] [GUEST_SSH=root@<vm-ip>] [MAX_DELTA_MB=150] \
#   ./warm-spike.sh
#
# With GUEST_SSH the guest stages run over ssh automatically. Without it the script pauses and asks
# you to run `warm-spike-guest.sh <stage>` inside the VM yourself (copy the guest script there first).
#
# It stops at the first failing step. The pre-seed can be discarded at any time before sync-db with:
#   php artisan leo:migrate-local-vm-warm --step=abort --migration-id=<uuid> --yes
set -euo pipefail

: "${VM_ID:?set VM_ID}" "${TARGET_ID:?set TARGET_ID}" "${NFS_SHARE:?set NFS_SHARE}"
GUEST_SSH=${GUEST_SSH:-}
MAX_DELTA_MB=${MAX_DELTA_MB:-150}
HERE=$(cd "$(dirname "$0")" && pwd)
CMD="php artisan leo:migrate-local-vm-warm"
LOG=$(mktemp /tmp/warm-spike.XXXXXX.log)
SSH_OPTS="-o StrictHostKeyChecking=accept-new -o ConnectTimeout=10"

say()  { printf '\n\033[1m== %s\033[0m\n' "$*"; }
step() { say "$1"; shift; $CMD "$@" -v 2>&1 | tee -a "$LOG"; }   # -v shows the xe commands

guest() { # guest <stage>
  if [ -n "$GUEST_SSH" ]; then
    # shellcheck disable=SC2086
    scp $SSH_OPTS -q "$HERE/warm-spike-guest.sh" "$GUEST_SSH:/root/warm-spike-guest.sh"
    # shellcheck disable=SC2086
    ssh $SSH_OPTS "$GUEST_SSH" "bash /root/warm-spike-guest.sh $1"
  else
    read -r -p ">> run 'bash warm-spike-guest.sh $1' inside the VM, then press Enter " _
  fi
}

say "1. approve (destination: ${TARGET_SR_ID:-chosen by type})"
OUT=$($CMD --step=approve --vm-id="$VM_ID" --target-id="$TARGET_ID" --nfs-share="$NFS_SHARE" ${TARGET_SR_ID:+--target-sr-id="$TARGET_SR_ID"} --yes 2>&1 | tee -a "$LOG")
M=$(grep 'Migration UUID' <<<"$OUT" | grep -oE '[0-9a-f]{8}-[0-9a-f-]{27}' | head -1)
[ -n "$M" ] || { echo "could not read the migration UUID"; exit 1; }
echo "migration: $M"
S() { step "$@" --migration-id="$M"; }

say "2. guest stage1 (data before the seed)";  guest stage1
S "3. pre-flight"        --step=pre-flight
S "4. collect-metadata"  --step=collect-metadata
S "5. seed (VM keeps running)" --step=seed
read -r -p ">> CHECK on the target host: the new VM exists and is HALTED (xe vm-list power-state=halted). Enter to continue " _

say "6. guest stage2 (data after the seed)";   guest stage2
SYNC1=$(step "7. sync round 1" --step=sync --migration-id="$M" | tee /dev/stderr)
MB=$(grep -oE 'Round [0-9]+ done: [0-9.]+ MB' <<<"$SYNC1" | tail -1 | grep -oE '[0-9.]+ MB' | grep -oE '[0-9.]+')
echo "round 1 delta: ${MB:-?} MB (limit $MAX_DELTA_MB)"
if [ -n "${MB:-}" ] && awk "BEGIN{exit !($MB > $MAX_DELTA_MB)}"; then
  echo "FAIL: the delta is as big as a full copy — vdi-export base= is not producing a differencing VHD."; exit 1
fi

say "8. guest stage3 (data after the first sync)"; guest stage3

START=$(date +%s)
S "9. shutdown (DOWNTIME STARTS)"   --step=shutdown
S "10. final-sync"                  --step=final-sync
S "11. recreate-vm"                 --step=recreate-vm
S "12. validate"                    --step=validate
S "13. sync-db"                     --step=sync-db
S "14. start-vm (DOWNTIME ENDS when the guest answers)" --step=start-vm
END=$(date +%s)
echo "command-side downtime (shutdown -> start-vm dispatched): $((END-START))s"

say "15. verify on the target"
if [ -n "$GUEST_SSH" ]; then
  echo "waiting for the guest to answer on ssh..."
  until ssh $SSH_OPTS "$GUEST_SSH" true 2>/dev/null; do sleep 5; done
  echo "guest reachable after $(( $(date +%s) - START ))s total downtime"
fi
guest verify

say "RESULT"
echo "All steps ran and the guest verify passed. Keep the source snapshots until you are happy, then:"
echo "  $CMD --step=cleanup --migration-id=$M --yes"
echo "log: $LOG"
