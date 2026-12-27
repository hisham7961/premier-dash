#!/bin/bash
# who.sh RUN… — which agents of a workflow run now, which have ended.
D=/root/.claude/projects/-home-user-premier-dash/d38f1dfa-be70-533d-867c-bf97f8e0772d/subagents/workflows
for w in "$@"; do python3 - "$D/$w" <<'P'
import json,sys,os,datetime
d=sys.argv[1]; on={}; done=[]
for l in open(d+'/journal.jsonl'):
    e=json.loads(l)
    if e.get('type')=='started': on[e['agentId']]=e['label']
    elif e.get('agentId') in on: done.append(on.pop(e['agentId']))
now=datetime.datetime.now().timestamp()
print(os.path.basename(d),'| on:',', '.join(f"{v} ({int((now-os.path.getmtime(f'{d}/agent-{k}.jsonl'))/60)}m)" if os.path.exists(f'{d}/agent-{k}.jsonl') else v for k,v in on.items()),'| ended:',', '.join(done))
P
done
