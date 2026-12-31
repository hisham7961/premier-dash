#!/usr/bin/env python3
"""kept.py KEY ['PAGES'] [--now]   asked by proof.sh: small proofs gather into one. GitHub has some eight machines for all of us, and each takes as long to make itself
ready for one page as for ten. Prints the specifications to ask for now, with those that were kept before, or nothing where they are kept: until eight screens of the
app or four pages of the web have come together, or until somebody wants them (--now)."""
import json, os, re, sys
key = sys.argv[1]; now = '--now' in sys.argv; pages = ' '.join(a for a in sys.argv[2:] if a != '--now')
file = f'/tmp/premier-v4/tmp/design/kept/{key}.json'; kept = json.load(open(file, encoding='utf8')) if os.path.exists(file) else {}
def apart(text):
    """a|b(c|d)|e → a, b(c|d), e"""
    out, deep = [''], 0
    for c in text:
        deep += (c == '(') - (c == ')')
        if c == '|' and not deep: out.append('')
        else: out[-1] += c
    return out
odd = []
for spec in pages.split():
    m = re.fullmatch(r'((?:phone/)?[\w-]+):\^(?:\((?:\?:)?(.*)\)|([^()|]+))\$', spec)
    if not m: odd.append(spec); continue
    there = kept.setdefault(m[1], []); there += [n for n in apart(m[2] or m[3]) if n not in there]
many = lambda phone: sum(n.count('|') + 1 for c, names in kept.items() if c.startswith('phone/') == phone for n in names)
if now or odd or many(True) >= 8 or many(False) >= 4:
    out = list(odd)
    for center, names in kept.items():
        most = 10 if center.startswith('phone/') else 5; parts = -(-len(names) // most)
        out += [f"{center}:^({'|'.join(names[at::parts])})$" for at in range(parts)]
    if os.path.exists(file): os.remove(file)
    print(' '.join(out))
elif kept:
    os.makedirs(os.path.dirname(file), exist_ok=True); json.dump(kept, open(file, 'w', encoding='utf8'), ensure_ascii=False)
    print(f"KEPT, joined and pushed: {', '.join(n for names in kept.values() for n in names)}. The proof is asked once eight screens of the app or four pages of the web have gathered, with the next\n"
          f"hand-over or by `proof.sh --kept {key}` (whoever judges or closes the piece begins with it). Go on; in `runs` of the hand-in write KEPT with these names.", file=sys.stderr)
