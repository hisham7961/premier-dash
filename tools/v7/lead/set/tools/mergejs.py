#!/usr/bin/env python3
"""mergejs.py — inside a worktree with a merge in progress, join the web's clashes that are only
lists both sides added to. Shared pieces keep our side. What it cannot place it leaves and names."""
import re,subprocess,sys
H=re.compile(r'<<<<<<< [^\n]*\n(.*?)=======\n(.*?)>>>>>>> [^\n]*\n',re.S)
SHARED=re.compile(r'(components/legal/(ActDialog|ActForm|FormFields|RowsField|PickSeveral|TwoLanguages|RefusalNote|RecordState|FactList|FilterBar|ListNotes|RecordTrail|WhoseRecord|SearchField)\.vue|components/(UiTextArea|figureText)\.\w+|composables/useAct\.js|lib/(formFields|refusals|legalWords)(\.test)?\.m?js)$')
def bare(line):  # a line without its strings and its comment
    line=re.sub(r"'(?:\\.|[^'\\])*'|\"(?:\\.|[^\"\\])*\"|`(?:\\.|[^`\\])*`","''",line)
    return re.sub(r'//.*$','',line)
def depth(text): return sum(bare(l).count(c) for l in text.splitlines() for c in '{[(')-sum(bare(l).count(c) for l in text.splitlines() for c in '}])')
def join(t,m):
    a,b=m.group(1),m.group(2)
    if not a.strip() or not b.strip(): return a or b
    before=t[:m.start()].splitlines(True); after=t[m.end():].splitlines(True); mid=''
    d=depth(a)
    if d!=depth(b): return None
    if before and before[-1].strip() in ('/*','/**') and re.match(r'\s*\*',a) and re.match(r'\s*\*',b):
        return a+before[-1]+b if d==0 else None
    i=0
    while d>0:
        if i>=len(after) or depth(after[i])>=0: return None
        mid+=after[i]; d+=depth(after[i]); i+=1
    if d<0: return None
    if a.endswith('},\n') and b.lstrip().startswith('{ to:'): mid+='\n'
    # one thing named on both sides is not a list both added to
    name=re.compile(r"^(\s*)(?:'([^']+)'|([\w$]+)):",re.M)
    ka={(x[0],x[1] or x[2]) for x in name.findall(a)}; kb={(x[0],x[1] or x[2]) for x in name.findall(b)}
    low=min((len(x[0]) for x in ka|kb),default=0)
    if {k for k in ka&kb if len(k[0])==low}: return None
    return a+mid+b
left=subprocess.run(['git','diff','--name-only','--diff-filter=U'],capture_output=True,text=True).stdout.split()
for f in left:
    if not re.search(r'\.(js|mjs|css)$|lib/models/strategy_pages\.dart$',f): continue
    t=open(f,encoding='utf8').read(); n=len(H.findall(t))
    if not n: continue
    if SHARED.search(f):
        open(f,'w',encoding='utf8').write(H.sub(lambda m:m.group(1),t)); print('kept ours  %s (%d)'%(f,n)); continue
    open_=0; at=0
    while True:
        m=H.search(t,at)
        if not m: break
        j=join(t,m)
        if j is None: open_+=1; at=m.end(); print('  by hand: %s line %d'%(f,t[:m.start()].count('\n')+1)); continue
        t=t[:m.start()]+j+t[m.end():]; at=m.start()+len(j)
    open(f,'w',encoding='utf8').write(t); print('%s %s (%d of %d)'%('joined    ' if not open_ else 'LEFT      ',f,n-open_,n))
