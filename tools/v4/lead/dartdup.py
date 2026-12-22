"""dartdup.py [--fix] — keys that stand twice in one table of the handset's words. --fix takes out the later one where both say the same."""
import re,sys
p='/tmp/premier-v4/wt/int/mobile/lib/l10n/strings.dart'
s=open(p,encoding='utf8').read()
key=re.compile(r"(?m)^  '((?:[^'\\]|\\.)+)':")
starts=[m.start() for m in re.finditer(r"(?m)^(?:const|final|static const|var)[^\n]*\{\s*$",s)]+[len(s)]
cut=[]; diff=[]
norm=lambda t: re.sub(r"'\s*\n\s*'","",re.sub(r'(?m)^\s*//.*$','',t)).replace('’',"\\'").strip().rstrip(',').split(':',1)[1].strip()
for a,b in zip(starts,starts[1:]):
    body=s[a:b]; pos=[(a+m.start(),m.group(1)) for m in key.finditer(body)]
    seen={}
    for i,(at,k) in enumerate(pos):
        end=pos[i+1][0] if i+1<len(pos) else None
        text=s[at:end] if end else s[at:s.index('\n',s.index("',",at) if "'," in s[at:b] else at)+1]
        # an entry ends at the last "'," before the next key
        m=re.match(r"  '(?:[^'\\]|\\.)+':(?:\s*(?:'(?:[^'\\]|\\.)*'|\"(?:[^\"\\]|\\.)*\"))+,\n",s[at:at+4000])
        text=m.group(0) if m else text
        if k in seen:
            o=seen[k]
            if norm(o[1])==norm(text): cut.append((at,len(text),k))
            else: diff.append((k,o[1].strip(),text.strip(),s[:o[0]].count('\n')+1,s[:at].count('\n')+1))
        else: seen[k]=(at,text)
print(len(cut),'say the same;',len(diff),'differ')
for d in diff: print(d[0],d[3],d[4],'\n   1st',d[1][:300].replace('\n',' '),'\n   2nd',d[2][:300].replace('\n',' '))
if '--fix' in sys.argv:
    for at,n,k in sorted(cut,reverse=True): s=s[:at]+s[at+n:]
    open(p,'w',encoding='utf8').write(s); print('taken out',len(cut))
