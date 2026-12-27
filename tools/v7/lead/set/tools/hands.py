"""hands.py: gather what the lanes handed in (figures that change, open points, what to look at) out of the journals of their workflows."""
import json, glob, sys, pathlib
base = '/root/.claude/projects/-home-user-premier-dash/d38f1dfa-be70-533d-867c-bf97f8e0772d/subagents/workflows/'
runs = {'money': 'wf_64767e9f-e02', 'stock': 'wf_24cec5ee-1ca', 'tax1': 'wf_09e5f319-af6', 'books': 'wf_9b9b85d8-bbc', 'access': 'wf_236c4484-f6c',
        'work': 'wf_ea0c8dca-2e0', 'journal': 'wf_89f575cd-ff8', 'gateway': 'wf_0ae0270a-526', 'menu': 'wf_d6f23b88-c91', 'aifix': 'wf_6c54b552-196', 'fastlaw': 'wf_cef0026c-a56'}
want = sys.argv[1] if len(sys.argv) > 1 else 'figures_that_change'
only = sys.argv[2:] 
for lane, run in runs.items():
    if only and lane not in only: continue
    f = pathlib.Path(base + run + '/journal.jsonl')
    if not f.exists(): continue
    n = 0
    for line in f.read_text().splitlines():
        d = json.loads(line)
        if d.get('type') != 'result': continue
        n += 1
        r = d.get('result') or d.get('value') or {}
        if isinstance(r, str):
            try: r = json.loads(r)
            except Exception: r = {}
        for x in r.get(want, []) if isinstance(r.get(want), list) else [r.get(want)]:
            if x: print(f'- {lane}.{n}: {x}')
