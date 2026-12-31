# how many pages of the web and screens of the app are thought anew (their line has words of their own) and how many not, by the register
import json,glob,re,collections,subprocess
T='/tmp/premier-v4/wt/lead/'
words={}
for f in glob.glob(T+'docs/design/coverage/done/*.json'):
    d=json.load(open(f)); 
    for k,v in d.items():
        if isinstance(v,dict): words[k]=v
own=json.loads(subprocess.run(['node','-e',"import('%sdocs/design/surfaces.mjs').then(m=>{console.log(JSON.stringify(Object.keys(m)))})"%T],capture_output=True,text=True).stdout or '[]')
print(own, len(words)); print(collections.Counter(k.split(':')[0] for k in words)); print(list(words)[:4])
