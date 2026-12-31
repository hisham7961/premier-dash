#!/usr/bin/env bash
# after-world.sh — once `world.sh /tmp/premier-v4/world` has ended: the databases the trees and the proofs are made from, the people of the
# world, what the proofs want to know, and the key of the world in the trees that serve it. Nothing of it touches the world itself.
set -euo pipefail
S=/tmp/premier-v4; W=$S/world; H=$S/tmp/design; P="psql -U postgres -h 127.0.0.1 -qAt"
[ -s "$W/tokens.json" ] && [ -s "$W/now" ] && [ -s "$W/files.tgz" ] || { echo "the world is not finished"; exit 1; }
$P -d pd_world -c 'vacuum analyze' 
for db in pd_dcover pd_before; do $P -c "drop database if exists $db with (force)" -c "create database $db template pd_world owner premier"; done
cp "$W/tokens.json" $H/tokens.json
# The letters the release before asks a font server for, out of packages, as the pipeline lays them down (tools/screens/proof/prepare.sh).
if [ ! -s $H/letters/fonts.css ]; then
  mkdir -p $S/tmp/letters $H/letters
  (cd $S/tmp/letters && npm init -y > /dev/null && npm install --no-audit --no-fund --silent @fontsource/jetbrains-mono@5 @fontsource/ibm-plex-sans-arabic@5 @fontsource-variable/inter@5)
  L=$S/tmp/letters/node_modules
  cp $L/@fontsource/ibm-plex-sans-arabic/files/ibm-plex-sans-arabic-{arabic,latin}-{400,500,600,700}-normal.woff2 $L/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2 \
    $L/@fontsource/jetbrains-mono/files/jetbrains-mono-latin-500-normal.woff2 $S/wt/design/tools/screens/proof/fonts.css $H/letters/
fi
# What was fetched from GitHub (away) names no release before: `--compare` would open its pages here, for hours, wherever one was not fetched yet.
for home in pairs away; do mkdir -p $H/$home
  printf '{"before":"%s","world":"pd_dcover","tokens":"%s","letters":"%s","now":"%s","playwright":"/opt/node22/lib/node_modules/playwright"}\n' $S/wt/before $H/tokens.json $H/letters "$(cat $W/now)" > $H/$home/proof.json
  [ $home = pairs ] || sed -i 's/"before":"[^"]*",//' $H/$home/proof.json
done
for t in before design; do
  sed -i "s|^APP_KEY=.*|$(cat $W/key)|" $S/wt/$t/backend/.env
  mkdir -p $S/wt/$t/backend/storage/app; tar -xzf $W/files.tgz -C $S/wt/$t/backend/storage/app
done
sed -i 's|^DB_DATABASE=.*|DB_DATABASE=pd_before|' $S/wt/before/backend/.env
$P -c "drop database if exists pd_design with (force)" -c "create database pd_design template pd_dcover owner premier"
cat $H/pairs/proof.json; node -p "Object.keys(require('$H/tokens.json')).join(' ')" | cut -c1-600
