#!/usr/bin/env bash
# Runs against temporary local repositories and mock host hooks; no network or production.
set -Eeuo pipefail
here="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
export HOOK_LOG="$tmp/hook.log"
export FAIL_HOOK=""
for repo in backend frontend; do
  git init -q -b main "$tmp/$repo"
  printf "0.1.0\n" > "$tmp/$repo/VERSION"
  git -C "$tmp/$repo" add VERSION
  git -C "$tmp/$repo" -c user.name=Test -c user.email=test@example.invalid commit -qm "chore: initial"
done
mkdir "$tmp/hooks"
for hook in build prepare reload smoke publish rollback; do
  cat > "$tmp/hooks/$hook" <<'HOOK'
#!/usr/bin/env bash
set -eu
name="${0##*/}"
printf '%s\n' "$name" >> "$HOOK_LOG"
[[ "$FAIL_HOOK" != "$name" ]]
HOOK
  chmod +x "$tmp/hooks/$hook"
done
cat > "$tmp/config" <<CONF
DEPLOY_ROOT=$tmp/install
BACKEND_REPO=$tmp/backend
FRONTEND_REPO=$tmp/frontend
BASE_DOMAIN=test.example
BUILD_HOOK=$tmp/hooks/build
PREPARE_HOOK=$tmp/hooks/prepare
RELOAD_HOOK=$tmp/hooks/reload
SMOKE_HOOK=$tmp/hooks/smoke
PUBLISH_HOOK=$tmp/hooks/publish
ROLLBACK_HOOK=$tmp/hooks/rollback
CONF
export DEPLOY_CONFIG="$tmp/config"
run() { bash "$here/deploy.sh" "$@"; }
expect_fail() { if run; then echo 'Expected failure' >&2; exit 1; fi; }
assert() { "$@" || { echo "Assertion failed: $*" >&2; exit 1; }; }
current="$tmp/install/current"
run
first="$(readlink -f "$current")"
assert test -f "$current/.deployed"
assert test -s "$current/release-notes/changelog.fa.json"
assert test "$(wc -l < "$HOOK_LOG")" -eq 5
run
assert test "$(readlink -f "$current")" = "$first"
assert test "$(wc -l < "$HOOK_LOG")" -eq 5
git -C "$tmp/frontend" -c user.name=Test -c user.email=test@example.invalid commit --allow-empty -qm "fix: report" -m $'Changelog-fa: اصلاح گزارش کلاس\nChangelog-audience: teacher,manager'
export FAIL_HOOK=build
expect_fail
assert test "$(readlink -f "$current")" = "$first"
assert test ! -f "$tmp/install/state/pending"
export FAIL_HOOK=smoke
expect_fail
assert test "$(readlink -f "$current")" = "$first"
assert test "$(tail -1 "$HOOK_LOG")" = rollback
assert test ! -f "$tmp/install/state/pending"
export FAIL_HOOK=publish
expect_fail
assert test "$(readlink -f "$current")" = "$first"
assert test "$(tail -1 "$HOOK_LOG")" = rollback
export FAIL_HOOK=""
run
second="$(readlink -f "$current")"
assert test "$first" != "$second"
assert grep -q "$(git -C "$tmp/frontend" rev-parse HEAD)" "$current/.deployed"
assert grep -q "اصلاح گزارش کلاس" "$current/release-notes/changelog.fa.json"
# Lock must prevent overlapping build, even with force.
before="$(wc -l < "$HOOK_LOG")"
( flock -x 8; run --force ) 8>"$tmp/install/state/deploy.lock"
assert test "$(wc -l < "$HOOK_LOG")" = "$before"
run --force
assert test "$(readlink -f "$current")" != "$second"
# Simulate a crash during activation: journal blocks automatic changes.
touch "$tmp/install/state/pending"
expect_fail
assert test -f "$tmp/install/state/pending"
echo 'PASS: initial deploy, no-op, build failure, smoke/publish rollback, retry, lock, force, crash guard'
