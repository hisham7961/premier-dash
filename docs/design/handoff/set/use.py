"""use.py [FROM] — what this machine used of the account, by half hours, weighed by the usual prices of the kinds (dollars for a million: 5 in, 25 out, 6.25 or 10 written, 0.5 read)."""
import json,glob,time,datetime,os,sys,collections
B=os.path.dirname(max(glob.glob('/root/.claude/projects/*/*.jsonl'),key=os.path.getmtime))
start=datetime.datetime.fromisoformat((sys.argv[1] if len(sys.argv)>1 else time.strftime('%Y-%m-%dT00:00',time.gmtime()))+':00+00:00').timestamp()
half=collections.OrderedDict(); lead=collections.Counter(); kinds=collections.Counter()
for f in glob.glob(B+'/*.jsonl')+glob.glob(B+'/*/subagents/**/*.jsonl',recursive=True):
    if f.endswith('journal.jsonl'): continue
    last={}
    for line in open(f,errors='replace'):
        if '"usage"' not in line: continue
        try: d=json.loads(line)
        except Exception: continue
        m=d.get('message') or {}; u=m.get('usage')
        if not u or not d.get('timestamp'): continue
        last[m.get('id')]=(datetime.datetime.fromisoformat(d['timestamp'].replace('Z','+00:00')).timestamp(),u)
    for t,u in last.values():
        if t<start: continue
        w=u.get('cache_creation') or {}; long=w.get('ephemeral_1h_input_tokens',0); short=u.get('cache_creation_input_tokens',0)-long
        parts={'out':u.get('output_tokens',0)*25,'written':short*6.25+long*10,'read':u.get('cache_read_input_tokens',0)*.5,'in':u.get('input_tokens',0)*5}
        c=sum(parts.values())/1e6; b=int((t-start)//1800); half[b]=half.get(b,0)+c
        for k,v in parts.items(): kinds[k]+=v/1e6
        lead['lead' if '/subagents/' not in f else 'workers']+=c
total=0
for b in sorted(half):
    total+=half[b]; print(datetime.datetime.fromtimestamp(start+b*1800,datetime.UTC).strftime('%H:%M'),f'{half[b]:7.2f}  {total:8.2f}')
print({k:round(v,1) for k,v in lead.items()},{k:round(v,1) for k,v in kinds.items()})
