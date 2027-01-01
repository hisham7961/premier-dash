#!/usr/bin/env python3
"""sayable.py phone|web ['^(PAGE|PAGE)$' or the KEY of a piece, as ml0] [--before=ROOT] [--after=ROOT] [--all] [--count] [--beside] [--reworded] [--unread]
What each page could say in the release before, in ANY state, and cannot say any more: read out of the two sources and not out of a walk.
Of every page its file and all that it takes in are read (other pages are not), with every word of the dictionary they name, whole or by
their own short ways to it (`t('empty')` for 'legal.cases.empty'). A sentence is named when the page now holds neither the same words in
one of the two languages nor, unless --all, one sentence with nearly all of its words.
  -  these words stand on no page any more      ~  another page still says them      =  a shared part the page no longer takes in
  !  and the page's source now knows none of the fields that stood beside the sentence: look here first
`--unread` names instead the fields of the server's answers the page read before and that nothing it takes in names any more: a figure, a day or a
name that may stand nowhere now, though its sentence is said elsewhere (`-` no page reads it any more, `~` another still does). Run both.
`--beside` prints the lines round it in both sources. Each line: the sentence, its key, and the line of the release before on which it was said; read there when it is said, and look whether the page now says what it says in that state."""
import re,os,sys,json,glob,bisect,collections,subprocess,functools
kind=sys.argv[1]; args=[a for a in sys.argv[2:] if not a.startswith('--')]; opt={a.split('=')[0]:(a.split('=')+[''])[1] for a in sys.argv[2:] if a.startswith('--')}
if args and re.fullmatch(r'[a-z]{2}\d+',args[0]):
    # a piece of the work: the pages it made, as `mine.mjs --map` knows them
    of=json.JSONDecoder().raw_decode(subprocess.run(['node',os.path.join(os.path.dirname(os.path.abspath(__file__)),'mine.mjs'),'--map'],capture_output=True,text=True).stdout)[0]
    names=[k.split(':',1)[1] for k,v in of.items() if v==args[0] and k.split(':',1)[0]==('web' if kind=='web' else 'phone')]
    args[0]='^('+'|'.join(re.escape(n) for n in names)+')$' if names else '(?!)'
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
for(const l of ['en','ar']){const d={};const m=await import(pathToFileURL(join(js,'i18n/'+l+'.js')));Object.assign(d,flat(m.default??m[l]??m));out[l]=d}
console.log(JSON.stringify(out))"""
    o=json.loads(subprocess.run(['node','--input-type=module','-e',code,root+'/backend/resources/js'],capture_output=True,text=True,check=True).stdout); return o['en'],o['ar']
QUOTE={True:re.compile(r"['\"`]"),False:re.compile(r"['\"]")}; ONE=re.compile(r"'((?:[^'\\\n]|\\.)*)'"); TWO=re.compile(r'"((?:[^"\\\n]|\\.)*)"')
def spoken(t,js,base=0):
    """every string of a source, also those inside another's ${…}: (place, 'lit' or 'pat', its text with \0 where something is filled in)"""
    out=[]; i=0; n=len(t); next_=QUOTE[js]
    while True:
        m=next_.search(t,i)
        if not m: return out
        p=m.start(); c=t[p]
        if js and c=="'":
            s=ONE.match(t,p)
            if s: out.append((base+p,'lit',s.group(1)))
            i=s.end() if s else p+1; continue
        if js and c=='"':
            # an attribute of a template holds code: its own strings are read as well
            s=TWO.match(t,p)
            if s: out.append((base+p,'lit',s.group(1)))
            i=p+1; continue
        raw=not js and p>0 and t[p-1]=='r' and not (p>1 and (t[p-2].isalnum() or t[p-2]=='_')); end=c*3 if not js and t.startswith(c*3,p) else c
        j=p+len(end); text=[]; filled=False; whole=False
        while j<n:
            if t.startswith(end,j): whole=True; break
            x=t[j]
            if x=='\\' and not raw: text.append(t[j:j+2]); j+=2; continue
            if x=='\n' and not js and len(end)==1: break
            if x=='$' and not raw and t.startswith('${',j):
                k=inner(t,j+2,js); out+=spoken(t[j+2:k],js,base+j+2); text.append('\0'); filled=True; j=k+1; continue
            if x=='$' and not raw and not js and j+1<n and (t[j+1].isalpha() or t[j+1]=='_'):
                k=j+1
                while k<n and (t[k].isalnum() or t[k]=='_'): k+=1
                text.append('\0'); filled=True; j=k; continue
            text.append(x); j+=1
        if whole: out.append((base+p,'pat' if filled else 'lit',''.join(text))); i=j+len(end)
        else: i=p+1
