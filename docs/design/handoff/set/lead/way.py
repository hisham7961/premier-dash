"""way.py before|after SCREEN WORDS: by which pieces a page of the app reaches the piece that holds WORDS (a check of sayable.py)."""
import re,sys
side,screen,wanted=sys.argv[1:4]
src=open('/tmp/premier-v4/tools/sayable.py',encoding='utf8').read(); sys.argv=['sayable.py','phone']
m=re.search(r"^B,A=Side.*$",src,re.M); exec(compile(src[:m.end()].replace("B,A=Side(ROOT['before']),Side(ROOT['after'])","S=Side(ROOT['%s'])"%side),'t','exec'))
n=next(k for k in S.entry if k==screen or k.endswith('/'+screen)); last=n.split('/')[-1]; called_=lambda g,a: next((p[0] for p in S.pieces(g) if p[1]==a),'?')
hit=[(g,called_(g,a)) for g,a,b in S.reach(S.entry[n],last) if wanted in S.src[g][a:b]]
for g,q in hit[:3]:
    chain=[(g,q)]; k=(last,g,q)
    while k in S.by and len(chain)<14: g,p=S.by[k]; chain.append((g,p)); k=(last,g,p)
    print(' <- '.join(f'{b}@{a.split("/")[-1]}' for a,b in chain))
if not hit: print('not reached')
