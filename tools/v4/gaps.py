#!/usr/bin/env python3
"""The gaps found by holding the owner's text against the code, each with its piece and what became of it.

    python3 tools/v4/gaps.py                      how many are open, by piece
    python3 tools/v4/gaps.py --list PIECE         a piece's gaps in full, as its engineer reads them
    python3 tools/v4/gaps.py --rows FILE          write a rows file that says `partial` where a gap is open
    python3 tools/v4/gaps.py --check FILE         say what is wrong with a hand-in and write nothing
    python3 tools/v4/gaps.py --record FILE        record a hand-in

A hand-in is an object of gap id to what became of it:

    {"S6.1": {"state": "closed", "how": "app/Domain/Legal/Tax/ProfitBands.php charges each band …"}}

The states: `closed` (built now), `stood already` (the reading was wrong or it landed since: say where),
`left open` (say why it cannot be built), `outside` (needs somebody or something outside: say what).
"""
import json
import pathlib
import re
import sys

HERE = pathlib.Path(__file__).resolve().parent
ROOT = HERE.parent.parent
FILE = ROOT / 'docs/v4/handoff/gaps.json'
STATES = ('open', 'closed', 'stood already', 'left open', 'outside')
FINISHED = ('implemented', 'tested', 'verified')


def wrong(book, given):
    for gid, said in given.items():
        if gid not in book['gaps']:
            yield f'{gid}: no such gap'
        elif said.get('state') not in STATES:
            yield f'{gid}: `{said.get("state")}` is none of {", ".join(STATES)}'
        elif not str(said.get('how') or '').strip():
            yield f'{gid}: does not say how, where or why'


def rows(book):
    """The rows an open gap contradicts, marked `partial`, with the evidence they already have."""
    have, out = json.loads((HERE / 'delivered.json').read_text(encoding='utf-8')), {}
    for gid, gap in book['gaps'].items():
        if gap['state'] not in ('open', 'left open') or gap['sure'] == 'doubtful':
            continue
        for rid in gap['rows']:
            row = have.get(rid)
            if row is None or (row.get('state') not in FINISHED and rid not in out):
                continue
            entry = out.setdefault(rid, {**row, 'state': 'partial', 'remaining': ''})
            first = re.split(r'(?<=[.:])\s', gap['missing'])[0].rstrip(':')
            entry['remaining'] = f'{entry["remaining"]} [{gid}] {first}'.strip()
    return out


def main():
    book = json.loads(FILE.read_text(encoding='utf-8'))
    act, name = (sys.argv[1:] + [None, None])[:2]
    if act == '--list':
        for gid, gap in book['gaps'].items():
            if gap['piece'] == name:
                print(f'## {gid} ({gap["kind"]}, {gap["size"]}, {gap["sure"]}; {gap["state"]})\n{gap["section"]}\n'
                      f'The owner: {gap["owner"]}\nMissing: {gap["missing"]}\nLooked at: {"; ".join(gap["lookedAt"])}\n'
                      f'Belongs in: {gap["where"]}\n')
        return
    if act == '--rows':
        out = rows(book)
        pathlib.Path(name).write_text(json.dumps(out, ensure_ascii=False, indent=1), encoding='utf-8')
        print(f'{len(out)} row(s)')
        return
    if act in ('--check', '--record'):
        given = json.loads(pathlib.Path(name).read_text(encoding='utf-8'))
        found = list(wrong(book, given))
        print('\n'.join(found) or f'{len(given)} gap(s), nothing wrong.')
        if found:
            raise SystemExit(1)
        if act == '--record':
            for gid, said in given.items():
                book['gaps'][gid].update(state=said['state'], how=said['how'])
            FILE.write_text(json.dumps(book, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
        return
    if act:
        raise SystemExit(__doc__)
    pieces = {}
    for gap in book['gaps'].values():
        pieces.setdefault(gap['piece'], []).append(gap['state'])
    for piece, states in pieces.items():
        print(f'{piece:10} {len(states):3}  ' + ', '.join(f'{states.count(s)} {s}' for s in STATES if s in states))
    print(f'{"all":10} {len(book["gaps"]):3}')


if __name__ == '__main__':
    main()
