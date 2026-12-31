#!/usr/bin/env python3
"""where.py RUNFOLDER…   what the time of each agent went into: its own thinking and writing, or waiting for what it had started (and the slowest of that)."""
import json,sys,glob,os
from datetime import datetime
T=lambda s: datetime.fromisoformat(s.replace('Z','+00:00')).timestamp()
for folder in sys.argv[1:]:
    names={}
    for l in open(folder+'/journal.jsonl'):
        o=json.loads(l)
        if o['type']=='started': names[o['agentId']]=o.get('label','?')
    for f in sorted(glob.glob(folder+'/agent-*.jsonl'),key=os.path.getmtime):
        a=os.path.basename(f)[6:-6]; asked={}; tool=0; first=last=None; slow=[]; spans=[]
        for l in open(f):
            try: o=json.loads(l)
            except Exception: continue
            t=o.get('timestamp'); 
            if not t: continue
            t=T(t); first=first or t; last=t; c=(o.get('message') or {}).get('content')
            if not isinstance(c,list): continue
            for b in c:
                if b.get('type')=='tool_use': asked[b['id']]=(t,b['name'],str(b['input'].get('command') or b['input'].get('file_path') or '')[:90].replace('\n',' '))
                if b.get('type')=='tool_result' and b['tool_use_id'] in asked: s,n,w=asked[b['tool_use_id']]; spans.append((s,t)); slow.append((t-s,w))
        spans.sort(); end=0
        for s,t in spans:
            if t>end: tool+=t-max(s,end); end=t
        if first: print(f"{names.get(a,a)[:28]:28} {(last-first)/60:5.0f} min, {100*tool/max(1,last-first):3.0f}% waiting for programs, {len(slow)} of them; slowest "+' | '.join(f'{x[0]:.0f}s {x[1]}' for x in sorted(slow,reverse=True)[:2]))
