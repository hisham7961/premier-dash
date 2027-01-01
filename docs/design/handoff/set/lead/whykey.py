import sys,os,bisect
src=open('/tmp/premier-v4/tools/sayable.py',encoding='utf8').read(); cut=src.index("B,A=Side("); page,*keys=sys.argv[1:]; sys.argv=['x','phone']; os.chdir('/tmp/premier-v4/wt/qa0'); g={}; exec(compile(src[:cut],'s','exec'),g)
B=g['Side']('/tmp/premier-v4/wt/before'); f=B.entry[page]; parts=B.reach(f,page.split('/')[-1]); pats={}; lits={}; own=set()
for h,a,b in parts:
    for p,k,v in B.told(h):
        if k=='own': own.add(v)
        if a<=p<b: (lits if k=='lit' else pats).setdefault(v,(h,B.src[h][:p].count('\n')+1))
for key in keys:
    print(key,'lit',lits.get(key))
    for p,w in pats.items():
        one,ways,many,sent=B.match(p)
        for v,k in one.items():
            if k==key: print('   pattern',repr(p),w,'own' if p in own else '','filler',v,lits.get(v),'sent' if key in sent else '')
