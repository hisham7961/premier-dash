#!/usr/bin/env python3
"""sayable.py phone|web ['^(PAGE|PAGE)$'] [--before=ROOT] [--after=ROOT] [--all] [--count]
What each page could say in the release before, in ANY state, and cannot say any more: read out of the two sources and not out of a walk.
Of every page its file and all that it takes in are read (other pages are not), with every word of the dictionary they name, whole or by
their own short ways to it (`t('empty')` for 'legal.cases.empty'). A sentence is named when the page now holds neither the same words in
one of the two languages nor, unless --all, one sentence with nearly all of its words.
  -  these words stand on no page any more      ~  another page still says them      =  a shared part the page no longer takes in
Each line: the sentence, its key, and the line of the release before on which it was said; read there when it is said, and look whether the page now says what it says in that state."""
import re,os,sys,json,glob,bisect,collections,subprocess,functools
kind=sys.argv[1]; args=[a for a in sys.argv[2:] if not a.startswith('--')]; opt={a.split('=')[0]:(a.split('=')+[''])[1] for a in sys.argv[2:] if a.startswith('--')}
want=re.compile(args[0]) if args else None
ROOT={'before':opt.get('--before') or '/tmp/premier-v4/wt/before','after':opt.get('--after') or os.getcwd()}
STR=r"""'(?:[^'\\\n]|\\.)*'|"(?:[^"\\\n]|\\.)*\""""
PL=re.compile(r'(?:[._](?:zero|one|two|few|many|other)|(?<=[a-z0-9])(?:Zero|One|Two|Few|Many|Other))$')
MARKS=re.compile('[\u2066-\u2069\u200b\u200e\u200f]')
@functools.lru_cache(None)
def norm(t): return re.sub(r'\s+',' ',re.sub(r'\{[^}]*\}|\$\w+','{}',MARKS.sub('',t))).strip().rstrip('.:؛!').strip().lower()
@functools.lru_cache(None)
def words(t): return {re.sub(r'(?:ing|ed|es|s)$','',w) for w in set(re.findall(r"[a-z\u0621-\u064a]{3,}",norm(t)))-{'the','and','for','are','was','has','had','its','this','that','with','not','from','you','your','one','which','what','who','can','there','here','been','were','their','they','على','من','في','إلى','هذا','هذه','ما','لا','لم','أو','أن','عن','مع'}}
def strip(s,js):
    s=re.sub(r'/\*.*?\*/',lambda m:'\n'*m.group(0).count('\n'),s,flags=re.S)
    if js: s=re.sub(r'<!--.*?-->',lambda m:'\n'*m.group(0).count('\n'),s,flags=re.S)
    return re.sub(r'^\s*//.*$','',s,flags=re.M)
def dart_maps(root,lang):
    d={}
    for f in glob.glob(root+'/mobile/lib/l10n/**/*.dart',recursive=True):
        s=open(f,encoding='utf8').read()
        for m in re.finditer(r'(?:const|final)\s+(?:Map<[^=]*>\s+)?(\w*)\s*=\s*(?:<[^>]*>)?\s*\{',s):
            if not re.search(r'(?:^|_|[a-z])(?:%s|%s)(?:[A-Z_]|$)'%(lang,lang.capitalize()),m.group(1)): continue
            i=m.end(); j=s.find('\n};',i); j=len(s) if j<0 else j
            for e in re.finditer(r"("+STR+r")\s*:\s*((?:(?:"+STR+r")\s*)+)",s[i:j]):
                d[e.group(1)[1:-1]]=''.join(x[1:-1] for x in re.findall(STR,e.group(2))).replace("\\'","'").replace('\\n',' ')
    return d
