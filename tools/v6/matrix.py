#!/usr/bin/env python3
"""The requirements of V6: what is asked, and what is there.

    python3 tools/v6/matrix.py                       write docs/v6/REQUIREMENT_COMPLETION_MATRIX.md
    python3 tools/v6/matrix.py --list PIECE [--open] print the rows of a piece, or those not finished
    python3 tools/v6/matrix.py --check ROWS.json …   say what is wrong with a hand-in, write nothing
    python3 tools/v6/matrix.py --record ROWS.json …  record it and write the matrix
    python3 tools/v6/matrix.py --all                 is every file and test on record still there?
    python3 tools/v6/matrix.py --count               one line of figures

`requirements.txt` holds what is asked, `delivered.json` the state and the evidence. A hand-in is an object of
requirement to entry, as V4's was, and the same checks hold (`tools/v4/record.py`):

    {"S6.1": {"state": "implemented", "evidence": "app/Domain/Workforce/Orders/OrderBoard.php …",
              "tests": ["work_is_finished_only_with_its_result"], "remaining": "for partial, planned and externally blocked"}}

`implemented`: it is built. `tested`: a test that fails without it was run and passed. `verified`: it was also seen
working from end to end. Nothing here can tell whether a test proves its claim; whoever records it ran it.
"""
import json
import pathlib
import sys

sys.dont_write_bytecode = True
HERE = pathlib.Path(__file__).resolve().parent
ROOT = HERE.parent.parent
sys.path.insert(0, str(HERE.parent / 'v4'))
import record as v4  # noqa: E402

ASKED, HELD = HERE / 'requirements.txt', HERE / 'delivered.json'
PAGE = ROOT / 'docs/v6/REQUIREMENT_COMPLETION_MATRIX.md'
v4.ROOTS = (*v4.ROOTS, 'backend/app/Domain/Workforce/', 'backend/app/Domain/Strategy/', 'backend/app/Domain/Research/')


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


def counts(parts, rows):
    out = {state: 0 for state in v4.STATES}
    for _, items in parts:
        for rid, _, _ in items:
            out[rows.get(rid, {}).get('state', 'planned')] += 1
    return out


def cell(text):
    return str(text or '').replace('|', '\\|').replace('\n', ' ').strip()


def write():
    parts, rows = asked(), held()
    total = counts(parts, rows)
    lines = [
        '# Requirement completion matrix of V6', '',
        'Written by `python3 tools/v6/matrix.py` from `tools/v6/requirements.txt` and `tools/v6/delivered.json`. Never edit it by hand.',
        'S is `docs/specifications/MASTER_V6.md` by section, T its test clusters (section 28), M its milestones (section 29), D its ten decisions, A its Arabic appendix,',
        'O `docs/v6/OWNER_DIRECTIVE.md`. V5 and V4 have matrices of their own (`docs/v5/REQUIREMENT_COMPLETION_MATRIX.md`, `docs/v4/REQUIREMENT_COMPLETION_MATRIX.md`).', '',
        '| State | Rows |', '|---|---:|', *[f'| {state} | {number} |' for state, number in total.items()],
        f'| **all** | **{sum(total.values())}** |', '',
    ]
    for heading, items in parts:
        lines += [f'## {heading}', '', '| Row | Asked | State | Evidence and tests | Missing |', '|---|---|---|---|---|']
        for rid, piece, text in items:
            row = rows.get(rid, {})
            proof = cell(row.get('evidence'))
            if row.get('tests'):
                proof += ('<br>' if proof else '') + 'Tests: ' + ', '.join(f'`{cell(t)}`' for t in row['tests'])
            lines.append(f"| {rid} | {cell(text)} | {row.get('state', 'planned')} | {proof} | {cell(row.get('remaining'))} |")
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
    ids = {row[0] for _, rows in parts for row in rows}
    if '--list' in flags:
        rows = held()
        for _, items in parts:
            for rid, piece, text in items:
                state = rows.get(rid, {}).get('state', 'planned')
                if piece in names and not ('--open' in flags and state in v4.FINISHED):
                    left = rows.get(rid, {}).get('remaining')
                    print(f'{rid} [{state}] {text}' + (f' -- missing: {left}' if left else ''))
        return
    if '--count' in flags:
        print(figures(counts(parts, held())))
        return
    if flags & {'--check', '--record', '--all'}:
        incoming = held() if '--all' in flags else {}
        for name in names:
            incoming.update(json.loads(pathlib.Path(name).read_text(encoding='utf-8')))
        found = list(v4.problems(incoming, ids, v4.every_test_source()))
        print('\n'.join(found) or f'{len(incoming)} row(s), nothing wrong.')
        if found:
            raise SystemExit(f'{len(found)} problem(s). Nothing was recorded.')
        if '--record' not in flags:
            return
        rows = held()
        rows.update(incoming)
        order = {row[0]: n for n, row in enumerate(r for _, items in parts for r in items)}
        HELD.write_text(json.dumps(dict(sorted(rows.items(), key=lambda kv: order[kv[0]])), ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
    print(figures(write()))


if __name__ == '__main__':
    main()
