#!/usr/bin/env bash
set -euo pipefail

: "${CPANEL_HOST:?Set CPANEL_HOST}"
: "${CPANEL_USER:?Set CPANEL_USER}"
: "${CPANEL_DEPLOY_PATH:?Set CPANEL_DEPLOY_PATH}"
: "${CPANEL_APP_URL:?Set CPANEL_APP_URL}"
: "${CPANEL_SSH_KEY:?Set CPANEL_SSH_KEY}"
: "${CPANEL_KNOWN_HOSTS:?Set CPANEL_KNOWN_HOSTS}"
: "${GITHUB_SHA:?Expected a GitHub Actions commit SHA}"

port=${CPANEL_PORT:-22}
php_bin=${CPANEL_PHP_BIN:-php}
composer=${CPANEL_COMPOSER:-composer}
app_url=${CPANEL_APP_URL%/}
deploy_path=${CPANEL_DEPLOY_PATH%/}
release="${GITHUB_SHA}-${GITHUB_RUN_ID:-0}-${GITHUB_RUN_ATTEMPT:-1}"

if [[ ! $CPANEL_HOST =~ ^[A-Za-z0-9][A-Za-z0-9.-]*$ ||
      ! $CPANEL_USER =~ ^[A-Za-z0-9_][A-Za-z0-9_-]*$ ||
      ! $port =~ ^[0-9]{1,5}$ ||
      ! $deploy_path =~ ^/home/[A-Za-z0-9._/-]+$ ||
      ! $php_bin =~ ^[A-Za-z0-9_./-]+$ ||
      ! $composer =~ ^[A-Za-z0-9_./-]+$ ||
      ! $app_url =~ ^https://[A-Za-z0-9.-]+(:[0-9]+)?$ ||
      ! $release =~ ^[0-9a-f]{40}-[0-9]+-[0-9]+$ ]]; then
    echo 'Check the cPanel deployment variables and HTTPS URL.' >&2
    exit 1
fi

umask 077
temporary=$(mktemp -d)
trap 'rm -rf -- "$temporary"' EXIT
printf '%s\n' "$CPANEL_SSH_KEY" > "$temporary/key"
printf '%s\n' "$CPANEL_KNOWN_HOSTS" > "$temporary/known_hosts"
archive="$temporary/laravel.tar.gz"

# Package the committed Laravel source and the Vite build. Flutter source,
# local configuration, uploads, and generated caches stay out of the release.
# The outer temporary directory and SSH files remain private. The archived
# source needs its normal permissions so cPanel can serve public files.
(
    umask 022
    mkdir "$temporary/source"
    git archive HEAD app artisan bootstrap config database deploy public resources routes composer.json composer.lock |
        tar -xf - -C "$temporary/source"
    cp -R public/build "$temporary/source/public/build"
)
tar -czf "$archive" -C "$temporary/source" .

target="${CPANEL_USER}@${CPANEL_HOST}"
options=(-o AddressFamily=inet -o BatchMode=yes -o IdentitiesOnly=yes -o StrictHostKeyChecking=yes
    -o "UserKnownHostsFile=$temporary/known_hosts" -o ConnectTimeout=15 -i "$temporary/key")
incoming="$deploy_path/incoming"
ssh "${options[@]}" -p "$port" "$target" \
    "test -s '$deploy_path/shared/.env' && mkdir -p '$incoming' || { echo 'Create shared/.env on cPanel first.' >&2; exit 1; }"
scp "${options[@]}" -P "$port" "$archive" "$target:$incoming/$release.tar.gz"
ssh "${options[@]}" -p "$port" "$target" \
    "bash -s -- '$deploy_path' '$release' '$php_bin' '$composer' '$app_url'" \
    < deploy/release.sh
