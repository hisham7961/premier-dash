# faults.py SECONDS : who brings pages back from swap or disk (major faults), by kind and by tree
import os,re,sys,time,collections
def take():
    out={}
    for p in os.listdir('/proc'):
        if not p.isdigit(): continue
        try:
            st=open(f'/proc/{p}/stat').read(); f=st[st.rindex(')')+2:].split(); cmd=open(f'/proc/{p}/cmdline').read().replace('\0',' ').strip() or st[st.index('(')+1:st.rindex(')')]
            try: cwd=os.readlink(f'/proc/{p}/cwd')
            except Exception: cwd=''
        except Exception: continue
        out[p]=(int(f[9]),int(f[11])+int(f[12]),int(f[12]),cmd,cwd)
    return out
a=take(); time.sleep(int(sys.argv[1])); b=take()
kind=lambda cmd: 'flutter_tester' if 'flutter_tester' in cmd else 'frontend' if 'frontend_server' in cmd else 'chromium' if 'chrom' in cmd else 'php' if 'php' in cmd[:30] else 'postgres' if 'postgres' in cmd else 'vite' if 'vite' in cmd else 'node '+(re.search(r'([\w.-]+\.m?js)',cmd) or ['','?'])[1] if 'node' in cmd[:40] else 'flutter tool' if 'flutter_tools' in cmd else cmd[:26]
K=collections.defaultdict(lambda:[0,0,0]); T=collections.defaultdict(lambda:[0,0,0])
for p,(mf,cpu,sy,cmd,cwd) in b.items():
    o=a.get(p,(0,0,0,'',''))
    m=re.search(r'wt/(\w+)',cwd+' '+cmd); t=m[1] if m else '-'
    for d in (K[kind(cmd)],T[t]): d[0]+=mf-o[0]; d[1]+=cpu-o[1]; d[2]+=sy-o[2]
s=int(sys.argv[1])
for name,D in (('kind',K),('tree',T)):
    print('--',name); 
    for k,v in sorted(D.items(),key=lambda x:-x[1][0])[:12]: print(f'{k:26} major faults/s {v[0]/s:7.0f}  cpu {v[1]/s:5.0f}%  of it system {v[2]/s:5.0f}%')
