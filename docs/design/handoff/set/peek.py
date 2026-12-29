#!/usr/bin/env python3
"""peek.py RUNFOLDER — each agent that works now: its task, the steps it took, how long its context is, how long ago it did something, and what it said or did last."""
import json, sys, os, time, glob
folder = sys.argv[1]; done, names = set(), {}
for line in open(f'{folder}/journal.jsonl'):
    one = json.loads(line)
    if one['type'] == 'started': names[one['agentId']] = one.get('label', '?')
    elif 'agentId' in one: done.add(one['agentId'])
for who, name in names.items():
    file = f'{folder}/agent-{who}.jsonl'
    if who in done or not os.path.exists(file): continue
    steps = context = written = 0; last = ''; seen = set()
    for line in open(file):
        try: one = json.loads(line)
        except ValueError: continue
        said = one.get('message') or {}
        if one.get('type') != 'assistant': continue
        use = said.get('usage') or {}
        if said.get('id') not in seen:
            seen.add(said.get('id')); context = use.get('input_tokens', 0) + use.get('cache_read_input_tokens', 0) + use.get('cache_creation_input_tokens', 0)
        written += use.get('output_tokens', 0) if said.get('stop_reason') else 0
        for part in said.get('content') or []:
            if part.get('type') == 'tool_use':
                steps += 1; last = f"{part['name']}: {str(part['input'].get('description') or part['input'].get('file_path') or part['input'])[:110]}"
            elif part.get('type') == 'text' and part['text'].strip(): last = 'says: ' + part['text'].strip().replace('\n', ' ')[:160]
    print(f"{name:22} {steps:4} steps {context // 1000:4}k context, {int(time.time() - os.path.getmtime(file)):4} s ago  {last}")
