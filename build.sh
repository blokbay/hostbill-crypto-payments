#!/bin/sh
# Builds dist/blokbay-hostbill-<version>.zip: the "includes" folder to upload to the HostBill root (it adds
# includes/modules/Payment/blokbay/), plus README and LICENSE. Same bytes at every run (fixed dates, sorted file list).
set -e
cd "$(dirname "$0")"
VERSION=$(sed -n "s/.*const VER = '\([0-9.]*\)'.*/\1/p" includes/modules/Payment/blokbay/class.blokbay.php)
mkdir -p dist
OUT="dist/blokbay-hostbill-$VERSION.zip"
rm -f "$OUT"
TZ=UTC find includes README.md LICENSE -type f -exec touch -t 202612100000 {} +
find includes README.md LICENSE -type f | LC_ALL=C sort | TZ=UTC zip -X -q "$OUT" -@
shasum -a 256 "$OUT"