def inner(t,i,js):
    """where the brace that was opened before i is closed"""
    depth=1; n=len(t)
    while i<n:
        x=t[i]
        if x=='{': depth+=1
        elif x=='}':
            depth-=1
            if depth==0: return i
        elif x in ("'",'"') or (js and x=='`'):
            j=i+1
            while j<n and t[j]!=x:
                if t[j]=='\\': j+=2; continue
                if t.startswith('${',j) and (not js or x=='`'): j=inner(t,j+2,js)+1; continue
                j+=1
            i=j
        i+=1
    return n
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
            for f in sorted(s.src):
                if re.match(r'lib/\w+/pages/',f):
                    for m in re.finditer(r"\bid:\s*'([^']+)',(?:(?!\bid:)[^;]){0,600}?import\('(?:\.\./)+(pages/[^']+)'\)",s.src[f]): s.entry.setdefault(m.group(1),m.group(2))
            s.entry['frame']='App.vue'
        else:
            seen=collections.defaultdict(list)
            for f,t in s.src.items():
                if 'ui/screens/' not in f: continue
                for m in re.finditer(r'^class (\w+Screen) extends',t,re.M): seen[m.group(1)].append(f)
            for n,fs in seen.items():
                for f in fs: s.entry[n if len(fs)==1 else os.path.dirname(f).replace('ui/screens/','').replace('ui/screens','')+'/'+n]=f
        s.isEntry=set(s.entry.values())
        s.by={}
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
        told=spoken(t,s.js)
        for at,kind,v in told:
            if kind=='lit': out.append((at,'lit',v))
            elif re.fullmatch(r'[\w.\0-]+',v) and v.count('.')>=1 and re.match(r'[a-z]\w*\.',v): out.append((at,'pat',v))
        # its own short ways: String t(String key, …) => strings('a.b.$key') · const t = (key) => tr(`a.b.${key}`)
        way=r"(?:const|let)\s+(\w+)\s*=\s*\(?\s*(\w+)[^=]{0,80}?=>\s*\w*\(?\s*`([\w.]*)\$\{\s*\2\s*\}([\w.]*)`|function\s+(\w+)\s*\(\s*(\w+)[^)]*\)\s*\{\s*return\s+\w+\(\s*`([\w.]*)\$\{\s*\6\s*\}([\w.]*)`" if s.js else r"String\??\s+(\w+)\(\s*(?:Strings \w+,\s*)?String\??\s+(\w+)[^{;]{0,160}?=>\s*[\w.!]+\(\s*'([\w.]*)\$\{?\2\}?([\w.]*)'"
        for m in re.finditer(way,t):
            g=[x for x in m.groups() if x is not None]
            if len(g)>=3: ways.append((g[0],g[2],g[3] if len(g)>3 else ''))
        if f=='': return ways
        mine={w[0] for w in ways}; ways+=[(n,a,b) for n,(a,b) in s.common().items() if n not in mine and n in t]
        for n,a,b in ways:
            out.append((-1,'own',a+'\0'+b))
            for at,kind,v in told:
                if kind=='pat' and re.fullmatch(r'[\w.\0-]+',v) and t[:at].endswith(n+'(') : out.append((at,'pat',a+v+b))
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
            members=set(re.findall(r'^  (?:static )?(?:[\w<>?,.\[\]() ]+?\s)?(?:get |set )?(\w+)\s*(?:<[^>(]*>)?\s*(?:\(|=>|\{)',body,re.M))-{'if','for','switch','while','return','catch','super','assert','else','when','await','yield','throw','build','const','final'} if head.startswith('extension') else set()
            out.append([name,a,b,head.strip()=='' ,members,frozenset(re.findall(r'\b[A-Za-z_]\w*\b',body))])
        s.made[f]=out; return out
    @functools.lru_cache(None)
    def near(s,f):
        """the files whose names a file knows: itself, what it takes in, and what those hand on"""
        if not hasattr(s,'hands'):
            s.hands={}
            for g,t in s.src.items():
                out=[]
                for m in re.finditer(r"^(?:export|part)\s+'([^']+)'",t,re.M):
                    q=m.group(1); q=re.sub(r'^package:[^/]+/','',q) if q.startswith('package:') else os.path.normpath(os.path.join(os.path.dirname(g),q))
                    if q in s.src: out.append(q)
                s.hands[g]=out
        seen={f}; go=s.links(f)+[g for g in s.src if os.path.dirname(g)==os.path.dirname(f) and f in s.hands[g]]
        while go:
            g=go.pop()
            if g in seen: continue
            seen.add(g); go+=s.hands[g]
        return seen
    def known(s):
        if not hasattr(s,'names'):
            s.names=collections.defaultdict(list); s.wide=collections.defaultdict(list)
            for g in s.src:
                # the lists of all pages know their titles and say none of their words
                if g.startswith(('data/','state/','l10n/')) or re.search(r'(?:models/\w+_pages|/\w+_modules)\.dart$',g): continue
                for p in s.pieces(g):
                    if p[0]: s.names[p[0]].append((g,p))
                    if p[4]: s.wide[g].append(p)
        return s.names
    def reach(s,f,name):
        """the pieces a screen is made of, over all files it takes in: [(file, from, to)], without other screens. Followed by the name of each piece, so a
        part that leads to many pages, or stands in the file of another page, is read as well; the walk ends where the name of another page stands"""
        know=s.known(); go=[(g,p) for g,p in know[name] if g==f]; seen={(g,p[1]) for g,p in go}; out=[]
        while go:
            g,p=go.pop(); out.append((g,p[1],p[2])); near=s.near(g)
            for x in p[5]:
                if x!=name and x in s.screens: continue
                for h,q in know.get(x,()):
                    if (h,q[1]) in seen or h not in near or (x.startswith('_') and h!=g and h not in s.hands[g] and g not in s.hands[h]): continue
                    seen.add((h,q[1])); go.append((h,q)); s.by[(name,h,q[0])]=(g,p[0])
            for h in near:
                for q in s.wide.get(h,()):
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
        parts=[(g,0,1<<40) for g in sorted(s.closure(f),key=lambda g:g!=f)]
        return s.saysIn(parts,f)
    def saysIn(s,parts,f):
        """key: (file, the pattern that makes it or None); under None the page's patterns themselves"""
        lits={}; pats={}; own=set(); folder={}
        for g,a,b in parts:
            e=s.told(g); d=folder.setdefault(g if not s.js else os.path.dirname(g),{})
            own|={v for p,k,v in e if k=='own'}
            for p,k,v in e[bisect.bisect_left(e,(a,)):]:
                if p>=b: break
                if k=='lit': lits.setdefault(v,g); d[v]=g
                elif k=='pat': pats.setdefault(v,g)
        out={x:(lits[x],None) for x in lits.keys()&s.keys.keys()}; home=folder.get(f if not s.js else os.path.dirname(f),{})
        for p,g in pats.items():
            # what fills a pattern stands beside it or beside the page; a word of the same spelling far away fills nothing
            one,ways,many,sent=s.match(p); near={**folder.get(g if not s.js else os.path.dirname(g),{}),**home}; has=near.keys()
            for v in ways&has: out.setdefault(one[v],(near[v],p))
            for v,k in many:
                if all(x in has for x in v): out.setdefault(k,(near[v[-1]],p))
            if p not in own:
                for k in sent: out.setdefault(k,(g,p))
        out[None]=({p for p in pats if p not in own},set(pats))
        return out
    def texts(s,k): return [d[x] for x in s.keys.get(k,[k]) for d in(s.en,s.ar) if x in d]
