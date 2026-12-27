#!/usr/bin/env bash
# mkwt.sh NAME — a worktree on branch wt/NAME from the integrated tree, able to run every test on its own.
set -e
BRANCH=${BRANCH:-$(git -C /home/user/premier-dash branch --show-current)}
MAIN=/home/user/premier-dash; W=/tmp/premier-v4/wt/$1
git -C "$MAIN" worktree add -q -b "wt/$1" "$W" $BRANCH
cp "$MAIN/backend/.env" "$W/backend/.env"
# A command run without a name for its database reaches this tree's own, never the shared one.
sed -i "s/^DB_DATABASE=.*/DB_DATABASE=pd_$1/" "$W/backend/.env"
ln -s "$MAIN/backend/node_modules" "$W/backend/node_modules"

# vendor is a real directory: the autoloader finds the application by its own location, so a
# symlinked one would load the main checkout's classes and every test would pass against them.
V="$W/backend/vendor"; mkdir -p "$V"
for e in "$MAIN"/backend/vendor/*; do
  n=$(basename "$e")
  case $n in
    composer|bin|autoload.php) cp -a "$e" "$V/$n" ;;
    phpunit) mkdir "$V/$n"; for p in "$e"/*; do if [ "$(basename "$p")" = phpunit ]; then mkdir "$V/$n/phpunit"; tar -C "$p" --exclude=./.git -cf - . | tar -C "$V/$n/phpunit" -xf -; else ln -s "$p" "$V/$n/$(basename "$p")"; fi; done ;;
    *) ln -s "$e" "$V/$n" ;;
  esac
done

mkdir -p "$W/mobile/.dart_tool"
cp "$MAIN"/mobile/.dart_tool/{package_config.json,package_graph.json,version} "$W/mobile/.dart_tool/"
# The tree everything is joined in keeps the database setup.sh made for it.
[ "$1" = int ] || psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists pd_$1" -c "create database pd_$1 template pd_int owner premier" 2>/dev/null
cd "$W/backend" && php -r 'require "vendor/autoload.php"; echo (new ReflectionClass("App\\Models\\User"))->getFileName(), "\n";'
