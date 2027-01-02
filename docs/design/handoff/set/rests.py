#!/usr/bin/env python3
"""rests.py [FOLDER]   what an estimate rests on, said in the release before and said no more: page by page, over what a proof took down (told.sh; FOLDER is where it lies).
A word that stands only in the title of a hover is not said: no finger reaches it. The sentences are those the server gives with an estimate, and `metric.basis.*` of the web."""
import glob, json, os, re, sys
T = sys.argv[1] if len(sys.argv) > 1 else os.environ.get('AWAY', '/tmp/premier-v4/tmp/design/away')
ROOT = os.environ.get('TREE', '/tmp/premier-v4/wt/qa0')
text = lambda s: re.sub(r'[\u2066-\u2069\u200e\u200f\u2060]', '', re.sub(r'\s+', ' ', s)).strip()
STRING = re.compile(r"'((?:[^'\\]|\\.)*)'|\"((?:[^\"\\]|\\.)*)\"")
bases = set()
for d, _, fs in os.walk(os.path.join(ROOT, 'backend/app')):
    for f in fs:
        if not f.endswith('.php'): continue
        s = open(os.path.join(d, f), encoding='utf8').read()
        if 'estimated(' not in s and 'basis' not in s: continue
        for m in STRING.finditer(s):
            one = (m.group(1) or m.group(2) or '').replace("\\'", "'")
            if len(one) > 18 and ' ' in one and not one.startswith(('select ', 'case ')): bases.add(one)
words = os.path.join(ROOT, 'backend/resources/js/i18n')
for d, _, fs in os.walk(words):
    for f in fs:
        if not f.endswith('.js'): continue
        s = open(os.path.join(d, f), encoding='utf8').read()
        for m in re.finditer(r"(?:^|[{,])\s*(?:basis: \{([^}]*)\}|estimateNote: ('(?:[^'\\\\]|\\\\.)*'|\"(?:[^\"\\\\]|\\\\.)*\"))", s):
            for one in STRING.finditer(m.group(1) or m.group(2)): bases.add((one.group(1) or one.group(2) or '').replace("\\'", "'"))
# A sentence with a figure in it (sprintf, {$name}) is known by its longest piece without one.
known = {max(re.split(r'%[0-9$]*[sd]|\{\$?[^}]*\}|\$\w+', text(b)), key=len).strip(' .،:') for b in bases}
known = {k for k in known if len(k) > 18}
def told(at):
    for p in glob.glob(f'{T}/{at}/says/*.json'):
        d = json.load(open(p, encoding='utf8'))
        yield (d.get('name') or d.get('page'), d['reader'], d['language'], d['width']), {text(x['n']) for x in d['things'] if x['kind'] in ('word', 'note', 'figure', 'link', 'act')}, d
before = {}
for k, w, d in told('before'): before[k] = before.get(k, set()) | w
after = {}
for k, w, d in told('after-design/*'): after[k] = after.get(k, set()) | w
shared = [k for k in before if k in after]
lost = {}
for k in shared:
    now = ' \n '.join(after[k])
    for w in before[k]:
        if len(w) < 18 or w in now: continue
        for b in known:
            if b in w and b not in now: lost.setdefault(k[0], {}).setdefault(w[:200], set()).add('-'.join(k[1:])); break
if not shared: sys.exit(f'nothing was fetched in {T}: say AWAY=FOLDER (unexplained/README.md says where what was fetched lies)')
print(f'{len(known)} sentences of the server with an estimate near them; {len(shared)} tellings of {len({k[0] for k in shared})} pages in both releases; {len(lost)} pages with one said no more')
for page, ws in sorted(lost.items()):
    print('\n##', page)
    for w, who in sorted(ws.items()): print('  ', w, '||', ' '.join(sorted(who)))
