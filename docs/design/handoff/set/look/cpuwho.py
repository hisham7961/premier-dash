import os,time,collections,re,sys
H=os.sysconf('SC_CLK_TCK')
def snap():
    d={}
    for p in os.listdir('/proc'):
        if not p.isdigit(): continue
        try:
            s=open(f'/proc/{p}/stat').read(); i=s.rindex(')'); f=s[i+2:].split(); u=int(f[11])+int(f[12])
            d[p]=(u,s[s.index('(')+1:i])
        except Exception: pass
    return d
args={}
def label(p,comm):
    if p in args: return args[p]
    try: a=open(f'/proc/{p}/cmdline').read().replace('\0',' ')
    except Exception: a=''
    k=comm
    m=re.search(r'wt/([a-z]+\d?|lead|design|before)\b',a); w=m[1] if m else ''
    if 'vite' in a: k='vite dev/build'
    elif 'chrome' in a or 'headless' in a: k='chromium '+(re.search(r'--type=(\S+)',a) or [0,'browser'])[1]
    elif 'frontend_server' in a: k='dart frontend'
    elif 'flutter_tester' in a: k='flutter_tester'
    elif 'analy' in a and 'dart' in a: k='dart analysis'
    elif 'flutter_tools' in a: k='flutter tool'
    elif comm.startswith('php'): k='php '+('server' if '-S' in a or 'serve' in a else 'other')
    elif 'postgres' in comm or 'postgres' in a[:12]: k='postgres'; w=''
    elif comm.startswith(('node','MainThread')): k='node '+(re.search(r'([\w.-]+\.m?js)',a) or [0,'?'])[1]
    elif comm=='python3': k='python '+(re.search(r'([\w.-]+\.py)',a) or [0,'-'])[1]
    args[p]=(k,w); return args[p]
T=float(sys.argv[1]) if len(sys.argv)>1 else 60
tot=collections.Counter(); by=collections.Counter(); a=snap(); t0=time.time()
for p,(u,c) in a.items(): label(p,c)
while time.time()-t0<T:
    time.sleep(0.4); b=snap()
    for p,(u,c) in b.items():
        o=a[p][0] if p in a else 0
        if u>o: k,w=label(p,c); tot[k]+=u-o; by[w]+=u-o
    a=b
S=sum(tot.values()); el=time.time()-t0
print(f'{S/H/el*100:.0f}% of 400% seen')
for k,v in tot.most_common(18): print(f'{v/H/el*100:6.0f}% {k}')
print(' '.join(f'{w or "-"}:{v/H/el*100:.0f}%' for w,v in by.most_common(14)))
