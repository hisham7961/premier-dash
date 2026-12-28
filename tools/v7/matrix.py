#!/usr/bin/env python3
"""The requirements of V7: what is asked, and what is there.

    python3 tools/v7/matrix.py                       write docs/v7/REQUIREMENT_COMPLETION_MATRIX.md
    python3 tools/v7/matrix.py --list PIECE [--open] print the rows of a piece, or those not finished
    python3 tools/v7/matrix.py --check ROWS.json …   say what is wrong with a hand-in, write nothing
    python3 tools/v7/matrix.py --record ROWS.json …  record it with the commit it stands on, and write the matrix
    python3 tools/v7/matrix.py --read ROWS.json …    what somebody who did not build it found: {"ROW": {"reviewer", "holds", "says"}}
    python3 tools/v7/matrix.py --all                 is every file and test on record still there?
    python3 tools/v7/matrix.py --count [PIECE …]     the figures, of everything or by piece

`requirements.txt` holds what is asked, `delivered.json` the state and what proves it. A hand-in is an object of row to entry:

    {"D05.02": {"state": "TESTED", "flags": ["fixture"], "evidence": "app/Domain/Enterprise/Treasury/Settlements.php …",
                "tests": ["a_payout_of_several_orders_is_one_movement_of_money"], "remaining": "a real account of the provider"}}

The states are those of the specification, section 17.1, one at a time. NOT_STARTED: nothing is built. PARTIAL: some of
it is missing, and `remaining` says what. IMPLEMENTED: built, with its tests still to come. TESTED: the tests that fail
without it were run and passed. VERIFIED: somebody who did not build it tried it, on the basis its flags name.
EXTERNAL_BLOCKED: what is missing can only come from outside, and `remaining` says from whom.

The flags are kept apart from the state. `fixture`: tried on invented records. `sandbox`: on the trial system of a
provider. `live`: on an account of the owner, with their word. `independent`: read by somebody else, set by `--read`
alone. Nothing here can tell whether a test proves its claim; whoever records it ran it.
"""
import json
import pathlib
import subprocess
import sys

sys.dont_write_bytecode = True
HERE = pathlib.Path(__file__).resolve().parent
ROOT = HERE.parent.parent
sys.path.insert(0, str(HERE.parent / 'v4'))
import record as v4  # noqa: E402

ASKED, HELD = HERE / 'requirements.txt', HERE / 'delivered.json'
PAGE = ROOT / 'docs/v7/REQUIREMENT_COMPLETION_MATRIX.md'
STATES = ('NOT_STARTED', 'PARTIAL', 'IMPLEMENTED', 'TESTED', 'VERIFIED', 'EXTERNAL_BLOCKED')
FINISHED = ('TESTED', 'VERIFIED')
FLAGS = ('fixture', 'sandbox', 'live', 'independent')
FIELDS = {'state', 'flags', 'evidence', 'tests', 'remaining', 'commit', 'reviewer', 'said'}
ROOTS = (*v4.ROOTS, *(f'backend/app/Domain/{one}/' for one in ('Connect', 'Fabric', 'Enterprise', 'Workforce', 'Strategy', 'Research')))


def asked():
    """[(heading, [(id, piece, text)])], in the order they are written."""
    parts = []
    for line in ASKED.read_text(encoding='utf-8').splitlines():
        if line.startswith('## '):
            parts.append((line[3:].strip(), []))
        elif line.strip() and not line.startswith('#'):
            rid, piece, text = (part.strip() for part in line.split('|', 2))
            parts[-1][1].append((rid, piece, text))
    ids = [row[0] for _, rows in parts for row in rows]
    twice = sorted({i for i in ids if ids.count(i) > 1})
    if twice:
        raise SystemExit('these stand twice: ' + ', '.join(twice))
    return parts


def held():
    return json.loads(HELD.read_text(encoding='utf-8')) if HELD.exists() else {}


def keep(rows, parts):
    order = {row[0]: n for n, row in enumerate(r for _, items in parts for r in items)}
    HELD.write_text(json.dumps(dict(sorted(rows.items(), key=lambda kv: order[kv[0]])), ensure_ascii=False, indent=1) + '\n', encoding='utf-8')


