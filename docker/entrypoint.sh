#!/bin/sh
# Prepare the Railway Volume, apply migrations, start background workers, then run the given command (Apache).
set -eu

STORAGE_PATH="${STORAGE_PATH:-/data}"
if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY belum diisi. Buat dengan: php bin/console.php key:generate lalu simpan di Railway Variables." >&2
    exit 1
fi

mkdir -p "$STORAGE_PATH"
chown -R www-data:www-data "$STORAGE_PATH"
chmod 0700 "$STORAGE_PATH"

runuser -u www-data -- php /app/bin/console.php migrate
# Optional first admin for test environments (ADMIN_EMAIL + ADMIN_PASSWORD). Never overwrites an existing account.
runuser -u www-data -- php /app/bin/console.php admin:ensure

if [ "${RUN_WORKERS:-1}" = "1" ]; then
    runuser -u www-data -- /app/docker/worker.sh &
fi

# Guard against a second MPM being enabled at runtime (Apache refuses to start with more than one).
for mpm in /etc/apache2/mods-enabled/mpm_*.load; do
    case "$mpm" in
        */mpm_prefork.load) ;;
        *) if [ -e "$mpm" ]; then rm -f "$mpm" "${mpm%.load}.conf"; fi ;;
    esac
done

exec "$@"
