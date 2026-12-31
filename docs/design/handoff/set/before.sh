#!/usr/bin/env bash
# before.sh [stop] — the release before stands on port 8400 for everybody: its web pages (snap.mjs --port=8400) and its app (phone.sh before draw …).
# The lead keeps it up. Its tree is /tmp/premier-v4/wt/before, its database pd_before, a copy of the invented world.
S=/tmp/premier-v4
if [ "${1:-}" = stop ]; then bash $S/tools/phone.sh before stop; bash $S/tools/xserve.sh before 8400 stop; exit 0; fi
psql -U postgres -h 127.0.0.1 -Atc "select 1 from pg_database where datname='pd_before'" | grep -q 1 || psql -U postgres -h 127.0.0.1 -qAt -c "create database pd_before template pd_dcover owner premier"
[ -d $S/wt/before/backend/storage/app/private ] || { mkdir -p $S/wt/before/backend/storage/app; tar -xzf $S/world/files.tgz -C $S/wt/before/backend/storage/app; }
sed -i "s|^APP_KEY=.*|$(cat $S/world/key)|" $S/wt/before/backend/.env
# What draws the app (live_pages.dart) is of the design branch; the app of before has the places of its bar under another name.
to=$S/wt/before/mobile/test; from=$S/wt/design/mobile/test
cp $from/live_app.dart $to/live_app.dart
sed -e "/ui\/kit\/bar.dart/d" -e 's/PlaceKey/NavigationDestination/g' $from/live_pages.dart > $to/live_pages.dart
bash $S/tools/xserve.sh before 8400 && [ "${1:-}" != web ] && bash $S/tools/phone.sh before 8400
