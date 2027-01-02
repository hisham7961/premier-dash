# centrepages.py CENTRE   every page of a centre of the web: its file, and how many lines of its own it and its parts had before and have now (how long a reading is)
import json,os,re,sys,glob
A='/tmp/premier-v4/wt/design/backend/resources/js/'; B='/tmp/premier-v4/wt/before/backend/resources/js/'
ids=[x['id'] for x in json.load(open(A+'testing/pages.json',encoding='utf8'))]
def closure(root,p,seen):
    if p in seen or not os.path.exists(root+p): return
    s=open(root+p,encoding='utf8').read(); seen[p]=s.count('\n')
    for m in re.findall(r"from '(\.[^']+\.vue)'",s): closure(root,os.path.normpath(os.path.join(os.path.dirname(p),m)),seen)
files={}
for f in glob.glob(A+'lib/**/*.js',recursive=True)+[A+'router.js']:
    s=open(f,encoding='utf8').read(); base=os.path.dirname(os.path.relpath(f,A))
    for m in re.finditer(r"import\('(\.[^']+\.vue)'\)",s):
        # the name that stands nearest to this import
        around=s[max(0,m.start()-260):m.end()+200]; names=re.findall(r"'((?:strategy|workforce|enterprise|legal)?\.?[a-zA-Z_]+(?:\.[a-zA-Z_]+)*)'",around)
        q=os.path.normpath(os.path.join(base,m.group(1)))
        for n in names:
            for i in ids:
                if (i==n or i.endswith('.'+n)) and i.split('.')[0]==q.split('/')[1]: files.setdefault(i,[]).append((abs(260-around.find("'"+n+"'")),q))
want=sys.argv[1]
for i in [x for x in ids if x.split('.')[0]==want]:
    f=min(files[i])[1] if i in files else None
    if not f: print(i,'?'); continue
    a,b={},{}; closure(A,f,a); closure(B,f,b)
    own=lambda d:sum(v for k,v in d.items() if '/'+want in k)
    print(i,f.replace('pages/'+want+'/',''),'before',own(b),'now',own(a))
