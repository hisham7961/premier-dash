#!/usr/bin/env python3
"""openapi-conflicts.py — in wt/int/backend: name every address that answers 409 and is not said to, and print the others that are not described as they answer."""
import json,re,subprocess,os,sys
env={**os.environ,'DB_DATABASE':'pd_int'}
routes={}
for r in json.loads(subprocess.run(['php','artisan','route:list','--json'],capture_output=True,text=True,env=env).stdout):
    for m in r['method'].split('|'): routes[(m,r['uri'])]=r['name']
out=subprocess.run(['php','vendor/bin/phpunit','--no-progress','--colors=never','--filter','every_status','tests/Architecture/OpenApiResponseContractTest.php'],capture_output=True,text=True,env=env).stdout
f='app/Console/Commands/GenerateOpenApi.php'; s=open(f).read(); n=0
for m,u,code in sorted(set(re.findall(r'^(\w+) (api/\S+) answers (\d+) and',out,re.M))):
    name=routes[(m,u)]
    if code=='409':
        a='    private const CONFLICTS = [\n'; s=s.replace(a,a+"        '%s',\n"%name); n+=1
    else: print(m,u,code,name)
open(f,'w').write(s); print(n,'conflicts named')
