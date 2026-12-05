#!/usr/bin/env bash
# Build recertify-for-tutor-lms.zip: only the files WordPress needs, in a folder named after the plugin slug.
set -euo pipefail
cd "$(dirname "$0")/.."
out=${1:-recertify-for-tutor-lms.zip}
tmp=$(mktemp -d)
dir="$tmp/recertify-for-tutor-lms"
mkdir -p "$dir"
cp -r recertify-for-tutor-lms.php uninstall.php readme.txt LICENSE includes "$dir/"
[ -d languages ] && cp -r languages "$dir/"
rm -f "$out"
(cd "$tmp" && zip -qr - recertify-for-tutor-lms) > "$out"
rm -rf "$tmp"
unzip -l "$out" | tail -n +4 | head -n -2 | awk '{print $4}'
