#!/usr/bin/env python3
"""both.py FILE… — keeps both sides of every conflict in these files, ours first. Only where neither side excludes the other: read them with hunks.py first."""
import re, sys
for p in sys.argv[1:]:
    t = open(p, encoding='utf-8').read()
    t, n = re.subn(r"<<<<<<< [^\n]*\n(.*?)=======\n(.*?)>>>>>>> [^\n]*\n", lambda m: m.group(1) + m.group(2), t, flags=re.S)
    open(p, 'w', encoding='utf-8').write(t)
    print(n, 'kept both  ', p)