def web_maps(root):
    code="""globalThis.window??={};const {readdirSync,statSync}=await import('node:fs');const {join}=await import('node:path');const {pathToFileURL}=await import('node:url');
const js=process.argv[1];const flat=(o,at='',out={})=>{for(const [k,v] of Object.entries(o??{})){const p=at?at+'.'+k:k;if(v&&typeof v==='object'&&!Array.isArray(v))flat(v,p,out);else out[p]=Array.isArray(v)?v.join(' '):String(v)}return out};
const files=(d,o=[])=>{for(const n of readdirSync(d)){const p=join(d,n);statSync(p).isDirectory()?files(p,o):o.push(p)}return o};const out={};
for(const l of ['en','ar']){const d={};const m=await import(pathToFileURL(join(js,'i18n/'+l+'.js')));Object.assign(d,flat(m.default??m[l]??m));for(const f of files(join(js,'i18n')).filter((p)=>p.endsWith('.'+l+'.js'))){try{const x=await import(pathToFileURL(f));const v=flat(x.default??{});for(const k in v)d[k]??=v[k]}catch{}}out[l]=d}
console.log(JSON.stringify(out))"""
    o=json.loads(subprocess.run(['node','--input-type=module','-e',code,root+'/backend/resources/js'],capture_output=True,text=True,check=True).stdout); return o['en'],o['ar']
