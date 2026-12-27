#!/usr/bin/env bash
# Packs the committed code and freshly built page styles into one file to copy to the server.
# Run where Node 20 or newer is installed (Git Bash on Windows works):  bash deploy/make-release.sh
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
out=${1:-$root/safelab-release.tar.gz}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

# Windows git may otherwise pack CRLF line endings, which break the server scripts.
git -C "$root" -c core.autocrlf=false archive HEAD backend deploy | tar -x -C "$work"
(cd "$work/backend" && npm ci --no-audit --no-fund && npm run build)
rm -rf "$work/backend/node_modules"
git -C "$root" rev-parse HEAD > "$work/backend/RELEASE"
tar -czf "$out" -C "$work" backend deploy
echo "Release ready: $out"
