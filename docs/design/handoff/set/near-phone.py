#!/usr/bin/env python3
"""near-phone.py   the app's tests that speak of what you have changed, and no others.
  cd /tmp/premier-v4/wt/KEY; python3 /tmp/premier-v4/tools/near-phone.py           what this tree has changed since it last took in the design branch
  … near-phone.py lib/ui/kit/sheet.dart lib/ui/screens/risk_screen.dart            what speaks of these files
  … --list                                                                         only says which they are
  … --alone                                                                        each file in a process of its own, as GitHub asks it, though the app is up
A test speaks of a file when it takes it in by name, names something it declares or opens its page by the address it stands under ('strategy.rival'). Parts that stand everywhere are in too many: of those only the
tests with the part's own name are run here, all others on GitHub's machines over every joined head (what fails there is told to whoever wrote it)."""
import os,re,subprocess,sys,glob
AGAIN='/tmp/premier-v4/tools/again.sh'
if subprocess.run(['bash',AGAIN,'--asked',str(os.getppid())]).returncode==0: os.execvp('bash',['bash',AGAIN,'python3',*sys.argv])   # it answers within four minutes, done or not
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
# Where the app says which address opens which page: a test that asks for 'strategy.rival' speaks of RivalScreen, though it names no class of it.
where={}
for p in glob.glob(M+'/lib/ui/**/*.dart',recursive=True):
    s=open(p,encoding='utf8').read()
    for m in re.finditer(r"\b\w+Module\(\s*'([\w.]+)'(.*?)(?=\b\w+Module\(\s*'|\Z)|'(/[\w/-]+)' =>(.{0,200})",s,re.S):
        for n in re.findall(r'\b([A-Z]\w+(?:Screen|Page))\(',m[2] or m[4] or ''): where.setdefault(n,set()).add(m[1] or m[3])
run,opens={},set()
for c in changed:
    f=c[7:]; base=os.path.basename(f)
    if f in tests: run.setdefault(f,[]).append('itself'); continue
    if f.startswith('test/'): names=[]; takes=[t for t,s in tests.items() if base in s]
    else:
        names=re.findall(r'(?m)^(?:final |abstract |sealed |base )*(?:class|enum|extension|mixin|typedef) (\w+)|^(?:Widget|Future<\S+>|void|String\??|bool|int|double|Color|List<\S+>) (\w+)\(',open(f'{root}/{c}',encoding='utf8').read())
        names=[a or b for a,b in names]; names=[n for n in names if not n.startswith('_')]
        takes=[t for t,s in tests.items() if '/'+base in s or any(re.search(r'\b%s\b'%re.escape(n),s) for n in names)]
    kin=[t for t in tests if own_words(t)&own_words(base)]
    at={a for n in (names if not f.startswith('test/') else []) for a in where.get(n,())}
    by=[t for t,s in tests.items() if any(re.search("'"+re.escape(a)+(r"['/?]" if a[0]=='/' else "'"),s) for a in at)]
    if len(by)<=6: takes+=by; opens|=set(by)
    takes=sorted(set(takes)|set(kin if len(kin)<=6 else ()))
    own=[t for t in takes if base[:-5].replace('_screen','') in t or t in kin or t in by]
    if len(takes)>MANY: print(f'{f} is in {len(takes)} tests: {len(own)} of its own are run here, the others on GitHub'); takes=own
    elif not takes: print(f'no test speaks of {f}')
    for t in takes: run.setdefault(t,[]).append(base)
# More than eight files hold everybody up for minutes: then the changed tests themselves and those with the name of what was changed are run here, the
# others by GitHub over the joined head, as those of the parts that stand everywhere.
if not args and len(run)>FEW:
    near={t for t,why in run.items() if 'itself' in why or t in opens or any(own_words(t)&own_words(b) or b[:-5].replace('_screen','') in t for b in why)}
    first=sorted(near,key=lambda t:('itself' not in run[t],-len(run[t]),t))[:FEW]
    if first and len(first)<len(run): print(f'{len(run)} files of tests speak of it: the {len(first)} nearest are run here, the others on GitHub over the joined head'); run={t:run[t] for t in first}
T=sorted(run); print(len(T),'files of tests for',len(changed),'changed')
if '--list' in sys.argv:
    for t in T: print('  ',t,'←',', '.join(run[t][:4]))
    sys.exit()
if not T: sys.exit()
def said(out,err=''):
    L=out.replace('\r','\n').split('\n'); on=0
    for l in L:
        if '[E]' in l: on=22; print(re.sub(r'^[0-9: +~-]+','',l)[:220]); continue
        if re.match(r'^\d\d:\d\d ',l): on=0
        if on>0 and l.strip() and not re.search(r'package:(flutter|test_api|matcher|stack_trace)|dart:|^\s*(═|╞|╚|The test description|When the exception|This was caught|#\d+ )',l): print('   '+l.strip()[:200]); on-=1
    print([l for l in L if re.search(r'All tests passed|Some tests failed',l)][-1:] or err[-800:])
# Where the app of this tree is up (phone.sh KEY PORT) it runs them itself: it has read everything already, and half a minute does instead of three. Those that only
# hold in a process of their own (tools/alone.txt), and all of them where it is not up or with --alone, are asked the way GitHub asks them.
S='/tmp/premier-v4'; key=os.path.basename(root); ended=0
def is_up():
    try: os.kill(int(open(f'{S}/tmp/phone/{key}/pid').read()),0); return True
    except Exception: return False
alone=set(open(S+'/tools/alone.txt').read().split()) if os.path.exists(S+'/tools/alone.txt') else set()
here=[t for t in T if t not in alone] if '--alone' not in sys.argv and is_up() else []
if here:
    r=subprocess.run(['bash',S+'/tools/phone.sh',key,'tests',*here],capture_output=True,text=True,timeout=560)
    if r.returncode in (0,1):
        print(f'{len(here)} files in the app that is up:'); said(r.stdout); ended=r.returncode; T=[t for t in T if t not in here]
        if ended: print('What fails here and has nothing to do with your change is asked once more by itself: near-phone.py --alone, or flutter test FILE through loud.sh.')
    else: print('The app that is up did not run them:',r.stdout[-1200:])
    if 'Error: ' in r.stdout and r.returncode==3: sys.exit(1)
if not T: sys.exit(ended)
e=dict(os.environ,PATH=os.environ['PATH']+':/opt/flutter/bin')
r=subprocess.run(['flutter','test','--no-pub','--concurrency=2','--reporter=expanded',*T],cwd=M,env=e,capture_output=True,text=True,timeout=560)
said(r.stdout,r.stderr); sys.exit(r.returncode or ended)
