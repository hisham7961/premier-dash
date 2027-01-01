"""capitals.py phone|web : lines of English in which one of our own words goes on after a comma with a capital, by page, over the newest answers fetched here."""
import json,glob,re,sys,collections
kind=sys.argv[1]; A='/tmp/premier-v4/tmp/design/'
T='/tmp/premier-v4/wt/qa0/'
strip=lambda s: re.sub('[\u2066-\u2069\u200e\u200f\u200b]','',s).replace('\u00a0',' ')
words=set()
if kind=='phone':
    src=open(T+'mobile/lib/l10n/strings.dart',encoding='utf8').read()
    for f in glob.glob(T+'mobile/lib/l10n/**/*.dart',recursive=True): src+=open(f,encoding='utf8').read()
    vals=re.findall(r"'[\w.]+':\s*\n?\s*'((?:[^'\\]|\\.)*)'",src)
else:
    vals=[]
    for f in glob.glob(T+'backend/resources/js/i18n/**/*en.js',recursive=True): vals+=re.findall(r":\s*'((?:[^'\\]|\\.)*)'",open(f,encoding='utf8').read())
names=re.compile(r'^(Arabic|English|Odoo|Premier|KWD|USD|Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec|January|February|March|April|June|July|August|September|October|November|December|Sunday|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|I)\b')
begins=collections.Counter()
for v in vals:
    v=strip(v)
    if re.match(r'^[A-Z][a-z]',v) and not names.match(v): begins[' '.join(re.sub(r'\{\w+\}.*','',v).split()[:3])]+=1
begins={b for b in begins if b}
hits=collections.defaultdict(collections.Counter)
folders=glob.glob(A+('*/after-design-phone/*/says' if kind=='phone' else '*/after-design/*/says'))
def walk(x):
    if isinstance(x,str): yield x
    elif isinstance(x,list):
        for y in x: yield from walk(y)
    elif isinstance(x,dict):
        for k,y in x.items():
            if k in('n','also','in'): yield from walk(y)
            elif k in('things','presses'): yield from walk(y)
for d in folders:
    for f in glob.glob(d+'/*.json'):
        head=open(f,encoding='utf8').read(700)
        if '"language":"en"' not in head: continue
        one=json.load(open(f,encoding='utf8'))
        for t in set(walk(one)):
            t=strip(t)
            for m in re.finditer(r'[,;] ([A-Z][a-z]+(?: [^,;.]+)?)',t):
                said=m.group(1)
                w=said.split()
                if names.match(said): continue
                if any(' '.join(w[:n]) in begins for n in (3,2,1)): hits[one['name']][t[:150]]+=1
print(sum(len(v) for v in hits.values()),'lines on',len(hits),'pages')
for p in sorted(hits,key=lambda p:-len(hits[p])): print(f'## {p} {len(hits[p])}'); [print('   ',t) for t in list(hits[p])[:int(sys.argv[2]) if len(sys.argv)>2 else 3]]
