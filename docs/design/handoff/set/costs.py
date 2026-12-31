"""costs.py — what each worker of this day cost (weighed as in use.py), how many steps, how long its context was, and what the money went for."""
import json,glob,os,collections,datetime
import sys
B=max(glob.glob('/root/.claude/projects/*/*.jsonl'),key=os.path.getmtime)[:-6]   # the session that writes now
names={}
for j in glob.glob(B+'/subagents/workflows/*/journal.jsonl'):
    for line in open(j):
        d=json.loads(line)
        if d.get('type')=='started': names[d['agentId']]=d.get('label','?')
rows=[]
for f in glob.glob(B+'/subagents/**/agent-*.jsonl',recursive=True):
    last={}; res=collections.Counter(); tool={}
    for line in open(f,errors='replace'):
        try: d=json.loads(line)
        except Exception: continue
        m=d.get('message') or {}; u=m.get('usage')
        if u: last[m.get('id')]=(d['timestamp'],u)
        for p in (m.get('content') if isinstance(m.get('content'),list) else []) or []:
            if p.get('type')=='tool_use': tool[p['id']]=p['name']
            if p.get('type')=='tool_result':
                c=p.get('content'); n=len(c) if isinstance(c,str) else sum(len(x.get('text','')) if x.get('type')=='text' else 6000 for x in c or [])
                res[tool.get(p.get('tool_use_id'),'?')]+=n
    if not last: continue
    seq=sorted(last.values(),key=lambda x:x[0]); o=w=r=0; ctx=[]
    for t,u in seq:
        cc=u.get('cache_creation') or {}; lo=cc.get('ephemeral_1h_input_tokens',0); sh=u.get('cache_creation_input_tokens',0)-lo
        o+=u.get('output_tokens',0)*25/1e6; w+=(sh*6.25+lo*10)/1e6; r+=u.get('cache_read_input_tokens',0)*.5/1e6
        ctx.append(u.get('cache_read_input_tokens',0)+u.get('cache_creation_input_tokens',0)+u.get('input_tokens',0))
    who=os.path.basename(f)[6:-6]
    rows.append((seq[0][0][11:16],names.get(who,'?'),len(ctx),ctx[0]//1000,sum(ctx)//len(ctx)//1000,ctx[-1]//1000,o,w,r,o+w+r))
rows.sort()
for x in rows: print(f'{x[0]} {x[1]:24} {x[2]:4} steps  first {x[3]:4}k  mean {x[4]:4}k  last {x[5]:4}k   out {x[6]:5.2f}  written {x[7]:5.2f}  read {x[8]:5.2f}   = {x[9]:6.2f}')
n=len(rows); print(n,'workers', round(sum(x[9] for x in rows),1), 'steps', sum(x[2] for x in rows))
