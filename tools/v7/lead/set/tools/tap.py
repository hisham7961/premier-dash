"""Every failing test of `node --test` in one line each: tap.py FILE [WIDTH]"""
import re,sys
L=open(sys.argv[1],encoding='utf-8',errors='replace').read().split('\n'); w=int(sys.argv[2]) if len(sys.argv)>2 else 230
i=0; last=''
while i<len(L):
    m=re.match(r'not ok \d+ - (.*)',L[i])
    if m:
        j=i+1; loc=err=''; block=[]
        while j<len(L) and not re.match(r'(not )?ok \d+ - |# Subtest',L[j]): block.append(L[j]); j+=1
        b='\n'.join(block)
        x=re.search(r"location: '([^']*)'",b); loc=(x.group(1).split('/resources/js/')[-1] if x else '')
        x=re.search(r"error: (\|-\n(?:.*\n){1,7}|.*)",b); err=re.sub(r'\s+',' ',x.group(1)) if x else ''
        x=re.search(r"expected: (.*)",b); e=x.group(1)[:80] if x else ''
        x=re.search(r"actual: (.*)",b); a=x.group(1)[:80] if x else ''
        f=loc.split(':')[0]
        if f!=last: print('## '+f); last=f
        print(('- %s:%s | %s'%(loc.split(':')[1] if ':' in loc else '',m.group(1)[:60],err))[:w]+(' E=%s A=%s'%(e,a) if e else ''))
        i=j
    else: i+=1
