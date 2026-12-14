#!/usr/bin/env bash
# Runs against temporary local repositories and mock host hooks; no network or production.
set -Eeuo pipefail
here="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
export HOOK_LOG="$tmp/hook.log"
export FAIL_HOOK=""
git init -q -b main "$tmp/project"
mkdir -p "$tmp/project"/{backend,frontend,release,deploy}
cp "$here/../release/generate-changelog.py" "$tmp/project/release/"
printf "{}\n" > "$tmp/project/release/reviewed-trailer-corrections.json"
cp "$here/build-release.sh" "$tmp/project/deploy/"
printf "0.1.0\n" > "$tmp/project/backend/VERSION"
printf "frontend fixture\n" > "$tmp/project/frontend/README.md"
git -C "$tmp/project" add backend frontend deploy release
git -C "$tmp/project" -c user.name=Test -c user.email=test@example.invalid commit -qm "chore: initial"
git -C "$tmp/project" rev-parse HEAD > "$tmp/project/release/CHANGELOG_BASE"
git -C "$tmp/project" add release/CHANGELOG_BASE
git -C "$tmp/project" -c user.name=Test -c user.email=test@example.invalid commit -qm "chore: release baseline"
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
PROJECT_REPO=$tmp/project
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
assert test -f "$current/backend/VERSION"
assert test -f "$current/frontend/README.md"
assert test -f "$current/deploy/build-release.sh"
assert test -f "$current/release/generate-changelog.py"
assert test "$(wc -l < "$HOOK_LOG")" -eq 5
run
assert test "$(readlink -f "$current")" = "$first"
assert test "$(wc -l < "$HOOK_LOG")" -eq 5
git -C "$tmp/project" -c user.name=Test -c user.email=test@example.invalid commit --allow-empty -qm "fix: report" -m $'Changelog-fa: اصلاح گزارش کلاس\nChangelog-audience: teacher,manager'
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
assert grep -q "$(git -C "$tmp/project" rev-parse HEAD)" "$current/.deployed"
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
# Explicit recovery preserves journal on failure, then archives it after a successful rollback.
candidate="$tmp/install/releases/failed-candidate"
mkdir "$candidate"
printf '1\n' > "$candidate/.failed"
printf 'previous=%s\ncandidate=%s\n' "$(readlink -f "$current")" "$candidate" > "$tmp/install/state/pending"
export FAIL_HOOK=rollback
if run --reconcile; then echo 'Expected recovery failure' >&2; exit 1; fi
assert test -f "$tmp/install/state/pending"
export FAIL_HOOK=""
run --reconcile
assert test ! -f "$tmp/install/state/pending"
assert test "$(find "$tmp/install/state" -name 'reconciled.*' | wc -l)" -eq 1
echo 'PASS: initial deploy, no-op, build failure, smoke/publish rollback, retry, lock, force, crash guard'
