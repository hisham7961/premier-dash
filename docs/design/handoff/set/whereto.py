#!/usr/bin/env python3
"""whereto.py RUNFOLDER…   the time its agents waited, by what they waited for: a command counts to the first of the kinds that it names."""
import json,sys,glob,os,re,collections
from datetime import datetime
T=lambda s: datetime.fromisoformat(s.replace('Z','+00:00')).timestamp()
KINDS=[('hand over',r'proof\.sh|join\.sh'),('app comes up',r'phone\.sh'),('app draws',r'draw\.sh|tap\.|drive'),('app tests',r'near-phone|flutter test'),('app analysis',r'analyze'),('web tests',r'near\.mjs|node --test'),('web server',r'dev\.sh|xserve\.sh|before\.sh'),('pictures of the web',r'snap|sheet|shot|room\.mjs|shift\.mjs|playwright'),('register',r'mine\.mjs|line\.mjs|coverage|lines\.mjs|still\.mjs|left\.py|told\.sh'),('sleep alone',r'^\s*sleep|tasks/')]
def kind(c):
    for k,p in KINDS:
        if re.search(p,c): return k
    return 'reading and writing'
al=collections.Counter(); an=collections.Counter()
for folder in sys.argv[1:]:
    for f in sorted(glob.glob(folder+'/agent-*.jsonl'),key=os.path.getmtime):
        asked={}; sums=collections.Counter(); n=collections.Counter(); first=last=None
        for l in open(f):
            try: o=json.loads(l)
            except Exception: continue
            t=o.get('timestamp')
            if not t: continue
            t=T(t); first=first or t; last=t; c=(o.get('message') or {}).get('content')
            if not isinstance(c,list): continue
            for b in c:
                if b.get('type')=='tool_use': asked[b['id']]=(t,str(b['input'].get('command') or b['input'].get('file_path') or b['name']))
                if b.get('type')=='tool_result' and b['tool_use_id'] in asked: s,w=asked[b['tool_use_id']]; k=kind(w); sums[k]+=t-s; n[k]+=1
        al.update(sums); an.update(n)
tot=sum(al.values())
for k,v in al.most_common(): print(f'{k:22} {v/60:6.0f} min {100*v/tot:4.0f}%  {an[k]:5} times, {v/an[k]:4.0f} s each')
