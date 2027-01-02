# both.py FILE…   script and template of a component in both releases, without styles and imports (FILE as components/strategy/plans/PlanLinks.vue; CUT=n cuts long lines)
import sys,re,os
B='/tmp/premier-v4/wt/before/backend/resources/js/'; N='/tmp/premier-v4/wt/qa0/backend/resources/js/'
def short(p):
    s=open(p,encoding='utf8').read(); s=re.sub(r'<style[\s\S]*','',s); s=re.sub(r'^import .*\n','',s,flags=re.M); s=re.sub(r'\n\s*\n+','\n',s); return s
cut=int(os.environ.get('CUT','420'))
for name in sys.argv[1:]:
    for side,root in (('BEFORE',B),('NOW',N)):
        p=root+name
        print('#####',side,name, '' if os.path.exists(p) else '(none)')
        if os.path.exists(p): print('\n'.join(l[:cut] for l in short(p).split('\n')))
