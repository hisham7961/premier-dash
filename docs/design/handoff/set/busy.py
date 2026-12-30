#!/usr/bin/env python3
"""busy.py [SECONDS]   what the processors were busy with, by kind of program, and what holds the memory."""
import os,sys,time,re
from collections import defaultdict
S=float(sys.argv[1]) if len(sys.argv)>1 else 15; hz=os.sysconf('SC_CLK_TCK')
def kind(c):
    for k,p in ((r'chromium','chrome'),('flutter','flutter|dart'),('vite',r'vite'),('php serve','artisan serve|php -S|server.php|frankenphp|php '),('php-fpm','php-fpm'),('postgres','postgres'),('redis','redis'),('node test','--test|[.]test[.]mjs'),('snap/own mjs',r'\.mjs'),('harness','claude|/opt/claude'),('git','git'),('python','python'),('grep','grep|rg |ugrep'),('node','node')):
        if re.search(p,c): return k
    return (c.split() or ['?'])[0][-20:]
def all():
    r={}
    for p in os.listdir('/proc'):
        if p.isdigit():
            try:
                s=open(f'/proc/{p}/stat').read(); f=s[s.rindex(')')+2:].split(); c=open(f'/proc/{p}/cmdline').read().replace('\0',' ').strip() or '['+s[s.index('(')+1:s.rindex(')')]+']'
                r[p]=(int(f[11])+int(f[12]),int(f[21])*4096,c,f[0])
            except Exception: pass
    return r
a=all(); w=open('/proc/stat').readline().split(); time.sleep(S); b=all(); z=open('/proc/stat').readline().split()
cpu=defaultdict(float); mem=defaultdict(int); n=defaultdict(int)
for p,(t,m,c,s) in b.items():
    k=kind(c); cpu[k]+=(t-(a[p][0] if p in a else 0))/hz/S; mem[k]+=m; n[k]+=1
d=[int(y)-int(x) for x,y in zip(w[1:],z[1:])]; tot=sum(d)
print('of the processors: user %d%% system %d%% idle %d%% waiting for the disk %d%% taken away %d%%'%tuple(100*x/tot for x in (d[0]+d[1],d[2],d[3],d[4],d[7])))
for k in sorted(cpu,key=lambda k:-cpu[k])[:16]: print(f'{k:18}{cpu[k]:5.2f} of a processor {mem[k]/2**20:7.0f} MB in {n[k]}')
