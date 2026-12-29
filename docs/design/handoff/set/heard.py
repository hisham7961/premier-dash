#!/usr/bin/env python3
"""heard.py RUNFOLDER [--since N] — what the agents of a wave have handed in, one line each: who, how long, and the head of what they say."""
import json, sys, os
folder = sys.argv[1]; since = int(sys.argv[sys.argv.index('--since') + 1]) if '--since' in sys.argv else 0
names, out = {}, []
for line in open(f'{folder}/journal.jsonl'):
    one = json.loads(line)
    if one['type'] == 'started': names[one['agentId']] = one.get('label', '?')
    elif one['type'] in ('result', 'error', 'failed'):
        said = one.get('result', one.get('error'))
        if isinstance(said, dict): said = ' | '.join(f'{k}: {json.dumps(v, ensure_ascii=False) if not isinstance(v, str) else v}' for k, v in said.items())
        out.append((names.get(one.get('agentId'), '?'), one['type'], str(said)))
for at, (name, kind, said) in enumerate(out):
    if at >= since: print(f'{at + 1}. {name} [{kind}] {said[:int(os.environ.get("LONG", "700"))]}')
if '--count' in sys.argv: print(len(out))
