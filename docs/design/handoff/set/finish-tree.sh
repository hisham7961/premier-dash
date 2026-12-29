#!/usr/bin/env bash
# finish-tree.sh NAME : what mkwt.sh gives a tree besides its branch, for a tree whose branch was there already.
set -e
MAIN=/home/user/premier-dash; W=/tmp/premier-v4/wt/$1
cp "$MAIN/backend/.env" "$W/backend/.env"
sed -i "s/^DB_DATABASE=.*/DB_DATABASE=pd_$1/" "$W/backend/.env"
[ -e "$W/backend/node_modules" ] || ln -s "$MAIN/backend/node_modules" "$W/backend/node_modules"
V="$W/backend/vendor"; mkdir -p "$V"
for e in "$MAIN"/backend/vendor/*; do
  n=$(basename "$e"); [ -e "$V/$n" ] && continue
  case $n in
    composer|bin|autoload.php) cp -a "$e" "$V/$n" ;;
    phpunit) mkdir "$V/$n"; for p in "$e"/*; do if [ "$(basename "$p")" = phpunit ]; then mkdir "$V/$n/phpunit"; tar -C "$p" --exclude=./.git -cf - . | tar -C "$V/$n/phpunit" -xf -; else ln -s "$p" "$V/$n/$(basename "$p")"; fi; done ;;
    *) ln -s "$e" "$V/$n" ;;
  esac
done
mkdir -p "$W/mobile/.dart_tool"
cp "$MAIN"/mobile/.dart_tool/{package_config.json,package_graph.json,version} "$W/mobile/.dart_tool/" 2>/dev/null || true
cd "$W/backend" && php -r 'require "vendor/autoload.php"; echo (new ReflectionClass("App\\Models\\User"))->getFileName(), "\n";'
