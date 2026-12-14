#!/usr/bin/env python3
"""Build a public Persian changelog from explicitly curated Git commit trailers."""
from __future__ import annotations

import argparse
import json
import re
import subprocess
import sys
from pathlib import Path

ROLES = ("admin", "manager", "teacher", "student", "parent", "public")
KINDS = {"feat": "feature", "fix": "fix", "perf": "improvement", "security": "security"}
LABELS = {"feature": "امکانات جدید", "fix": "رفع اشکال", "improvement": "بهبودها", "security": "امنیت", "breaking": "تغییرات ناسازگار", "other": "سایر تغییرات"}
SEMVER = re.compile(r"(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?(?:\+([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?\Z", re.ASCII)
CONVENTIONAL = re.compile(r"^([a-z]+)(?:\([^\n()]+\))?(!)?: ")
PERSIAN = re.compile(r"[\u0600-\u06ff]")
UNSAFE = re.compile(r"https?://|www\.|[\w.+-]+@[\w.-]+\.[a-zA-Z]{2,}|(?:password|bearer|api[_-]?key|secret|token)\s*[:=]", re.I)


def git(repo: Path, *args: str, stdin: str | None = None) -> str:
    return subprocess.run(
        ["git", "-C", str(repo), *args], input=stdin, check=True,
        text=True, encoding="utf-8", stdout=subprocess.PIPE, stderr=subprocess.PIPE,
    ).stdout.strip()


def resolve(repo: Path, ref: str) -> str:
    return git(repo, "rev-parse", "--verify", "--end-of-options", ref + "^{commit}")


def text_field(value: str, label: str, limit: int, sha: str) -> str:
    if not value or len(value) > limit or "\n" in value or not PERSIAN.search(value):
        raise ValueError(f"{sha}: invalid {label} (single Persian line, max {limit})")
    if UNSAFE.search(value) or any(c in value for c in "<>`"):
        raise ValueError(f"{sha}: unsafe public changelog field {label}")
    if any(ord(c) < 32 or ord(c) == 127 for c in value):
        raise ValueError(f"{sha}: invalid control character in {label}")
    return value


def reviewed_corrections() -> dict:
    # Historical, explicitly reviewed corrections keyed by immutable full SHA.
    # No wildcard or fallback for unreviewed commits.
    path = Path(__file__).with_name("reviewed-trailer-corrections.json")
    return json.loads(path.read_text(encoding="utf-8"))


def parse_note(repo: Path, sha: str) -> dict | None:
    message = git(repo, "show", "-s", "--format=%B", sha)
    subject = message.splitlines()[0] if message else ""
    match = CONVENTIONAL.match(subject)
    kind = match.group(1) if match else ""
    parsed = git(repo, "interpret-trailers", "--parse", stdin=message + "\n")
    trailers: dict[str, str] = {}
    for line in parsed.splitlines():
        key, sep, value = line.partition(":")
        if not sep:
            continue
        key = key.strip().lower()
        if key.startswith("changelog-"):
            if key in trailers:
                raise ValueError(f"{sha}: duplicate {key}")
            trailers[key] = value.strip()
    correction = reviewed_corrections().get(sha)
    if correction is not None:
        if not isinstance(correction, dict) or not set(correction).issubset(
            {"changelog-fa", "changelog-description-fa", "changelog-audience"}
        ) or not all(isinstance(value, str) for value in correction.values()):
            raise ValueError(f"{sha}: invalid reviewed changelog correction")
        trailers = correction
    breaking = bool(match and match.group(2)) or bool(re.search(r"^BREAKING[ -]CHANGE:", message, re.M))
    required = kind in KINDS or breaking
    audience = trailers.get("changelog-audience", "")
    if audience == "internal":
        if breaking or "changelog-fa" in trailers or "changelog-description-fa" in trailers:
            raise ValueError(f"{sha}: invalid internal changelog declaration")
        return None
    if not trailers:
        if required:
            raise ValueError(f"{sha}: missing reviewed Persian changelog trailers for {kind or 'breaking'}")
        return None
    title = text_field(trailers.get("changelog-fa", ""), "Changelog-fa", 120, sha)
    description = trailers.get("changelog-description-fa", "")
    if description:
        description = text_field(description, "Changelog-description-fa", 320, sha)
    if audience == "all":
        roles = list(ROLES)
    else:
        selected = [r.strip() for r in audience.split(",")]
        if not selected or len(set(selected)) != len(selected) or not set(selected).issubset(ROLES):
            raise ValueError(f"{sha}: invalid Changelog-audience")
        roles = [role for role in ROLES if role in selected]
    if breaking and audience != "all":
        raise ValueError(f"{sha}: breaking change requires audience all")
    return {"type": "breaking" if breaking else KINDS.get(kind, "other"),
            "audience": roles, "title": title, "description": description}


