#!/usr/bin/env python3
"""handin.py RUN KEY [N] — print the results of a run that hold KEY (findings, mended, done …), short: the last N (1)."""
import json,sys
base='/root/.claude/projects/-home-user-premier-dash/d38f1dfa-be70-533d-867c-bf97f8e0772d/subagents/workflows/'
run,key=sys.argv[1:3]; n=int(sys.argv[3]) if len(sys.argv)>3 else 1
out=[]
for l in open(base+run+'/journal.jsonl'):
    r=json.loads(l)
    if r.get('type')=='result' and isinstance(r.get('result'),dict) and key in r['result']: out.append(r['result'])
for v in out[-n:]:
    for k,x in v.items():
        if isinstance(x,list):
            for i in x:
                if isinstance(i,dict): print(' ',k,'·',i.get('id',''),i.get('severity',''),str(i.get('title',i))[:260])
                else: print(' ',k,'·',str(i)[:300])
        else: print(' ',k,'·',str(x)[:500])
