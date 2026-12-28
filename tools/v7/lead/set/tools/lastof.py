import json,sys
last=[]
n=int(sys.argv[2]) if len(sys.argv)>2 else 8
for l in open(sys.argv[1],encoding='utf-8'):
    try: m=json.loads(l)
    except Exception: continue
    c=(m.get('message') or {}).get('content')
    if isinstance(c,list):
        for b in c:
            t0=m.get('timestamp','')[11:19]
            if b.get('type')=='text': last.append((t0,'T',b['text'][:400]))
            if b.get('type')=='tool_use': last.append((t0,'U',json.dumps(b['input'],ensure_ascii=False)[:300]))
            if b.get('type')=='tool_result':
                t=b.get('content'); t=t if isinstance(t,str) else ' '.join(x.get('text','') for x in (t or []) if isinstance(x,dict))
                last.append((t0,'R',t[-300:]))
for x in last[-n:]: print(*x)
