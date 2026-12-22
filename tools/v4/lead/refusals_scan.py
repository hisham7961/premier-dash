def balanced(t,i,o='(',c=')'):
    d=0;q=None;j=i
    while j<len(t):
        ch=t[j]
        if q:
            if ch=='\\': j+=2; continue
            if ch==q: q=None
        elif ch in "'\"": q=ch
        elif t.startswith('//',j): j=t.index('\n',j)
        elif t.startswith('/*',j): j=t.index('*/',j)+1
        elif ch==o: d+=1
        elif ch==c:
            d-=1
            if d==0: return j
        j+=1
    raise SystemExit('unbalanced')
