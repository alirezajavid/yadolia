#!/usr/bin/env python3
"""Materialize only role-visible release notes in each immutable candidate build."""
import json
import re
import sys
from pathlib import Path

ROLES = {"admin", "manager", "teacher", "student", "parent", "public"}

def write(source: Path, role: str, destination: Path) -> None:
    data = json.loads(source.read_text())
    if role not in ROLES or data.get("schemaVersion") != 1:
        raise ValueError("Invalid release metadata")
    version, build = data["productVersion"], data["buildId"]
    if not isinstance(version, str) or not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+(?:[-+][A-Za-z0-9.+-]+)?", version):
        raise ValueError("Invalid release version")
    if not isinstance(build, str) or not re.fullmatch(r"[A-Za-z0-9._-]{1,128}", build):
        raise ValueError("Invalid build identifier")
    notes = []
    for item in data["apps"][role]:
        if role not in item["audience"] or not isinstance(item["title"], str) or not isinstance(item["description"], str):
            raise ValueError("Invalid app notes")
        notes.append({"title": item["title"], "description": item["description"]})
    destination.write_text(json.dumps({"schemaVersion": 1, "role": role, "version": version, "buildId": build, "notes": notes}, ensure_ascii=False) + "\n")

if __name__ == "__main__":
    if len(sys.argv) != 4:
        raise SystemExit("usage: write-app-release.py NOTES ROLE DESTINATION")
    write(Path(sys.argv[1]), sys.argv[2], Path(sys.argv[3]))
