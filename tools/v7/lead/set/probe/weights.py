import re,glob,os,sys
T='/tmp/premier-v4/wt/int/backend/tests/'
sec={}
for d in ('/tmp/premier-v4/tmp/long','/tmp/premier-v4/tmp/long2'):
    for f in glob.glob(d+'/*.log'):
        for l in open(f,encoding='utf8',errors='replace'):
            m=re.match(r'^(?:[0-9T:.Z-]+ +)? *([0-9]+) s +(Tests\\\S+)',l)
            if m:
                k=m.group(2).replace('\\','/')[6:]
                sec.setdefault(k,{})[d]=int(m.group(1))
out={}
for k,v in sec.items():
    p=T+k+'.php'
    if not os.path.exists(p): continue
    size=os.path.getsize(p)/3000
    s=round(sum(v.values())/len(v))
    if s>=30 and s>1.6*size: out[k[:-4] if k.endswith('Test') else k]=s
# asked anew
out['Feature/Legal/LegalEntityIsolation']=int(sys.argv[1]) if len(sys.argv)>1 else 200
out.pop('Feature/Intelligence/ConvertedBreakdownSize',None)
p=T+'shard.php'
s=open(p,encoding='utf8').read()
old=dict(re.findall(r"    '([^']+)' => (\d+),",s))
gone=[k for k in old if not os.path.exists(T+k+'Test.php')]
print(len(old),'before',len(out),'now; files gone:',gone)
lost=[(k,v) for k,v in old.items() if k not in out and int(v)>=40]
print('not told by the last runs, was:',lost[:12])
new='\n'.join(f"    '{k}' => {v}," for k,v in sorted(out.items(),key=lambda x:(-x[1],x[0])))
i=s.index('const TAKES_LONG = [')+len('const TAKES_LONG = [\n'); j=s.index('];',i)
if '--write' in sys.argv: open(p,'w',encoding='utf8').write(s[:i]+new+'\n'+s[j:])
else: print(new[:1800])
