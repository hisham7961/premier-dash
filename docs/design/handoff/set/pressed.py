#!/usr/bin/env python3
"""pressed.py PAGE reader-language-width WORDS [N]   what a press brought, in the release before and now, from what a proof took down (the newest of this page; AWAY=FOLDER names another): each way whose last step has WORDS in it, with what stood there then."""
import glob, json, os, re, sys
from walked import folder_of
page, win, want, most = sys.argv[1], sys.argv[2], sys.argv[3], int(sys.argv[4]) if len(sys.argv) > 4 else 14
T = folder_of(page)
clean = lambda s: re.sub(r'[\u2066-\u2069\u200e\u200f\u2060]', '', re.sub(r'\s+', ' ', s or '')).strip()
for name, at in (('BEFORE', 'before'), ('NOW', 'after-design/*')):
    for p in sorted(glob.glob(f'{T}/{at}/says/*.json')):
        with open(p, encoding='utf8') as f: head = f.read(900)
        if f'"name":"{page}"' not in head.replace('": "', '":"'): continue
        d = json.load(open(p, encoding='utf8'))
        if f"{d['reader']}-{d['language']}-{d['width']}" != win: continue
        print(f"\n#### {name} {d['address']}: {len(d.get('presses', []))} presses")
        for one in d.get('presses', []):
            way = [clean(x) for x in one['path']] if one.get('path') else []
            if not way or want not in way[-1]: continue
            asks = [f"{a['method']} {a['to'].split('?')[0]}" for a in one.get('asks', [])]
            print('  ' + ' > '.join(x[:50] for x in way), '| asks', ', '.join(asks)[:160], '| to', one.get('to'))
            for x in one.get('things', [])[:most]: print(f"     {x['kind']}: {clean(x['n'])[:130]}" + (f" [{', '.join(map(str, x.get('choices', [])))[:80]}]" if x.get('choices') else ''))
