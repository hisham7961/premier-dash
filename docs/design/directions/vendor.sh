#!/usr/bin/env bash
# What the directions borrow, fetched once and not kept in the repository: fonts (OFL-1.1), icons (ISC), ECharts (Apache-2.0).
set -e
cd "$(dirname "$0")"; mkdir -p vendor/fonts; T=$(mktemp -d)
cp ../../../backend/node_modules/echarts/dist/echarts.min.js vendor/
( cd "$T"; npm pack --silent lucide-static@1.96.0 >/dev/null; mkdir l; tar -C l -xzf lucide-static-*.tgz )
cp "$T/l/package/sprite.svg" vendor/lucide.svg
for f in @fontsource/ibm-plex-sans-arabic@6.0.0 @fontsource-variable/inter@6.0.1 @fontsource-variable/alexandria@6.0.1 @fontsource-variable/readex-pro@6.0.1; do
  ( cd "$T"; npm pack --silent "$f" >/dev/null )
done
for t in "$T"/fontsource*.tgz; do n=$(basename "$t" .tgz); mkdir "$T/$n"; tar -C "$T/$n" -xzf "$t"
  cp "$T/$n"/package/files/*{arabic,latin}-{400,500,600,700,wght}-normal.woff2 vendor/fonts/ 2>/dev/null || true; done
ls vendor/fonts | sort; rm -rf "$T"
