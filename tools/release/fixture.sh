#!/usr/bin/env bash
#
# Writes down what the release before this one offered: backend/tests/Fixtures/release_before.json.
#
#   bash tools/release/fixture.sh             main before this release, d52fdb57 (V5)
#   bash tools/release/fixture.sh COMMIT
#
# That release is set up beside this one and read: its server by `offers.php`, its web by `pages.mjs` and
# its phone app by `mobile/test/what_the_phone_offers.dart`. Nothing in the file is typed, and nobody
# edits it. Three tests hold what stands here against it: ReleaseBeforeTest, releaseBefore.test.mjs and
# release_before_test.dart. What is different on purpose is named in them, each with its reason.
#
# It takes some seconds and needs git, node, python3 and dart. Once this release is out it is run with
# that commit, and what the tests name as different begins again with nothing.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
OLD="$(git -C "$ROOT" rev-parse --verify "${1:-d52fdb57}^{commit}")"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# shellcheck source=tools/upgrade/older-release.sh
source "$ROOT/tools/upgrade/older-release.sh"

older_release "$OLD" "$WORK"
git -C "$ROOT" archive "$OLD" mobile/lib | tar -x -C "$WORK"
ln -s "$(readlink -f "$ROOT/backend/node_modules")" "$WORK/backend/node_modules"

php "$ROOT/tools/release/offers.php" "$WORK/backend" >"$WORK/server.json"
node "$ROOT/tools/release/pages.mjs" "$WORK/backend" >"$WORK/web.json"
"${DART:-dart}" "$ROOT/mobile/test/what_the_phone_offers.dart" "$WORK/mobile" >"$WORK/phone.json"

# A line to each thing, so that a difference is read as one.
python3 - "$OLD" "$WORK" "$ROOT/backend/tests/Fixtures/release_before.json" <<'PYTHON'
import json
import sys

commit, work, to = sys.argv[1:]
said = lambda what: json.dumps(what, ensure_ascii=False, separators=(',', ':'))


def lines(of, deep):
    if deep == 0 or not isinstance(of, dict) or not of:
        return said(of)
    return '{\n' + ',\n'.join(f'{said(key)}: {lines(one, deep - 1)}' for key, one in of.items()) + '\n}'


whole = {part: json.load(open(f'{work}/{part}.json')) for part in ('server', 'web', 'phone')}
open(to, 'w').write(lines({'release': commit, **whole}, 3) + '\n')
PYTHON

echo "Written from $OLD."