class Side:
    def __init__(s,root):
        s.root=root; s.js=kind=='web'; s.base=root+('/backend/resources/js' if s.js else '/mobile/lib')
        s.en,s.ar=web_maps(root) if s.js else (dart_maps(root,'en'),dart_maps(root,'ar'))
        s.src={}
        for p in glob.glob(s.base+'/**/*',recursive=True):
            if not p.endswith(('.vue','.js') if s.js else '.dart') or p.endswith('.test.js'): continue
            if '/i18n/' in p or ('/l10n/' in p and 'const Map' in open(p,encoding='utf8').read()): continue
            s.src[os.path.relpath(p,s.base)]=strip(open(p,encoding='utf8').read(),s.js)
        s.keys=collections.defaultdict(list)
        for k in s.en.keys()|s.ar.keys(): s.keys[PL.sub('',k)].append(k); 
        for k in list(s.en)+list(s.ar): s.keys.setdefault(k,[k])
        s.sorted=sorted(s.keys); s.entries(); s.files={}; s.fill={}; s.at={}; s.made={}; s.screens={n.split('/')[-1] for n in s.entry}
        s.anywhere=set()
        for f in s.src: s.anywhere|=s.of(f)[0]
    def entries(s):
        s.entry={}
        if s.js:
            r=s.src['router.js']
            for m in re.finditer(r"name:\s*'([^']+)',(?:(?!name:)[^;]){0,400}?import\('\./(pages/[^']+)'\)",r): s.entry.setdefault(m.group(1),m.group(2))
            for m in re.finditer(r"\['[^']*',\s*'(\w+)',\s*`legal\.\$\{workspace\}[^`]*`,\s*'\w+',\s*\(\)\s*=>\s*import\('\./(pages/[^']+)'\)",r): s.entry.setdefault('legal.controls.'+m.group(1),m.group(2))
            s.entry['frame']='App.vue'
        else:
            seen=collections.defaultdict(list)
            for f,t in s.src.items():
                if 'ui/screens/' not in f: continue
                for m in re.finditer(r'^class (\w+Screen) extends',t,re.M): seen[m.group(1)].append(f)
            for n,fs in seen.items():
                for f in fs: s.entry[n if len(fs)==1 else os.path.dirname(f).replace('ui/screens/','').replace('ui/screens','')+'/'+n]=f
        s.isEntry=set(s.entry.values())
        # a file that leads to many pages knows their titles and says none of their words
        s.hubs={f for f in s.src if f not in s.isEntry and sum(1 for p in s.links(f) if p in s.isEntry)>=4}
    @functools.lru_cache(None)
    def links(s,f):
        out=[]; pat=r"(?:from|import)\s*\(?\s*['\"](\.[^'\"]+)['\"]" if s.js else r"^(?:import|export|part)\s+'([^']+)'"
        for m in re.finditer(pat,s.src[f],re.M):
            p=m.group(1)
            if p.startswith('package:'): p=re.sub(r'^package:[^/]+/','',p) 
            else: p=os.path.normpath(os.path.join(os.path.dirname(f),p))
            if p in s.src: out.append(p)
        return out
    def closure(s,f):
        seen={f}; go=[f]
        while go:
            for p in s.links(go.pop()):
                if p in seen or p in('router.js','App.vue') or p in s.isEntry or p in s.hubs: continue
                seen.add(p); go.append(p)
        return seen
    def told(s,f,text=''):
        """every word, pattern and call of an own short way in a file, with the place it stands at"""
        if f in s.at: return s.at[f]
        t=s.src[f] if f else text; out=[]; ways=[]
        for m in re.finditer(STR+(r'|`[^`$]*`' if s.js else ''),t): out.append((m.start(),'lit',m.group(0)[1:-1]))
        for m in re.finditer(r'`((?:[^`\\]|\\.)*?\$\{(?:[^`\\]|\\.)*?)`' if s.js else r"'((?:[^'\\\n$]|\\.)*\$(?:\{(?:[^{}\n]|\{[^{}\n]*\})*\}|\w+)(?:[^'\\\n]|\\.)*)'",t):
            p=re.sub(r'\$\{(?:[^{}]|\{[^{}]*\})*\}|\$\w+','\0',m.group(1))
            if re.fullmatch(r'[\w.\0-]+',p) and p.count('.')>=1 and re.match(r'[a-z]\w*\.',p): out.append((m.start(),'pat',p))
        # its own short ways: String t(String key, …) => strings('a.b.$key') · const t = (key) => tr(`a.b.${key}`)
        way=r"(?:const|let)\s+(\w+)\s*=\s*\(?\s*(\w+)[^=]{0,80}?=>\s*\w*\(?\s*`([\w.]*)\$\{\s*\2\s*\}([\w.]*)`|function\s+(\w+)\s*\(\s*(\w+)[^)]*\)\s*\{\s*return\s+\w+\(\s*`([\w.]*)\$\{\s*\6\s*\}([\w.]*)`" if s.js else r"String\??\s+(\w+)\(\s*(?:Strings \w+,\s*)?String\??\s+(\w+)[^{;]{0,160}?=>\s*[\w.!]+\(\s*'([\w.]*)\$\{?\2\}?([\w.]*)'"
        for m in re.finditer(way,t):
            g=[x for x in m.groups() if x is not None]
            if len(g)>=3: ways.append((g[0],g[2],g[3] if len(g)>3 else ''))
        if f=='': return ways
        mine={w[0] for w in ways}; ways+=[(n,a,b) for n,(a,b) in s.common().items() if n not in mine and n in t]
        for n,a,b in ways:
            out.append((-1,'own',a+'\0'+b))
            for m in re.finditer(r'(?<![\w])'+re.escape(n)+r'\(\s*((?:[^(),]|\([^()]*\))*(?:,(?:[^(),]|\([^()]*\))*)?)',t):
                for q in re.findall(STR,m.group(1)): out.append((m.start(),'lit',a+q[1:-1]+b))
        s.at[f]=sorted(out); return s.at[f]
    @functools.lru_cache(None)
    def common(s):
        every=collections.defaultdict(set)
        for f,t in s.src.items():
            for n,a,b in s.told('',t):
                if len(n)>2 and not n.startswith('_'): every[n].add((a,b))
        return {n:next(iter(v)) for n,v in every.items() if len(v)==1}
    def of(s,f):
        if f not in s.files: e=s.told(f); s.files[f]=({v for _,k,v in e if k=='lit'},[v for _,k,v in e if k=='pat'],{v for _,k,v in e if k=='own'})
        return s.files[f]
    def pieces(s,f):
        """the pieces a Dart file is made of: each with its name, where it stands, the names it uses"""
        if f in s.made: return s.made[f]
        t=s.src[f]; at=[m.start() for m in re.finditer(r'^(?=[A-Za-z_@(])(?!import |export |part |library)',t,re.M)]; out=[]
        for i,a in enumerate(at):
            b=at[i+1] if i+1<len(at) else len(t); body=t[a:b]
            if out and body.startswith('@') is False and out[-1][3]: a=out.pop()[1]; body=t[a:b]
            head=re.sub(r'^(?:@\w+(?:\([^)]*\))?\s*)+','',body)
            m=re.match(r'(?:abstract |sealed |final |base |interface |mixin )*(?:class|mixin|enum|extension type|extension|typedef)\s+(\w+)',head) or re.match(r'(?:const |final |late |var )*(?:[\w<>?,.\[\]() ]+?\s)??(?:get )?(\w+)\s*(?:<[^>(]*>)?\s*[(=;{]',head) 
            name=m.group(1) if m else ''
            members=set(re.findall(r'(?:^  |\s)(?:get )?(\w+)\s*(?:\(|=>|\{)',body)) if head.startswith('extension') else set()
            out.append([name,a,b,head.strip()=='' ,members,frozenset(re.findall(r'\b[A-Za-z_]\w*\b',body))])
        s.made[f]=out; return out
    def reach(s,f,name):
        """the pieces a screen is made of, over all files it takes in: [(file, from, to)], without other screens"""
        files=s.closure(f); know=collections.defaultdict(list); wide=[]
        for g in files:
            if g.startswith(('data/','state/','l10n/')): continue
            for p in s.pieces(g):
                if p[0]: know[p[0]].append((g,p))
                if p[4]: wide.append((g,p))
        go=[(g,p) for g,p in know[name] if g==f]; seen={(g,p[1]) for g,p in go}; out=[]
        while go:
            g,p=go.pop(); out.append((g,p[1],p[2]))
            for x in p[5]:
                for h,q in know.get(x,()):
                    if (h,q[1]) in seen or (x.startswith('_') and h!=g and os.path.dirname(h)!=os.path.dirname(g)) or (x!=name and x in s.screens): continue
                    seen.add((h,q[1])); go.append((h,q))
            for h,q in wide:
                if (h,q[1]) not in seen and q[4]&p[5]-{'call','toString'}: seen.add((h,q[1])); go.append((h,q))
        return out
    def match(s,p):
        """what may fill a pattern, and the key it makes; and the keys whose filling no source names, which the server sends"""
        if p not in s.fill:
            a=p.split('\0')[0]; i=bisect.bisect_left(s.sorted,a); r=re.compile('^'+r'([\w.-]+?)'.join(re.escape(x) for x in p.split('\0'))+'$'); one={}; many=[]; sent=set()
            while i<len(s.sorted) and s.sorted[i].startswith(a):
                k=s.sorted[i]; i+=1; m=r.match(k)
                if not m: continue
                v=m.groups()
                if len(v)==1: one[v[0]]=k
                else: many.append((v,k))
                if k not in s.anywhere and not any('.' in x or x in s.anywhere for x in v): sent.add(k)
            s.fill[p]=(one,set(one),many,sent)
        return s.fill[p]
    def says(s,f,name=None):
        """every key the page can name, and the file that names it"""
        if not s.js and name: return s.saysIn(s.reach(f,name.split('/')[-1]),f)
        lits={}; pats={}; own=set()
        for g in sorted(s.closure(f),key=lambda g:g!=f):
            l,p,w=s.of(g); own|=w
            for x in l: lits.setdefault(x,g)
            for x in p: pats.setdefault(x,g)
        out={x:lits[x] for x in lits.keys()&s.keys.keys()}; folder={}
        for g in s.closure(f):
            if '/' in g and (s.js or g.startswith('ui/')): folder.setdefault(os.path.dirname(g),{}).update({x:g for x in s.of(g)[0]})
        home=folder.get(os.path.dirname(f),{})
        for p,g in pats.items():
            # what fills a pattern stands beside it or beside the page; a word of the same spelling far away fills nothing
            one,ways,many,sent=s.match(p); near={**folder.get(os.path.dirname(g),{}),**home}; has=near.keys()
            for v in ways&has: out.setdefault(one[v],near[v])
            for v,k in many:
                if all(x in has for x in v): out.setdefault(k,near[v[-1]])
            if p not in own:
                for k in sent: out.setdefault(k,g)
        return out
    def saysIn(s,parts,f):
        lits={}; pats={}; own=set(); folder={}
        for g,a,b in parts:
            e=s.told(g); d=folder.setdefault(g,{})
            own|={v for p,k,v in e if k=='own'}
            for p,k,v in e[bisect.bisect_left(e,(a,)):]:
                if p>=b: break
                if k=='lit': lits.setdefault(v,g); d[v]=g
                elif k=='pat': pats.setdefault(v,g)
        out={x:lits[x] for x in lits.keys()&s.keys.keys()}; home=folder.get(f,{})
        for p,g in pats.items():
            one,ways,many,sent=s.match(p); near={**folder.get(g,{}),**home}; has=near.keys()
            for v in ways&has: out.setdefault(one[v],near[v])
            for v,k in many:
                if all(x in has for x in v): out.setdefault(k,near[v[-1]])
            if p not in own:
                for k in sent: out.setdefault(k,g)
        return out
    def texts(s,k): return [d[x] for x in s.keys.get(k,[k]) for d in(s.en,s.ar) if x in d]
