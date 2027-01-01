#!/usr/bin/env python3
# left.py [FILE|PART…] [--page=PATTERN] [--all] : what whole.md names and nobody has given a reason for, said once for all windows it is missing in.
# FILE is a whole.md; PART a folder under /tmp/premier-v4/tmp/design/away/found; nothing: every part there. --all does not shorten long groups. --words reads what the first window alone said.
# What lies under one heading, or came after one press, stands together: such a group usually wants one reason or one mend.
import collections, os, re, sys
HOME = '/tmp/premier-v4/tmp/design/%s/found'; A = HOME % ('words' if '--words' in sys.argv else 'away')
flags = [a for a in sys.argv[1:] if a.startswith('--')]; names = [a for a in sys.argv[1:] if not a.startswith('--')]
page = next((re.compile(a[7:]) for a in flags if a.startswith('--page=')), None); whole = '--all' in flags
# A part that only the first window was asked for lies with the words; one that lies nowhere was never fetched, which is not the same as nothing left.
def lies(n): return n if os.path.isfile(n) else next((f'{h}/{n}/whole.md' for h in (A, HOME % 'away', HOME % 'words') if os.path.exists(f'{h}/{n}/whole.md')), f'{A}/{n}/whole.md')
files = [lies(n) for n in names] or sorted(f'{A}/{d}/whole.md' for d in os.listdir(A))
if absent := [n for n, f in zip(names, files) if not os.path.exists(f)]: sys.exit(f'NOT FETCHED: {", ".join(absent)}. Ask told.sh RUN first: nothing can be said of them.')
seen = collections.OrderedDict()
for f in files:
    if not os.path.exists(f): print('not there:', f); continue
    at = kind = None
    for line in open(f, encoding='utf8'):
        line = line.rstrip('\n')
        if m := re.match(r'## (.+?): (.+) \(([^()]*)\)$', line): at, kind = (m[1], m[3]), None; continue
        if m := re.match(r'\*\*(.+?)\*\* \(\d+\)', line): kind = None if 'said why' in m[1] else m[1]; continue
        if not (at and kind and line.startswith('- ')) or (page and not page.search(at[0])): continue
        if re.match(r'- and \d+ that (is|are) missing', line): continue
        text = line[2:]; under = re.search(r', (?:under|after) "([^"]*)"', text)
        text = re.sub(r', after ".*$', '', text)
        seen.setdefault((at[0], kind, under[1] if under else ''), collections.OrderedDict()).setdefault(text, set()).add(at[1])
last = None; n = 0
for (name, kind, under), items in seen.items():
    if name != last: print(f'\n## {name}'); last = name
    n += len(items); many = len(items) > 6 and not whole
    print(f'{kind}{f" under «{under}»" if under else ""}: {len(items)}')
    for i, (text, where) in enumerate(items.items()):
        if many and i >= 4: print(f'   … {len(items) - 4} more'); break
        text = re.sub(r', under "[^"]*"', '', text)
        print(f'   {text[:210]}  [{len(where)}: {sorted(where)[0]}]')
print(f'\n{n} things on {len({k[0] for k in seen})} pages have no reason yet')
