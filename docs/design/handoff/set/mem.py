#!/usr/bin/env python3
"""mem.py   who holds the memory: MB in memory and MB on the disk, by tree, then the ten largest programs."""
import os,re,collections
by=collections.defaultdict(lambda:[0,0,0]); all_=[]
for p in filter(str.isdigit,os.listdir('/proc')):
    try:
        st=open(f'/proc/{p}/status').read(); c=open(f'/proc/{p}/cmdline','rb').read().replace(b'\0',b' ').decode('utf8','replace'); cwd=os.readlink(f'/proc/{p}/cwd')
    except OSError: continue
    r,s=[int((re.search(k+r':\s+(\d+)',st) or [0,0])[1])//1024 for k in ('VmRSS','VmSwap')]
    m=re.search(r'/tmp/premier-v4/wt/(\w+)',c) or re.search(r'/tmp/premier-v4/wt/(\w+)',cwd) or re.search(r'(scratchpad/\w+)',c+' '+cwd)
    who=m[1] if m else 'postgres' if 'postgres' in c else 'chrome' if 'chrome' in c else 'claude' if 'claude' in c else 'else'
    if 'chrome' in c and not m: who='chrome'
    by[who][0]+=r; by[who][1]+=s; by[who][2]+=1; all_.append((r+s,r,s,p,who,c[:120]))
for k,(r,s,n) in sorted(by.items(),key=lambda x:-sum(x[1][:2])): print(f'{k:14} {r:6} MB  {s:6} on the disk  {n} programs')
print(); [print(f'{r:6} {s:6} {p:>6} {w:8} {c}') for _,r,s,p,w,c in sorted(all_,reverse=True)[:12]]
