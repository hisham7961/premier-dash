#!/usr/bin/env python3
# unnamed.py [TREE] : every window that ends or removes something (`danger`) and names nothing in its title, its body or `about`
import re,os,sys
root=os.path.join(sys.argv[1] if len(sys.argv)>1 else '.','backend/resources/js')
rows=[]
for d,_,fs in os.walk(root):
    for f in fs:
        if not f.endswith(('.vue','.js')) or '.test.' in f: continue
        p=os.path.join(d,f); s=open(p,encoding='utf8').read()
        for m in re.finditer(r'\bask\(\{',s):
            i=m.end()-1; depth=0; j=i
            while j<len(s):
                c=s[j]
                if c=='{': depth+=1
                elif c=='}':
                    depth-=1
                    if depth==0: break
                j+=1
            block=s[i:j+1]
            top=re.sub(r'\{[^{}]*\}','',block[1:-1])
            t=re.search(r'title:\s*([^\n]*?),?\n',block) or re.search(r'title:\s*(.{0,80})',block)
            has=[k for k in ('about','body','note') if re.search(r'\b'+k+r'\s*[:,]',block)]
            rows.append((p[len(root)+1:],s.count('\n',0,m.start())+1,block,has))

out=[]
for f,l,b,has in rows:
    if 'about' in has or not re.search(r'\bdanger\b',b): continue
    # What names the thing may be spread into it (`...about(row)`), or be asked in a sentence that is built before.
    if re.search(r'\.\.\.(about|of|between|names?)\(',b) or re.search(r'\bbody: question\b',b): continue
    head=' '.join(re.findall(r'\b(?:title|body):\s*(.{0,160})',b))
    if re.search(r"\{\s*(name|title|what|who|month|paper|product|page|company|entity|from|person|subject|key|of|one|host|record|place|figure|field|rule)\b|nameOf|asWritten|\.name|\.title|saidIn|inLocale",head) or re.search(r'which\(|agreedOn\(',b): continue
    out.append((f,l,re.sub(r'\s+',' ',head)[:130]))
print(len(rows),'forms,',len(out),'that end or remove and name nothing')
for o in out: print(f'{o[0]}:{o[1]}\t{o[2]}')
