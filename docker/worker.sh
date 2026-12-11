#!/bin/sh
# Replaces cron/systemd timers inside the container. Railway Volumes attach to one service only,
# so workers must share the web container to reach the same SQLite database.
#  - mail:work every 60s (also generates observance ideas when enabled)
#  - ai:work every AI_WORKER_INTERVAL seconds, only when GEMINI_API_KEY is set (may incur charges)
umask 077
AI_INTERVAL="${AI_WORKER_INTERVAL:-15}"
elapsed=60

while true; do
    if [ "$elapsed" -ge 60 ]; then
        php /app/bin/console.php mail:work >/dev/null 2>&1 || echo "[worker] mail:work selesai dengan error (cek SMTP)" >&2
        elapsed=0
    fi
    if [ -n "${GEMINI_API_KEY:-}" ]; then
        php /app/bin/console.php ai:work >/dev/null 2>&1 || echo "[worker] ai:work selesai dengan error" >&2
    fi
    sleep "$AI_INTERVAL"
    elapsed=$((elapsed + AI_INTERVAL))
done
