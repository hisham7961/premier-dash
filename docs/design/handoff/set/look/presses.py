# presses.py CENTER ADDRESS [WINDOW=ar.desktop] [READER=owner] : what the tour pressed on an address in both releases, in their order, with how many asks each sent
import json,sys
A='/tmp/premier-v4/tmp/design/away'; c,adr=sys.argv[1:3]; w=sys.argv[3] if len(sys.argv)>3 else 'ar.desktop'; r=sys.argv[4] if len(sys.argv)>4 else 'owner'
def load(b):
    try: return json.load(open(f'{b}/{r}.{adr}.{w}.json'))
    except FileNotFoundError: return None
for n,b in (('before',f'{A}/before/says'),('after',f'{A}/after-design/{c}/says')):
    d=load(b); print('==',n); 
    if not d: print('  not there'); continue
    ps=d['presses']; print('  ',len(ps),'presses, left',d.get('left'),'forms',json.dumps(d.get('forms'),ensure_ascii=False)[:300],'seconds',d.get('seconds'))
    for p in (ps if isinstance(ps,list) else list(ps.items())):
        s=json.dumps(p,ensure_ascii=False); print('  ',s[:230])
