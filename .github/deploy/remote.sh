#!/usr/bin/env bash
# Server side of the API deploy, streamed over SSH by .github/workflows/deploy.yml.
#
# Usage: bash -s -- <step> <app_path>
#   preflight  check everything before the live site is touched
#   save       keep the current version and back up the database
#   down       maintenance mode
#   finish     install packages, migrate, rebuild caches, restart the worker, go live
#   rollback   put the last saved version back (migrations are not undone)
set -euo pipefail
umask 022

STEP="${1:?step missing}"
APP="${2:?app path missing}"
RELEASES="$HOME/trackify-releases"
KEEP=5
PHP=/usr/bin/php
COMPOSER=/usr/local/bin/composer

fail() { echo "GUARD FAILED: $*" >&2; exit 1; }

[[ "$APP" =~ ^/var/www/[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$ && "$APP" != *..* ]] || fail "bad app path"
for f in artisan .env composer.lock public/index.php; do test -f "$APP/$f" || fail "missing $APP/$f"; done
for d in storage bootstrap/cache; do test -w "$APP/$d" || fail "not writable: $APP/$d"; done
cd "$APP"

build_caches() {
  (umask 002; for c in config route view event; do "$PHP" artisan "$c:cache"; done)
  # A log file made here must stay writable for PHP-FPM (www-data).
  find storage/logs -type f -user "$(id -un)" -exec chmod 664 {} +
}

restart_worker() { sudo -n -u www-data "$PHP" "$APP/artisan" queue:restart; }

case "$STEP" in
  preflight)
    test -x "$COMPOSER" || fail "missing composer"
    test -d "$RELEASES" || fail "missing $RELEASES"
    test "$(df --output=avail -k "$APP" | tail -1)" -gt 1048576 || fail "less than 1 GB of disk space free"
    echo "Preflight OK"
    ;;
  save)
    # Without .env, storage and caches: those stay in place across deploys.
    out="$RELEASES/api-$(date +%Y%m%d-%H%M%S).tar.gz"
    (umask 077; tar czf "$out.part" --exclude=./storage --exclude=./.env --exclude=./bootstrap/cache .)
    mv "$out.part" "$out"
    ls -1t "$RELEASES"/api-*.tar.gz | tail -n +$((KEEP + 1)) | xargs -r rm --
    sudo -n -u www-data "$PHP" "$APP/artisan" backup:run --only-db --disable-notifications
    echo "Saved $(basename "$out")"
    ;;
  down)
    "$PHP" artisan down --retry=15
    ;;
  finish)
    # Caches of the old version must not be read by the new code.
    find bootstrap/cache -name '*.php' -delete
    "$PHP" -d error_reporting=0 "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist
    "$PHP" artisan migrate --force
    build_caches
    restart_worker
    "$PHP" artisan up
    ;;
  rollback)
    last="$(ls -1t "$RELEASES"/api-*.tar.gz | head -1)"
    test -f "$last" || fail "no saved version"
    tmp="$(mktemp -d "$RELEASES/restore.XXXXXX")"
    trap 'rm -rf -- "$tmp"' EXIT
    tar xzf "$last" -C "$tmp"
    test -f "$tmp/artisan" && test -d "$tmp/vendor" || fail "saved version is incomplete"
    rsync -rlpc --chmod=D2755,F644 --delete --exclude=/.env --exclude=/storage --exclude=/bootstrap/cache "$tmp"/ "$APP"/
    find bootstrap/cache -name '*.php' -delete
    "$PHP" artisan package:discover
    build_caches
    restart_worker
    "$PHP" artisan up
    echo "Rolled back to $(basename "$last")"
    ;;
  *) fail "unknown step: $STEP" ;;
esac