B,A=Side(ROOT['before']),Side(ROOT['after'])
everywhere=set()
saysA={}
for n,f in A.entry.items():
    saysA[n]=A.says(f,n); ways=saysA[n].pop(None); saysA[n]=(saysA[n],ways)
    for k in saysA[n][0]: everywhere|={norm(t) for t in A.texts(k)}
COMMON=set('value length map filter join text label name key title body type state strings theme textTheme bodyMedium bodySmall labelLarge titleMedium context isEmpty isNotEmpty children child style color const final return null true false class slot for'.split())
@functools.lru_cache(None)
def tokens(n):
    f=A.entry[n]; t=set()
    if A.js:
        for g in A.closure(f): t|=set(re.findall(r'\w{3,}',A.src[g]))
    else:
        for g,a,b in A.reach(f,n.split('/')[-1]): t|=set(re.findall(r'\w{3,}',A.src[g][a:b]))
    return t
@functools.lru_cache(None)
def linesOf(n):
    """every line of what makes the page now: (file, number, text)"""
    f=A.entry[n]; got=[]
    for g,a,b in ([(g,0,1<<40) for g in sorted(A.closure(f),key=lambda g:g!=f)] if A.js else A.reach(f,n.split('/')[-1])):
        src=A.src[g]; first=src.count('\n',0,a)+1
        got+=[(g,first+i,l) for i,l in enumerate(src[a:b].split('\n')) if l.strip()]
    return got
