#!/usr/bin/env bash
#
# An older release beside this checkout, for the scripts that ask both. Sourced, not run.
#
#   older_release COMMIT DIRECTORY      leaves DIRECTORY/backend and DIRECTORY/tools as they were at COMMIT
#
# Its packages are those of this checkout, so it needs no Composer and no network. Composer finds the
# code of a release from where its own folder stands, which is why that one is copied and not linked.
older_release() {
    local here one
    here="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
    git -C "$here" archive "$1" backend tools | tar -x -C "$2"
    cp "$here/backend/.env" "$2/backend/.env" 2>/dev/null || cp "$2/backend/.env.example" "$2/backend/.env"
    mkdir "$2/backend/vendor"

    for one in "$here"/backend/vendor/*; do
        case "$(basename "$one")" in
            composer | bin | autoload.php) cp -rL "$one" "$2/backend/vendor/" ;;
            *) ln -s "$(readlink -f "$one")" "$2/backend/vendor/" ;;
        esac
    done
}
