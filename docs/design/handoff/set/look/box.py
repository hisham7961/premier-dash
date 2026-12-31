import json,sys,glob
# box.py CENTER PAGE_REGEX WORD : where a word is told before and after
import re
c,p,w=sys.argv[1:4]
for side,root in (('before','/tmp/premier-v4/tmp/design/away/before/says'),('after',f'/tmp/premier-v4/tmp/design/away/after-design/{c}/says')):
    for f in sorted(glob.glob(root+'/*.json')):
        n=f.split('/')[-1]
        if not re.search(p,n): continue
        t=open(f,encoding='utf8').read()
        k=t.count(w)
        if k:
            i=t.find(w); print(side,n,k,t[max(0,i-130):i+90].replace('\n',' '))
