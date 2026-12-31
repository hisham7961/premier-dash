# form.py CENTER ADDRESS 'PRESS' [WINDOW] [READER] : what is told of the form a press opens, and where a form of that mark was gone through in the same window
import json,sys,glob
A='/tmp/premier-v4/tmp/design/away'; c,adr,press=sys.argv[1:4]; w=sys.argv[4] if len(sys.argv)>4 else 'ar.desktop'; r=sys.argv[5] if len(sys.argv)>5 else 'owner'
for n,b in (('before',f'{A}/before/says'),('after',f'{A}/after-design/{c}/says')):
    d=json.load(open(f'{b}/{r}.{adr}.{w}.json')); ps=[p for p in d['presses'] if p['path'] and p['path'][-1]==press]
    for p in ps[:2]:
        print('==',n,p['path'],{k:v for k,v in p.items() if k not in('things','asks','path')},len(p['things']),'things'); print('   ',' | '.join(f"{t['kind']}:{t.get('n','')[:40]}" for t in p['things'])[:1500])
        f=p.get('form')
        if not f: continue
        for g in glob.glob(f'{b}/{r}.*.{w}.json'):
            s=open(g).read()
            if f not in s: continue
            e=json.loads(s)
            for q in e['presses']:
                if q.get('form')==f and not q.get('told'): print('   gone through at',e['address'],q['path'],[x['path'][len(q['path']):] for x in e['presses'] if x['path'][:len(q['path'])]==q['path'] and len(x['path'])>len(q['path'])][:12])
