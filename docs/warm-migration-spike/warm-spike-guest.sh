#!/usr/bin/env bash
# Guest-side half of the warm migration spike test. Run it INSIDE the test VM (as root).
#
#   warm-spike-guest.sh stage1   before the seed        (bulk data + a file we will overwrite later)
#   warm-spike-guest.sh stage2   after the seed         (new data + an overwritten block)  -> goes into the first sync
#   warm-spike-guest.sh stage3   after the first sync   (more new data)                    -> goes into the final sync
#   warm-spike-guest.sh verify   on the TARGET after the cutover
#
# Everything lives in /root/warm-spike on the VM's own disk, so it is migrated with the VM.
# manifest.sha256 is rewritten after each stage; `verify` re-checks every file against it.
set -euo pipefail

DIR=/root/warm-spike
MANIFEST=$DIR/manifest.sha256

write_manifest() {
  sync
  (cd "$DIR" && find . -type f ! -name manifest.sha256 ! -name '*.stage' -print0 | sort -z | xargs -0 sha256sum) > "$MANIFEST"
  sync
  echo "manifest: $(wc -l < "$MANIFEST") files"
}

case "${1:-}" in
  stage1)
    mkdir -p "$DIR"
    # 200 MB that will never change, and a 50 MB file whose middle we overwrite in stage2.
    dd if=/dev/urandom of="$DIR/bulk.bin"      bs=1M count=200 status=none
    dd if=/dev/urandom of="$DIR/overwrite.bin" bs=1M count=50  status=none
    echo "written before seed on $(date -Is)" > "$DIR/stage1.txt"
    touch "$DIR/1.stage"
    write_manifest
    echo "stage1 done. Now run the seed step."
    ;;
  stage2)
    # New file + an in-place overwrite: proves that changed blocks (not only new files) are carried by the delta.
    dd if=/dev/urandom of="$DIR/after-seed.bin" bs=1M count=30 status=none
    dd if=/dev/urandom of="$DIR/overwrite.bin" bs=1M count=5 seek=20 conv=notrunc status=none
    echo "written after seed on $(date -Is)" > "$DIR/stage2.txt"
    touch "$DIR/2.stage"
    write_manifest
    echo "stage2 done. Now run the first sync step (delta must be ~35 MB, not 250 MB)."
    ;;
  stage3)
    dd if=/dev/urandom of="$DIR/after-sync.bin" bs=1M count=10 status=none
    echo "written after first sync on $(date -Is)" > "$DIR/stage3.txt"
    touch "$DIR/3.stage"
    write_manifest
    echo "stage3 done. Now start the cutover (shutdown, final-sync ...)."
    ;;
  verify)
    fail=0
    ok()   { echo "PASS  $*"; }
    bad()  { echo "FAIL  $*"; fail=1; }

    [ -d "$DIR" ] && ok "$DIR exists" || { bad "$DIR missing — this is not the migrated disk"; exit 1; }

    for s in 1 2 3; do
      [ -e "$DIR/$s.stage" ] && ok "stage $s marker present" || bad "stage $s marker missing (that stage's data was not migrated)"
    done

    if (cd "$DIR" && sha256sum --quiet -c "$MANIFEST") 2>/tmp/warm-spike-verify.err; then
      ok "all $(wc -l < "$MANIFEST") files match their checksums"
    else
      bad "checksum mismatch:"; (cd "$DIR" && sha256sum -c "$MANIFEST" 2>&1 | grep -v ': OK$' || true)
    fi

    # Filesystem health after a disk that was patched by deltas.
    dmesg 2>/dev/null | grep -qiE 'ext4-fs error|xfs.*corrupt|I/O error' && bad "filesystem errors in dmesg" || ok "no filesystem errors in dmesg"

    echo "boot id : $(cat /proc/sys/kernel/random/boot_id)"
    echo "uptime  : $(uptime -p 2>/dev/null || true)"
    ip -4 -brief addr 2>/dev/null | grep -v '^lo' || true
    gw=$(ip route 2>/dev/null | awk '/default/ {print $3; exit}')
    if [ -n "${gw:-}" ] && ping -c1 -W2 "$gw" >/dev/null 2>&1; then ok "default gateway $gw reachable"; else bad "default gateway not reachable (network config did not follow the NIC?)"; fi

    [ "$fail" -eq 0 ] && echo "RESULT: PASS" || { echo "RESULT: FAIL"; exit 1; }
    ;;
  *)
    echo "usage: $0 stage1|stage2|stage3|verify" >&2; exit 2 ;;
esac
