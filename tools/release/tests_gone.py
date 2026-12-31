#!/usr/bin/env python3
"""No test of the release before is gone without a word.

    python3 tools/release/tests_gone.py             beside main before this release, 96e71f59f (V7)
    python3 tools/release/tests_gone.py COMMIT

A file of tests that another one was written over leaves nothing red behind it: fewer tests pass, and all of them do.
Twelve tests of the phone's notices went that way once. So every name of a test of that release is looked for in this
one, and in as many files as it stood in. A test that got another name stands in `tests_renamed.json` beside this file,
with what holds in its place now; a line there that is not needed is as wrong as one that is missing.

It needs that commit in the history of the clone. Once this release is out, it is run with that commit, and the list of
the renamed begins again with nothing.
"""
import io
import json
import os
import pathlib
import re
import subprocess
import sys
import tarfile

ROOT = pathlib.Path(__file__).resolve().parents[2]
RELEASE = sys.argv[1] if len(sys.argv) > 1 else '96e71f59f'
PLACES = ['backend/tests', 'backend/resources/js', 'mobile/test']


# Both begin with letters that hardly stand anywhere else: ten million letters are passed over quickly that way.
SERVER = re.compile(r'#\[Test\](?:#\[[^\n]*\]|/\*\*[^\n]*\*/|\s)*public function (\w+)\(')
CLIENT = re.compile(r"""test(?<!\wtest)(?:Widgets)?\(\s*(?:'([^'\\]*(?:\\.[^'\\]*)*)'|"([^"\\]*(?:\\.[^"\\]*)*)"|`([^`\\]*(?:\\.[^`\\]*)*)`)""", re.S)


def tests(files):
    """Every name of a test, with the side it stands on and the files it stands in. `files` gives each path with its words."""
    found = {}

    for path, text in sorted(files):
        if path.startswith('backend/tests/'):
            for match in SERVER.finditer(text):
                found.setdefault(('server', match[1]), []).append(path)
        else:
            for match in CLIENT.finditer(text):
                found.setdefault(('phone' if path.endswith('.dart') else 'web', ' '.join(match[match.lastindex].split())), []).append(path)

    return found


def is_test(path):
    return path.endswith({'backend/tests/': '.php', 'mobile/test/': '.dart', 'backend/resources/js/': '.test.mjs'}[next(place + '/' for place in PLACES if path.startswith(place + '/'))])


def said(raw):
    return raw.decode(errors='replace').replace('\r\n', '\n').replace('\r', '\n')


def then():
    """The files of tests of that release, as they lie in the history: nothing of it is written down anywhere."""
    packed = subprocess.run(['git', '-C', str(ROOT), 'archive', RELEASE, *PLACES], check=True, capture_output=True).stdout
    with tarfile.open(fileobj=io.BytesIO(packed)) as archive:
        for one in archive:
            if one.isfile() and is_test(one.name):
                yield one.name, said(archive.extractfile(one).read())


def here():
    for place in PLACES:
        for folder, _, names in os.walk(ROOT / place):
            for name in names:
                path = os.path.relpath(os.path.join(folder, name), ROOT)
                if is_test(path):
                    yield path, said(pathlib.Path(folder, name).read_bytes())


before, now = tests(then()), tests(here())

# A reader of names that finds none, or only those of one side, says nothing about the rest.
for side in ('server', 'web', 'phone'):
    assert sum(1 for of, _ in before if of == side) > 1000, f'hardly a test of the {side} was found in {RELEASE}'

renamed = json.loads((ROOT / 'tools/release/tests_renamed.json').read_text())
gone = {f'{side}: {name}': files for (side, name), files in before.items() if len(now.get((side, name), [])) < len(files)}
wrong = [f'{one}\n    stood in {", ".join(files)}, and is not there any more, or in fewer files' for one, files in sorted(gone.items()) if one not in renamed]
wrong += [f'{one}\n    is said to have another name now, and stands where it stood' for one in renamed if one not in gone]

print(f'{len(before):,} names of tests in {RELEASE}, {len(now):,} here, {len(renamed)} of them told as renamed.')
print('\n'.join(wrong) or 'None is gone.')
sys.exit(1 if wrong else 0)