@functools.lru_cache(None)
def holds(n):
    at=collections.defaultdict(list)
    for i,(g,no,l) in enumerate(linesOf(n)):
        for x in set(re.findall(r'\w{3,}',l)): at[x].append(i)
    return at
def beside(n,k,at):
    """the lines round the sentence then, and the lines now that know the same fields"""
    g,no=at.rsplit(':',1); no=int(no)
    if not no: return
    src=B.src[g].split('\n'); round_=[(i,src[i-1]) for i in range(max(1,no-2),min(len(src),no+2)+1) if src[i-1].strip()]
    for i,l in round_: print(f'        then {i}: {re.sub(chr(32)+"+"," ",l.strip())[:170]}')
    seen=holds(n); mark=collections.Counter(); skip=COMMON|set(k.split('.')[:-1])
    for x in {x for _,l in round_ for x in re.findall(r'\w{3,}',l)}-skip:
        if 0<len(seen.get(x,()))<=12:
            for i in seen[x]: mark[i]+=1/len(seen[x])
    for i,_ in sorted(mark.most_common(3)): h,m,l=linesOf(n)[i]; print(f'        now {h.split("/")[-1]}:{m}: {re.sub(chr(32)+"+"," ",l.strip())[:170]}')
if '--unread' in opt:
    # the fields of the server's answers a page read before and that nothing it takes in names any more: a figure, a day or a name that may stand nowhere now
    FIELD=re.compile((r"(?:\.|['\"])" if kind=='web' else r"['\"]")+r"([a-z][a-z0-9]*(?:_[a-z0-9]+)+)\b"); every=set()
    # the Arabic twin of a field is read by its name alone: inLocale(row, 'title')
    read=lambda x,now: x in now or (x.endswith('_ar') and x[:-3] in now)
    for t in A.src.values(): every|=set(re.findall(r'\w{3,}',t))
    found={}; count=collections.Counter()
    for n,f in sorted(B.entry.items()):
        if n not in A.entry or (want and not want.search(n)): continue
        now=tokens(n); lines=[]
        for g,a,b in ([(g,0,1<<40) for g in B.closure(f)] if B.js else B.reach(f,n.split('/')[-1])):
            src=B.src[g]; first=src.count('\n',0,a)+1
            for i,l in enumerate(src[a:b].split('\n')):
                for x in FIELD.findall(l):
                    if not read(x,now) and not any(x==y[0] for y in lines): lines.append((x,g,first+i,re.sub(r'\s+',' ',l.strip())[:210]))
        found[n]=lines; count.update({x for x,*_ in lines})
    for n,lines in found.items():
        mine=[l for l in lines if want or count[l[0]]<8]
        if not mine: continue
        # a code that only chooses a colour or a mark is no field; what a shared part read stands in one line, for it is mostly a part the page took in and did not show
        home=B.entry[n].rsplit('/',1)[0]; code=lambda x,l: re.search(r"['\"]"+x+r"['\"]\s*(?:=>|:|\|\||,?$|\)?: ?\()",l)
        own=[m for m in mine if m[1].startswith(home+'/') and not code(m[0],m[3])]; rest=[m for m in mine if m not in own]
        print(f'## {n}: {len(own)}'+(f' and {len(rest)} in shared parts or codes' if rest else ''))
        for x,g,no,l in sorted(own,key=lambda l:(l[1],l[2])): print(f'  {"-" if x not in every else "~"} {x}  {g.split("/")[-1]}:{no}: {l}')
        if rest and (want or '--all' in opt): print('  also: '+', '.join(f'{x} ({g.split("/")[-1]}:{no})' for x,g,no,l in sorted(rest,key=lambda l:(l[1],l[2]))))
    if not want:
        print('## Read no more on eight pages or more'); print('  '+', '.join(f'{x} {n}' for x,n in count.most_common() if n>=8))
    print(f'{sum(1 for l in found.values() if l)} pages with {sum(map(len,found.values()))} fields',file=sys.stderr); sys.exit()
