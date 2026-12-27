import json, statistics, sys
a=json.load(open(sys.argv[1]+'/before.json')); b=json.load(open(sys.argv[1]+'/business.json'))
print('before failed',len(a['failed']),list(a['failed'])[:20]); print('runs',a['runs'],b['runs'],'load',a['load'],b['load'], str(a.get('commit'))[:8])
A,B=a['results'],b['results']
over_a={k for k,c in A.items() if not c.get('met')}; over_b={k for k,c in B.items() if not c.get('met')}
print(len(A),'over',len(over_a),'|',len(B),'over',len(over_b))
print('over now, not before:',sorted(over_b-over_a)); print('over before, not now:',sorted(over_a-over_b))
both=[k for k in A if k in B and A[k].get('p95') and B[k].get('p95')]
print(len(both),'median p95 ratio',round(statistics.median(B[k]['p95']/A[k]['p95'] for k in both),3),'work',round(statistics.median(B[k]['work']/A[k]['work'] for k in both if A[k]['work']),3))
for k in both:
    if B[k]['work']-A[k]['work']>50 and B[k]['work']>1.15*A[k]['work']: print('MORE',k,round(A[k]['work']),round(B[k]['work']),A[k]['queries'],B[k]['queries'],'p95',round(A[k]['p95']),round(B[k]['p95']),'budget',A[k]['target'])
for k in both:
    if A[k]['work']-B[k]['work']>50 and B[k]['work']<0.75*A[k]['work']: print('less',k,round(A[k]['work']),round(B[k]['work']))
