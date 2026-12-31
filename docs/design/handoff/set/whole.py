#!/usr/bin/env python3
"""whole.py   the whole of the web's and the app's tests over the newest head of the design branch, on GitHub, again and again while the head moves.
Ends (and so wakes whoever started it) when something fails that did not fail the last time it ended, and says what, where, and which commits touched it.
What was found last stands in tmp/machine/tests/{frontend,mobile}.txt; known.json holds what was told already."""
import json,os,re,subprocess,sys,time
S='/tmp/premier-v4'; T=S+'/tmp/machine/tests'; R='repos/hisham7961/premier-dash'; REF='claude/optimistic-ramanujan-uwm3kg'; W=S+'/wt/design'
def sh(*a,**k): return subprocess.run(a,capture_output=True,text=True,timeout=120,**k).stdout
def gh(path,*more):
    for i in range(4):
        r=subprocess.run(['gh','api',path,*more],capture_output=True,text=True,timeout=180)
        if r.returncode==0: return r.stdout
        time.sleep(15)
    return ''
def load(f,o):
    try: return json.load(open(f'{T}/{f}.json'))
    except Exception: return o
def keep(f,o): json.dump(o,open(f'{T}/{f}.json','w'),ensure_ascii=False,indent=1)
CONCERNS={'frontend':r'^(backend/(resources|lang|package|vite)|design/|docs/design|mobile/lib/l10n)','mobile':r'^(mobile/|design/)'}
# The head is GitHub's, for several machines push to it; one of them runs this.
def newest(): sh('git','-C',W,'fetch','-q','origin',f'+refs/heads/{REF}:refs/remotes/origin/{REF}'); return sh('git','-C',W,'rev-parse','--short=9',f'refs/remotes/origin/{REF}').strip()
def begin(what):
    since=time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime())
    gh(f'{R}/actions/workflows/ci.yml/dispatches','-X','POST','-f',f'ref={REF}','-f',f'inputs[only]={what}')
    for i in range(20):
        time.sleep(6)
        try: runs=json.loads(gh(f'{R}/actions/runs?branch={REF}&event=workflow_dispatch&per_page=10') or '{}').get('workflow_runs',[])
        except Exception: runs=[]
        for r in runs:
            if r['created_at']>=since:
                jobs=json.loads(gh(f"{R}/actions/runs/{r['id']}/jobs?per_page=60") or '{}').get('jobs',[])
                want='Dashboard' if what=='frontend' else 'Mobile — Flutter'
                if any(j['name'].startswith(want) and j.get('conclusion')!='skipped' for j in jobs) and sum(j.get('conclusion')!='skipped' for j in jobs)==1: return r['id'],r['head_sha'][:9]
    return None
def ended(run): 
    d=json.loads(gh(f'{R}/actions/runs/{run}') or '{}'); return d.get('conclusion') if d.get('status')=='completed' else None
def failures(what,run):
    out=[]
    for j in json.loads(gh(f'{R}/actions/runs/{run}/jobs?per_page=60') or '{}').get('jobs',[]):
        if j.get('conclusion') in ('skipped','success',None): continue
        if j['conclusion']=='cancelled': return None
        log=re.sub(r'(?m)^\d{4}-\S+Z ','',gh(f"{R}/actions/jobs/{j['id']}/logs")); L=log.split('\n')
        if what=='frontend':
            for i,l in enumerate(L):
                m=re.match(r'^not ok \d+ - (.*)',l)
                if m:
                    b=L[i:i+60]; at=next((re.sub(r".*premier-dash/premier-dash/","",x).strip("' ") for x in b if 'location:' in x),'?'); say=[x.strip() for x in b if re.match(r'^\s+[+-] ',x) or re.match(r"^\s+error: ['\"|]",x)][:8]
                    out.append({'test':m.group(1),'at':at,'said':say})
        else:
            # A test that fails is a folded part of its own; the count at the end is told only where no test is named.
            for m in list(re.finditer(r'(?m)^##\[group\]❌ .*$',log)) or re.finditer(r'(?m)^(?:##\[error\]|❌ |.*\[E\]).*$',log):
                l=re.sub(r'^##\[group\]❌ \S*/mobile/','',m.group(0).strip())
                if 'exit code' not in l: out.append({'test':l[:200],'at':(re.search(r'test/\S+?_test\.dart|lib/\S+?\.dart',l) or [''])[0],'said':[x.strip()[:160] for x in log[m.end():m.end()+900].split('\n')[1:7] if x.strip()]})
        if not out: out.append({'test':'the step '+' '.join(s['name'] for s in j.get('steps',[]) if s.get('conclusion')=='failure'),'at':'','said':[x[:200] for x in L if re.search(r'error|warning •|✖|would be|FAIL',x) and '36;1m' not in x][-8:]})
    return out
state=load('state',{}); known=load('known',{})
while True:
    head=newest()
    for what in ('frontend','mobile'):
        s=state.setdefault(what,{})
        if s.get('run'):
            c=ended(s['run'])
            if c:
                f=failures(what,s['run']); run,at=s.pop('run'),s.pop('of')
                if f is None: keep('state',state); continue
                s['last']=at; names=sorted(x['at']+' '+x['test'] for x in f); keep('state',state)
                with open(f'{T}/{what}.txt','w') as o:
                    o.write(f"{what} over {at}, run {run}: {'nothing fails' if not f else str(len(f))+' fail'}\n")
                    for x in f: o.write(f"- {x['test']}\n    {x['at']}\n"+''.join(f'    {y}\n' for y in x['said']))
                fresh=[x for x in f if x['at']+' '+x['test'] not in known.get(what,[])]; known[what]=names; keep('known',known)
                if fresh:
                    print(open(f'{T}/{what}.txt').read()[:6000]); sys.exit(0)
        elif head and s.get('last')!=head:
            changed=sh('git','-C',W,'diff','--name-only',s['last'],head).split('\n') if s.get('last') else ['backend/resources','mobile/']
            if not any(re.search(CONCERNS[what],x) for x in changed): s['last']=head; keep('state',state); continue
            b=begin(what)
            if b: s['run'],s['of']=b; keep('state',state)
    time.sleep(75)
