#!/usr/bin/env python3
"""The failing tests of a `flutter test --machine` run (or of a GitHub log), each with its reason in few words.

python3 dartfails.py FILE [--width 300] [--only WORD] [--files]
"""
import json, re, sys
args = sys.argv[1:]
width = 300
only = None
files = '--files' in args
if '--width' in args: i = args.index('--width'); width = int(args[i + 1]); del args[i:i + 2]
if '--only' in args: i = args.index('--only'); only = args[i + 1]; del args[i:i + 2]
args = [a for a in args if a != '--files']
raw = open(args[0], encoding='utf-8', errors='replace').read()

def short(text):
    keep = []
    lines = text.split('\n')
    n = 0
    while n < len(lines):
        l = lines[n].strip()
        if re.match(r'(══|╞|═)', l) or l.startswith(('#', '...', 'When the exception', '(elided', 'This was caught', 'package:flutter', 'dart:')) or not l:
            n += 1; continue
        keep.append(l)
        n += 1
    text = ' ⏎ '.join(keep)
    place = re.findall(r'(test/[\w/]+\.dart)[: ](\d+)', text)
    text = re.sub(r'\s+', ' ', text)
    return text[:width] + (' … @' + ', '.join(sorted({f'{a}:{b}' for a, b in place}))[:160] if place else '')

out = []
if raw.lstrip().startswith('{') or '\n{"' in raw[:4000]:
    tests, suites, errors = {}, {}, {}
    for line in raw.split('\n'):
        line = line.strip()
        if not line.startswith('{'): continue
        try: e = json.loads(line)
        except Exception: continue
        if e.get('type') == 'suite': suites[e['suite']['id']] = e['suite']['path']
        if e.get('type') == 'testStart': tests[e['test']['id']] = e['test']
        if e.get('type') == 'error': errors.setdefault(e['testID'], []).append(e['error'] + '\n' + e.get('stackTrace', ''))
        if e.get('type') == 'print' and 'EXCEPTION CAUGHT' in e.get('message', ''): errors.setdefault(e['testID'], []).insert(0, e['message'])
        if e.get('type') == 'testDone' and e['result'] != 'success' and not e.get('hidden'):
            t = tests[e['testID']]
            out.append((re.sub(r'.*/mobile/', '', suites.get(t['suiteID'], '?')), t['name'], '\n'.join(errors.get(e['testID'], ['?']))))
        if e.get('type') == 'done': print('done, success', e.get('success'))
    passed = sum(1 for l in raw.split('\n') if '"type":"testDone"' in l and '"result":"success"' in l and '"hidden":false' in l)
    print('passed', passed, 'failed', len(out))
else:
    raw = re.sub(r'(?m)^[0-9T:.\-]+Z ', '', raw)
    for m in re.finditer(r'##\[group\]❌ (\S+?): (.*?) \(failed\)\n(.*?)##\[endgroup\]', raw, re.S):
        out.append((re.sub(r'.*/mobile/', '', m.group(1)), m.group(2), m.group(3)))
if files:
    print(' '.join(sorted({f for f, _, _ in out})))
else:
    for f, n, why in out:
        if only and only not in f and only not in n: continue
        print(f'■ {f} · {n[:150]}\n   {short(why)}')