def collect(repo: Path, previous: str | None, target: str) -> tuple[str, str | None, list[dict]]:
    head = resolve(repo, target)
    base = resolve(repo, previous) if previous else None
    if base:
        check = subprocess.run(["git", "-C", str(repo), "merge-base", "--is-ancestor", base, head])
        if check.returncode:
            raise ValueError(f"{repo}: previous SHA is not an ancestor of target")
    rev = f"{base}..{head}" if base else head
    # Merge commits are included: squash commits can carry approved trailers;
    # equivalent notes are deduplicated across commits.
    shas = git(repo, "rev-list", "--reverse", "--topo-order", rev).splitlines()
    notes = []
    for sha in shas:
        note = parse_note(repo, sha)
        if note is not None:
            notes.append(note)
    return head, base, notes


def generate(args: argparse.Namespace) -> dict:
    match = SEMVER.fullmatch(args.version)
    if not match or (match.group(4) and any(x.isdigit() and len(x) > 1 and x.startswith("0") for x in match.group(4).split("."))):
        raise ValueError("version must be valid SemVer (e.g. 0.1.0)")
    head, prior, items = collect(args.repo, args.from_ref, args.to)
    sources = {"project": {"from": prior, "to": head}}
    notes: list[dict] = []
    seen = set()
    for item in items:
        key = (item["type"], tuple(item["audience"]), item["title"], item["description"])
        if key not in seen:
            notes.append(item)
            seen.add(key)
    if not re.fullmatch(r"[a-zA-Z0-9._-]{1,128}", args.build_id):
        raise ValueError("invalid build ID")
    return {"schemaVersion": 1, "productVersion": args.version, "buildId": args.build_id, "sources": sources,
            "releaseNotes": notes, "apps": {role: [n for n in notes if role in n["audience"]] for role in ROLES}}


def markdown(data: dict) -> str:
    lines = ["# تغییرات نسخه " + data["productVersion"], ""]
    for kind, label in LABELS.items():
        items = [n for n in data["releaseNotes"] if n["type"] == kind]
        if not items:
            continue
        lines += ["## " + label, ""]
        for n in items:
            lines.append("- " + n["title"] + (" — " + n["description"] if n["description"] else ""))
        lines.append("")
    if not data["releaseNotes"]:
        lines += ["- این نسخه تغییر قابل نمایش برای کاربر ندارد.", ""]
    return "\n".join(lines)


def main() -> int:
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--version", required=True)
    p.add_argument("--build-id", required=True)
    p.add_argument("--repo", required=True, type=Path)
    p.add_argument("--from", dest="from_ref", help="previous deployed SHA or first release baseline")
    p.add_argument("--to", required=True, help="exact target SHA or ref")
    p.add_argument("--output", required=True, type=Path, help="new candidate output directory (not live)")
    args = p.parse_args()
    try:
        # Validate/collect before creating anything; output is candidate, never active release metadata.
        data = generate(args)
        args.output.mkdir(parents=True, exist_ok=False)
        (args.output / "changelog.fa.json").write_text(json.dumps(data, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
        (args.output / "CHANGELOG.fa.md").write_text(markdown(data), encoding="utf-8")
    except (ValueError, OSError, subprocess.CalledProcessError) as exc:
        # Do not log raw commit text or Git stderr (may include private data).
        print(f"Changelog generation failed: {exc if isinstance(exc, ValueError) else type(exc).__name__}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
