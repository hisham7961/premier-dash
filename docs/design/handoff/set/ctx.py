#!/usr/bin/env python3
"""ctx.py KEY — how long the context of whoever works on this piece now is, in thousands of tokens: it is read again at every step.
A hand-in is due 210k past the first step: whoever begins with the descriptions of every tool (72k and not 29k) has the same room for the work."""
import glob, json, os, sys
key = f'KEY={sys.argv[1]} ·'; ROOM = 210
WORD = '/tmp/premier-v4/tmp/machine/hour.txt'  # what the lead has to tell everybody at work, where there is something
if os.path.exists(WORD): print(open(WORD, encoding='utf8').read().strip())
files = sorted(glob.glob('/root/.claude/projects/*/*/subagents/workflows/*/agent-*.jsonl'), key=os.path.getmtime, reverse=True)[:24]
for file in files:
    with open(file) as lines:
        if key not in ''.join(next(lines, '') for _ in range(3)): continue
    size = 0; first = 0
    with open(file) as lines:
        for line in lines:
            try: use = (json.loads(line).get('message') or {}).get('usage')
            except (ValueError, AttributeError): continue
            if use: first = sum(use.get(k, 0) for k in ('input_tokens', 'cache_read_input_tokens', 'cache_creation_input_tokens')); break
    most = max(240, first // 1000 + ROOM)
    with open(file, 'rb') as tail:
        tail.seek(max(0, os.path.getsize(file) - 9_000_000))
        for line in tail.read().decode('utf8', 'ignore').split('\n')[1:]:
            try: use = (json.loads(line).get('message') or {}).get('usage')
            except (ValueError, AttributeError): continue
            if use: size = sum(use.get(k, 0) for k in ('input_tokens', 'cache_read_input_tokens', 'cache_creation_input_tokens'))
    print(f'{size // 1000}k of {most}k' + (': finish what is in hand and hand in' if size > most * 1000 else '')); break
else: print('no context of', sys.argv[1], 'was found')
