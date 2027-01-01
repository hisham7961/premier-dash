"""other-company.py : questions to the server about ANOTHER company than the first that are asked no more after a press, and the reason that explains them (from the files of hides.mjs --all)"""
import re,collections,sys,glob,os
for f in sys.argv[1:]:
    page=because=None; c=collections.OrderedDict()
    for l in open(f,encoding='utf8'):
        m=re.match(r'^## (\S+?):? ',l)
        if m: page=m.group(1); continue
        m=re.match(r'^\s+because: (.*)',l)
        if m: because=m.group(1).strip(); continue
        m=re.match(r'^\s+\? (.*)',l)
        if not m: continue
        t,_,where=m.group(1).partition(' || ')
        if 'asks gone: GET' not in t: continue
        n=set(re.findall(r'(?:companies|entities|offices)/(\d+)',t))|set(re.findall(r'(?:companies\[\]|companies%5B%5D|entity|office|company)=(\d+)',t))
        if n-{'1'}: c.setdefault((page,because),[]).append((t[:170],where[:40]))
    print('=====',os.path.basename(f),sum(len(v) for v in c.values()),'questions,',len(c),'reasons')
    for (p,b),v in c.items():
        print(f'# {p} x{len(v)} [{b[:330]}]')
        for x,w in v[:2]: print('    ',re.sub(r'^asks gone: GET ','',x),'|',w)
