#!/usr/bin/env python3
"""The tables of what workforce.sh left in a folder, and their place in a document.

    python3 tools/bench/workforce-tables.py storage/bench/workforce
    python3 tools/bench/workforce-tables.py storage/bench/workforce --into=docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md

Each part leaves a table of its own (`business.md`, `queue.md`, …); those of the pages and of the picture are written here out of
`pages.json` and `picture.json`. With --into each goes between `<!-- measured: NAME -->` and `<!-- end -->`; what was not
measured is left as it stands, and nothing around the marks is touched.
"""
import json
import pathlib
import re
import subprocess
import sys

folder = pathlib.Path(sys.argv[1])
into = next((pathlib.Path(a[7:]) for a in sys.argv[2:] if a.startswith('--into=')), None)
here = pathlib.Path(__file__).resolve().parents[2]


def pages(told):
    rows = []
    for name, one in told['pages'].items():
        budget = one.get('budget', 1000)
        first, after = one['first'], one.get('next') or one['first']
        # What stands before the address of an office is the same for all of them, and is left out by name.
        asked = one.get('slowest', '').removesuffix('?')
        rows.append((max(first, after) / budget, name.split('.', 1)[-1], budget, first, after, one.get('statements', 0), one.get('again', 0), asked if asked.startswith(('/', 'recall:')) else '…/' + asked))
    over = [r[1] for r in rows if r[0] > 1]
    load = told.get('load')
    said = f'{len(rows)} pages. Over their budget: {len(over)}{" (" + ", ".join(over) + ")" if over else ""}.' + ('' if load is None else f' Load of the machine: {load if not isinstance(load, float) else round(load, 1)}.')
    lines = ['| Page | Budget, ms | First reader | Next reader | Statements | One asked at most | Slowest answer |', '|---|---:|---:|---:|---:|---:|---|']
    lines += [f'| {n} | {b:,} | {f:,.0f} | {a:,.0f} | {s} | {g} | `{w}` |' for _, n, b, f, a, s, g, w in sorted(rows, reverse=True)]
    grows = folder / 'grows.json'
    if grows.is_file():
        told = json.loads(grows.read_text())
        sizes = sorted(told['sizes'].items(), key=lambda one: one[1])
        more = [a for a, of in told['questions'].items() if (n := [of[o][0] for o, _ in sizes if o in of and of[o][0] > 0]) and max(n) > min(n) + 6]
        said += f' Asked in offices with {", ".join(str(n) for _, n in sizes)} employees, {len(more)} of {len(told["questions"])} addresses ask the database more in a larger one' + (': ' + ', '.join(f'`{a}`' for a in more) if more else '') + '.'
    return said + '\n\n' + '\n'.join(lines)


if (folder / 'pages.json').is_file():
    (folder / 'pages.md').write_text(pages(json.loads((folder / 'pages.json').read_text())) + '\n')

if (folder / 'picture.json').is_file():
    table = subprocess.run(['node', str(here / 'tools/office/measure.mjs'), '--table', str(folder / 'picture.json')], capture_output=True, text=True, check=True).stdout
    (folder / 'picture.md').write_text(table)

names = ['asked', 'pages', 'business', 'legal', 'center', 'workforce', 'queue', 'picture']
there = {n: (folder / f'{n}.md').read_text().strip() for n in names if (folder / f'{n}.md').is_file()}
print('Tables of', ', '.join(there) or 'nothing', 'in', folder)

if into is not None:
    text = into.read_text()
    for name, table in there.items():
        text, met = re.subn(rf'(<!-- measured: {name} -->\n).*?(<!-- end -->)', lambda m: m[1] + table + '\n' + m[2], text, flags=re.S)
        if met == 0:
            print(f'no mark for {name} in {into}', file=sys.stderr)
    into.write_text(text)
