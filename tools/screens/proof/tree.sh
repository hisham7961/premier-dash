#!/usr/bin/env bash
# One release, made ready to be looked at over the invented world: its packages, its web files, and the key and the files of that world.
#
#   tools/screens/proof/tree.sh TREE [WORLD]
#
# WORLD is the folder that `world.sh` wrote. Without it the tree is only given its packages, for making the world.
set -euo pipefail
cd "$1/backend"
composer install --prefer-dist --no-interaction --no-progress --quiet
cp .env.example .env
[ -n "${2:-}" ] || exit 0

sed -i "s|^APP_KEY=.*|$(cat "$2/key")|" .env
mkdir -p storage/app
tar -xzf "$2/files.tgz" -C storage/app
npm ci --no-audit --no-fund --silent
npm run build > /dev/null
