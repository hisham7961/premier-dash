# unsaid-phone.py BEFORE AFTER : words of the app's Arabic dictionary its code named before and names nowhere now (whole, or by a pattern whose file says what fills it)
import re,os,sys,glob
PL=re.compile(r'\.(zero|one|two|few|many|other)$|_(zero|one|two|few|many|other)$')
STR=r"""'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*\""""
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
        for b in re.findall(r"'([^'\n]*\$[^'\n]*)'",s):
            p=re.sub(r'\$\{(?:[^{}]|\{[^{}]*\})*\}|\$\w+','\0',b)
            if re.fullmatch(r'[\w.\0-]+',p) and '.' in p and re.match(r'[a-z]',p): pats.append((p,f))
    return d,src,lits,pats
(bd,bs,bl,bp),(ad,as_,al,ap)=read(sys.argv[1]),read(sys.argv[2])
def comp(ps): return [(re.compile('^'+'([\\w.-]+)'.join(re.escape(x) for x in p.split('\0'))+'$'),p,f) for p,f in ps]
B,A=comp(bp),comp(ap)
def fits(k,P,S,strict):
    for r,p,f in P:
        m=r.match(k)
        if not m: continue
        fixed=[x for x in p.split('.') if '\0' not in x]
        if len(fixed)<2 and k.split('.')[0] in('legal','strategy','workforce','enterprise') and k.count('.')>=2: 
            if not all(('\''+g+'\'') in S[f] for g in m.groups()): continue
        if not strict: return True
        if all('.' not in g or ('\''+g+'\'') in S[f] for g in m.groups()): return True
    return False
used=lambda k,lits,P,S: k in lits or PL.sub('',k) in lits or fits(k,P,S,True) or fits(PL.sub('',k),P,S,True)
texts={v.strip() for k,v in ad.items() if used(k,al,A,as_)}
gone=[(k,v) for k,v in bd.items() if used(k,bl,B,bs) and not used(k,al,A,as_)]
print(len(bd),'keys before,',len(ad),'after; named before and nowhere now',len(gone),'; with words said nowhere else',sum(v.strip() not in texts for _,v in gone),file=sys.stderr)
for k,v in gone:
    if v.strip() not in texts: print(k+'\t'+v)
