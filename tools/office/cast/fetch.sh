#!/bin/bash
# Lays the files of `sources.txt` flat into $CAST_WORK/src, out of a clone of Microsoft Rocketbox (MIT):
#
#   git clone --filter=blob:none --no-checkout https://github.com/microsoft/Microsoft-Rocketbox.git /somewhere/rocketbox
#   CAST_WORK=/somewhere/outside/the/repository  tools/office/cast/fetch.sh /somewhere/rocketbox
set -eu
from=$1 list="$(cd "$(dirname "$0")" && pwd)/sources.txt" revision=0943055db6ec570bcef9f2c8b41c9e5467c808f9
mkdir -p "$CAST_WORK/src" "$CAST_WORK/out"
while read -r path; do
    to="$CAST_WORK/src/$(basename "$path")"
    [ -s "$to" ] || git -C "$from" show "$revision:$path" > "$to"
done < "$list"
