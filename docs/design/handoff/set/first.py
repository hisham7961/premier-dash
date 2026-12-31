#!/usr/bin/env python3
"""first.py [SECONDS]   the pieces of the app go first: what belongs to a tree of the web (wt/d??, wt/r??, wt/qa0, their servers, browsers and tests) gets a lower place at the
processors (nice 1 where all else has -5: about a quarter of what an app gets while both want it), looked at every second and a half. Three hundred screens of the app are still to be made and a handful of pages of the web, so whoever waits for the
app decides when all of it stands. A command that looks at the web for a piece of the app keeps its place. Ends after SECONDS (a day), or with tmp/machine/EVEN."""
import os,re,sys,time
LOW=1; S='/tmp/premier-v4/tmp/machine'; T=float(sys.argv[1]) if len(sys.argv)>1 else 86400; t0=time.time(); seen={}
WEB=re.compile(r'/wt/(?:[dr][a-z]\d|qa\d)\b|--port=85(?:1\d|2\d|5\d)\b|127\.0\.0\.1:85(?:1\d|2\d|5\d)\b|shots/(?:j?[dr][a-z]\d)'); APP=re.compile(r'/wt/m[a-z]\d\b|--port=85[34]\d\b|127\.0\.0\.1:85[34]\d\b')
while time.time()-t0<T and not os.path.exists(S+'/EVEN'):
    now=set()
    for p in os.listdir('/proc'):
        if not p.isdigit(): continue
        try: st=open(f'/proc/{p}/stat').read()
        except OSError: continue
        f=st[st.rindex(')')+2:].split(); key=(p,f[19]); now.add(key)
        if key in seen: continue
        seen[key]=1
        try: c=open(f'/proc/{p}/cmdline','rb').read().replace(b'\0',b' ').decode('utf8','replace')[:4000]+' '+os.readlink(f'/proc/{p}/cwd')
        except OSError: continue
        if not c.strip() or 'postgres' in c or 'first.py' in c: continue
        w,a=bool(WEB.search(c)),bool(APP.search(c))
        # A browser names nobody: it has the place of whoever opened it, which it inherits.
        if w and not a and int(f[16])!=LOW and int(f[16])<9:
            try: os.setpriority(os.PRIO_PROCESS,int(p),LOW)
            except OSError: pass
    for k in list(seen):
        if k not in now: del seen[k]
    time.sleep(1.5)
