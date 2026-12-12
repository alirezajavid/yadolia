#!/usr/bin/env bash

set -Eeuo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
MANIFEST_PATH="$ROOT_DIR/docs/book/manifest.json"
JOBS="${BOOK_DOWNLOAD_JOBS:-8}"
MAX_TIME="${BOOK_DOWNLOAD_MAX_TIME:-180}"
RETRIES="${BOOK_DOWNLOAD_RETRIES:-3}"
DRY_RUN=0

usage() {
    cat <<'HELP'
Usage: scripts/download-school-books.sh [options]

Download missing official school-book PDFs listed in docs/book/manifest.json.

Options:
  --manifest PATH  Use another manifest file.
  --jobs N         Number of concurrent downloads (default: 8).
  --max-time SEC   Maximum time per curl attempt (default: 180).
  --retries N      Curl retry count (default: 3).
  --dry-run        Print the number of missing files without downloading.
  -h, --help       Show this help.

Environment equivalents: BOOK_DOWNLOAD_JOBS, BOOK_DOWNLOAD_MAX_TIME,
BOOK_DOWNLOAD_RETRIES.
HELP
}

while (($# > 0)); do
    case "$1" in
        --manifest)
            MANIFEST_PATH="$2"
            shift 2
            ;;
        --jobs)
            JOBS="$2"
            shift 2
            ;;
        --max-time)
            MAX_TIME="$2"
            shift 2
            ;;
        --retries)
            RETRIES="$2"
            shift 2
            ;;
        --dry-run)
            DRY_RUN=1
            shift
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        *)
            printf 'Unknown option: %s\n\n' "$1" >&2
            usage >&2
            exit 2
            ;;
    esac
done

if ! command -v curl >/dev/null 2>&1; then
    printf 'curl is required.\n' >&2
    exit 1
fi
if ! command -v python3 >/dev/null 2>&1; then
    printf 'python3 is required.\n' >&2
    exit 1
fi
if [[ ! -f "$MANIFEST_PATH" ]]; then
    printf 'Manifest not found: %s\n' "$MANIFEST_PATH" >&2
    exit 1
fi

if ! [[ "$JOBS" =~ ^[1-9][0-9]*$ && "$MAX_TIME" =~ ^[1-9][0-9]*$ && "$RETRIES" =~ ^[0-9]+$ ]]; then
    printf 'jobs, max-time and retries must be non-negative integers; jobs and max-time must be greater than zero.\n' >&2
    exit 2
fi

PLAN_PATH="$(mktemp "${TMPDIR:-/tmp}/yadolia-school-books.XXXXXX.tsv")"
ERROR_PATH="${MANIFEST_PATH}.download-errors.log"
trap 'rm -f "$PLAN_PATH"' EXIT

python3 - "$MANIFEST_PATH" "$ROOT_DIR" "$PLAN_PATH" <<'PY'
import json
import sys
from pathlib import Path

manifest_path, root_dir, plan_path = map(Path, sys.argv[1:])
manifest = json.loads(manifest_path.read_text(encoding='utf-8'))
records = manifest.get('records', manifest) if isinstance(manifest, dict) else manifest

with plan_path.open('w', encoding='utf-8') as plan:
    seen = set()
    for record in records:
        for book in record.get('files', []):
            source_url = book.get('source_url')
            local_path = book.get('local_path')
            if not source_url or not local_path or source_url in seen:
                continue
            seen.add(source_url)
            destination = (root_dir / local_path).resolve()
            plan.write(f'{source_url}\t{destination}\n')
PY

missing_count="$(while IFS=$'\t' read -r _ destination; do
    if [[ ! -s "$destination" ]] || [[ "$(head -c 4 "$destination" 2>/dev/null || true)" != '%PDF' ]]; then
        printf '1\n'
    fi
done < "$PLAN_PATH" | wc -l)"

if ((DRY_RUN)); then
    printf 'Missing PDF files: %s\n' "$missing_count"
    exit 0
fi

: > "$ERROR_PATH"
export BOOK_DOWNLOAD_ERROR_PATH="$ERROR_PATH"
export BOOK_DOWNLOAD_MAX_TIME="$MAX_TIME"
export BOOK_DOWNLOAD_RETRIES="$RETRIES"

download_one() {
    local source_url="$1"
    local destination="$2"
    local temporary="${destination}.part"

    if [[ -s "$destination" ]] && [[ "$(head -c 4 "$destination" 2>/dev/null || true)" == '%PDF' ]]; then
        return 0
    fi

    mkdir -p "$(dirname "$destination")"
    if [[ -s "$temporary" ]] && [[ "$(head -c 4 "$temporary" 2>/dev/null || true)" != '%PDF' ]]; then
        rm -f "$temporary"
    fi

    if curl --http1.1 -fL -C - \
        --retry "$BOOK_DOWNLOAD_RETRIES" \
        --retry-all-errors \
        --retry-delay 2 \
        --connect-timeout 20 \
        --max-time "$BOOK_DOWNLOAD_MAX_TIME" \
        -sS "$source_url" -o "$temporary" \
        && [[ "$(head -c 4 "$temporary" 2>/dev/null || true)" == '%PDF' ]]; then
        mv -f "$temporary" "$destination"
        return 0
    fi

    printf '%s\n' "$source_url" >> "$BOOK_DOWNLOAD_ERROR_PATH"
    return 1
}

export -f download_one

while IFS=$'\t' read -r source_url destination; do
    printf '%s\0%s\0' "$source_url" "$destination"
done < "$PLAN_PATH" | xargs -0 -r -P "$JOBS" -n 2 bash -c 'download_one "$1" "$2"' _ || true

python3 - "$MANIFEST_PATH" "$ROOT_DIR" <<'PY'
import json
import os
import shutil
import sys
from pathlib import Path

manifest_path, root_dir = map(Path, sys.argv[1:])
manifest = json.loads(manifest_path.read_text(encoding='utf-8'))
records = manifest.get('records', manifest) if isinstance(manifest, dict) else manifest

def valid_pdf(path: Path) -> bool:
    try:
        with path.open('rb') as stream:
            return stream.read(4) == b'%PDF'
    except OSError:
        return False

for record in records:
    for book in record.get('files', []):
        local_path = book.get('local_path')
        if not local_path:
            book['downloaded'] = False
            book['bytes'] = 0
            continue

        canonical = root_dir / local_path
        downloaded = valid_pdf(canonical)
        if downloaded:
            for sibling_path in book.get('local_paths', [local_path]):
                sibling = root_dir / sibling_path
                sibling.parent.mkdir(parents=True, exist_ok=True)
                if sibling == canonical or sibling.exists():
                    continue
                try:
                    os.link(canonical, sibling)
                except OSError:
                    shutil.copy2(canonical, sibling)

        book['downloaded'] = downloaded
        book['bytes'] = canonical.stat().st_size if downloaded else 0

temporary = manifest_path.with_suffix('.json.tmp')
temporary.write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
os.replace(temporary, manifest_path)
PY

printf 'Download pass complete. Missing before pass: %s; errors: %s\n' \
    "$missing_count" "$(wc -l < "$ERROR_PATH")"
