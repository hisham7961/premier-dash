import sys,os
src=open('/tmp/premier-v4/tools/sayable.py',encoding='utf8').read(); cut=src.index("B,A=Side("); names=sys.argv[1:]; sys.argv=['x','phone']; os.chdir('/tmp/premier-v4/wt/qa0'); g={}; exec(compile(src[:cut],'s','exec'),g)
B=g['Side']('/tmp/premier-v4/wt/before'); A=g['Side']('/tmp/premier-v4/wt/qa0')
for n in names:
    for w,S in(('before',B),('after',A)):
        f=S.entry[n]; seen={f:None}; go=[f]
        while go:
            x=go.pop(0)
            for p in S.links(x):
                if p in seen or p in S.isEntry: continue
                seen[p]=x; go.append(p)
        big=sorted(seen,key=lambda p:-len(S.links(p)))[:3]
        def way(p):
            o=[]
            while p: o.append(os.path.basename(p)); p=seen[p]
            return ' < '.join(o)
        print(n,w,f,len(seen),[(way(p),len(S.links(p))) for p in big])