def problems(rows, ids, tests, handed_in):
    for rid, row in sorted(rows.items()):
        if rid not in ids:
            yield f'{rid}: no such requirement'
            continue
        state, flags = row.get('state'), row.get('flags') or []
        evidence, remaining = str(row.get('evidence') or '').strip(), str(row.get('remaining') or '').strip()
        if strange := set(row) - FIELDS:
            yield f'{rid}: knows no {", ".join(sorted(strange))}'
        if state not in STATES:
            yield f'{rid}: `{state}` is not one of the six states of the specification'
        for flag in flags:
            if flag not in FLAGS:
                yield f'{rid}: `{flag}` is not one of the four flags'
        if state in ('PARTIAL', 'IMPLEMENTED', *FINISHED) and not evidence:
            yield f'{rid}: `{state}` with no evidence'
        if state in FINISHED and not row.get('tests'):
            yield f'{rid}: `{state}` names no test'
        if state in ('PARTIAL', 'IMPLEMENTED', 'EXTERNAL_BLOCKED') and not remaining:
            yield f'{rid}: `{state}` does not say what is missing'
        if state == 'VERIFIED' and ('independent' not in flags or not set(flags) - {'independent'} or not row.get('reviewer')):
            yield f'{rid}: `VERIFIED` names no reader, or not on what basis'
        if handed_in and (state == 'VERIFIED' or set(flags) & {'independent', 'live'}):
            yield f'{rid}: whoever builds it sets neither VERIFIED nor `independent` nor `live`'
        for path in v4.PATH.findall(evidence):
            if not any((ROOT / root / path).exists() for root in ROOTS):
                yield f'{rid}: cites {path}, which is not in the tree'
        for name in row.get('tests') or []:
            wanted = str(name).split('::')[-1].strip().rstrip('()')
            if wanted and wanted not in tests:
                yield f'{rid}: cites the test {wanted}, which is not in the tree'


def counts(rows, items):
    out = {state: 0 for state in STATES}
    for rid, _, _ in items:
        out[rows.get(rid, {}).get('state', 'NOT_STARTED')] += 1
    return out


def everything(parts):
    return [row for _, items in parts for row in items]


# What each row is, so that the page can say for itself that nothing of the specification was left out.
KINDS = (
    ('The capabilities D03 to D10, enumerated', lambda rid: rid[1:3].isdigit() and rid[0] == 'D' and 3 <= int(rid[1:3]) <= 10),
    ('D01, the integration engine, and D02, the data fabric', lambda rid: rid[:3] in ('D01', 'D02')),
    ('D11, the eight supplements', lambda rid: rid[:3] == 'D11'),
    ('Worked examples (X), as acceptance cases', lambda rid: rid[0] == 'X'),
    ('Test families (T), as acceptance cases', lambda rid: rid[0] == 'T' and rid[1:].isdigit()),
    ('Scenarios from end to end (A to H), as acceptance cases', lambda rid: len(rid) == 1 and 'A' <= rid <= 'H'),
    ('Connectors (K) and kinds of file (F.), one row each', lambda rid: rid[0] in ('K', 'F')),
    ("Sections, phases and the owner's order", lambda rid: True),
)


def kinds(items):
    """Every row under the first kind it answers to, in the order of {@see KINDS}."""
    out = {name: 0 for name, _ in KINDS}
    for rid, _, _ in items:
        out[next(name for name, fits in KINDS if fits(rid))] += 1
    return out


def cell(text):
    return str(text or '').replace('|', '\\|').replace('\n', ' ').strip()


