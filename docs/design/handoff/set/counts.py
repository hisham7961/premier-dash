#!/usr/bin/env python3
"""counts.py   writes the table in docs/design/handoff/unexplained/README.md anew out of the lists that lie beside it, so that the two never say different things. In the root of a tree; unexplained.sh asks it at its end."""
import os, re, sys
D = 'docs/design/handoff/unexplained/'; README = D + 'README.md'; FROM, TO = '<!-- counts.py writes from here -->\n', '<!-- to here -->\n'
ORDER = 'legal strategy workforce enterprise dashboard finance treasury sales customers stock supply forecasts settings entrance assistant closing'.split()
if not os.path.exists(README): sys.exit('run it in the root of a tree')
rows, clean, total = [], 0, {'web': 0, 'app': 0}
for side in ('web', 'app'):
    for centre in ORDER:
        path = f'{D}{side}-{centre}.txt'
        if not os.path.exists(path): continue
        with open(path, encoding='utf8') as file: text = file.read()
        pages, compared, whole = (sum(int(one[at]) for one in re.findall(r'^[a-z]+: (\d+) pages, (\d+) compared, (\d+) whole', text, re.M)) for at in range(3))
        heads = sorted(((int(n), page) for page, n in re.findall(r'^## ([^:\n]+): (\d+)', text, re.M)), reverse=True); lines = sum(n for n, _ in heads)
        total[side] += lines; clean += lines == 0
        most = ', '.join(f'{page.replace(centre + ".", "") if side == "web" else page} {n}' for n, page in heads[:6]) + (f' and {len(heads) - 6} more' if len(heads) > 6 else '')
        rows.append(f'| {side} | {centre} | {pages} | {compared} | {whole} | {lines} | {most or "—"} |')
with open(README, encoding='utf8') as file: text = file.read()
if text.count(FROM) != 1 or text.count(TO) != 1: sys.exit(f'{README} has not the two marks between which the table stands')
table = '\n'.join([f'{clean} of the {len(rows)} files name nothing. Open lines: {total["web"]} of the web, {total["app"]} of the app.', '', '| Side | Centre | Pages | Openings compared | Whole | Lines open | Where |', '|---|---|---|---|---|---|---|', *rows, ''])
with open(README, 'w', encoding='utf8') as file: file.write(text[:text.index(FROM) + len(FROM)] + table + text[text.index(TO):])
print(f'{clean} of {len(rows)} lists name nothing; {total["web"]} lines of the web are open and {total["app"]} of the app')
