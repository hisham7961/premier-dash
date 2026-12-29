#!/usr/bin/env bash
# mkdesign.sh NAME [BASE] — a tree for one piece of the redesign, on branch wt/NAME from BASE (the design branch unless said
# otherwise), with the invented world as its database (pd_NAME), able to build, to serve, to test and to be photographed.
set -e
S=/tmp/premier-v4; W=$S/wt/$1
[ -e "$W" ] && { echo "$W is there already: go on in it"; exit 0; }
cd /home/user/premier-dash
BRANCH=${2:-claude/premier-design-system} bash $S/tools/mkwt.sh "$1" > /dev/null
psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists pd_$1" 2>/dev/null
for i in 1 2 3 4 5 6; do psql -U postgres -h 127.0.0.1 -qAt -c "create database pd_$1 template pd_dcover owner premier" 2>/dev/null && break; sleep 5; done
mkdir -p "$W/backend/storage/app" && tar -xzf $S/world/files.tgz -C "$W/backend/storage/app"
ln -sfn /opt/node-tools/node_modules "$W/node_modules"
export PATH=$PATH:/opt/flutter/bin; (cd "$W/mobile" && flutter pub get --offline > /dev/null 2>&1) || echo "flutter pub get --offline did not end well: run it by hand"
echo "$W on wt/$1, database pd_$1, from $(git -C "$W" log --oneline -1 | cut -c1-60)"
