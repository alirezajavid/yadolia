#!/usr/bin/env python3
"""Build per-role nonsecret runtime config, preserve hash-named assets across releases."""
import json
import os
import shutil
import sys
from pathlib import Path
from urllib.parse import urlsplit

ROLES = {"admin":"spa", "manager":"pwa", "teacher":"pwa", "student":"pwa", "parent":"spa", "public":"spa"}

def origin(value):
    p = urlsplit(value)
    if p.scheme != "https" or not p.hostname or p.username or p.password or p.port or p.path not in ("", "/") or p.query or p.fragment:
        raise ValueError("Invalid production HTTPS origin")
    return f"https://{p.hostname}"

def prepare(candidate, deploy_root, origins, deploy_public=True):
    roles = {r: mode for r, mode in ROLES.items() if deploy_public or r != "public"}
    all_origins = [origin(origins[r]) for r in [*roles, "api"]]
    if len(set(all_origins)) != len(roles) + 1:
        raise ValueError("Origins must be distinct")
    api = origin(origins["api"]) + "/api/v1"
    for role, mode in roles.items():
        dist = candidate / "frontend/apps" / role / "dist" / mode
        if not (dist / "index.html").is_file() or not (dist / "release.json").is_file():
            raise ValueError(f"Missing build: {role}")
        cfg = {"schemaVersion": 1, "role": role, "appOrigin": origin(origins[role]), "apiBaseUrl": api}
        (dist / "runtime-config.json").write_text(json.dumps(cfg, ensure_ascii=False) + "\n")
        preserve(dist / "assets", deploy_root / "shared/assets" / role)
        if mode == "pwa":
            workbox = deploy_root / "shared/workbox" / role
            workbox.mkdir(parents=True, exist_ok=True)
            for src in dist.glob("workbox-*.js"):
                preserve_file(src, workbox / src.name)

def preserve_file(src, out):
    if src.is_symlink() or out.is_symlink():
        raise ValueError("Unexpected symlink in assets")
    data = src.read_bytes()
    if src.suffix.lower() == ".png" and not data.startswith(b"\x89PNG\r\n\x1a\n"):
        raise ValueError(f"Invalid PNG asset: {src.name}")
    if out.exists():
        if out.read_bytes() != data:
            raise ValueError(f"Asset name collision: {src.name}")
        return
    out.parent.mkdir(parents=True, exist_ok=True)
    temporary = out.with_name(out.name + ".tmp")
    temporary.write_bytes(data)
    os.chmod(temporary, 0o640)
    os.replace(temporary, out)

def preserve(source, destination):
    destination.mkdir(parents=True, exist_ok=True)
    for src in source.rglob("*"):
        if src.is_symlink():
            raise ValueError("Unexpected symlink in assets")
        if src.is_file():
            preserve_file(src, destination / src.relative_to(source))

if __name__ == "__main__":
    prepare(Path(sys.argv[1]), Path(os.environ["DEPLOY_ROOT"]), {r:os.environ[r.upper()+"_URL"] for r in [*ROLES,"api"]}, os.environ.get("DEPLOY_PUBLIC", "true") != "false")
