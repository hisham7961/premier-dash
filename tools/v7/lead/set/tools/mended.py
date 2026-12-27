"""mended.py RUN [PIECE] — what the last repairs of a run hand in, short."""
import json,sys
run=sys.argv[1]; want=sys.argv[2] if len(sys.argv)>2 else None
base='/root/.claude/projects/-home-user-premier-dash/d38f1dfa-be70-533d-867c-bf97f8e0772d/subagents/workflows/'
import glob
f=glob.glob(base+run+'*/journal.jsonl')[0]
for l in open(f):
    d=json.loads(l)
    r=d.get('result')
    if d.get('type')=='result' and isinstance(r,dict) and 'mended' in r:
        if want and want not in json.dumps(r)[:4000]: continue
        print('=====',r.get('commit','')[:120])
        for k in ('mended','refused','open','look_at'):
            for x in r.get(k,[]): print(' ',k,'·',x[:420])
        print('  tests ·',r.get('tests','')[:900])