def write():
    parts, rows = asked(), held()
    total, tried = counts(rows, everything(parts)), {flag: sum(flag in (row.get('flags') or []) for row in rows.values()) for flag in FLAGS}
    lines = [
        '# Requirement completion matrix of V7', '',
        'Written by `python3 tools/v7/matrix.py` from `tools/v7/requirements.txt` and `tools/v7/delivered.json`. Never edit it by hand.',
        'D is `docs/specifications/MASTER_V7.md` by its numbered requirements, S its other sections, X its worked examples, K its catalogue of connectors and `F.` of files, P its phases, T',
        'its test families, A to H its scenarios, O `docs/v7/OWNER_DIRECTIVE.md`. What each state and flag means stands at the head of the tool, and in section 17.1.', '',
        '| State | Rows |', '|---|---:|', *[f'| {state} | {number} |' for state, number in total.items()], f'| **all** | **{sum(total.values())}** |', '',
        '| Tried on | Rows |', '|---|---:|', f'| invented records (`fixture`) | {tried["fixture"]} |', f'| a trial system of a provider (`sandbox`) | {tried["sandbox"]} |',
        f'| an account of the owner (`live`) | {tried["live"]} |', f'| and by somebody who did not build it (`independent`) | {tried["independent"]} |', '',
        'What was asked for, so that the page says for itself that nothing was left out. A requirement and its subrequirements are rows of their own (`D03.11`, `D11.03.a`); what has to be',
        'shown of it is a row of its own too, under the test family, the worked example or the scenario that asks for it.', '',
        '| What | Rows |', '|---|---:|', *[f'| {name} | {number} |' for name, number in kinds(everything(parts)).items()], '',
    ]
    for heading, items in parts:
        lines += [f'## {heading}', '', '| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |', '|---|---|---|---|---|---|---|']
        for rid, _, text in items:
            row = rows.get(rid, {})
            proof = cell(row.get('evidence'))
            if row.get('tests'):
                proof += ('<br>' if proof else '') + 'Tests: ' + ', '.join(f'`{cell(t)}`' for t in row['tests'])
            seen = ' '.join(filter(None, [f"`{row['commit']}`" if row.get('commit') else '', cell(row.get('reviewer')), f"({cell(row['said'])})" if row.get('said') else '']))
            lines.append(f"| {rid} | {cell(text)} | {row.get('state', 'NOT_STARTED')} | {', '.join(row.get('flags') or [])} | {proof} | {cell(row.get('remaining'))} | {seen} |")
        lines.append('')
    PAGE.parent.mkdir(parents=True, exist_ok=True)
    PAGE.write_text('\n'.join(lines), encoding='utf-8')
    return total


def figures(total):
    return ', '.join(f'{state} {number}' for state, number in total.items()) + f', all {sum(total.values())}'


def main():
    flags = {a for a in sys.argv[1:] if a.startswith('--')}
    names = [a for a in sys.argv[1:] if not a.startswith('--')]
    parts = asked()
    ids = {row[0] for row in everything(parts)}
    if '--list' in flags:
        rows = held()
        for rid, piece, text in everything(parts):
            state = rows.get(rid, {}).get('state', 'NOT_STARTED')
            if piece in names and not ('--open' in flags and state in FINISHED):
                left = rows.get(rid, {}).get('remaining')
                print(f'{rid} [{state}] {text}' + (f' -- missing: {left}' if left else ''))
        return
    if '--count' in flags:
        for name in names or ['']:
            print((name + ': ' if name else '') + figures(counts(held(), [row for row in everything(parts) if name in ('', row[1])])))
        return
    incoming = held() if '--all' in flags else {}
    for name in names:
        incoming.update(json.loads(pathlib.Path(name).read_text(encoding='utf-8')))
    rows = held()
    if '--read' in flags:
        for rid, read in incoming.items():
            row = rows.get(rid) or {}
            if row.get('state') not in FINISHED or not read.get('reviewer') or not isinstance(read.get('holds'), bool):
                raise SystemExit(f'{rid}: is not TESTED, or the reader does not say who they are and whether it holds. Nothing was recorded.')
            row |= {'reviewer': read['reviewer'], 'said': read.get('says', ''), 'flags': sorted({*(row.get('flags') or []), 'independent'}, key=FLAGS.index)}
            row |= {'state': 'VERIFIED'} if read['holds'] else {'state': 'PARTIAL', 'remaining': read.get('says') or 'the reader found that it does not hold'}
        found = list(problems(rows, ids, v4.every_test_source(), False))
    elif flags & {'--check', '--record', '--all'}:
        found = list(problems(incoming, ids, v4.every_test_source(), '--all' not in flags))
        print('\n'.join(found) or f'{len(incoming)} row(s), nothing wrong.')
        if '--record' in flags:
            here = subprocess.run(['git', '-C', str(ROOT), 'rev-parse', '--short=8', 'HEAD'], check=True, capture_output=True, text=True).stdout.strip()
            rows |= {rid: {**row, 'commit': here} for rid, row in incoming.items()}
    else:
        print(figures(write()))
        return
    if found:
        raise SystemExit('\n'.join(found if '--read' in flags else []) + f'\n{len(found)} problem(s). Nothing was recorded.')
    if flags & {'--record', '--read'}:
        keep(rows, parts)
        print(figures(write()))


if __name__ == '__main__':
    main()
