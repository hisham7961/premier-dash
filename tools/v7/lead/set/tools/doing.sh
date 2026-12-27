#!/usr/bin/env bash
# What the engineers did last, by the descriptions of their tool calls. [LINES]
python3 - "${1:-5}" <<'PY'
import glob,json,os,sys
base='/root/.claude/projects/-home-user-premier-dash/d38f1dfa-be70-533d-867c-bf97f8e0772d/subagents/workflows/'
for name,run in (('q3','wf_d503ee37-8a8'),('fixrules','wf_2b411241-080'),('pages','wf_dbdf380e-b89')):
    files=glob.glob(base+run+'/agent-*.jsonl')
    if not files: continue
    f=max(files,key=os.path.getmtime)
    last=[]
    for line in open(f,encoding='utf-8'):
        try: o=json.loads(line)
        except Exception: continue
        c=(o.get('message') or {}).get('content')
        if isinstance(c,list):
            for b in c:
                if b.get('type')=='tool_use':
                    i=b.get('input') or {}; last.append((o.get('timestamp','')[11:19],str(i.get('description') or i.get('command') or b.get('name'))[:120].replace('\n',' ')))
                elif b.get('type')=='text' and o.get('type')=='assistant' and b['text'].strip():
                    last.append((o.get('timestamp','')[11:19],'says: '+b['text'].strip()[:200].replace('\n',' ')))
    print('==',name); [print('  ',*x) for x in last[-int(sys.argv[1]):]]
PY
