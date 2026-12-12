#!/usr/bin/env bash
# Default build adapter for the documented Laravel + pnpm/Quasar structure.
set -Eeuo pipefail
: "${1:?Usage: build-release.sh RELEASE_DIR}"
release="$1"
for cmd in php composer pnpm python3; do command -v "$cmd" >/dev/null || { echo "Missing $cmd" >&2; exit 1; }; done
backend="$release/backend"
frontend="$release/frontend"
metadata="$release/release-notes/changelog.fa.json"
[[ -s "$metadata" ]] || { echo 'Missing candidate release metadata' >&2; exit 1; }
export QCLI_RELEASE_VERSION="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["productVersion"])' "$metadata")"
export QCLI_RELEASE_BUILD="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["buildId"])' "$metadata")"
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
    if [[ "$role" == public && "${DEPLOY_PUBLIC:-true}" == false ]]; then continue; fi
    mode=spa
    case "$role" in manager|teacher|student) mode=pwa;; esac
    if [[ "$mode" == pwa ]]; then
      test -f "apps/$role/src-pwa/pnpm-lock.yaml"
      pnpm --dir "apps/$role/src-pwa" install --frozen-lockfile
    fi
    pnpm --dir "apps/$role" exec quasar build -m "$mode"
    test -s "apps/$role/dist/$mode/index.html"
    python3 "$release/deploy/write-app-release.py" "$metadata" "$role" "apps/$role/dist/$mode/release.json"
  done
)
