#!/usr/bin/env python3
"""tanwin.py [--write]: one spelling of the tanwin on an alif in everything the product says, the mark after the letter.

Both spellings were typed by different hands and look alike in most typefaces; a search for one does not find the
other. What the owner wrote, and reports of releases before, stay as they are, and so do the two tests that read a
sentence out of those reports. Run it when nobody has files open, then regen.sh, for the word lists and the evaluation
corpus are generated from what it changes; then write the proofs of the connectors anew, for a manifest has words too:
`CONNECT_PROOF=write php vendor/bin/phpunit --filter what_is_written_of_its_proof_is_true tests/Feature/Enterprise/Connect`."""
import subprocess, sys

OLD, NEW = '\u064b\u0627', '\u0627\u064b'
PLACES = ['backend/app', 'backend/lang', 'backend/resources', 'backend/tests', 'mobile/lib', 'mobile/test', 'tools/screens', 'docs/LEGAL_CAPABILITIES.md']
KEPT = {'backend/tests/Architecture/DocumentsOfV5Test.php', 'backend/tests/Architecture/DocumentsOfV6Test.php'}
files = subprocess.run(['git', 'ls-files', '-z', *PLACES], capture_output=True, text=True, check=True).stdout.split('\0')
changed = total = 0
for path in filter(None, set(files) - KEPT):
    try:
        text = open(path, encoding='utf-8', newline='').read()
    except UnicodeDecodeError:
        continue
    count, new = text.count(OLD), text.replace(OLD, NEW)
    # Fixtures and lists of words are written with the letters as numbers.
    for old, instead in (('\\u064b\\u0627', '\\u0627\\u064b'), ('\\u064B\\u0627', '\\u0627\\u064B')):
        count, new = count + new.count(old), new.replace(old, instead)
    if count:
        changed, total = changed + 1, total + count
        if '--write' in sys.argv:
            open(path, 'w', encoding='utf-8', newline='').write(new)
print(f"{total} in {changed} files{'' if '--write' in sys.argv else ' (nothing written)'}")
