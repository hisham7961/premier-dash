"""sheets.py ROOT: each call of a sheet that asks for something (FormSheet, AskSheet, askAct, askSure, askWhy) and whether it says what it is about."""
import re,sys,pathlib
root=pathlib.Path(sys.argv[1]); skip=re.compile(r'l10n/')
def end(s,i):
    d=1
    while i<len(s) and d:
        c=s[i]
        if c in '([{': d+=1
        elif c in ')]}': d-=1
        i+=1
    return i
def named(s,a,b):
    parts=[];d=0;f=a
    for i in range(a,b):
        c=s[i]
        if c==',' and d==0: parts.append(s[f:i]); f=i+1
        elif c in '([{': d+=1
        elif c in ')]}': d-=1
    parts.append(s[f:b-1]); out={}
    for p in parts:
        m=re.match(r'\s*(\w+):\s*(.*)$',p,re.S)
        if m: out[m[1]]=re.sub(r'\s+',' ',m[2]).strip()
    return out
for f in sorted(root.rglob('*.dart')):
    p=str(f.relative_to(root))
    if skip.search(p): continue
    s=f.read_text(encoding='utf8')
    for m in re.finditer(r'(?<!class )(?<!\.)\b(FormSheet|AskSheet|askAct|askSure|askWhy)(?:<[^(;{]*>)?\(',s):
        if re.match(r'\s*\{',s[m.end():]) : continue
        e=end(s,m.end()); n=named(s,m.end(),e)
        if not n: continue
        print('\t'.join([m[1],'about' if 'about' in n else 'NO',p.replace('ui/screens/',''),str(s[:m.start()].count('\n')+1),(n.get('title') or '')[:90],(n.get('about') or n.get('note') or n.get('body') or '')[:70]]))
