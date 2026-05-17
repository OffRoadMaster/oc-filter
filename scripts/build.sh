#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIST_DIR="$ROOT_DIR/dist"
ARCHIVE="$DIST_DIR/oc_filter.ocmod.zip"

mkdir -p "$DIST_DIR"
rm -f "$ARCHIVE"

cd "$ROOT_DIR"
zip -r "$ARCHIVE" install.json admin catalog README.md -x '*/.DS_Store'

echo "Created $ARCHIVE"
