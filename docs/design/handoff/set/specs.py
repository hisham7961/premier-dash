#!/usr/bin/env python3
"""specs.py [N] KEY… — the pages of these pieces that have their line, as what proof.sh and the job `proof` are asked: N pages to a machine (5 unless said).
Prints one line of specifications, and to stderr which PART (told.sh RUN PART…) holds which piece's pages."""
import glob, json, re, subprocess, sys
D = '/tmp/premier-v4/wt/design'
args = sys.argv[1:]; n = int(args.pop(0)) if args and args[0].isdigit() else 5
every, of = [], {}
for key in args:
    for f in sorted(glob.glob(f'{D}/docs/design/coverage/done/*.{key}.json')):
        center = f.split('/')[-1].split('.')[0]
        ids = [k for k in json.load(open(f, encoding='utf8')) if k.startswith(('web:', 'phone:', 'mobile:'))]
        for phone in (False, True):
            names = sorted(k.split(':', 1)[1] for k in ids if k.startswith('web:') != phone)
            many = -(-len(names) // n)
            for at in range(many):
                mine = names[at::many]
                spec = f"{'phone/' if phone else ''}{center}:^({'|'.join(re.escape(x) for x in mine)})$"
                every.append(spec); of[spec] = key
out = ' '.join(every)
parts = json.loads(subprocess.run(['node', f'{D}/tools/screens/proof/parts.mjs', out], capture_output=True, text=True, check=True).stdout)
by = {}
for spec, part in zip(every, parts): by.setdefault(of[spec], []).append(part['key'])
print(len(parts), 'parts', file=sys.stderr)
for key, some in by.items(): print(key, ' '.join(some), file=sys.stderr)
print(out)
