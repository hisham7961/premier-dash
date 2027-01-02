#!/usr/bin/env python3
"""twosides.py PAGE [reader-language-width] [N]   what one page says in the release before and not now, beside what it says now and not before, from what a proof took down (the newest of this page; AWAY=FOLDER names another).
A sentence put another way stands on both sides; one that only went stands on the left alone."""
import glob, json, os, re, sys
from walked import folder_of
page, win, most = sys.argv[1], (sys.argv[2] if len(sys.argv) > 2 else 'owner-en-desktop'), int(sys.argv[3]) if len(sys.argv) > 3 else 40
T = folder_of(page)
clean = lambda s: re.sub(r'[\u2066-\u2069\u200e\u200f\u2060]', '', re.sub(r'\s+', ' ', s)).strip()
def told(at):
    out = {}
    for p in glob.glob(f'{T}/{at}/says/*.json'):
        with open(p, encoding='utf8') as f: head = f.read(900)
        if f'"name":"{page}"' not in head.replace('": "', '":"'): continue
        d = json.load(open(p, encoding='utf8'))
        if f"{d['reader']}-{d['language']}-{d['width']}" != win: continue
        for x in d['things']:
            if x.get('part') in ('page', None) or x['kind'] in ('word', 'note', 'act', 'field'): out.setdefault(d['address'], []).append((x['kind'], clean(x['n']), str(x.get('after') or x.get('by') or '')[:60]))
    return out
b, a = told('before'), told('after-design/*')
for address in b:
    now = a.get(address)
    print(f'\n## {address}' + ('' if now else ': NOT SEEN NOW'))
    if not now: continue
    allnow, allwas = ' \n '.join(n for _, n, _ in now), ' \n '.join(n for _, n, _ in b[address])
    gone = list(dict.fromkeys((k, n, by) for k, n, by in b[address] if len(n) > 3 and n not in allnow))
    new = list(dict.fromkeys((k, n, by) for k, n, by in now if len(n) > 3 and n not in allwas))
    for k, n, by in gone[:most]: print(f'  - {k}: {n[:170]}' + (f'  «{by}»' if by else ''))
    print('  now:')
    for k, n, by in new[:most]: print(f'  + {k}: {n[:170]}' + (f'  «{by}»' if by else ''))
