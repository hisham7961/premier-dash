#!/usr/bin/env python3
"""first.py   what somebody waits for goes first: pictures, the pages and their servers; whole folders of tests, builds and analyses take what is left.
It only sets the order in which the processors take what is there. Runs until it is stopped (tmp/machine/first.pid)."""
import os,re,time
QUICK=re.compile(r'run-forever|chrome-headless|snap\.mjs|sheet\.py|php -d opcache|vite|postgres|flutter_tester'); SLOW=re.compile(r'--test|[.]test[.]mjs|phpunit|artisan test|flutter_tools|dartaotruntime|dart analyze|line\.mjs|left\.py|eslint|join\.sh|dship')
open('/tmp/premier-v4/tmp/machine/first.pid','w').write(str(os.getpid())); os.setpriority(os.PRIO_PROCESS,0,-6)
seen={}
while True:
    now=set()
    for p in os.listdir('/proc'):
        if not p.isdigit(): continue
        now.add(p)
        if p in seen: continue
        try: c=open(f'/proc/{p}/cmdline','rb').read().replace(b'\0',b' ').decode('utf8','replace')
        except OSError: continue
        seen[p]=1
        want=-5 if 'run-forever' in c else 12 if SLOW.search(c) else -5 if QUICK.search(c) else None
        if want is not None:
            for t in ([*os.listdir(f'/proc/{p}/task')] if os.path.isdir(f'/proc/{p}/task') else []):
                try: os.setpriority(os.PRIO_PROCESS,int(t),want)
                except OSError: pass
    for p in [p for p in seen if p not in now]: del seen[p]
    time.sleep(1)
