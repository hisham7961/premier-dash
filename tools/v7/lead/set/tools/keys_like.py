# keys_like.py BASE : what the scanner of secrets on GitHub (.gitleaks.toml, generic-api-key) will stop at in the lines added since BASE
import re,subprocess,sys,math,tomllib,collections
base=sys.argv[1]
c=tomllib.load(open('.gitleaks.toml','rb'))
r=next(x for x in c['rules'] if x['id']=='generic-api-key')
rx=re.compile(r['regex']); al=r['allowlist']; paths=[re.compile(p) for p in al['paths']+c['allowlist']['paths']]; words=[re.compile(p) for p in al['regexes']]
def ent(s):
    n=len(s); return -sum(k/n*math.log2(k/n) for k in collections.Counter(s).values())
d=subprocess.run(['git','diff','-U0',base,'--'],capture_output=True,text=True,errors='replace').stdout
f=None; found=0
for l in d.split('\n'):
    if l.startswith('+++ '): f=l[6:]; skip=any(p.search(f) for p in paths); continue
    if not l.startswith('+') or f is None or skip or len(l)>200000: continue
    for m in rx.finditer(l[1:]):
        s=m.group(1)
        if ent(s)>=r['entropy'] and not any(w.search(s) for w in words) and not re.fullmatch(r'[a-zA-Z_.-]+', s):
            found+=1
            if found<=25: print(f, '|', s[:60], round(ent(s),2))
print(found,'found')
sys.exit(1 if found else 0)
