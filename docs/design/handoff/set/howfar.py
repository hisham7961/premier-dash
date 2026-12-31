"""How far the redesign is, counted in the register: howfar.py [TREE …]   (TREE as dn3; without one, what is joined and, beside it, what stands in the builders' trees and is not joined yet)."""
import json,glob,collections,sys,os
W='/tmp/premier-v4/wt/'
def read(tree):
    out={}
    for f in glob.glob(f'{W}{tree}/docs/design/coverage/done/*.json'):
        try: d=json.load(open(f))
        except Exception: continue
        for k,v in (d.items() if isinstance(d,dict) else []): out.setdefault(k,{}).update(v if isinstance(v,dict) else {})
    return out
R=json.load(open(W+'design/docs/design/coverage/register.json'))
side=lambda r:'app' if r['kind'] in('screen','sheet','phone') or r['id'].split(':')[0].startswith('phone') else 'web'
base=read('design'); trees=sys.argv[1:] or [t for t in os.listdir(W) if t not in('design','before') and os.path.isdir(W+t+'/docs/design/coverage/done')]
more=collections.defaultdict(dict)
for t in trees:
    for k,v in read(t).items():
        for a in('rethought','judged'):
            if v.get(a) and not base.get(k,{}).get(a): more[k][a]=t
def row(name,rs):
    n=len(rs); r=sum(bool(base.get(x['id'],{}).get('rethought')) for x in rs); j=sum(bool(base.get(x['id'],{}).get('judged')) for x in rs)
    r2=sum('rethought' in more.get(x['id'],{}) for x in rs); j2=sum('judged' in more.get(x['id'],{}) for x in rs)
    print(f'{name:34} {n:5} redesigned {r:5} (+{r2} in the trees) judged {j:5} (+{j2})')
row('web: pages',[r for r in R if side(r)=='web' and r['kind']=='page'])
row('app: screens',[r for r in R if side(r)=='app' and r['kind']=='screen'])
c=collections.defaultdict(list)
for r in R:
    if side(r)=='app' and r['kind']=='screen': c[r.get('center') or r['id'].split(':')[0]].append(r)
for k,v in sorted(c.items(),key=lambda x:-len(x[1])): row('  '+k,v)
