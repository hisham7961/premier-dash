# unsaid-phone.py BEFORE AFTER : words of the app's Arabic dictionary its code named before and names nowhere now (whole, or by a pattern whose file says what fills it)
import re,os,sys,glob
PL=re.compile(r'\.(zero|one|two|few|many|other)$|_(zero|one|two|few|many|other)$')
STR=r"""'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*\""""
def texts_with(s):
    """every text in single quotes that has something put into it, whole: what stands in ${…} may have quotes, and such texts, of its own"""
    out,i,n=[],0,len(s)
    while i<n:
        if s.startswith('//',i): i=s.find('\n',i) if s.find('\n',i)>=0 else n; continue
        if s[i]!="'": i+=1; continue
        j,put=i+1,False
        while j<n and s[j] not in "'\n":
            if s[j]=='\\': j+=2; continue
            if s[j]=='$':
                put=True
                if s.startswith('${',j):
                    depth,j=1,j+2; into=j
                    while j<n and depth and s[j]!='\n':
                        depth+=(s[j]=='{')-(s[j]=='}'); j+=1
                    out+=texts_with(s[into:j-1])
                    continue
            j+=1
        if put and j<n and s[j]=="'": out.append(s[i+1:j])
        i=j+1
    return out
def read(root):
    l=os.path.join(root,'mobile/lib'); d={}
    for f in glob.glob(l+'/l10n/**/*.dart',recursive=True):
        s=open(f,encoding='utf8').read()
        # maps whose name ends with Ar
        for m in re.finditer(r'(?:const|final)\s+(?:Map<[^=]*>\s+)?(\w*[aA]r\w*|_ar)\s*=\s*(?:<[^>]*>)?\s*\{',s):
            i=m.end(); depth=1; j=i
            while depth and j<len(s):
                c=s[j]
                if c in '\'"':
                    q=re.compile(STR).match(s,j); j=q.end() if q else j+1; continue
                depth+= (c=='{')-(c=='}'); j+=1
            body=s[i:j]
            for e in re.finditer(r"("+STR+r")\s*:\s*((?:"+STR+r"\s*)+)",body):
                k=e.group(1)[1:-1]; v=''.join(x[1:-1] for x in re.findall(STR,e.group(2))); d[k]=v.replace("\\'","'")
    src={}
    for f in glob.glob(l+'/**/*.dart',recursive=True):
        if '/l10n/' in f and not f.endswith('strings.dart'): 
            pass
        if '/l10n/' in f: continue
        src[f]=re.sub(r'^\s*//.*$','',open(f,encoding='utf8').read(),flags=re.M)
    for f in glob.glob(l+'/l10n/**/*.dart',recursive=True):
        s=open(f,encoding='utf8').read()
        if 'const Map' not in s: src[f]=s
    lits=set(); pats=[]
    for f,s in src.items():
        lits|=set(re.findall(r"'([A-Za-z]\w*(?:\.[\w-]+)*)'",s))
        for b in texts_with(s):
            p=re.sub(r'\$\{(?:[^{}]|\{[^{}]*\})*\}|\$\w+','\0',b)
            if re.fullmatch(r'[\w.\0-]+',p) and '.' in p and re.match(r'[a-z]',p): pats.append((p,f))
    return d,src,lits,pats
(bd,bs,bl,bp),(ad,as_,al,ap)=read(sys.argv[1]),read(sys.argv[2])
def comp(ps): return [(re.compile('^'+'([\\w.-]+)'.join(re.escape(x) for x in p.split('\0'))+'$'),p,f) for p,f in ps]
B,A=comp(bp),comp(ap)
SIDE={}
def beside(S,f):
    """all that stands in the folder of a file, as one text"""
    at=(id(S),os.path.dirname(f))
    if at not in SIDE: SIDE[at]='\n'.join(t for g,t in S.items() if os.path.dirname(g)==at[1])
    return SIDE[at]
def fits(k,P,S,strict,wide=False):
    for r,p,f in P:
        m=r.match(k)
        if not m: continue
        fixed=[x for x in p.split('.') if '\0' not in x]
        if len(fixed)<2 and k.split('.')[0] in('legal','strategy','workforce','enterprise') and k.count('.')>=2: 
            if not all(('\''+g+'\'') in S[f] for g in m.groups()): continue
        if not strict: return True
        if all('.' not in g or ('\''+g+'\'') in S[f] or wide and ('\''+g+'\'') in beside(S,f) or any(q is not p and (h==f or wide and os.path.dirname(h)==os.path.dirname(f)) and '.' in q and q[0]!='\0' and t.match(g) for t,q,h in P) for g in m.groups()): return True
    return False
used=lambda k,lits,P,S,wide=False: k in lits or PL.sub('',k) in lits or fits(k,P,S,True,wide) or fits(PL.sub('',k),P,S,True,wide)
# A key made by a helper out of two texts (skillSay(strings,'here.$key') with 'workforce.skills.$key') counts as said now where both stand in one folder; that it was said before is believed where one file says both.
texts={v.strip() for k,v in ad.items() if used(k,al,A,as_,True)}
gone=[(k,v) for k,v in bd.items() if used(k,bl,B,bs) and not used(k,al,A,as_,True)]
print(len(bd),'keys before,',len(ad),'after; named before and nowhere now',len(gone),'; with words said nowhere else',sum(v.strip() not in texts for _,v in gone),file=sys.stderr)
for k,v in gone:
    if v.strip() not in texts: print(k+'\t'+v)
