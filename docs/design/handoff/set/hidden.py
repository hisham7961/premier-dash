# hidden.py FILE d   what the reasons of known/ cover, the real lines only, grouped by page and reason.
# FILE is the answer of hides.mjs CENTER "^(PAGES)$" --phone [--words]. d: what is said nowhere or on another page; g: also where only part of the words is gone.
# The tabs of the centre of the AI employees and the names the system gives its menus are left out: they are settled once for all.
import re,sys,collections
pg=why='';out=collections.OrderedDict()
for l in open(sys.argv[1]):
    if l.startswith('## '): pg=l[3:].split(':')[0]
    elif 'because:' in l: why=l.strip()[9:]
    elif re.match(r'^ +[-~/] gone (word|act|figure|link|note)' if sys.argv[2]=='g' else r'^ +[-/] ',l): out.setdefault((pg,why),[]).append(re.sub(r' \|\|.*','',l.strip())[:130])
for (p,w),ls in out.items():
    if 'pages of the centre' in w or 'popup' in w: continue
    print(f'# {p}: {w[:230]}'); [print('   ',x) for x in ls[:6]]; len(ls)>6 and print('    +',len(ls)-6)
