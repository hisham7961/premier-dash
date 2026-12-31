#!/usr/bin/env python3
"""over.py RUNFOLDER KEY [TREE]   a piece goes over to another machine: what its workers here have handed in is written to docs/design/handoff/over/KEY.json (in TREE, wt/design where none is
named), and wave.py takes it from there on the other machine: the parts nobody has begun, what is left, what was settled, the proofs nobody has read.
Only between two parts, or once everything is built and no judge has begun. Stop the lane first (TaskStop), and see that wt/KEY is clean and joined."""
import json, os, re, sys
sys.path.insert(0, '/tmp/premier-v4/tools')
import wave
try:
    from waves import more; more(wave.piece)
except ImportError: pass
folder, key = sys.argv[1:3]; tree = sys.argv[3] if len(sys.argv) > 3 else '/tmp/premier-v4/wt/design'
P = wave.taken(key); name, done, others = {}, {}, set()
for one in map(json.loads, open(f'{folder}/journal.jsonl', encoding='utf8')):
    if one.get('type') == 'started': name[one['agentId']] = one.get('label', '')
    label = name.get(one.get('agentId'), '')
    if not label.startswith(f'{key}: '): continue
    if m := re.match(rf'{key}: build (\d+)/', label):
        if one.get('type') == 'result': done[int(m[1])] = one.get('result')
    elif one.get('type') == 'result': others.add(label)
if others: sys.exit(f'{key} is being judged here ({", ".join(sorted(others))}): it goes to its end where it is')
# The same steps as the lane itself takes (design-wave.js), so that the other machine goes on exactly where this one stopped.
parts, left, settled, runs = [dict(p) for p in P.get('parts', [])], list(P.get('left', [])), list(P.get('settled', [])), list(P.get('runs', [])); most = len(parts) + 4
for i in sorted(done):
    part, said = parts[i - 1], done[i]
    if not said: left.append(f"Part {i} ({part['pages']}) ended without a hand-in: git log and the notes say how far it came"); continue
    if i == len(parts): left = []
    runs = said['runs'] or runs; settled += said['settled']; left += said['left']
    if said['untouched'] and len(parts) < most: parts.insert(i, dict(pages=', '.join(said['untouched']), say=f"{part.get('say', '')} Somebody began this part and stopped before these pages; what they learnt is in the notes.".strip()))
    else: left += [f'{page}: not thought anew yet' for page in said['untouched']]
rest = parts[max(done, default=0):]
kept = f'/tmp/premier-v4/tmp/design/kept/{key}.json'
if os.path.exists(kept) and len(sys.argv) < 4:
    left += [f"Handed over here and not proven yet, asked with your next hand-over: '{c}:^({'|'.join(n)})$'" for c, n in json.load(open(kept, encoding='utf8')).items()]; os.remove(kept)
os.makedirs(f'{tree}/docs/design/handoff/over', exist_ok=True)
json.dump(dict(parts=rest, left=left, settled=settled[-12:], runs=runs), open(f'{tree}/docs/design/handoff/over/{key}.json', 'w', encoding='utf8'), ensure_ascii=False, indent=1)
print(f'{key}: {len(done)} parts handed in here; {len(rest)} parts, {len(left)} things left, {len(runs)} proofs go over')
for p in rest: print('  still to build:', p['pages'][:200])
