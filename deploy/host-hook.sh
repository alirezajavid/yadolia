#!/usr/bin/env bash
# Ubuntu host adapter, installed as root-owned operator code; run as dedicated deploy user.
set -Eeuo pipefail
umask 027
[[ "$(id -u)" != 0 ]] || { echo 'Do not run host hooks as root' >&2; exit 1; }
script_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
# Wrapper symlinks are in deploy/hooks; resolve actual script directory.
script_dir="$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")"
source "${DEPLOY_CONFIG:-/etc/yadolia/deploy.conf}"
export DEPLOY_PUBLIC="${DEPLOY_PUBLIC:-true}"
[[ "$DEPLOY_PUBLIC" == true || "$DEPLOY_PUBLIC" == false ]] || { echo "Invalid DEPLOY_PUBLIC" >&2; exit 1; }
: "${DEPLOY_ROOT:?}" "${PHP_FPM_SERVICE:?}" "${DB_BACKUP_CONFIG:?}" "${DB_BACKUP_NAME:?}"
[[ "$PHP_FPM_SERVICE" =~ ^php[0-9]+\.[0-9]+-fpm\.service$ ]] || { echo 'Invalid PHP service' >&2; exit 1; }
[[ "$DB_BACKUP_NAME" =~ ^[a-zA-Z0-9_]+$ ]] || { echo 'Invalid DB name' >&2; exit 1; }
action="${1:-}"
candidate="${2:-}"
shared="$DEPLOY_ROOT/shared"
book_shared="$shared/book"
fail() { echo "Host hook: $*" >&2; exit 1; }
reload() { sudo -n /usr/bin/systemctl reload "$PHP_FPM_SERVICE"; }
switch_published() {
  local target="$1"
  local tmp="$DEPLOY_ROOT/state/published.next.$$"
  rm -f -- "$tmp"
  ln -s "$target" "$tmp"
  mv -Tf "$tmp" "$DEPLOY_ROOT/published"
}
smoke() {
  local target="$1"
  python3 "$script_dir/smoke-release.py" "$target"
}
backup() {
  [[ -f "$DB_BACKUP_CONFIG" && ! -L "$DB_BACKUP_CONFIG" ]] || fail 'Missing MySQL backup client config'
  [[ "$(stat -c '%a' "$DB_BACKUP_CONFIG")" = 600 ]] || fail 'Backup config must be mode 600'
  install -d -m 0700 "$DEPLOY_ROOT/backups"
  local backup
  backup="$(mktemp "$DEPLOY_ROOT/backups/${RELEASE_ID}.XXXXXX.sql.gz")"
  if ! mysqldump --defaults-extra-file="$DB_BACKUP_CONFIG" --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF "$DB_BACKUP_NAME" | gzip -c > "$backup"; then
    rm -f -- "$backup"; fail 'Database backup failed'
  fi
  chmod 0600 "$backup"
  gzip -t "$backup"
}
case "$action" in
  prepare-release)
    [[ -d "$candidate/backend" && -f "$shared/backend.env" && ! -L "$shared/backend.env" ]] || fail 'Candidate or persistent .env missing'
    [[ -r "$shared/backend.env" && "$(stat -c '%a' "$shared/backend.env")" = 640 ]] || fail 'Persistent backend.env must be 640'
    python3 "$script_dir/prepare-runtime.py" "$candidate"
    install -d -m 2770 "$book_shared"
    install -d -m 2750 "$candidate/docs"
    [[ ! -e "$candidate/docs/book" && ! -L "$candidate/docs/book" ]] || fail 'Candidate already contains docs/book; refusing to replace it'
    ln -s "$book_shared" "$candidate/docs/book"
    for sub in app/private app/public framework/cache/data framework/cache/locks framework/sessions framework/views logs; do
      install -d -m 2770 "$shared/storage/$sub"
    done
    chmod 2770 "$shared/storage" "$shared/storage/app" "$shared/storage/framework" "$shared/storage/framework/cache"
    # Storage has no application source and is shared; do not remove persistent files.
    [[ ! -L "$candidate/backend/storage" ]] || fail 'Unexpected storage link'
    mv "$candidate/backend/storage" "$candidate/backend/storage.template"
    ln -s "$shared/storage" "$candidate/backend/storage"
    ln -s "$shared/backend.env" "$candidate/backend/.env"
    (
      cd "$candidate/backend"
      php artisan package:discover --no-interaction
      php artisan config:cache --no-interaction
      php artisan yadolia:check-production "$DB_BACKUP_NAME" --no-interaction
      backup
      php artisan migrate --force --no-interaction
      php artisan db:seed --force --no-interaction
    )
    ;;
  reload-services)
    [[ -d "$candidate" ]] || fail 'Missing candidate'
    reload
    ;;
  smoke-release) smoke "$candidate" ;;
  publish-release)
    [[ -d "$candidate/release-notes" ]] || fail 'Missing release metadata'
    # Publish only after smoke, for frontend update notifications.
    switch_published "$candidate"
    ;;
  rollback-release)
    previous="$candidate"
    if [[ -n "$previous" ]]; then
      reload
      smoke "$previous"
      switch_published "$previous"
    else
      [[ ! -e "$DEPLOY_ROOT/published" || -L "$DEPLOY_ROOT/published" ]] || fail 'Unexpected published path'
      rm -f -- "$DEPLOY_ROOT/published"
      reload
    fi
    ;;
  *) fail "Unknown action: $action" ;;
esac
