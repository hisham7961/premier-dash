import re,glob,os
root='/tmp/premier-v4/wt/lead/mobile/'
STR=r"""'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*\""""
words={}
for f in glob.glob(root+'lib/l10n/**/*.dart',recursive=True):
    s=open(f,encoding='utf8').read()
    for e in re.finditer(r"("+STR+r")\s*:\s*((?:"+STR+r"\s*)+)",s):
        k=e.group(1)[1:-1]; v=''.join(x[1:-1] for x in re.findall(STR,e.group(2))).replace("\\'","'")
        words.setdefault(k,[]).append(v)
p=open(root+'lib/ui/screens/center/purposes.dart',encoding='utf8').read()
keys={m[1]:m[2] for m in re.finditer(r"'([\w.-]+)': '([\w.]+)'",p)}
tests={f:open(f,encoding='utf8').read() for f in glob.glob(root+'test/*_test.dart')}
hit={}
for page,k in keys.items():
    for v in words.get(k,[]):
        for f,s in tests.items():
            t=s.replace("\\'","'")
            if v in t: hit.setdefault(os.path.basename(f),[]).append((page,v[:70]))
for f,h in sorted(hit.items()): print(f,h)
