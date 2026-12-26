#!/usr/bin/env python3
"""Writes what the three modules of V7 import today into the two maps that say it: `ModuleBoundaryTest` and `ARCHITECTURE.md` §2.

    python3 tools/v7/lead/boundaries.py

What a module may ever import is another question and is held by `EnterpriseBoundaryTest`: this never widens it.
"""
import pathlib, re

T = pathlib.Path(__file__).resolve().parents[3]
DOMAIN = T / 'backend/app/Domain'


def used_by(module):
    found = set()
    for source in (DOMAIN / module).rglob('*.php'):
        for used, part in re.findall(r'^use (?:function |const )?App\\Domain\\(\w+)\\(\w+)', source.read_text(encoding='utf-8'), flags=re.M):
            # What everybody may use without saying so: KERNEL of the test.
            if used not in (module, 'Support') and (used, part) != ('Analytics', 'Support'):
                found.add(used)
    return sorted(found)


test, page = T / 'backend/tests/Architecture/ModuleBoundaryTest.php', T / 'ARCHITECTURE.md'
rows, table = test.read_text(encoding='utf-8'), page.read_text(encoding='utf-8')
for module in ('Connect', 'Enterprise', 'Fabric'):
    names = used_by(module)
    rows, one = re.subn(rf"^        '{module}' => \[.*\],$", lambda _: f"        '{module}' => [" + ', '.join(f"'{n}'" for n in names) + '],', rows, flags=re.M)
    table, two = re.subn(rf'^(\| `{module}` \| .* \| )[^|]*\|$', lambda m: m[1] + (', '.join(f'`{n}`' for n in names) or '—') + ' |', table, flags=re.M)
    assert (one, two) == (1, 1), (module, one, two)
    print(module, names)
test.write_text(rows, encoding='utf-8')
page.write_text(table, encoding='utf-8')