reworded=[]; total=collections.Counter(); out=[]; shared=collections.Counter(g for f in set(B.entry.values()) for g in B.closure(f))
for n,f in sorted(B.entry.items()):
    if n not in A.entry: out.append((n,[('!','the page itself','','')])); continue
    now=set(); bags=[]
    saysNow,(ways,every)=saysA[n]
    # the same pattern on the page now makes the same words, whoever sends what fills it; and one with three fixed parts is said of its kind alone
    sure={q for q in ways if sum(1 for x in q.split('\0')[0].split('.') if x)>=3}; made=lambda k: any(r.match(k) for r in rs); rs=[re.compile('^'+r'[\w-]+'.join(re.escape(x) for x in q.split('\0'))+'$') for q in sure]
    for k in saysNow:
        for t in A.texts(k): now.add(norm(t)); bags.append((words(t),t))
    index=collections.defaultdict(set)
    for i,(w,_) in enumerate(bags):
        for x in w: index[x].add(i)
    lines=[]
    saysThen=B.says(f,n); saysThen.pop(None)
    for k,(g,via) in saysThen.items():
        if via in every or (k in A.keys and made(k)): continue
        ts=B.texts(k); 
        if not ts or '.pages.' in k or any(norm(t) in now for t in ts): continue
        en=next((B.en[x] for x in B.keys.get(k,[k]) if x in B.en),ts[0]); w=words(en)
        if not w: continue
        near=collections.Counter(i for x in w for i in index.get(x,()))
        best,hit=near.most_common(1)[0] if near else (None,0)
        if '--all' not in opt and hit/len(w)>=(0.99 if len(w)<4 else 0.72): total['≈']+=1; continue
        if k in saysNow and A.texts(k):
            total['w']+=1
            if '--reworded' in opt: is_=next((A.en[x] for x in A.keys.get(k,[k]) if x in A.en),A.texts(k)[0]); reworded.append((n,re.sub(r'\s+',' ',en),re.sub(r'\s+',' ',is_),k))
            continue
        sign='~' if any(norm(t) in everywhere for t in ts) else '-'
        tail=k.split('.')[-1]; src=B.src[g]; at=next((i+1 for i,l in enumerate(src.split('\n')) if k in l or re.search(r"['\"`.]%s['\"`]"%re.escape(tail),l)),0)
        if at:
            near=src.split('\n')[max(0,at-2):at+1]; fields={x for l in near for t in re.findall(r"\.(\w{3,})|['\"](\w{3,})['\"]|\{ (\w{3,}):",l) for x in t if x}-COMMON-{tail}-set(k.split('.'))
            if fields and not any(x in tokens(n) for x in fields): sign='!'; total['!']+=1
        lines.append((sign,re.sub(r'\s+',' ',en)[:150],k,f'{g}:{at}')); total[sign]+=1
    if lines: out.append((n,lines))
