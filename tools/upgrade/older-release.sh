#!/usr/bin/env bash
#
# What the scripts share that set a release to work on a database of their own. Sourced, not run.
#
#   nothing_leaves DIRECTORY            for everything started afterwards: no mail, no notice to a telephone, no
#                                       request to another machine, nothing in a queue or a cache that
#                                       something else uses. DIRECTORY is where nobody keeps a configuration
#   works_on DIRECTORY DATABASE         whether the platform in DIRECTORY/backend would work on that database
#   older_release COMMIT DIRECTORY      leaves DIRECTORY/backend and DIRECTORY/tools as they were at COMMIT
#   older_is COMMIT                     which release that is, as premier:before-older-release calls it
#   new_to COMMIT                       the modules it has no word for, as PostgreSQL reads them in a pattern

# A copy of a business has its people, their telephones and its keys in it, and to the platform it is one.
nothing_leaves() {
    export QUEUE_CONNECTION=sync CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array FCM_ENABLED=false
    # Nobody listens there, so a request ends where it begins.
    export HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 NO_PROXY=
    # An upgrade tells the workers it finds to start again. Under this name it finds none.
    export HORIZON_PREFIX=premier_scratch_horizon: REDIS_PREFIX=premier_scratch:
    # A configuration somebody cached names the database people work on, and what is said here would not count.
    export APP_CONFIG_CACHE="$1/no-config.php"
}

works_on() {
    local on
    on="$(cd "$1/backend" && DB_DATABASE="$2" php artisan tinker --execute='echo DB::connection()->getDatabaseName();')" || true
    [ "$on" = "$2" ] && return
    echo "The platform in $1 would work on ${on:-a database it does not name} and not on $2. Nothing was done." >&2
    return 1
}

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
            composer | bin | autoload.php) cp -RL "$one" "$2/backend/vendor/" ;;
            *) ln -s "$(readlink -f "$one")" "$2/backend/vendor/" ;;
        esac
    done
}

older_is() {
    local here one
    here="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

    for one in v6:Workforce v5:Strategy; do
        git -C "$here" cat-file -e "$1:backend/app/Domain/${one#*:}" 2>/dev/null && { echo "${one%%:*}"; return; }
    done

    echo v4
}

new_to() {
    [ "$(older_is "$1")" = v6 ] && echo enterprise || echo 'workforce|enterprise'
}
