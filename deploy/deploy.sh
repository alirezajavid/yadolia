#!/usr/bin/env bash
# Poll both repositories, build an immutable generation, then activate it.
set -Eeuo pipefail
umask 027
export GIT_TERMINAL_PROMPT=0
SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
CONFIG="${DEPLOY_CONFIG:-/etc/yadolia/deploy.conf}"
force=0
if [[ ${1:-} == --force ]]; then force=1; shift; fi
if (( $# )); then echo 'Usage: deploy.sh [--force]' >&2; exit 2; fi
log() { printf '[%s] %s\n' "$(date -u +%FT%TZ)" "$*"; }
die() { log "ERROR: $*" >&2; exit 1; }

[[ -r "$CONFIG" ]] || die "Missing deployment config: $CONFIG"
# Trusted operator-owned shell configuration; never source from a repository checkout.
# shellcheck source=/dev/null
source "$CONFIG"
: "${DEPLOY_ROOT:?Set DEPLOY_ROOT}" "${BACKEND_REPO:?Set BACKEND_REPO}" "${FRONTEND_REPO:?Set FRONTEND_REPO}" "${BASE_DOMAIN:?Set BASE_DOMAIN}"
BRANCH="${BRANCH:-main}"
BUILD_HOOK="${BUILD_HOOK:-$SCRIPT_DIR/build-release.sh}"
: "${PREPARE_HOOK:?Set PREPARE_HOOK}" "${RELOAD_HOOK:?Set RELOAD_HOOK}" "${SMOKE_HOOK:?Set SMOKE_HOOK}" "${PUBLISH_HOOK:?Set PUBLISH_HOOK}" "${ROLLBACK_HOOK:?Set ROLLBACK_HOOK}"
FETCH_TIMEOUT="${FETCH_TIMEOUT:-45}"
[[ "$DEPLOY_ROOT" = /* && "$DEPLOY_ROOT" != / ]] || die 'DEPLOY_ROOT must be an absolute non-root directory'
[[ "$BASE_DOMAIN" =~ ^[a-zA-Z0-9][a-zA-Z0-9.-]*[a-zA-Z0-9]$ && "$BASE_DOMAIN" == *.* ]] || die 'Invalid BASE_DOMAIN'
[[ "$FETCH_TIMEOUT" =~ ^[1-9][0-9]*$ ]] || die 'Invalid FETCH_TIMEOUT'
git check-ref-format "refs/heads/$BRANCH" >/dev/null || die 'Invalid branch'
for hook in "$BUILD_HOOK" "$PREPARE_HOOK" "$RELOAD_HOOK" "$SMOKE_HOOK" "$PUBLISH_HOOK" "$ROLLBACK_HOOK"; do
  [[ "$hook" = /* && -x "$hook" ]] || die "Hook must be absolute and executable: $hook"
done

mkdir -p "$DEPLOY_ROOT"/{git,releases,state}
exec 9>"$DEPLOY_ROOT/state/deploy.lock"
flock -n 9 || exit 0
pending="$DEPLOY_ROOT/state/pending"
current="$DEPLOY_ROOT/current"
[[ ! -e "$pending" ]] || die "Unresolved deployment journal at $pending; reconcile current/release metadata before retry"
if [[ -e "$current" || -L "$current" ]]; then
  [[ -L "$current" && -d "$current" && -f "$current/.deployed" ]] || die 'Unexpected or incomplete current release'
fi

export BASE_DOMAIN
export PUBLIC_URL="${PUBLIC_URL:-https://$BASE_DOMAIN}"
export API_URL="${API_URL:-https://api.$BASE_DOMAIN}"
export ADMIN_URL="${ADMIN_URL:-https://admin.$BASE_DOMAIN}"
export MANAGER_URL="${MANAGER_URL:-https://manager.$BASE_DOMAIN}"
export TEACHER_URL="${TEACHER_URL:-https://teacher.$BASE_DOMAIN}"
export STUDENT_URL="${STUDENT_URL:-https://student.$BASE_DOMAIN}"
export PARENT_URL="${PARENT_URL:-https://parent.$BASE_DOMAIN}"
export DEPLOY_ROOT BRANCH

fetch_head() {
  local repo="$1" dir="$2"
  if [[ ! -d "$dir" ]]; then
    git init --bare -q "$dir" || return
    git -C "$dir" remote add origin "$repo" || return
  fi
  [[ "$(git -C "$dir" remote get-url origin)" == "$repo" ]] || { log "Repository origin mismatch: $dir" >&2; return 1; }
  timeout "$FETCH_TIMEOUT" git -C "$dir" fetch --quiet --tags origin "refs/heads/$BRANCH" >&2 || return
  git -C "$dir" rev-parse --verify 'FETCH_HEAD^{commit}'
}
export BACKEND_GIT_DIR="$DEPLOY_ROOT/git/backend.git"
export FRONTEND_GIT_DIR="$DEPLOY_ROOT/git/frontend.git"
BACKEND_SHA="$(fetch_head "$BACKEND_REPO" "$BACKEND_GIT_DIR")" || die 'Backend fetch failed'
FRONTEND_SHA="$(fetch_head "$FRONTEND_REPO" "$FRONTEND_GIT_DIR")" || die 'Frontend fetch failed'
export BACKEND_SHA FRONTEND_SHA
pair="$BACKEND_SHA $FRONTEND_SHA"
if (( ! force )) && [[ -f "$current/.deployed" && "$(cat "$current/.deployed")" == "$pair" ]]; then exit 0; fi
previous=""
[[ ! -L "$current" ]] || previous="$(readlink -f "$current")"
export PREVIOUS_RELEASE="$previous"
release="$(mktemp -d "$DEPLOY_ROOT/releases/$(date -u +%Y%m%dT%H%M%SZ)-${BACKEND_SHA:0:8}-${FRONTEND_SHA:0:8}-XXXXXX")"
chmod 0750 "$release"
export RELEASE_DIR="$release"
export RELEASE_ID="${release##*/}"
switched=0
journal=0
set_current() {
  local target="$1"
  local next="$DEPLOY_ROOT/state/current.next.$$"
  rm -f -- "$next" || return
  ln -s "$target" "$next" || return
  mv -Tf "$next" "$current"
}
finish() {
  local rc=$?
  trap - EXIT INT TERM
  if (( rc != 0 )); then
    log "Failed release: $RELEASE_ID (exit $rc)" >&2
    if (( journal )); then
      local restored=1
      if (( switched )); then
        if [[ -n "$previous" ]]; then set_current "$previous" || restored=0; else rm -f -- "$current" || restored=0; fi
      fi
      if (( restored )) && "$ROLLBACK_HOOK" "$previous" "$release"; then
        rm -f -- "$pending"
        log 'Rolled back activation; database migrations are not reverted automatically.'
      else
        log "ROLLBACK FAILED; journal retained: $pending" >&2
      fi
    fi
    printf '%s\n' "$rc" > "$release/.failed"
  fi
  exit "$rc"
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
log "Building $RELEASE_ID ($BACKEND_SHA / $FRONTEND_SHA)"
mkdir -p "$release/backend" "$release/frontend"
git -C "$BACKEND_GIT_DIR" archive "$BACKEND_SHA" | tar -x -C "$release/backend"
git -C "$FRONTEND_GIT_DIR" archive "$FRONTEND_SHA" | tar -x -C "$release/frontend"
# Resolve the product version from the pinned Backend source, not a mutable host default.
[[ -f "$release/backend/VERSION" ]] || die 'Missing Backend VERSION'
VERSION="$(cat "$release/backend/VERSION")"
export VERSION
notes_args=(--version "$VERSION" --build-id "$RELEASE_ID"
  --backend-repo "$BACKEND_GIT_DIR" --backend-to "$BACKEND_SHA"
  --frontend-repo "$FRONTEND_GIT_DIR" --frontend-to "$FRONTEND_SHA"
  --output "$release/release-notes")
if [[ -n "$previous" ]]; then
  read -r previous_backend previous_frontend < "$previous/.deployed"
  [[ -n "$previous_backend" && -n "$previous_frontend" ]] || die 'Invalid previous release SHA state'
  notes_args+=(--backend-from "$previous_backend" --frontend-from "$previous_frontend")
fi
python3 "$SCRIPT_DIR/../release/generate-changelog.py" "${notes_args[@]}"
"$BUILD_HOOK" "$release"
# Prepare host configuration, shared storage, tested backward-compatible DB migrations.
# Journal before any production preparation, so interruption cannot silently retry.
printf 'previous=%s\ncandidate=%s\n' "$previous" "$release" > "$pending"
journal=1
"$PREPARE_HOOK" "$release"
# Set before moving the pointer so even a failed move triggers restoration.
switched=1
set_current "$release"
"$RELOAD_HOOK" "$release"
"$SMOKE_HOOK" "$release"
# Publish only after all apps pass smoke; must be atomic/idempotent in the hook.
"$PUBLISH_HOOK" "$release"
printf '%s\n' "$pair" > "$release/.deployed"
rm -f -- "$pending"
journal=0
log "Deployed $RELEASE_ID successfully"
