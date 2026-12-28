"""How far `flutter test --machine` has come: passed, failed, and the names of what failed.  dartsofar.py FILE"""
import json, sys
ok = bad = skip = 0; names = {}; failed = []; done = False
for line in open(sys.argv[1], errors='replace'):
    try: e = json.loads(line)
    except Exception: continue
    if not isinstance(e, dict): continue
    if e.get('type') == 'testStart': names[e['test']['id']] = e['test']['name']
    if e.get('type') == 'done': done = True
    if e.get('type') == 'testDone' and not e.get('hidden'):
        if e.get('skipped'): skip += 1
        elif e['result'] == 'success': ok += 1
        else: bad += 1; failed.append(names.get(e['testID'], '')[:200])
print(f'{ok} passed, {bad} failed, {skip} skipped' + (', ended' if done else ''))
print('\n'.join(failed[:30]))
