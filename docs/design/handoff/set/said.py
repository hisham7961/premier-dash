#!/usr/bin/env python3
"""said.py RUNFOLDER [N]   the whole hand-in of agent N (the last one unless said), a line for each thing."""
import json,sys
names,out={},[]
for l in open(f'{sys.argv[1]}/journal.jsonl'):
    o=json.loads(l)
    if o['type']=='started': names[o['agentId']]=o.get('label','?')
    elif o['type'] in('result','error','failed'): out.append((names.get(o.get('agentId'),'?'),o.get('result',o.get('error'))))
n=int(sys.argv[2]) if len(sys.argv)>2 else len(out); who,r=out[n-1]; print(f'{n}. {who}')
if not isinstance(r,dict): print(str(r)[:3000]); sys.exit()
for k,v in r.items():
    v=v if isinstance(v,list) else [v]
    if v: print('##',k)
    for x in v: print('-',(x if isinstance(x,str) else json.dumps(x,ensure_ascii=False))[:900])
