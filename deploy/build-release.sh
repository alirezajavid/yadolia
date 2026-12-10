#!/usr/bin/env bash
# Default build adapter for the documented Laravel + pnpm/Quasar structure.
set -Eeuo pipefail
: "${1:?Usage: build-release.sh RELEASE_DIR}"
release="$1"
for cmd in php composer pnpm; do command -v "$cmd" >/dev/null || { echo "Missing $cmd" >&2; exit 1; }; done
backend="$release/backend"
frontend="$release/frontend"
[[ -f "$backend/composer.lock" && -f "$backend/artisan" && -f "$frontend/pnpm-lock.yaml" ]] || { echo 'Missing application source/lockfile' >&2; exit 1; }
(
  cd "$backend"
  # Do not expose production .env to dependency/build scripts; prepare handles runtime.
  composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts
  test -f vendor/autoload.php
)
(
  cd "$frontend"
  pnpm install --frozen-lockfile
  for role in admin manager teacher student parent public; do
    mode=spa
    case "$role" in manager|teacher|student) mode=pwa;; esac
    if [[ "$mode" == pwa ]]; then
      test -f "apps/$role/src-pwa/pnpm-lock.yaml"
      pnpm --dir "apps/$role/src-pwa" install --frozen-lockfile
    fi
    pnpm --dir "apps/$role" exec quasar build -m "$mode"
    test -s "apps/$role/dist/$mode/index.html"
  done
)
