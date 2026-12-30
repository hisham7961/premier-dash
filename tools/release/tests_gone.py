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
import json
import pathlib
import re
import subprocess
import sys
import tempfile

ROOT = pathlib.Path(__file__).resolve().parents[2]
RELEASE = sys.argv[1] if len(sys.argv) > 1 else '96e71f59f'
PLACES = ['backend/tests', 'backend/resources/js', 'mobile/test']


def tests(root):
    """Every name of a test, with the side it stands on and the files it stands in."""
    found = {}

    for file in (root / 'backend/tests').rglob('*.php'):
        for match in re.finditer(r'((?:#\[[^\n]*\]|/\*\*[^\n]*\*/|\s)*)public function (\w+)\(', file.read_text(errors='replace')):
            if '#[Test]' in match[1]:
                found.setdefault(('server', match[2]), []).append(str(file.relative_to(root)))

    for file in [*(root / 'mobile/test').rglob('*.dart'), *(root / 'backend/resources/js').rglob('*.test.mjs')]:
        for match in re.finditer(r"""\b(?:test|testWidgets)\(\s*(['"`])((?:\\.|(?!\1).)*)\1""", file.read_text(errors='replace'), re.S):
            found.setdefault(('phone' if file.suffix == '.dart' else 'web', ' '.join(match[2].split())), []).append(str(file.relative_to(root)))

    return found


with tempfile.TemporaryDirectory() as folder:
    packed = subprocess.run(['git', '-C', str(ROOT), 'archive', RELEASE, *PLACES], check=True, capture_output=True).stdout
    subprocess.run(['tar', '-x', '-C', folder], input=packed, check=True)
    before, now = tests(pathlib.Path(folder)), tests(ROOT)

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
