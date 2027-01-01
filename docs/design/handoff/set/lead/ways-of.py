"""ways-of.py FOLDER [NAME] : of each record: how many presses, what is left, how long, what is sent, and with NAME every press"""
import json,glob,sys
for f in sorted(glob.glob(sys.argv[1]+'/*.json')):
    r=json.load(open(f))
    if not isinstance(r,dict) or 'name' not in r: continue
    if len(sys.argv)>2 and sys.argv[2]!=r['name']: continue
    sent=sorted({a['method']+' '+a['to'].split('?')[0] for p in r['presses'] for a in p.get('asks',[]) if a.get('method','GET')!='GET'})
    print(r['name'],r.get('address'),'presses',len(r['presses']),'left',r.get('left'),'seconds',r.get('seconds'),'under it',sum(p['path'][-1]=='under it' for p in r['presses']),sent)
    if len(sys.argv)>2:
        for p in r['presses']: print('   ',' > '.join(x[:44] for x in p['path'])[:200],'|',p.get('told',''),(p.get('form') or '')[:24],len(p.get('things') or []),[a['method']+' '+a['to'][:90] for a in p.get('asks',[]) if a.get('method')!='GET'] or '')
