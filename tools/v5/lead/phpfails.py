"""Every failing test of phpunit logs with its reason in short: phpfails.py FILES… [--width N] [--only WORD]"""
import re,sys
a=sys.argv[1:]; W=260; only=None
if '--width' in a: i=a.index('--width'); W=int(a[i+1]); del a[i:i+2]
if '--only' in a: i=a.index('--only'); only=a[i+1]; del a[i:i+2]
out=[]
for f in a:
    L=[re.sub(r'\x1b\[[0-9;]*m','',re.sub(r'^\ufeff?[0-9]{4}-[0-9T:.-]+Z ?','',l.rstrip('\n'))) for l in open(f,encoding='utf-8',errors='replace')]
    i=0
    while i<len(L):
        m=re.match(r'^\d+\) (Tests\\.*)$',L[i])
        if not m: i+=1; continue
        name=m.group(1); j=i+1; body=[]
        while j<len(L) and not re.match(r'^\d+\) Tests\\|^(FAILURES|ERRORS)!|^--$|^There (was|were) ',L[j]): body.append(L[j]); j+=1
        where=[b for b in body if re.search(r'/(tests|app)/.*\.php:\d+$',b)]
        words=[b for b in body if b.strip() and not re.search(r'\.php:\d+$',b)]
        out.append((name,' ⏎ '.join(w.strip() for w in words), ' < '.join(re.sub(r'.*/((tests|app)/.*)$',r'\1',w) for w in where[:3])))
        i=j
out.sort()
for n,w,at in out:
    if only and only not in n: continue
    n=re.sub(r'^Tests\\(Feature|Unit)\\','',n)
    print('■',n[:150]); print('   ',w[:W]); print('    @',at[:230])
