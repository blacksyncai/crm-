#!/usr/bin/env bash
# Runs during the Docker build. If any PHP file has a syntax error or any Blade view fails to compile, the build
# fails and Railway keeps serving the version that's already running. Needs no database.
set -euo pipefail
cd "$(dirname "$0")/../.."

echo "Checking PHP syntax..."
find app packages config routes database -name '*.php' -not -path '*/node_modules/*' -print0 \
    | xargs -0 -n 200 -P 4 sh -c 'for f; do php -l "$f" >/dev/null || { php -l "$f"; exit 255; }; done' _

echo "Compiling Blade views..."
APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" DB_CONNECTION=sqlite DB_DATABASE=":memory:" CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync \
    php artisan view:cache
echo "Checking compiled views..."
find storage/framework/views -name '*.php' -print0 \
    | xargs -0 -n 200 -P 4 sh -c 'for f; do php -l "$f" >/dev/null 2>&1 || { php -l "$f"; grep -m1 -o "PATH [^*]*" "$f"; exit 255; }; done' _
php artisan view:clear >/dev/null
echo "Build checks passed."
