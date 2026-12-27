#!/usr/bin/env python3
"""sig.py FILE… : the first sentence of a class and the signatures of its public methods, short."""
import re, sys
for f in sys.argv[1:]:
    s = open(f, encoding='utf-8').read()
    name = f.split('app/')[-1]
    m = re.search(r'/\*\*(.*?)\*/\s*(?:#\[.*?\]\s*)*(?:final |abstract |readonly )*(?:class|interface|enum|trait) (\w+)([^\{]*)', s, re.S)
    if m:
        doc = ' '.join(re.sub(r'^\s*\*\s?', '', l).strip() for l in m.group(1).splitlines()).strip()
        print(f"## {name}{' '.join(m.group(3).split()) and ' : ' + ' '.join(m.group(3).split())}\n   {doc[:int(420)]}")
    else:
        print(f"## {name}")
    for p in re.finditer(r'^    (?:final )?public (?:static |readonly )*function (\w+)\((.*?)\)(?:\s*:\s*([^\n{;]+))?', s, re.S | re.M):
        args = ' '.join(p.group(2).split())
        print(f"   {p.group(1)}({args[:230]}){': ' + p.group(3).strip() if p.group(3) else ''}")
