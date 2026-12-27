"""fill_docs.py — brings the documents that waited for the round to what it showed. Run once in wt/int, after after_round.py.
Reads bg/round.json, bg/gates, bg/ends, bg/gate.out, bg/gate.sha."""
import json, re

S = '/tmp/premier-v4'
r = json.load(open(f'{S}/bg/round.json'))
n = lambda value: f'{value:,}'
sha, day, run, server, web, phone = (r[k] for k in ('sha', 'day', 'run', 'server', 'web', 'phone'))
RUN = f'run {run} of `ci.yml`'


def edit(path, pairs):
    text = open(path, encoding='utf-8').read()
    for old, new in pairs:
        assert text.count(old) == 1, (path, old[:80], text.count(old))
        text = text.replace(old, new)
    open(path, 'w', encoding='utf-8').write(text)


gates = {}
for line in open(f'{S}/bg/gates', encoding='utf-8'):
    cells = [c.strip() for c in line.strip().strip('|').split('|')]
    gates[cells[0]] = cells
    assert cells[4] == '0' and cells[6].endswith('exit 0'), line
ends = {}
for line in open(f'{S}/bg/ends', encoding='utf-8'):
    cells = [c.strip() for c in line.strip().strip('|').split('|')]
    ends[cells[0]] = cells
gate = open(f'{S}/bg/gate.out', encoding='utf-8').read()
gate_sha = open(f'{S}/bg/gate.sha').read().strip()
named = re.search(r'(\d+) named server tests ran and passed, and (\d+) files', gate)
assert named and gate.rstrip().endswith('exit 0')
count = lambda cell: int(re.search(r'OK \((\d+) tests?', cell)[1])
webs = dict(re.findall(r'(tests|pass|fail|skipped) (\d+)', ends['M9, web'][3]))
assert webs['fail'] == '0' and ends['M9, web'][3].startswith('exit 0') and ends['M9, build'][3] == 'exit 0'
chain = ends['M10, migrations back and forth'][3]
assert chain.count('exit 0') == 3, chain
back = re.search(r'back over (\d+) of (\d+)', chain)

table = [f"| M0 | {ends['M0'][1]} | {ends['M0'][2]} | {count(ends['M0'][3])} | 0 | 0 | By itself, exit 0, after all {back[2]} migrations on an empty database |"]
for name in ('M1', 'M2', 'M3', 'M4', 'M5', 'M6', 'M7', 'M8'):
    c = gates[name]
    more = f"; and the isolation gate on `{gate_sha}`: {named[1]} named tests of the server and {named[2]} files of the browser, exit 0" if name == 'M1' else ''
    table.append(f'| {name} | {c[1]} | {c[2]} | {c[3]} | {c[4]} | {c[5]} | By itself: {c[6]}{more} |')
table.append(f"| M9, server and web | {ends['M9, server'][1]} | {ends['M9, server'][2]} | {count(ends['M9, server'][3])} of the server, {n(int(webs['pass']))} of the web | 0 | {webs['skipped']} | By itself, exit 0, and the web was built |")
table.append(f"| M9, phone | `{sha}` | {day} | {n(phone['passed'])} | 0 | {phone['skipped']} | {RUN}, job “Mobile — Flutter”, with `flutter analyze` before it |")
c = gates['Decisions']
table.append(f'| Decisions | {c[1]} | {c[2]} | {c[3]} | {c[4]} | {c[5]} | By itself: {c[6]} |')
table.append(f"| M10, CI | `{sha}` | {day} | {n(server['tests'] - server['skipped'])} of the server, {n(web['pass'])} of the web, {n(phone['passed'])} of the phone | 0 | {server['skipped']} of the server, {phone['skipped']} of the phone | {RUN}: every job ended with 0 |")
table.append(f"| M10, migrations back and forth | {ends['M10, migrations back and forth'][1]} | {ends['M10, migrations back and forth'][2]} | {back[2]} forward, {back[1]} back, {back[1]} forward again | 0 | 0 | `tools/v4/lead/ends.sh`, on an empty database. With records: `docs/v4/DEPLOYMENT_AND_ROLLBACK.md` §8 |")

path = 'docs/IMPLEMENTATION_TRACKER.md'
text = open(path, encoding='utf-8').read()
head = '| Gate | Commit | Day | Passed | Failed | Skipped | Where the output is |\n|---|---|---|---|---|---|---|\n'
assert text.count(head) == 1
start = text.index(head) + len(head)
end = text.index('\n\n', start)
text = text[:start] + '\n'.join(table) + text[end:]
open(path, 'w', encoding='utf-8').write(text)
edit(path, [
    ('**Empty on purpose. The lead fills it in after the full round, and nobody else.** A line is written only when the command\nwas run on that commit and its output was read. A gate that was not run says so. A red one stays here until it is green.',
     'A line is written only when the command was run on that commit and its output was read. A gate that was not run says so. A red\none stays here until it is green. What came after the commit of a line changed tests and pages of text alone, and the round of the\nlast line ran everything once more.'),
    ('| `833869f1`, `43c4e506`, `c25faeea` | in progress | The full round of tests, pictures of every page, the owner\'s report. Deployment is the owner\'s to order |',
     '| `833869f1`, `43c4e506`, `c25faeea` | closed | Deployment is the owner\'s to order |'),
    ('counts as tested until the round of 10.3.', 'counted as tested until the round of 10.3, which came on 23 December.'),
])
text = open(path, encoding='utf-8').read()
part = text[text.index('### 10.1 The milestones'):text.index('### 10.2 The gate')]
assert part.count(' | built | ') == 11, part.count(' | built | ')
text = text.replace(part, part.replace(' | built | ', ' | closed | '))
open(path, 'w', encoding='utf-8').write(text)

edit('docs/v4/LEGAL_NAVIGATION_AND_PARITY.md', [
    ('The tests named here are written and have not been run yet. No page was tried on a real phone, and no build\nfor iOS was made: neither can be done where this was built.',
     f'The tests named here passed in the round at `{sha}` on {day}. No page was tried on a real phone, and no build\nfor iOS was made: neither can be done where this was built.'),
])
print('\n'.join(table))
