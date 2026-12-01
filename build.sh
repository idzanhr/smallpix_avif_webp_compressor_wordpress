#!/usr/bin/env bash
# Build an installable plugin zip in dist/.
set -euo pipefail
cd "$(dirname "$0")"
mkdir -p dist
rm -f dist/small-images-compressor-modernizer.zip
zip -rq dist/small-images-compressor-modernizer.zip small-images-compressor-modernizer -x '*.DS_Store'
echo "dist/small-images-compressor-modernizer.zip"
