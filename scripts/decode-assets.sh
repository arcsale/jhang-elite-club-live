#!/bin/sh
# Decode the base64 image assets (public_html/assets/img/*.b64)
# into real image files.
#
# Binary images are stored as base64 text in the repository
# because the GitHub connector cannot push binary files.
# After cloning the repo for cPanel, run it once by hand from
# the repo root:
#   sh scripts/decode-assets.sh
set -e
cd "$(dirname "$0")/../public_html"
for f in assets/img/*.b64; do
  [ -e "$f" ] || continue
  base64 -d "$f" > "${f%.b64}"
  echo "decoded $f"
done
