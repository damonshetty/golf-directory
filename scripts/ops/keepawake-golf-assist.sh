#!/bin/bash
# Ping Golf Assist /healthz so the Azure Container App stays warm (scale-to-zero
# cooldown is 300 seconds). Intended to run every 4 minutes from 07:00-22:59
# Europe/London via the box user's crontab. No token required.
set -euo pipefail
export TZ=Europe/London
URL="${GOLF_ASSIST_HEALTHZ_URL:-https://ca-golf-assist.wonderfultree-debc972e.uksouth.azurecontainerapps.io/healthz}"
LOG="${GOLF_ASSIST_KEEPAWAKE_LOG:-/workspace/golf/keepawake.log}"
mkdir -p "$(dirname "$LOG")"
# Rotate: keep the last 200 lines if the log has grown past 64 KiB.
if [ -f "$LOG" ]; then
  sz=$(wc -c < "$LOG" || echo 0)
  if [ "$sz" -gt 65536 ]; then
    tail -n 200 "$LOG" > "${LOG}.tmp" && mv "${LOG}.tmp" "$LOG"
  fi
fi
ts=$(date '+%Y-%m-%d %H:%M:%S %Z')
code="000"
secs="0"
body=""
if out=$(curl -sS -o /tmp/golf-assist-keepawake.body -w '%{http_code} %{time_total}' --max-time 60 "$URL" 2>/tmp/golf-assist-keepawake.err); then
  code=$(echo "$out" | awk '{print $1}')
  secs=$(echo "$out" | awk '{print $2}')
  body=$(head -c 80 /tmp/golf-assist-keepawake.body | tr '\n' ' ')
else
  err=$(head -c 120 /tmp/golf-assist-keepawake.err | tr '\n' ' ')
  printf '%s FAIL curl %s\n' "$ts" "$err" >> "$LOG"
  exit 0
fi
printf '%s %s %ss %s\n' "$ts" "$code" "$secs" "$body" >> "$LOG"
