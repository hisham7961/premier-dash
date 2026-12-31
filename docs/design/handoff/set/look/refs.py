#!/usr/bin/env python3
"""refs.py [ROOT]   names a composable hands out as a ref or computed that a page reads in its script without `.value`. Run in backend/resources/js."""
import re,glob,sys,os
os.chdir(sys.argv[1] if len(sys.argv)>1 else '.')
def bare(s):
    s=re.sub(r'/\*.*?\*/',lambda m:'\n'*m.group(0).count('\n'),s,flags=re.S); s=re.sub(r'(?<![:\'"])//[^\n]*','',s)
    return re.sub(r"'(?:[^'\\\n]|\\.)*'","''",s)
def close(s,i):
    d=0
    for j in range(i,len(s)):
        if s[j] in '{([': d+=1
        elif s[j] in '})]':
            d-=1
            if d==0: return j
    return len(s)
def tops(t):
    out=[];d=0;a=0
    for j,c in enumerate(t):
        if c in '{([': d+=1
        elif c in '})]': d-=1
        elif c==',' and d==0: out.append(t[a:j]); a=j+1
    out.append(t[a:]); return [x.strip() for x in out if x.strip()]
refs={}; handed={}
for f in glob.glob('composables/*.js')+glob.glob('lib/**/*.js',recursive=True):
    s=bare(open(f,encoding='utf8').read())
    for m in re.finditer(r'export (?:async )?function (\w+)\s*\(',s):
        name=m.group(1); i=s.find('{',close(s,s.find('(',m.start()))); body=s[i:close(s,i)+1]
        made=set(re.findall(r'(?:const|let) (\w+) = (?:computed|ref|shallowRef|toRef)\(',body)); got=set()
        for r in re.finditer(r'(?:return|=>) (?:\()?\{',body):
            j=body.find('{',r.start()); 
            for part in tops(body[j+1:close(body,j)]):
                k,_,v=part.partition(':'); k=k.strip(); v=v.strip()
                if not re.fullmatch(r'\w+',k): 
                    sp=re.match(r'\.\.\.(\w+)',part)
                    if sp: handed.setdefault(name,set()).add(sp.group(1))
                    continue
                if (v=='' and k in made) or v in made or re.match(r'(computed|ref|shallowRef|toRef)\(',v): got.add(k)
        if got: refs[name]=got
bad=[]
for f in sorted(glob.glob('pages/**/*.vue',recursive=True)+glob.glob('components/**/*.vue',recursive=True)+glob.glob('composables/*.js')):
    s=open(f,encoding='utf8').read(); m=re.search(r'<script[^>]*>(.*?)</script>',s,re.S)
    src=bare(m.group(1) if m else (s if f.endswith('.js') else '')); base=s[:m.start(1)].count('\n') if m else 0
    whole={d.group(1):refs[d.group(2)] for d in re.finditer(r'const (\w+) = (\w+)\(',src) if d.group(2) in refs}
    names={}
    for d in re.finditer(r'const \{([^={}]*)\} = (\w+)',src):
        got=refs.get(d.group(2)) or whole.get(d.group(2))
        if not got: continue
        for part in d.group(1).split(','):
            a,_,b=part.strip().partition(':'); a=a.strip(); b=(b.strip() or a)
            if a in got: names[b]=a
    lines=src.split('\n')
    def say(at,what):
        n=src[:at].count('\n'); bad.append((f,n+1+base,what,lines[n].strip()[:170]))
    for n in names:
        for x in re.finditer(r"(?<![\w.$'`])"+re.escape(n)+r'\??\.(?!value\b)\w+',src): say(x.start(),n)
        for x in re.finditer(r'(?:!|\bif \()'+re.escape(n)+r'(?=\s*(?:\)|&&|\|\||\?))',src): say(x.start(),n+' as true or not')
    for w,got in whole.items():
        for x in re.finditer(r'(?<![\w.$])'+re.escape(w)+r'\.(\w+)\??\.(?!value\b)\w+',src):
            if x.group(1) in got: say(x.start(),w+'.'+x.group(1))
print(len(refs),'makers of refs,',sum(map(len,refs.values())),'names')
for b in bad: print(*b,sep=' | ')
