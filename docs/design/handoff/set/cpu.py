#!/usr/bin/env python3
"""cpu.py [SECONDS] [EVERY]   what the processors did, by kind of program and by tree, looked at three times a second, so that short programs count too."""
import os,re,sys,time
from collections import defaultdict
S=float(sys.argv[1]) if len(sys.argv)>1 else 60; E=float(sys.argv[2]) if len(sys.argv)>2 else .3; hz=os.sysconf('SC_CLK_TCK')
K=(('own look',r'cpu\.py|mem\.py|where\.py'),('flutter: compiler',r'frontend_server'),('flutter: tester',r'flutter_tester'),('flutter: tool',r'flutter_tools|dart'),('chrome',r'chrom'),('vite',r'vite'),('php',r'\bphp\b'),('postgres','postgres'),('node: tests',r'--test|[.]test[.]mjs'),('node: snap',r'snap\.mjs|shoot\.mjs|look\.mjs'),('node: register',r'(mine|line|still|surfaces[.a-z]*|coverage|standing|left|lines)\.mjs'),('node: other',r'\bnode\b'),('python',r'python'),('git',r'\bgit\b'),('claude','claude'),('search',r'\b(grep|rg|find|sed|awk|cat)\b'))
def kind(c): return next((k for k,p in K if re.search(p,c)),(c.split() or ['?'])[0].split('/')[-1][:16])
first,last,who={}, {}, {}
t0=time.time(); z0=open('/proc/stat').readline().split()
while time.time()-t0<S:
    for p in os.listdir('/proc'):
        if not p.isdigit(): continue
        try: s=open(f'/proc/{p}/stat').read()
        except OSError: continue
        f=s[s.rindex(')')+2:].split(); t=int(f[11])+int(f[12]); key=(p,f[19])
        if key not in first:
            try: c=open(f'/proc/{p}/cmdline','rb').read().replace(b'\0',b' ').decode('utf8','replace') or s[s.index('('):s.rindex(')')+1]; w=os.readlink(f'/proc/{p}/cwd')
            except OSError: c,w=s[s.index('('):s.rindex(')')+1],''
            m=re.search(r'wt/(\w+)',c+' '+w) or re.search(r'scratchpad/(\w+)',c+' '+w); who[key]=(kind(c),m[1] if m else '-',c[:90]); first[key]=t if time.time()-t0<E*1.5 else 0
        last[key]=t
    time.sleep(E)
T=time.time()-t0; z1=open('/proc/stat').readline().split(); d=[int(b)-int(a) for a,b in zip(z0[1:],z1[1:])]
print('user %d%% system %d%% idle %d%% disk %d%%'%tuple(100*x/sum(d) for x in (d[0]+d[1],d[2],d[3],d[4])))
by,tree,cmd=defaultdict(float),defaultdict(float),defaultdict(float)
for k,t in last.items(): u=(t-first[k])/hz/T; by[who[k][0]]+=u; tree[who[k][1]]+=u; cmd[who[k][0]+': '+re.sub(r'/tmp/\S+/|/opt/\S+/','',who[k][2])[:70]]+=u
print('counted %.2f of 4 processors'%sum(by.values()))
print(' · '.join(f'{k} {v:.2f}' for k,v in sorted(by.items(),key=lambda x:-x[1])[:14])); print(' · '.join(f'{k} {v:.2f}' for k,v in sorted(tree.items(),key=lambda x:-x[1])[:12]))
for k,v in sorted(cmd.items(),key=lambda x:-x[1])[:int(os.environ.get('TOP','16'))]: print(f'  {v:5.2f} {k}')
