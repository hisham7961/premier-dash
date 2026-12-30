#!/usr/bin/env python3
"""spent.py RUNFOLDER   where the time of each agent went: thinking and writing, and waiting for its tools, by tool and by the first word of the command."""
import json,sys,glob,os,re
from datetime import datetime
from collections import defaultdict
t=lambda s: datetime.fromisoformat(s.replace('Z','+00:00')).timestamp()
total=defaultdict(float); count=defaultdict(int)
for f in sorted(glob.glob(sys.argv[1]+'/agent-*.jsonl')):
    calls={}; tool=0; first=last=None; n=0; by=defaultdict(float)
    spans=[]
    for l in open(f,encoding='utf8'):
        try: d=json.loads(l)
        except: continue
        if 'timestamp' not in d: continue
        at=t(d['timestamp']); first=first or at; last=at
        c=(d.get('message') or {}).get('content')
        if not isinstance(c,list): continue
        for x in c:
            if x.get('type')=='tool_use':
                cmd=x['input'].get('command','') if x['name']=='Bash' else ''
                kind=x['name']
                if cmd:
                    kind='pictures' if 'snap.mjs' in cmd else 'phone' if re.search(r'phone\.sh|flutter|dart ',cmd) else 'tests' if re.search(r'node --test|t\.sh|npm test|phpunit',cmd) else 'line' if 'line.mjs' in cmd else 'build' if re.search(r'npm run|vite build|eslint',cmd) else 'own script' if re.search(r'node [^ ]*\.mjs',cmd) else 'grep/sed'
                calls[x['id']]=(at,kind)
            elif x.get('type')=='tool_result' and x.get('tool_use_id') in calls:
                a,k=calls.pop(x['tool_use_id']); spans.append((a,at)); by[k]+=at-a; total[k]+=at-a; count[k]+=1; n+=1
    # the time in which at least one tool ran
    spans.sort(); busy=0; end=0
    for a,b in spans:
        if b>end: busy+=b-max(a,end); end=b
    if first: print(os.path.basename(f)[6:14], f'{(last-first)/60:5.0f} min, tools {busy/60:4.0f} min ({100*busy/max(1,last-first):3.0f}%), {n} calls;', ', '.join(f'{k} {v/60:.0f}' for k,v in sorted(by.items(),key=lambda p:-p[1])[:6]))
print('all:', ', '.join(f'{k} {v/60:.0f} min in {count[k]} ({v/max(1,count[k]):.0f} s each)' for k,v in sorted(total.items(),key=lambda p:-p[1])))
