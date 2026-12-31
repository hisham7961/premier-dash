#!/usr/bin/env python3
"""ctx.py KEY — how long the context of whoever works on this piece now is, in thousands of tokens: it is read again at every step."""
import glob, json, os, sys
key = f'KEY={sys.argv[1]} ·'; most = 340
files = sorted(glob.glob('/root/.claude/projects/*/*/subagents/workflows/*/agent-*.jsonl'), key=os.path.getmtime, reverse=True)[:24]
for file in files:
    with open(file) as lines:
        if key not in ''.join(next(lines, '') for _ in range(3)): continue
    size = 0
    with open(file, 'rb') as tail:
        tail.seek(max(0, os.path.getsize(file) - 9_000_000))
        for line in tail.read().decode('utf8', 'ignore').split('\n')[1:]:
            try: use = (json.loads(line).get('message') or {}).get('usage')
            except (ValueError, AttributeError): continue
            if use: size = sum(use.get(k, 0) for k in ('input_tokens', 'cache_read_input_tokens', 'cache_creation_input_tokens'))
    print(f'{size // 1000}k of {most}k' + (': finish what is in hand and hand in' if size > most * 1000 else '')); break
else: print('no context of', sys.argv[1], 'was found')
