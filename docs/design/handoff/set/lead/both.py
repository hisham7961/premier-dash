# both.py FILE…   a component in both releases, without styles and imports, run in the root of your tree (TREE=… names another; CUT=n cuts long lines)
#                 FILE of the web as components/strategy/plans/PlanLinks.vue, of the app as lib/ui/screens/strategy/board/analyses_screen.dart
import sys,re,os
TREE=os.environ.get('TREE',os.getcwd()).rstrip('/')
def roots(name): part='/mobile/' if name.endswith('.dart') else '/backend/resources/js/'; return (('BEFORE','/tmp/premier-v4/wt/before'+part),('NOW',TREE+part))
def short(p):
    s=open(p,encoding='utf8').read(); s=re.sub(r'<style[\s\S]*','',s); s=re.sub(r'^import .*\n','',s,flags=re.M); s=re.sub(r'\n\s*\n+','\n',s); return s
cut=int(os.environ.get('CUT','420'))
for name in sys.argv[1:]:
    for side,root in roots(name):
        p=root+name
        print('#####',side,name, '' if os.path.exists(p) else '(none)')
        if os.path.exists(p): print('\n'.join(l[:cut] for l in short(p).split('\n')))
