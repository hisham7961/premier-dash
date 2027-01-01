#!/usr/bin/env python3
"""await-lead.py [--not=KEY,KEY] [--most=MINUTES] [--also=FILE] WF…   wakes the lead only for what wants the lead, where await-any.sh ends at every hand-in: a worker that broke,
a judge who names what goes wrong on every page, a piece that begins though it is not to begin here (--not),
a word in FILE (--also: what whole.py says when it ends), and in any case after MOST minutes (90).
What the others hand in is told in a line each when it ends; the lanes pass it on by themselves."""
import glob,json,os,sys,time
runs=[a for a in sys.argv[1:] if a.startswith('wf_')]; opt=dict(a[2:].split('=',1) for a in sys.argv[1:] if a.startswith('--') and '=' in a)
bar=set(filter(None,opt.get('not','').split(','))); most=float(opt.get('most',90)); began=time.time(); seen={}; said=[]
def lines(run):
    f=max(glob.glob(f'/root/.claude/projects/*/*/subagents/workflows/{run}/journal.jsonl'),key=os.path.getmtime); out=[]
    for l in open(f,encoding='utf8'):
        try: out.append(json.loads(l))
        except ValueError: pass
    return out
def names(all_): return {o['agentId']:o.get('label','?') for o in all_ if o.get('type')=='started'}
for r in runs: seen[r]=len(lines(r))
why=''
while not why:
    time.sleep(20)
    for r in runs:
        all_=lines(r); name=names(all_)
        for o in all_[seen[r]:]:
            who=name.get(o.get('agentId'),'?'); at=time.strftime('%H:%M',time.gmtime())
            if o.get('type')=='started' and who.split(':')[0] in bar: why=f'{who} BEGINS in {r}: it is not to begin here'
            elif o.get('type') in ('error','failed'): why=f'{who} BROKE in {r}: {str(o)[:300]}'
            elif o.get('type')=='result':
                res=o.get('result'); res=res if isinstance(res,dict) else {}
                said.append(f"{at} {who}: {len(res.get('pages') or [])} pages, back {len(res.get('back') or [])}, left {len(res.get('left') or [])}  {str(res.get('commit') or '')[:9]}")
                if not o.get('result'): why=f'{who} handed in NOTHING in {r}'
                elif res.get('everywhere'): why=f"{who} in {r} names for every page:\n"+'\n'.join('- '+(x if isinstance(x,str) else json.dumps(x,ensure_ascii=False))[:500] for x in res['everywhere'])
        seen[r]=len(all_)
    if not why and opt.get('also') and os.path.exists(opt['also']) and os.path.getsize(opt['also'])>0: time.sleep(2); why=open(opt['also'],encoding='utf8').read()[:5000]
    if not why and time.time()-began>most*60: why=f'{most:.0f} minutes went by'
print(why); print('\n'.join(said) or 'nobody handed in')
