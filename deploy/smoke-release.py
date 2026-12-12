#!/usr/bin/env python3
"""Check real HTTPS endpoints, version, runtime identity and no unauthenticated access."""
import json
import os
import sys
import urllib.request
import urllib.error
from pathlib import Path
ROLES = {"admin":"spa", "manager":"pwa", "teacher":"pwa", "student":"pwa", "parent":"spa", "public":"spa"}

def request(url, headers=None, status=200):
    req = urllib.request.Request(url, headers=headers or {})
    try:
        with urllib.request.urlopen(req, timeout=15) as result:
            if result.status != status or result.url != url:
                raise ValueError("Unexpected HTTP status or redirect")
            return result.read(1024*1024), result.headers
    except urllib.error.HTTPError as error:
        if error.code == status:
            return error.read(1024*1024), error.headers
        raise

def main():
    candidate = Path(sys.argv[1])
    api = os.environ["API_URL"].rstrip("/") + "/api/v1"
    version = (candidate / "backend/VERSION").read_text().strip()
    body, _ = request(api + "/health")
    result = json.loads(body)
    if result.get("status") != "ok" or result.get("version") != version:
        raise ValueError("API version mismatch")
    deploy_public = os.environ.get("DEPLOY_PUBLIC", "true") != "false"
    for role, mode in ROLES.items():
        if role == "public" and not deploy_public:
            continue
        origin = os.environ[role.upper()+"_URL"].rstrip("/")
        body, _ = request(origin + "/")
        if b"<html" not in body.lower():
            raise ValueError(f"{role}: HTML missing")
        body, headers = request(origin + "/runtime-config.json")
        expected = {"schemaVersion":1,"role":role,"appOrigin":origin,"apiBaseUrl":api}
        if json.loads(body) != expected or "no-store" not in headers.get("Cache-Control", ""):
            raise ValueError(f"{role}: runtime config mismatch or cacheable")
        if mode == "pwa":
            request(origin + "/manifest.json")
            request(origin + "/sw.js")
        if role != "public":
            _, headers = request(api + "/" + role + "/me", {"Origin":origin, "Accept":"application/json"}, status=401)
            if headers.get("Access-Control-Allow-Origin") != origin or "no-store" not in headers.get("Cache-Control",""):
                raise ValueError(f"{role}: CORS or private caching mismatch")
    request(api + "/admin/me", {"Origin":"https://invalid.invalid","Accept":"application/json"}, status=403)
    print("HTTPS smoke successful for API and " + ("all six apps." if deploy_public else "five role apps (public disabled)."))

if __name__ == "__main__":
    main()
