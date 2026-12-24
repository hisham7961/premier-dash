#!/usr/bin/env python3
"""Which agents of a workflow run have handed in. Usage: hands-in.py RUN…  (full answers with -v)"""
import json,sys,glob
v='-v' in sys.argv
for run in [a for a in sys.argv[1:] if a!='-v']:
    p=glob.glob(f'/root/.claude/projects/-home-user-premier-dash/*/subagents/workflows/{run}/journal.jsonl')
    lab={};done={}
    for l in open(p[0]):
        d=json.loads(l)
        if d.get('type')=='started': lab[d['agentId']]=d.get('label')
        elif d.get('type')=='result': done[d['agentId']]=d.get('result')
    for a,n in lab.items():
        r=done.get(a)
        print(f"{run[:11]} {n}: "+('running' if a not in done else 'done '+str((r or {}).get('commit') if isinstance(r,dict) else r)[:90]))
        if v and a in done: print(json.dumps(r,ensure_ascii=False)[:6000])
