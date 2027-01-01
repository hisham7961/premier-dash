import sys,os
src=open('/tmp/premier-v4/tools/sayable.py',encoding='utf8').read(); cut=src.index("B,A=Side("); names=sys.argv[1:]; sys.argv=['x','phone']; os.chdir('/tmp/premier-v4/wt/qa0'); g={}; exec(compile(src[:cut],'s','exec'),g)
B=g['Side']('/tmp/premier-v4/wt/before'); A=g['Side']('/tmp/premier-v4/wt/qa0')
import collections
zero=[n for n in A.entry if len(A.reach(A.entry[n],n.split('/')[-1]))<3]; zb=[n for n in B.entry if len(B.reach(B.entry[n],n.split('/')[-1]))<3]
print('hardly anything reached: now',len(zero),zero[:12],'before',len(zb),zb[:12])
for n in names:
    for w,S in(('before',B),('after',A)):
        r=S.reach(S.entry[n],n.split('/')[-1]); print(n,w,S.entry[n],len(r),sum(b-a for _,a,b in r),collections.Counter(f for f,_,_ in r).most_common(6))
