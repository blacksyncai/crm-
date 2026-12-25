#!/usr/bin/env bash
# Container entrypoint: listen on Railway's $PORT, prepare the database, start Apache.
set -e

cd /var/www/html

# Background work (CRM syncs, notification emails) runs on the database queue unless told otherwise.
export QUEUE_CONNECTION="${QUEUE_CONNECTION:-database}"
# A full CRM import can run for up to two hours; don't hand it to a second worker meanwhile.
export DB_QUEUE_RETRY_AFTER="${DB_QUEUE_RETRY_AFTER:-7500}"
export WORKSPACE_SYNC_QUEUE="${WORKSPACE_SYNC_QUEUE:-imports}"

PORT="${PORT:-8080}"
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is not set. Generate one with: php artisan key:generate --show" >&2
    exit 1
fi

# Wait for the database to accept connections.
for i in $(seq 1 30); do
    php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 3306), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0); } catch (Exception $e) { exit(1); }' && break
    echo "Waiting for the database ($i)..."
    sleep 2
done

php artisan package:discover --ansi
php artisan migrate --force
php artisan workspace:tenants migrate || echo "Workspace migrations reported a problem; continuing."

# Time zones (docs/timezone-runbook.md). "go" backs up, then moves stored times to UTC, once;
# "rollback" puts the backup back. A failure stops this deploy so the running one stays up.
case "${WORKSPACE_TIMEZONE_MIGRATE:-}" in
    go)
        php artisan workspace:timezone go
        php artisan workspace:tenants run "workspace:timezone go" --all
        ;;
    rollback)
        php artisan workspace:timezone rollback
        php artisan workspace:tenants run "workspace:timezone rollback" --all
        ;;
esac

# Name clean-up for phone-number contacts and placeholder companies, main workspace only.
# "preview" prints what would change; "apply" renames and keeps every old name for undo.
case "${WORKSPACE_TIDY_NAMES:-}" in
    preview) php artisan workspace:tidy-names preview || true ;;
    apply) php artisan workspace:tidy-names apply ;;
esac
# One-time alerts for existing urgent or Admin work tasks: WORKSPACE_NOTIFY_FLAGGED="3059,3060".
if [ -n "${WORKSPACE_NOTIFY_FLAGGED:-}" ]; then
    php artisan workspace:notify-flagged-tasks "$WORKSPACE_NOTIFY_FLAGGED" || true
fi
# Estate list into one workspace: WORKSPACE_IMPORT_ESTATES=<slug> previews, <slug>:apply imports (free county data only).
if [ -n "${WORKSPACE_IMPORT_ESTATES:-}" ]; then
    case "$WORKSPACE_IMPORT_ESTATES" in
        *:apply) php artisan workspace:tenants run "workspace:import-estate-list --apply" --only="${WORKSPACE_IMPORT_ESTATES%:apply}" || true ;;
        *) php artisan workspace:tenants run "workspace:import-estate-list" --only="$WORKSPACE_IMPORT_ESTATES" || true ;;
    esac
fi
# Deal titles that follow a rename batch: WORKSPACE_TIDY_DEALS=<batch> previews, <batch>:apply renames.
if [ -n "${WORKSPACE_TIDY_DEALS:-}" ]; then
    case "$WORKSPACE_TIDY_DEALS" in
        *:apply) php artisan workspace:tidy-names deals --batch="${WORKSPACE_TIDY_DEALS%:apply}" --apply ;;
        *) php artisan workspace:tidy-names deals --batch="$WORKSPACE_TIDY_DEALS" || true ;;
    esac
fi

# First boot: seed the default data, then replace the well-known default admin login.
if [ "$(php artisan tinker --execute='echo \Webkul\User\Models\User::count();' 2>/dev/null | tail -n1)" = "0" ]; then
    php artisan db:seed --force
fi

# Railway supplies environment variables without a .env file. Its container filesystem
# is also replaced on every deploy, so restore the installer lock for existing data
# as well as first boot. Otherwise middleware redirects a working CRM to /install.
php artisan tinker --execute='if (! \Webkul\User\Models\User::query()->exists()) { throw new \RuntimeException("No administrator exists after database setup."); } if (! touch(storage_path("installed"))) { throw new \RuntimeException("Unable to lock the installer."); } app(\Webkul\Installer\Helpers\DatabaseManager::class)->markInstallationCompleted();'


if [ -n "$ADMIN_EMAIL" ] && [ -n "$ADMIN_PASSWORD" ]; then
    # Only replace the stock installer login. A password the admin changed (or reset)
    # is kept across deploys; set ADMIN_PASSWORD_FORCE=1 for a one-off recovery reset.
    php artisan tinker --execute='$u = \Webkul\User\Models\User::orderBy("id")->first(); if ($u && (getenv("ADMIN_PASSWORD_FORCE") === "1" || $u->email === "admin@example.com" || \Illuminate\Support\Facades\Hash::check("admin123", $u->password))) { $u->email = getenv("ADMIN_EMAIL"); $u->password = bcrypt(getenv("ADMIN_PASSWORD")); $u->save(); echo "Admin login updated\n"; } else { echo "Admin login left unchanged\n"; }'
else
    echo "WARNING: ADMIN_EMAIL / ADMIN_PASSWORD are not set; the default admin@example.com / admin123 login is active." >&2
fi

[ -L public/storage ] || php artisan storage:link
# Optional one-time connector snapshot, supplied privately through deployment variables.
# A database-backed digest makes retries and subsequent restarts idempotent.
if [ "${WORKSPACE_IMPORT_CHUNKS:-0}" != "0" ]; then
    php artisan workspace:import-snapshot
fi

php artisan config:cache
php artisan route:cache || true
php artisan view:cache

chown -R www-data:www-data storage bootstrap/cache

# Queue worker and scheduler (CRM sync every few minutes, task reminders), restarted if they exit.
run_forever() {
    while true; do
        su -s /bin/sh www-data -c "cd /var/www/html && $1" || true
        sleep 5
    done
}

if [ "${RUN_WORKERS:-true}" = "true" ]; then
    su -s /bin/sh www-data -c "cd /var/www/html && php artisan workspace:assets --limit=100" >/dev/null 2>&1 || true
    run_forever "php artisan queue:work --queue=dialer-imports --sleep=2 --tries=3 --timeout=120 --max-time=3600" &
    run_forever "php artisan queue:work --queue=mail-history --sleep=3 --tries=3 --timeout=120 --max-time=3600" &
    run_forever "php artisan queue:work --queue=enrichment --sleep=3 --tries=2 --timeout=90 --max-time=3600" &
    run_forever "php artisan queue:work --queue=imports --sleep=5 --tries=1 --timeout=7300" &
    run_forever "php artisan queue:work --queue=default,notifications --sleep=3 --tries=3 --timeout=120 --max-time=3600" &
    run_forever "php artisan queue:work --queue=tenants --sleep=3 --tries=2 --timeout=900 --max-time=3600" &
    run_forever "php artisan schedule:work" &
fi

# Anything above that ran as root must not leave cache folders the web server cannot write to.
chown -R www-data:www-data storage bootstrap/cache

exec apache2-foreground
