#!/usr/bin/env bash
# Poll the monorepo, build an immutable generation, then activate it.
set -Eeuo pipefail
umask 027
export GIT_TERMINAL_PROMPT=0
SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
CONFIG="${DEPLOY_CONFIG:-/etc/yadolia/deploy.conf}"
force=0
reconcile=0
if [[ ${1:-} == --reconcile ]]; then reconcile=1; shift; fi
if [[ ${1:-} == --force ]]; then force=1; shift; fi
if (( $# || (force && reconcile) )); then echo 'Usage: deploy.sh [--force | --reconcile]' >&2; exit 2; fi
log() { printf '[%s] %s\n' "$(date -u +%FT%TZ)" "$*"; }
die() { log "ERROR: $*" >&2; exit 1; }

[[ -r "$CONFIG" ]] || die "Missing deployment config: $CONFIG"
# Trusted operator-owned shell configuration; never source from a repository checkout.
# shellcheck source=/dev/null
source "$CONFIG"
: "${DEPLOY_ROOT:?Set DEPLOY_ROOT}" "${PROJECT_REPO:?Set PROJECT_REPO}" "${BASE_DOMAIN:?Set BASE_DOMAIN}"
BRANCH="${BRANCH:-main}"
export DEPLOY_PUBLIC="${DEPLOY_PUBLIC:-true}"
[[ "$DEPLOY_PUBLIC" == true || "$DEPLOY_PUBLIC" == false ]] || die 'DEPLOY_PUBLIC must be true or false'
BUILD_HOOK="${BUILD_HOOK:-}"
CI_GATE_HOOK="${CI_GATE_HOOK:-}"
: "${PREPARE_HOOK:?Set PREPARE_HOOK}" "${RELOAD_HOOK:?Set RELOAD_HOOK}" "${SMOKE_HOOK:?Set SMOKE_HOOK}" "${PUBLISH_HOOK:?Set PUBLISH_HOOK}" "${ROLLBACK_HOOK:?Set ROLLBACK_HOOK}"
FETCH_TIMEOUT="${FETCH_TIMEOUT:-45}"
[[ "$DEPLOY_ROOT" = /* && "$DEPLOY_ROOT" != / ]] || die 'DEPLOY_ROOT must be an absolute non-root directory'
[[ "$BASE_DOMAIN" =~ ^[a-zA-Z0-9][a-zA-Z0-9.-]*[a-zA-Z0-9]$ && "$BASE_DOMAIN" == *.* ]] || die 'Invalid BASE_DOMAIN'
[[ "$FETCH_TIMEOUT" =~ ^[1-9][0-9]*$ ]] || die 'Invalid FETCH_TIMEOUT'
git check-ref-format "refs/heads/$BRANCH" >/dev/null || die 'Invalid branch'
for hook in "$PREPARE_HOOK" "$RELOAD_HOOK" "$SMOKE_HOOK" "$PUBLISH_HOOK" "$ROLLBACK_HOOK"; do
  [[ "$hook" = /* && -x "$hook" ]] || die "Hook must be absolute and executable: $hook"
done
[[ -z "$BUILD_HOOK" || ( "$BUILD_HOOK" = /* && -x "$BUILD_HOOK" ) ]] || die 'Invalid BUILD_HOOK'
[[ -z "$CI_GATE_HOOK" || ( "$CI_GATE_HOOK" = /* && -x "$CI_GATE_HOOK" ) ]] || die 'Invalid CI_GATE_HOOK'

mkdir -p "$DEPLOY_ROOT"/{git,releases,state}
exec 9>"$DEPLOY_ROOT/state/deploy.lock"
flock -n 9 || exit 0
pending="$DEPLOY_ROOT/state/pending"
current="$DEPLOY_ROOT/current"
if (( ! reconcile )); then
  [[ ! -e "$pending" ]] || die "Unresolved deployment journal at $pending; reconcile current/release metadata before retry"
fi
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

# Explicit operator recovery only: the previous generation must already be active.
if (( reconcile )); then
  [[ -f "$pending" && ! -L "$pending" ]] || die 'Missing or invalid deployment journal'
  mapfile -t entries < "$pending"
  [[ ${#entries[@]} == 2 && ${entries[0]} == previous=* && ${entries[1]} == candidate=* ]] || die 'Invalid journal format'
  previous="${entries[0]#previous=}"
  candidate="${entries[1]#candidate=}"
  for target in "$previous" "$candidate"; do
    [[ -n "$target" && "$(dirname "$target")" == "$DEPLOY_ROOT/releases" && -d "$target" && ! -L "$target" && "$(readlink -f "$target")" == "$target" ]] || die 'Invalid journal release path'
  done
  [[ "$previous" != "$candidate" && "$(readlink -f "$current")" == "$previous" && -f "$previous/.deployed" && -f "$candidate/.failed" ]] || die 'Journal does not describe a failed candidate with previous release active'
  [[ "$(cat "$previous/.deployed")" =~ ^[0-9a-f]{40,64}$ ]] || die 'Invalid previous SHA'
  "$ROLLBACK_HOOK" "$previous" "$candidate"
  mv -- "$pending" "$(mktemp "$DEPLOY_ROOT/state/reconciled.XXXXXX")"
  log 'Journal reconciled after successful rollback smoke; no database changes performed.'
  exit 0
fi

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
export PROJECT_GIT_DIR="$DEPLOY_ROOT/git/project.git"
PROJECT_SHA="$(fetch_head "$PROJECT_REPO" "$PROJECT_GIT_DIR")" || die 'Project fetch failed'
export PROJECT_SHA
if [[ -f "$current/.deployed" ]]; then
  old_sha="$(cat "$current/.deployed")"
  [[ "$old_sha" =~ ^[0-9a-f]{40,64}$ ]] || die 'Invalid previous monorepo SHA state'
  git -C "$PROJECT_GIT_DIR" merge-base --is-ancestor "$old_sha" "$PROJECT_SHA" || die 'New main is not descended from deployed SHA'
  if (( ! force )) && [[ "$old_sha" == "$PROJECT_SHA" ]]; then exit 0; fi
fi
if [[ -n "$CI_GATE_HOOK" ]]; then "$CI_GATE_HOOK" "$PROJECT_SHA"; fi
previous=""
[[ ! -L "$current" ]] || previous="$(readlink -f "$current")"
export PREVIOUS_RELEASE="$previous"
release="$(mktemp -d "$DEPLOY_ROOT/releases/$(date -u +%Y%m%dT%H%M%SZ)-${PROJECT_SHA:0:12}-XXXXXX")"
chmod 2750 "$release"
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
log "Building $RELEASE_ID ($PROJECT_SHA)"
# Export both application trees from exactly the same Git commit.
git -C "$PROJECT_GIT_DIR" archive "$PROJECT_SHA" backend frontend deploy release | tar -x -C "$release"
[[ -f "$release/backend/VERSION" ]] || die 'Missing Backend VERSION'
VERSION="$(cat "$release/backend/VERSION")"
export VERSION
notes_args=(--version "$VERSION" --build-id "$RELEASE_ID"
  --repo "$PROJECT_GIT_DIR" --to "$PROJECT_SHA" --output "$release/release-notes")
if [[ -n "$previous" ]]; then
  notes_args+=(--from "$(cat "$previous/.deployed")")
else
  # First deployment skips only the documented pre-implementation history.
  baseline="$(git -C "$PROJECT_GIT_DIR" show "$PROJECT_SHA:release/CHANGELOG_BASE")" || die 'Missing first-release changelog baseline'
  [[ "$baseline" =~ ^[0-9a-f]{40,64}$ ]] || die 'Invalid first-release changelog baseline'
  notes_args+=(--from "$baseline")
fi
python3 "$release/release/generate-changelog.py" "${notes_args[@]}"
"${BUILD_HOOK:-$release/deploy/build-release.sh}" "$release"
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
printf '%s\n' "$PROJECT_SHA" > "$release/.deployed"
rm -f -- "$pending"
journal=0
log "Deployed $RELEASE_ID successfully"
