#!/usr/bin/env bash
# What lies outside the repository in a proof, laid into a folder as `prove.mjs` wants it (PROOF_HOME): the world in the database,
# the letters of the font server, the browser, and `proof.json`, which names them.
#
#   DATABASE=<the container of PostgreSQL 16> tools/screens/proof/prepare.sh FOLDER WORLD BEFORE
#
# WORLD is the folder `world.sh` wrote, BEFORE the tree of the release before. The letters are those the repository keeps for the
# directions of the design, and one that a package brings.
set -euo pipefail
mkdir -p "$1"
home=$(cd "$1" && pwd)
world=$(cd "$2" && pwd)
own=$(cd "$(dirname "$0")" && pwd)

mkdir -p "$home/tools" "$home/letters"
(cd "$home/tools" && npm init -y > /dev/null && npm install --no-audit --no-fund --silent playwright@1.63.0 @fontsource/jetbrains-mono@5 && npx playwright install --with-deps --only-shell chromium > /dev/null) &
browser=$!

psql -qU postgres -h 127.0.0.1 -c 'create database pd_world owner premier'
docker cp -q "$world/world.dump" "$DATABASE:/tmp/world.dump"
docker exec "$DATABASE" pg_restore -U postgres -j 4 -d pd_world /tmp/world.dump
docker exec "$DATABASE" psql -qU postgres -d pd_world -c 'analyze'

wait "$browser"
cp "$own/../../../docs/design/directions/vendor/fonts/"{ibm-plex-sans-arabic,inter}-*.woff2 "$home/tools/node_modules/@fontsource/jetbrains-mono/files/jetbrains-mono-latin-500-normal.woff2" "$own/fonts.css" "$home/letters/"
printf '{"before":"%s","world":"pd_world","world_before":"pd_world_before","tokens":"%s/tokens.json","letters":"%s/letters","now":"%s","playwright":"%s/tools/node_modules/playwright"}\n' "$3" "$world" "$home" "$(cat "$world/now")" "$home" > "$home/proof.json"
