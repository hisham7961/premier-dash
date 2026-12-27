#!/usr/bin/env python3
"""finding.py [AREA [NUMBER]] — what the bounded review found, one area or one finding with what the second reader said."""
import json, sys, os
f = os.environ.get('REVIEW', '/tmp/premier-v4/reports/review-one.json')
d = {a['key']: a for a in json.load(open(f))}
if len(sys.argv) == 1:
    for k, a in d.items(): print(k, len(a['findings']), 'findings')
    sys.exit()
a = d[sys.argv[1]]
def show(i):
    x = a['findings'][i]
    print(f"\n=== {i} [{x['severity']}] {x['title']}\n{x['file']}:{x.get('line','')}")
    for k in ('course', 'why', 'tried', 'fix'):
        if x.get(k): print(f"{k.upper()}: {x[k] if isinstance(x[k], str) else json.dumps(x[k], ensure_ascii=False)}")
    for v in a['verdicts']:
        if v.get('index') == i: print(f"SECOND READER: {v['verdict']} {v.get('severity','')}\n  {v['reason']}\n  FIX: {v['fix']}")
if len(sys.argv) > 2: show(int(sys.argv[2])); sys.exit()
for i in range(len(a['findings'])): show(i)
for k in ('also', 'holds', 'testsRun', 'notLookedAt'):
    print(f'\n=== {k}')
    for x in a[k]: print('-', x if isinstance(x, str) else json.dumps(x, ensure_ascii=False))
