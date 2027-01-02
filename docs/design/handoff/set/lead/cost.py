#!/usr/bin/env python3
"""cost.py SINCE [RUN,RUN…]   what the lead and the hands of these workflows came to since a time of the clock (2027-01-01T08:06), in millions of input-equivalents: input 1, written to the cache
1.25 or 2, read from it 0.1, output 5. Held against the figure of `rate_limit_event` it says what one per cent of the week is (17.3 on the first account, 1 January), and so when a round has to end."""
import glob, json, os, sys
since, runs = sys.argv[1], sys.argv[2].split(',') if len(sys.argv) > 2 else []
def weigh(path, since=''):
    seen = {}
    for line in open(path, encoding='utf8'):
        try: d = json.loads(line)
        except Exception: continue
        m = d.get('message') or {}; u = m.get('usage')
        if d.get('type') == 'assistant' and u and d.get('timestamp', '') >= since: seen[m.get('id')] = u
    t = 0
    for u in seen.values():
        c = u.get('cache_creation') or {}
        short = c.get('ephemeral_5m_input_tokens', 0) if c else u.get('cache_creation_input_tokens', 0)
        t += u.get('input_tokens', 0) + 1.25 * short + 2 * c.get('ephemeral_1h_input_tokens', 0) + .1 * u.get('cache_read_input_tokens', 0) + 5 * u.get('output_tokens', 0)
    return t / 1e6
lead = max(glob.glob('/root/.claude/projects/*/*.jsonl'), key=os.path.getmtime)
hands = sum(weigh(p) for run in runs for p in glob.glob(f'/root/.claude/projects/*/*/subagents/workflows/{run}/agent-*.jsonl')); own = weigh(lead, since)
print(f'hands {hands:.2f} M, lead {own:.2f} M, together {hands + own:.2f} M')