B,A=Side(ROOT['before']),Side(ROOT['after'])
everywhere=set()
saysA={}
for n,f in A.entry.items():
    saysA[n]=A.says(f,n)
    for k in saysA[n]: everywhere|={norm(t) for t in A.texts(k)}
total=collections.Counter(); out=[]; shared=collections.Counter(g for f in set(B.entry.values()) for g in B.closure(f))
for n,f in sorted(B.entry.items()):
    if want and not want.search(n): continue
    if n not in A.entry: out.append((n,[('!','the page itself','','')])); continue
    now=set(); bags=[]
    for k in saysA[n]:
        for t in A.texts(k): now.add(norm(t)); bags.append((words(t),t))
    index=collections.defaultdict(set)
    for i,(w,_) in enumerate(bags):
        for x in w: index[x].add(i)
    lines=[]
    for k,g in B.says(f,n).items():
        ts=B.texts(k); 
        if not ts or '.pages.' in k or any(norm(t) in now for t in ts): continue
        en=next((B.en[x] for x in B.keys.get(k,[k]) if x in B.en),ts[0]); w=words(en)
        if not w: continue
        near=collections.Counter(i for x in w for i in index.get(x,()))
        best,hit=near.most_common(1)[0] if near else (None,0)
        if '--all' not in opt and hit/len(w)>=(0.99 if len(w)<4 else 0.72): total['≈']+=1; continue
        sign='~' if any(norm(t) in everywhere for t in ts) else '-'
        tail=k.split('.')[-1]; src=B.src[g]; at=next((i+1 for i,l in enumerate(src.split('\n')) if k in l or re.search(r"['\"`.]%s['\"`]"%re.escape(tail),l)),0)
        lines.append((sign,re.sub(r'\s+',' ',en)[:150],k,f'{g}:{at}')); total[sign]+=1
    if lines: out.append((n,lines))
