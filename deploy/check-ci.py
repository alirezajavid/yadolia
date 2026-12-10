#!/usr/bin/env python3
"""Fail closed unless required GitHub Actions succeeded for this exact commit."""
import json
import re
import subprocess
import sys

REQUIRED = {"Backend checks", "Frontend checks"}

def verify(runs, sha):
    latest = {}
    for run in runs:
        if run.get("head_sha") != sha or run.get("event") != "push":
            continue
        name = run.get("name")
        if name in REQUIRED and (name not in latest or run.get("id", 0) > latest[name].get("id", 0)):
            latest[name] = run
    return all(name in latest and latest[name].get("status") == "completed" and latest[name].get("conclusion") == "success" for name in REQUIRED)

def main():
    repo, sha = sys.argv[1:]
    if not re.fullmatch(r"[a-zA-Z0-9_.-]+/[a-zA-Z0-9_.-]+", repo) or not re.fullmatch(r"[0-9a-f]{40}", sha):
        raise SystemExit("Invalid repository or SHA")
    result = subprocess.run(["gh", "api", f"repos/{repo}/actions/runs?head_sha={sha}&event=push&per_page=100"], capture_output=True, check=True, timeout=30)
    if not verify(json.loads(result.stdout)["workflow_runs"], sha):
        raise SystemExit("Required GitHub CI not successful for this commit; retry after CI")
    print("Required GitHub CI verified.")

if __name__ == "__main__":
    main()
