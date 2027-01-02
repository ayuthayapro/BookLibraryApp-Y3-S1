#!/bin/sh
set -u

INTERVAL="${KEEP_ALIVE_INTERVAL:-300}"
ENABLED="${KEEP_ALIVE_ENABLED:-true}"
BASE_URL="${KEEP_ALIVE_URL:-${RENDER_EXTERNAL_URL:-}}"

if [ "$ENABLED" != "true" ] || [ -z "$BASE_URL" ]; then
    echo "[keep-alive] Disabled or no KEEP_ALIVE_URL/RENDER_EXTERNAL_URL set; idling."
    while true; do
        sleep 3600
    done
fi

TARGET_URL="${BASE_URL%/}/up"
echo "[keep-alive] Started. Pinging ${TARGET_URL} every ${INTERVAL}s."

# Wait briefly for nginx and php-fpm to finish booting
sleep 30

while true; do
    HTTP_STATUS="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 30 "${TARGET_URL}" || echo "ERR")"
    echo "[keep-alive] $(date -u '+%Y-%m-%dT%H:%M:%SZ') GET ${TARGET_URL} -> ${HTTP_STATUS}"
    sleep "$INTERVAL"
done
