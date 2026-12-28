"""What a reading found and what was mended: readjournal.py RUN [--full]"""
import json,sys
p='/root/.claude/projects/-home-user-premier-dash/d38f1dfa-be70-533d-867c-bf97f8e0772d/subagents/workflows/%s/journal.jsonl'%sys.argv[1]
full='--full' in sys.argv
for l in open(p,encoding='utf-8'):
    d=json.loads(l); r=d.get('result')
    if isinstance(r,str):
        try: r=json.loads(r)
        except Exception: pass
    if not isinstance(r,dict): continue
    if 'findings' in r:
        print('== found'); [print('  %s [%s%s] %s'%(f['id'],f['severity'],'' if f['shown'] else ', not shown',f['title'][:170])) for f in r['findings']]
        print('  not tried: '+' | '.join(x[:160] for x in r.get('not_tried',[])))
    elif 'mended' in r:
        for k in ('commit','mended','refused','open','look_at','tests'):
            v=r.get(k,''); print('== '+k); print(v if isinstance(v,str) else '\n'.join('- '+(x if full else x[:420]) for x in v))
    elif full:
        for k in ('commit','done','contracts','open','look_at','tests'):
            v=r.get(k,''); print('== '+k); print(v if isinstance(v,str) else '\n'.join('- '+x[:420] for x in v))
