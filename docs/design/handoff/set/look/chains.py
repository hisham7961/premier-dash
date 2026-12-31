# chains.py BEFORE LEAD : what the release before read with care (a?.b) and is read without it now
import re,sys,os,collections
before,lead=sys.argv[1:3]
def files(root):
    for d,_,fs in os.walk(root):
        if 'node_modules' in d or '/i18n' in d or '/testing' in d: continue
        for f in fs:
            if (f.endswith('.vue') or f.endswith('.js')) and not f.endswith('.test.mjs'): yield os.path.join(d,f)
care=re.compile(r"([A-Za-z_][A-Za-z0-9_]*)\?\.([A-Za-z_][A-Za-z0-9_]*)")
bare=re.compile(r"([A-Za-z_][A-Za-z0-9_]*)\.([A-Za-z_][A-Za-z0-9_]*)")
withcare=collections.defaultdict(set); without=collections.Counter()
for f in files(before):
    s=open(f,encoding='utf8').read()
    for m in care.finditer(s): withcare[m.groups()].add(os.path.relpath(f,before))
    for m in bare.finditer(s): without[m.groups()]+=1
SKIP={'value','props','data','event','target','page','window','document'}
out=[]
for f in files(lead):
    s=open(f,encoding='utf8').read(); rel=os.path.relpath(f,lead)
    old=os.path.join(before,rel); olds=open(old,encoding='utf8').read() if os.path.exists(old) else ''
    for m in bare.finditer(s):
        k=m.groups()
        if k not in withcare or k[0] in SKIP: continue
        # only where the very page read it with care before, or nobody ever read it without
        same = ('%s?.%s'%k) in olds
        if not same and without[k]>0: continue
        line=s[:m.start()].count('\n')+1; text=s.split('\n')[line-1].strip()
        start=m.start(); 
        if s[start-1:start]=='?' : continue
        out.append((rel,line,'%s.%s'%k,same,text))
seen=set()
for rel,line,k,same,text in out:
    if (rel,k) in seen: continue
    seen.add((rel,k)); i=text.find(k); print(f"{rel}:{line}\t{k}\t{'same page' if same else ''}\t{text[max(0,i-110):i+60]}")