# What is gone from many pages at once stood in a part they shared, and is told once.
often=collections.defaultdict(list)
for n,lines in out:
    for l in lines: often[l[2]].append((n,l))
many={k:v for k,v in often.items() if len(v)>=8 and not want}
if many:
    print(f'## On many pages: {len(many)}'); by=collections.defaultdict(list)
    for k,v in many.items(): by[v[0][1][3].split(':')[0]].append((v,k))
    for g,ls in sorted(by.items()):
        print(f'  {g}')
        for v,k in sorted(ls,key=lambda x:int(x[0][0][1][3].split(':')[1] or 0)): print(f'    {v[0][1][0]} {v[0][1][3].split(":")[-1]}: "{v[0][1][1]}"  {k}  on {len(v)}: {", ".join(n for n,_ in v[:3])}')
for n,lines in out:
    lines=[l for l in lines if l[2] not in many]
    if not lines: continue
    print(f'## {n}: {len(lines)}')
    if '--count' in opt: continue
    by=collections.defaultdict(list)
    for l in lines: by[l[3].split(':')[0]].append(l)
    for g,ls in sorted(by.items(),key=lambda x:(shared[x[0]]>=5,x[0])):
        # A part many pages took in and this one no longer does: what it can say belongs to it, and is told in one line.
        if len(ls)>8 and shared[g]>=5 and '--all' not in opt:
            print(f'  = {g}, taken in by {shared[g]} pages before and not here any more: {len(ls)} sentences, "{ls[0][1][:50]}", "{ls[len(ls)//2][1][:50]}", "{ls[-1][1][:50]}"'); continue
        print(f'  {g}')
        for sign,en,k,at in sorted(ls,key=lambda l:int((l[3].split(":")+["0"])[1] or 0)): print(f'    {sign} {at.split(":")[-1]}: "{en}"  {k}')
print(f'{len(B.entry)} pages before, {len(A.entry)} now; named {total["-"]} -, {total["~"]} ~; said in nearly the same words {total["≈"]}',file=sys.stderr)