for was_is in sorted({(a,b,k) for _,a,b,k in reworded}): print(f'  {was_is[2]}\n    was "{was_is[0][:400]}"\n    is  "{was_is[1][:400]}"')
if '--reworded' in opt: sys.exit()
# What is gone from many pages at once stood in a part they shared, and is told once.
often=collections.defaultdict(list)
for n,lines in out:
    for l in lines: often[l[2]].append((n,l))
many={k:v for k,v in often.items() if len(v)>=8}
if want: print(f'({len(many)} sentences that are gone from eight pages or more at once are listed by a run over all pages)')
if many and not want:
    print(f'## On many pages: {len(many)}'); by=collections.defaultdict(list)
    for k,v in many.items(): by[v[0][1][3].split(':')[0]].append((v,k))
    for g,ls in sorted(by.items()):
        print(f'  {g}')
        for v,k in sorted(ls,key=lambda x:int(x[0][0][1][3].split(':')[1] or 0)): print(f'    {v[0][1][0]} {v[0][1][3].split(":")[-1]}: "{v[0][1][1]}"  {k}  on {len(v)}: {", ".join(n for n,_ in v[:3])}')
for n,lines in out:
    if want and not want.search(n): continue
    lines=[l for l in lines if l[2] not in many]
    if not lines: continue
    by=collections.defaultdict(list)
    for l in lines: by[l[3].split(':')[0]].append(l)
    print(f'## {n}: {sum(1 if len(ls)>8 and shared[g]>=5 and "--all" not in opt else len(ls) for g,ls in by.items())}')
    if '--count' in opt: continue
    for g,ls in sorted(by.items(),key=lambda x:(shared[x[0]]>=5,x[0])):
        # A part many pages took in and this one no longer does: what it can say belongs to it, and is told in one line.
        if len(ls)>8 and shared[g]>=5 and '--all' not in opt:
            print(f'  = {g}, taken in by {shared[g]} pages before and not here any more: {len(ls)} sentences, "{ls[0][1][:50]}", "{ls[len(ls)//2][1][:50]}", "{ls[-1][1][:50]}"'); continue
        print(f'  {g}')
        for sign,en,k,at in sorted(ls,key=lambda l:int((l[3].split(":")+["0"])[1] or 0)):
            print(f'    {sign} {at.split(":")[-1]}: "{en}"  {k}')
            if '--beside' in opt: beside(n,k,at)
print(f'{len(B.entry)} pages before, {len(A.entry)} now; named {total["-"]} -, {total["~"]} ~; said in nearly the same words {total["≈"]}; the page still says it in other words {total["w"]} (`--reworded` lists them); without the field too {total["!"]}',file=sys.stderr)
