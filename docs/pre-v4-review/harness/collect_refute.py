import json, os
RUNS = ['wf_38ef9693-96a','wf_7da8e4ac-e32','wf_763f0510-05c','wf_a834af29-0b3']
BASE = '/root/.claude/projects/-home-user-premier-dash/bd74c377-1e2c-5dd8-ac36-e58b8af53f4a/subagents/workflows/'
out=[]
for r in RUNS:
    p = BASE+r+'/journal.jsonl'
    if not os.path.exists(p): continue
    for line in open(p):
        try: e=json.loads(line)
        except: continue
        if e.get('type')!='result': continue
        v=e.get('value') or e.get('result') or {}
        if isinstance(v,dict) and 'verdicts' in v:
            out.append(v)
json.dump(out, open('refutations.json','w'), indent=1)
n=sum(len(r.get('verdicts') or []) for r in out)
print('refuter reports:', len(out), 'verdicts:', n)
for r in out: print('  ', r.get('batch'), len(r.get('verdicts') or []))
