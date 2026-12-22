#!/usr/bin/env python3
"""ours.py FILE [--theirs] — keep our side (or theirs) of every open part of FILE."""
import re,sys
p=sys.argv[1]; side=2 if '--theirs' in sys.argv else 1
s=open(p,encoding='utf8').read()
s,n=re.subn(r'<<<<<<< [^\n]*\n(.*?)=======\n(.*?)>>>>>>> [^\n]*\n',lambda m:m[side],s,flags=re.S)
open(p,'w',encoding='utf8').write(s); print(p,n,'parts')
