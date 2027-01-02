# where the time of each agent of a run goes: waiting for tools or writing
import json,sys,glob,os,datetime as d
def t(x): return d.datetime.fromisoformat(x.replace('Z','+00:00')).timestamp()
for run in sys.argv[1:]:
    F=max(__import__('glob').glob(f'/root/.claude/projects/*/*/subagents/workflows/{run}'),key=__import__('os').path.getmtime)
    for f in sorted(glob.glob(F+'/agent-*.jsonl'),key=os.path.getmtime)[-4:]:
        open_={}; wait=0; first=last=None; n=0; slow=[]
        spans=[]
        for l in open(f,encoding='utf8'):
            try: o=json.loads(l)
            except: continue
            ts=o.get('timestamp'); 
            if not ts: continue
            ts=t(ts); first=first or ts; last=ts
            c=o.get('message',{}).get('content')
            if not isinstance(c,list): continue
            for b in c:
                if b.get('type')=='tool_use': open_[b['id']]=(ts,b['name'],(b.get('input') or {}).get('command','')[:70]); n+=1
                elif b.get('type')=='tool_result' and b.get('tool_use_id') in open_:
                    s,name,cmd=open_.pop(b['tool_use_id']); spans.append((s,ts)); slow.append((ts-s,cmd))
        spans.sort(); cur=None
        for s,e in spans:
            if cur is None or s>cur[1]:
                if cur: wait+=cur[1]-cur[0]
                cur=[s,e]
            else: cur[1]=max(cur[1],e)
        if cur: wait+=cur[1]-cur[0]
        tot=(last-first) or 1
        print(run[-3:],os.path.basename(f)[6:16],f'{tot/60:.0f} min, tools {wait/60:.0f} min ({100*wait/tot:.0f}%), {n} calls; slowest:',' | '.join(f'{x:.0f}s {c}' for x,c in sorted(slow,reverse=True)[:3]))
