#!/usr/bin/env python3
"""shared.py HEAD   (the first letters of the commit it was opened from) what a proof found in parts that several pages share, once each: faults, old clothes, and what is gone from more than two pages."""
import sys,os,re,glob,json
from collections import defaultdict
F='/tmp/premier-v4/tmp/design/away/found'; run=sys.argv[1] if len(sys.argv)>1 else ''
parts=[l.split(' ')[0] for l in open('/tmp/premier-v4/tmp/design/away/at.txt') if run in l]
faults=defaultdict(list); gone=defaultdict(set); whole=[0,0]
for d in parts:
    p=f'{F}/{d}'
    try: s=open(p+'/whole.md',encoding='utf8').read()
    except OSError: continue
    m=re.search(r'(\d+) pages, (\d+) of them whole',s)
    if m: whole[0]+=int(m[1]); whole[1]+=int(m[2])
    page=None
    for l in s.splitlines():
        if l.startswith('## '): page=l[3:].split(' ')[0]
        elif l.startswith('- ') and page and page!='frame' and 'and said why' not in l: gone[re.sub(r', (?:under|after|by a press).*$','',l[2:])[:170]].add(f'{d.split("-")[0]}:{page}')
    for l in open(p+'/faults.md',encoding='utf8') if os.path.exists(p+'/faults.md') else []:
        if l.startswith('- '): faults[re.sub(r'; \d+ times.*$','',l[2:].strip())[:230]].append(d)
print(len(parts),'parts;',whole[0],'pages,',whole[1],'whole')
for k,v in sorted(faults.items(),key=lambda x:(-len(x[1]),x[0])): print(len(v),k,'|',v[0])
print('--- gone from more than two pages')
for k,v in sorted(gone.items(),key=lambda x:-len(x[1])):
    if len(v)>2: print(len(v),k,'|',', '.join(sorted(v)[:3]))
