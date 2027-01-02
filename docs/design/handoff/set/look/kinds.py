import json,sys,glob,os,re,datetime as d,collections
def t(x): return d.datetime.fromisoformat(x.replace('Z','+00:00')).timestamp()
K=[('flutter test',r'flutter test'),('flutter analyze',r'flutter analyze|dart analyze'),('drawn/phone.sh',r'drawn\.sh|phone\.sh'),('prove/proof',r'prove\.mjs|proof\.sh'),('near',r'near(-phone)?\.'),('dev.sh',r'dev\.sh'),('snap/shots',r'snap\.mjs|look\.mjs|playwright|shot'),('vite/build',r'npm run build|vite'),('node --test',r'node --test'),('sleep',r'\bsleep \d'),('artisan/psql',r'artisan|psql')]
tot=collections.Counter(); cnt=collections.Counter()
hours=float(sys.argv[1]); import time
for run in sys.argv[2:]:
    F=max(__import__('glob').glob(f'/root/.claude/projects/*/*/subagents/workflows/{run}'),key=__import__('os').path.getmtime)
    for f in glob.glob(F+'/agent-*.jsonl'):
        if os.path.getmtime(f)<time.time()-hours*3600: continue
        open_={}
        for l in open(f,encoding='utf8'):
            try: o=json.loads(l)
            except: continue
            if not o.get('timestamp'): continue
            ts=t(o['timestamp']); c=o.get('message',{}).get('content')
            if not isinstance(c,list): continue
            for b in c:
                if b.get('type')=='tool_use': open_[b['id']]=(ts,(b.get('input') or {}).get('command',b['name']))
                elif b.get('type')=='tool_result' and b.get('tool_use_id') in open_:
                    s,cmd=open_.pop(b['tool_use_id']); k=next((k for k,r in K if re.search(r,cmd)),'other'); tot[k]+=ts-s; cnt[k]+=1
for k,v in tot.most_common(): print(f'{k:18} {v/60:6.0f} min in {cnt[k]:4} calls, {v/max(cnt[k],1):5.0f} s each')
