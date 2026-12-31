#!/usr/bin/env python3
"""near-phone.py   the app's tests that speak of what you have changed, and no others.
  cd /tmp/premier-v4/wt/KEY; python3 /tmp/premier-v4/tools/near-phone.py           what this tree has changed since it last took in the design branch
  … near-phone.py lib/ui/kit/sheet.dart lib/ui/screens/risk_screen.dart            what speaks of these files
  … --list                                                                         only says which they are
A test speaks of a file when it takes it in by name or names something it declares. Parts that stand everywhere are in too many: of those only the
tests with the part's own name are run here, all others on GitHub's machines over every joined head (what fails there is told to whoever wrote it)."""
import os,re,subprocess,sys,glob
root=subprocess.run(['git','rev-parse','--show-toplevel'],capture_output=True,text=True).stdout.strip(); M=root+'/mobile'; MANY,FEW=14,8
git=lambda *a: [x for x in subprocess.run(['git','-C',root,*a],capture_output=True,text=True).stdout.split('\n') if x]
args=[a for a in sys.argv[1:] if not a.startswith('--')]
if args: changed=[os.path.relpath(p,root) for a in args for p in ([a] if os.path.exists(a) else glob.glob(f'{M}/**/{a.split("mobile/")[-1].lstrip("/")}',recursive=True) or [print('there is no',a)] ) if p]
else: changed=sorted(set(git('diff','--name-only',git('merge-base','HEAD','claude/premier-design-system')[0])+git('ls-files','--others','--exclude-standard')))
changed=[c for c in changed if c.startswith('mobile/') and c.endswith('.dart') and '/l10n/' not in c and os.path.exists(f'{root}/{c}')]
tests={t[len(M)+1:]:open(t,encoding='utf8').read() for t in sorted(glob.glob(M+'/test/**/*_test.dart',recursive=True))}
# A test that opens a page by its address names no class of it: it is found by the word both files are called by (company_books.dart, legal_books_test.dart).
COMMON=set('screen screens piece part panel sheet legal strategy workforce enterprise company companie form word act lead page list model test shared kit row view'.split())
own_words=lambda f: {w for w in (x.rstrip('s') for x in re.split(r'[_.]',os.path.basename(f)) if x!='dart') if len(w)>3 and w not in COMMON}
run={}
for c in changed:
    f=c[7:]; base=os.path.basename(f)
    if f in tests: run.setdefault(f,[]).append('itself'); continue
    if f.startswith('test/'): names=[]; takes=[t for t,s in tests.items() if base in s]
    else:
        names=re.findall(r'(?m)^(?:final |abstract |sealed |base )*(?:class|enum|extension|mixin|typedef) (\w+)|^(?:Widget|Future<\S+>|void|String\??|bool|int|double|Color|List<\S+>) (\w+)\(',open(f'{root}/{c}',encoding='utf8').read())
        names=[a or b for a,b in names]; names=[n for n in names if not n.startswith('_')]
        takes=[t for t,s in tests.items() if '/'+base in s or any(re.search(r'\b%s\b'%re.escape(n),s) for n in names)]
    kin=[t for t in tests if own_words(t)&own_words(base)]
    if len(kin)<=6: takes=sorted(set(takes)|set(kin))
    own=[t for t in takes if base[:-5].replace('_screen','') in t or t in kin]
    if len(takes)>MANY: print(f'{f} is in {len(takes)} tests: {len(own)} of its own are run here, the others on GitHub'); takes=own
    elif not takes: print(f'no test speaks of {f}')
    for t in takes: run.setdefault(t,[]).append(base)
# More than eight files hold everybody up for minutes: then the changed tests themselves and those with the name of what was changed are run here, the
# others by GitHub over the joined head, as those of the parts that stand everywhere.
if not args and len(run)>FEW:
    near={t for t,why in run.items() if 'itself' in why or any(own_words(t)&own_words(b) or b[:-5].replace('_screen','') in t for b in why)}
    first=sorted(near,key=lambda t:('itself' not in run[t],-len(run[t]),t))[:FEW]
    if first and len(first)<len(run): print(f'{len(run)} files of tests speak of it: the {len(first)} nearest are run here, the others on GitHub over the joined head'); run={t:run[t] for t in first}
T=sorted(run); print(len(T),'files of tests for',len(changed),'changed')
if '--list' in sys.argv:
    for t in T: print('  ',t,'←',', '.join(run[t][:4]))
    sys.exit()
if not T: sys.exit()
e=dict(os.environ,PATH=os.environ['PATH']+':/opt/flutter/bin')
r=subprocess.run(['flutter','test','--no-pub','--concurrency=2','--reporter=expanded',*T],cwd=M,env=e,capture_output=True,text=True,timeout=560)
L=r.stdout.replace('\r','\n').split('\n'); on=0
for l in L:
    if '[E]' in l: on=22; print(re.sub(r'^[0-9: +~-]+','',l)[:220]); continue
    if re.match(r'^\d\d:\d\d ',l): on=0
    if on>0 and l.strip() and not re.search(r'package:(flutter|test_api|matcher|stack_trace)|dart:|^\s*(═|╞|╚|The test description|When the exception|This was caught|#\d+ )',l): print('   '+l.strip()[:200]); on-=1
print([l for l in L if re.search(r'All tests passed|Some tests failed',l)][-1:] or r.stderr[-800:]); sys.exit(r.returncode)
