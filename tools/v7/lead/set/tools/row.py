#!/usr/bin/env python3
"""row.py ID… [--short]: what the matrix holds about single rows: the requirement, what would show it, state, evidence, tests, what remains."""
import json, re, sys
d = json.load(open('tools/v4/delivered.json', encoding='utf-8')); e = json.load(open('tools/v4/extraction.json', encoding='utf-8'))
rows, names = {}, {}
def walk(o):
    if isinstance(o, dict):
        for k, v in o.items():
            if re.fullmatch(r'R\d+\.\d+', k) and isinstance(v, dict): rows[k] = v
            else: walk(v)
def named(o):
    if isinstance(o, dict):
        if re.fullmatch(r'R\d+\.\d+', str(o.get('id', ''))): names[o['id']] = o
        for v in o.values(): named(v)
    elif isinstance(o, list):
        for v in o: named(v)
walk(d); named(e)
short = '--short' in sys.argv
for i in [a for a in sys.argv[1:] if a.startswith('R')]:
    n, r = names.get(i, {}), rows.get(i, {})
    print(f"## {i} [{r.get('state')}] landed {r.get('landed')}")
    for k, v in n.items():
        if k in ('id', 'section') or not v: continue
        if short and k not in ('requirement', 'acceptance'): continue
        print(f"  {k}: {str(v)[:700]}")
    for k in ('evidence', 'remaining'):
        if r.get(k): print(f"  >{k}: {r[k][:1600]}")
    print('  >tests:', r.get('tests'))
