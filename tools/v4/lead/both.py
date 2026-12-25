#!/usr/bin/env python3
"""both.py FILE… : settles the conflicts of a list by keeping both sides, ours first; a line that stands on both sides is kept once."""
import re,sys
for p in sys.argv[1:]:
    s=open(p,encoding='utf-8').read()
    n=0
    def one(m):
        global n; n+=1
        a,b=m.group(1).split('\n')[:-1],m.group(2).split('\n')[:-1]
        have=set(x for x in a if x.strip())
        return '\n'.join(a+[x for x in b if x not in have])+'\n' if a or b else ''
    t=re.sub(r'<<<<<<< [^\n]*\n((?:(?!=======\n|\|\|\|\|\|\|\| )[^\n]*\n)*)(?:\|\|\|\|\|\|\| [^\n]*\n(?:(?!=======\n)[^\n]*\n)*)?=======\n((?:(?!>>>>>>> )[^\n]*\n)*)>>>>>>> [^\n]*\n',one,s)
    open(p,'w',encoding='utf-8').write(t); print(p.split('/')[-1],n,'left' if '<<<<<<<' in t else '')
