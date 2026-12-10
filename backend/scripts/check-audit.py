"""Fail closed on Composer audit except two verified malformed Laravel ranges.

Official GitHub advisories describe bounded version ranges, while the
Composer feed on 2026-12-10 reported an OR-separated unbounded range.
Do not ignore the IDs for a vulnerable or unknown framework version.
"""
import json
import re
import subprocess
import sys
from pathlib import Path

KNOWN = {
    "PKSA-4hy6-m98j-dz9f": "https://github.com/laravel/framework/security/advisories/GHSA-5wcm-3v2w-8362",
    "PKSA-8qx3-n5y5-vvnd": "https://github.com/laravel/framework/security/advisories/GHSA-78fx-h6xr-vch4",
}

def verify(lock, report, exit_code):
    if not isinstance(report, dict) or "advisories" not in report or "abandoned" not in report:
        return False
    if report["abandoned"]:
        return False
    packages = lock.get("packages", [])
    version = next((p["version"] for p in packages if p["name"] == "laravel/framework"), "")
    match = re.fullmatch(r"v?(\d+)\.(\d+)\.(\d+)", version)
    safe = match and tuple(map(int, match.groups())) >= (13, 27, 0) and int(match.group(1)) == 13
    advisories = report["advisories"]
    if not advisories:
        return exit_code == 0
    if exit_code != 1 or not safe or not isinstance(advisories, dict):
        return False
    for package, rows in advisories.items():
        if package != "laravel/framework" or not rows:
            return False
        for row in rows:
            advisory = row.get("advisoryId")
            if advisory not in KNOWN or row.get("link") != KNOWN[advisory]:
                return False
            print(f"Verified out-of-range advisory: {advisory}; locked {version}; {KNOWN[advisory]}")
    return True

def self_test():
    report = {"advisories":{"laravel/framework":[{"advisoryId": key,"link":url} for key,url in KNOWN.items()]},"abandoned":[]}
    lock = lambda v: {"packages":[{"name":"laravel/framework","version":v}]}
    assert verify(lock("v13.46.0"), report, 1)
    assert not verify(lock("v13.26.9"), report, 1)
    assert not verify(lock("v14.0.0"), report, 1)
    assert not verify(lock("v13.46.0"), {**report,"abandoned":{"old":"new"}}, 3)
    assert not verify(lock("v13.46.0"), {**report,"advisories":{"other":[{"advisoryId":"unknown"}]}}, 1)
    assert not verify(lock("v13.46.0"), {"advisories":[],"abandoned":[]}, 1)
    assert verify(lock("v13.46.0"), {"advisories":[],"abandoned":[]}, 0)

if __name__ == "__main__":
    if "--self-test" in sys.argv:
        self_test()
        sys.exit(0)
    root = Path(__file__).resolve().parents[1]
    result = subprocess.run(["composer","audit","--locked","--format=json"], cwd=root, capture_output=True, text=True, timeout=120)
    print(result.stdout)
    print(result.stderr, file=sys.stderr)
    try:
        ok = verify(json.loads((root/"composer.lock").read_text()), json.loads(result.stdout), result.returncode)
    except (ValueError, KeyError, TypeError):
        ok = False
    sys.exit(0 if ok else 1)
