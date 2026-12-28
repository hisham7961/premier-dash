#!/usr/bin/env python3
"""imports.py FILE… — settles conflicts that are nothing but imports (JS, Vue, Dart, PHP): every module of either side, each once,
with the names of both. Leaves every other conflict alone and says so."""
import re, sys
JS = re.compile(r"^import (?:(?P<d>\w+)(?:, )?)?(?:\{(?P<n>[^}]*)\} )?(?:from )?'(?P<m>[^']+)';$")
def joined(a, b):
    rows, order = {}, []
    for line in a + b:
        if not line.strip(): continue
        m = JS.match(line)
        key = m.group('m') if m and (m.group('d') or m.group('n')) else line
        names = [x.strip() for x in (m.group('n') or '').split(',') if x.strip()] if m and key != line else None
        if key not in rows: rows[key] = [m.group('d') if names is not None else None, list(names) if names is not None else None, line]; order.append(key)
        elif names is not None:
            rows[key][0] = rows[key][0] or m.group('d'); rows[key][1] += [n for n in names if n not in rows[key][1]]
    out = []
    for key in order:
        d, names, line = rows[key]
        if names is None: out.append(line); continue
        names = sorted(names, key=lambda s: (s.lower(), s)) if len(names) > 1 else names
        out.append("import " + (d or '') + (', ' if d and names else '') + ('{ ' + ', '.join(names) + ' }' if names else '') + " from '" + key + "';")
    return out
for p in sys.argv[1:]:
    t = open(p, encoding='utf-8').read(); done = left = 0
    def f(m):
        global done, left
        a, b = m.group(1).split('\n')[:-1], m.group(2).split('\n')[:-1]
        if all(re.match(r"^(import |export |use )[^;]*;$|^\s*$", x) for x in a + b): done += 1; return '\n'.join(joined(a, b)) + '\n'
        left += 1; return m.group(0)
    t = re.sub(r"<<<<<<< [^\n]*\n(.*?)=======\n(.*?)>>>>>>> [^\n]*\n", f, t, flags=re.S)
    open(p, 'w', encoding='utf-8').write(t); print(done, 'settled,', left, 'left  ', p)
