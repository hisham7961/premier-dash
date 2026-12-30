#!/usr/bin/env bash
# Both releases over one world, looked at for something else than what they say.
#
#   tools/screens/looks/look.sh access 1/2 HOME OUT      what axe-core finds on every page of this release: names, roles, order, contrast
#   tools/screens/looks/look.sh speed  1/1 HOME OUT      how quickly the pages of both come, and how evenly they move
#   tools/screens/looks/look.sh films  1/3 HOME OUT      the same way through both, filmed: 1 at a desk, 2 on a telephone's width, 3 the app
#   tools/screens/looks/look.sh guide  1/1 HOME OUT      the pictures of the user guide, of this release
#   tools/screens/looks/look.sh room   1/1 HOME OUT      how far down each page of this release begins, and which of its pieces stand half empty
#   tools/screens/looks/look.sh rights 1/4 HOME OUT      what each reader but the owner finds on every page of both, and where that differs
#
# HOME is the folder that `proof/prepare.sh` laid out. What is measured or found is for whoever reads it: this ends well whatever it was.
set -euo pipefail
what=$1 part=${2%/*} of=${2#*/}
here=$(cd "$(dirname "$0")" && pwd); own=$(cd "$here/../../.." && pwd)
home=$(cd "$3" && pwd); mkdir -p "$4"; out=$(cd "$4" && pwd)
said() { node -p "require('$home/proof.json').$1 ?? ''"; }
before=$(said before) tokens=$(said tokens) now=$(said now) playwright=$(said playwright) world=$(said world)
export SHOT_TOKENS=$tokens PLAYWRIGHT_PATH=$playwright

release() { # NAME TREE PORT
    psql -qU postgres -h 127.0.0.1 -c "create database pd_look_$1 template $world owner premier"
    TOUR_SERVER_LOG=$out/$1.log node "$here/serve.mjs" "$2" "$3" "pd_look_$1" "$now" > "$out/$1.up" 2>&1 & servers+=($!)
    for _ in $(seq 60); do grep -q '^up' "$out/$1.up" && return; sleep 1; done
    cat "$out/$1.up"; exit 1
}
servers=(); trap 'kill "${servers[@]}" 2>/dev/null || true; rm -f "$out"/*.up "$out"/*.log' EXIT
release after "$own" 8402
case $what in access|guide|room) ;; *) release before "$before" 8401 ;; esac

look=(--tokens="$tokens" --playwright="$playwright/" --now="$now")
addresses() { DB_DATABASE=pd_look_after node "$here/../tour.mjs" --list --as=owner | awk -F'\t' '!met[$3]++ { print $2 }' | awk -v part="$part" -v of="$of" 'NR % of == part % of'; }
case $what in
    access)
        (cd "$out" && npm init -y > /dev/null && npm install --no-audit --no-fund --silent axe-core@4)
        addresses > "$out/pages.txt"
        node "$here/../access.mjs" --axe="$out/node_modules/axe-core/axe.min.js" --port=8402 "${look[@]}" --pages="$out/pages.txt" --workers=4 \
            --corners=ar-dark-1440,en-light-1440,ar-light-390,en-dark-390 > "$out/access.md"
        rm -rf "$out/node_modules" "$out"/package*.json "$out/pages.txt"; cat "$out/access.md" ;;
    room)
        addresses > "$out/pages.txt"
        node "$here/../room.mjs" --port=8402 "${look[@]}" --pages="$out/pages.txt" --workers=4 --corners=ar-dark-1440,en-light-1920,ar-light-390 > "$out/room.tsv"
        rm "$out/pages.txt"; cat "$out/room.tsv" ;;
    rights)
        DB_DATABASE=pd_look_after node "$here/../tour.mjs" --list --as=owner | awk -F'\t' '!met[$3]++ { print $2 }' > "$out/pages.txt"
        node "$here/../rights.mjs" --before=8401 --after=8402 "${look[@]}" --pages="$out/pages.txt" --part="$part/$of" --workers=4 > "$out/rights.md"
        rm "$out/pages.txt"; cat "$out/rights.md" ;;
    speed)
        node "$here/../speed.mjs" --before=8401 --after=8402 "${look[@]}" --out="$out" / /finance /orders /customers /inventory /reports /insights /legal /strategy /workforce /enterprise /settings
        cat "$out/speed.md" ;;
    guide)
        node "$here/../guide.mjs" --port=8402 "${look[@]}" --out="$out/pictures" | tee "$out/guide.md" || true ;;
    films)
        if [ "$part" = 3 ]; then
            cp "$own"/mobile/test/{film,live_app}.dart "$before/mobile/test/"
            noto=/usr/share/fonts/truetype/noto/NotoSansArabic
            for one in "before:8401:$before" "after:8402:$own"; do
                IFS=: read -r name port tree <<< "$one"
                (cd "$tree/mobile" && flutter pub get > /dev/null
                [ "$name" = after ] || export FILM_ARABIC=$noto-Regular.ttf,$noto-Bold.ttf
                SHOT_BASE=http://127.0.0.1:$port FILM_WAY=$here/app.json FILM_OUT=$out/app-$name.mp4 flutter test test/film.dart)
            done
            exit
        fi
        [ "$part" = 1 ] && way=desk corner=ar-dark-1440x900 scale=1 || way=hand corner=ar-dark-390x844 scale=2
        for one in before:8401 after:8402; do node "$here/../film.mjs" "$here/$way.json" --port="${one#*:}" "${look[@]}" --corner="$corner" --scale="$scale" --out="$out/$way-${one%:*}.mp4"; done ;;
esac
