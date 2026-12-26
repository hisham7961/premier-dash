#!/usr/bin/env python3
"""Record what has landed in `delivered.json`, and refuse a claim that cannot be checked.

    python3 tools/v4/record.py rows.json [rows.json …]      record, then rebuild the matrix
    python3 tools/v4/record.py --check rows.json            say what is wrong and write nothing
    python3 tools/v4/record.py --all                        the same for every row on record

A rows file is an object of requirement id to entry:

    {"R12.4": {"state": "tested",
               "evidence": "app/Domain/Legal/Closing/ClosingReadiness.php names each blocker …",
               "tests": ["a_close_is_held_while_reconciliation_has_not_been_checked"],
               "remaining": "what the row still lacks, for `partial` and `planned`",
               "landed": "M4"}}

What is checked, because each of these has been wrong before:

- the id exists and the state is one of the owner's six;
- every `.php`, `.vue`, `.js`, `.mjs`, `.dart`, `.py` or `.md` path cited resolves in the tree;
- every test named exists, and `tested` or `verified` names at least one;
- a row that is not finished says what it still lacks.

It cannot check that a test proves the claim, or that it passed. Whoever records a row ran it.
"""
import json
import pathlib
import re
import subprocess
import sys

HERE = pathlib.Path(__file__).resolve().parent
ROOT = HERE.parent.parent
OVERLAY = HERE / 'delivered.json'
STATES = ('planned', 'partial', 'implemented', 'tested', 'verified', 'externally blocked')
FINISHED = ('implemented', 'tested', 'verified')
PATH = re.compile(r'(?<![\w/.-])((?:[\w.-]+/)+[\w.-]+\.(?:php|vue|mjs|js|dart|py|md))\b')
ROOTS = ('', 'backend/', 'backend/app/Domain/Legal/', 'backend/app/Domain/', 'backend/app/',
         'backend/tests/Feature/', 'backend/tests/', 'backend/resources/js/', 'mobile/', 'mobile/lib/')


def known_ids():
    ids = set()
    for record in json.loads((HERE / 'extraction.json').read_text(encoding='utf-8')):
        for cap in record.get('capabilities') or []:
            ids.add(cap['id'])
    return ids


class Sources:
    """The text of every test in the tree, once. A name is looked for among whole words and whole sentences first: nearly
    every one is there, and only one that is not is looked for letter by letter through all of it."""

    def __init__(self, texts):
        self.text = '\n'.join(texts)
        self.whole = set(re.findall(r'\w+', self.text))
        for quote in ("'", '"', '`'):
            self.whole.update(re.findall(rf'(?:\btest|\btestWidgets|\bit|\bdescribe)\(\s*{quote}((?:[^{quote}\\\n]|\\.)*){quote}', self.text))

    def __contains__(self, name):
        return name in self.whole or name in self.text


def every_test_source():
    out = []
    for base, pattern in (('backend/tests', '*.php'), ('backend/resources/js', '*.test.mjs'),
                          ('mobile/test', '*.dart'), ('tools', '*.mjs')):
        for path in (ROOT / base).rglob(pattern):
            out.append(path.read_text(encoding='utf-8', errors='replace'))
    return Sources(out)


def problems(rows, ids, tests):
    for rid, row in sorted(rows.items()):
        if rid not in ids:
            yield f'{rid}: no such requirement'
            continue
        state = row.get('state')
        if state not in STATES:
            yield f'{rid}: `{state}` is not one of the owner\'s six states'
        if state in FINISHED and not str(row.get('evidence') or '').strip():
            yield f'{rid}: `{state}` with no evidence'
        if state in ('tested', 'verified') and not row.get('tests') and row.get('landed') is None:
            yield f'{rid}: `{state}` names no test'
        if state in ('partial', 'externally blocked') and not str(row.get('remaining') or '').strip():
            yield f'{rid}: `{state}` does not say what is missing'
        for path in PATH.findall(str(row.get('evidence') or '')):
            if not any((ROOT / root / path).exists() for root in ROOTS):
                yield f'{rid}: cites {path}, which is not in the tree'
        for name in row.get('tests') or []:
            wanted = str(name).split('::')[-1].strip().rstrip('()')
            if wanted and wanted not in tests:
                yield f'{rid}: cites the test {wanted}, which is not in the tree'


def main():
    args = [a for a in sys.argv[1:] if a not in ('--check', '--all')]
    if '--all' in sys.argv:
        # A file moved or a test renamed since a row was written leaves the row without its proof.
        args, sys.argv = [str(OVERLAY)], [*sys.argv, '--check']
    if not args:
        raise SystemExit(__doc__)
    ids, tests, incoming = known_ids(), every_test_source(), {}
    for name in args:
        rows = json.loads(pathlib.Path(name).read_text(encoding='utf-8'))
        incoming.update({k: v for k, v in rows.items() if not k.startswith('_')})
    found = list(problems(incoming, ids, tests))
    for line in found:
        print(line)
    if found:
        raise SystemExit(f'{len(found)} problem(s) in {len(incoming)} row(s). Nothing was recorded.')
    if '--check' in sys.argv:
        print(f'{len(incoming)} row(s), nothing wrong.')
        return
    overlay = json.loads(OVERLAY.read_text(encoding='utf-8'))
    overlay.update(incoming)
    ordered = {'_comment': overlay.pop('_comment', '')}
    ordered.update(sorted(overlay.items(), key=lambda kv: [int(n) for n in kv[0][1:].split('.')]))
    OVERLAY.write_text(json.dumps(ordered, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
    print(f'{len(incoming)} row(s) recorded.')
    subprocess.run([sys.executable, str(HERE / 'build_requirement_matrix.py')], check=True)


if __name__ == '__main__':
    main()
