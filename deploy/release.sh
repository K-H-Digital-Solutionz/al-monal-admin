#!/usr/bin/env bash
set -euo pipefail

root=${1:?Deployment directory required}
release_id=${2:?Release ID required}
php=${3:-php}
composer=${4:-composer}
url=${5:?HTTPS URL required}
shared="$root/shared"
release="$root/releases/$release_id"
archive="$root/incoming/$release_id.tar.gz"
current="$root/current"

[[ $release_id =~ ^[0-9a-f]{40}-[0-9]+-[0-9]+$ ]]
[[ -s "$shared/.env" && -s "$archive" ]]
if [[ -e "$current" && ! -L "$current" ]]; then
    echo 'The current path must be a symlink managed by deployment.' >&2
    exit 1
fi
grep -Eq '^APP_ENV=production[[:space:]]*$' "$shared/.env" &&
    grep -Eq '^APP_DEBUG=false[[:space:]]*$' "$shared/.env" &&
    grep -Eq '^APP_KEY=[^[:space:]]+' "$shared/.env" || {
        echo 'shared/.env requires APP_ENV=production, APP_DEBUG=false and a valid APP_KEY.' >&2
        exit 1
    }

mkdir -p "$root/releases" "$shared/storage/app/public" \
    "$shared/storage/framework/cache/data" "$shared/storage/framework/sessions" \
    "$shared/storage/logs"
exec 9>"$root/deploy.lock"
flock -n 9 || { echo 'Another cPanel deployment is running.' >&2; exit 1; }
mkdir "$release"
tar -xzf "$archive" -C "$release"
cd "$release"

# Persist uploads, logs and file sessions. Keep compiled Blade views per release.
mkdir -p storage/framework/views bootstrap/cache
ln -s "$shared/storage/app" storage/app
ln -s "$shared/storage/framework/cache" storage/framework/cache
ln -s "$shared/storage/framework/sessions" storage/framework/sessions
ln -s "$shared/storage/logs" storage/logs
ln -s "$shared/storage/app/public" public/storage
ln -s "$shared/.env" .env

"$php" -r 'exit(PHP_VERSION_ID >= 80200 && extension_loaded("pdo_mysql") ? 0 : 1);' ||
    { echo 'cPanel PHP CLI needs PHP 8.2+ and pdo_mysql.' >&2; exit 1; }
test -s public/build/manifest.json
printf '%s\n' "$release_id" > public/deploy-version.txt
chmod 644 public/deploy-version.txt
if [[ $composer == *.phar ]]; then
    "$php" "$composer" install --no-dev --no-interaction --prefer-dist --optimize-autoloader
else
    php_path=$(command -v "$php")
    PATH="$(dirname "$php_path"):$PATH" "$composer" install --no-dev --no-interaction --prefer-dist --optimize-autoloader
fi
"$php" artisan migrate --force --no-interaction
"$php" artisan optimize --no-interaction

previous=$(readlink "$current" || true)
switch_to() {
    local target=$1
    local next="$root/.current-$release_id"
    ln -s "$target" "$next"
    mv -Tf "$next" "$current"
}
switch_to "$release"

echo 'Checking Laravel health endpoint (/up).'
if ! curl --fail --silent --show-error --retry 3 --retry-delay 2 --max-time 10 "$url/up" > /dev/null; then
    check_error='Laravel health endpoint (/up) did not respond successfully.'
else
    echo 'Checking the public release marker (/deploy-version.txt).'
    if ! served_release=$(curl --fail --silent --show-error --retry 3 --retry-delay 2 --max-time 10 \
        "$url/deploy-version.txt?release=$release_id"); then
        check_error='The release marker (/deploy-version.txt) could not be fetched.'
    elif [[ $served_release != "$release_id" ]]; then
        check_error='The domain is not serving the newly activated release.'
    fi
fi

if [[ -n ${check_error:-} ]]; then
    echo "$check_error" >&2
    if [[ -n $previous ]]; then
        switch_to "$previous"
        echo 'Health check failed. Restored the previous code release. Applied migrations remain in the database.' >&2
    else
        echo 'Health check failed. Check the domain document root, SSL, and Laravel logs.' >&2
    fi
    exit 1
fi

rm -- "$archive"
printf 'Deployed Laravel release %s\n' "$release_id"
