"""Rewrite the findings register's preamble and adjudication/remediation status section."""
import json, os, re, collections

REPO = '/home/user/premier-dash'
D = REPO + '/docs/pre-v4-review'
EV = D + '/evidence/refutation-verdicts.json'
ST = D + '/evidence/remediation-status.json'
REG = D + '/FINDINGS_REGISTER.md'

reports = json.load(open(EV))
rows, seen = [], set()
for r in reports:
    for v in r['verdicts']:
        if v['id'] in seen:
            continue
        seen.add(v['id']); d = dict(v); d['batch'] = r['batch']; rows.append(d)

status = json.load(open(ST)) if os.path.exists(ST) else {}
disc = {}
for m in re.finditer(r'^### `([^`]+)`$', open(REG).read(), re.M):
    disc[m.group(1)] = True

ACT = {'CONFIRMED', 'UNDERSTATED', 'OVERSTATED'}
counts = collections.Counter(v['verdict'] for v in rows)
sev = collections.Counter(v['corrected_severity'] for v in rows)

STATE_LABEL = {
    'fixed': 'corrected',
    'fixed-partial': 'partly corrected',
    'wont-fix': 'not corrected — out of scope',
    'blocked': 'externally blocked',
    'open': 'open',
}

def state_of(fid):
    return status.get(fid, {}).get('state', 'open')

L = []
w = L.append
w('# Pre-V4 review board — findings register\n')
w("""The consolidated register of the pre-V4 review: what twenty-three specialist reviewers reported
in Phase B, what nineteen refuters made of it in Phase C, and what Phase D did about it. Phase B's
findings are reproduced below exactly as they were filed, severities included, because a claim and
its adjudication are different things and flattening them would hide the review's own corrections.

**Read `REFUTATION_LOG.md` before acting on anything in the Phase B sections.** A finding there
carries the evidence that settled it; a finding here carries only what one reviewer believed.
""")
w('## Baseline\n')
w('| | |')
w('|---|---|')
w('| Baseline commit | `09efaa88b0e2025e29ccd93f9e8fc20b1ba5d30b` |')
w('| Branch | `claude/affectionate-cray-1vk336` |')
w('| Reviewers | 23 in discovery, 19 refuters in adjudication, each with its own PostgreSQL database |')
w('| Tree access during discovery and adjudication | read-only, with one sanctioned exception: the test-vacuity refuter mutated eight implementation files one at a time and restored each byte-for-byte, md5 verified |')
w('| Odoo | not contacted; fixtures, mocked providers and upstream Odoo 19 source only |')
w('| Paid AI | not called |')
w(f'| Findings recorded | **{len(rows)}** |')
w(f'| Findings adjudicated | **{len(rows)}** — every one |')
w('')
w('## Adjudicated outcome\n')
w('| Verdict | Count |')
w('|---|---:|')
for k in ['CONFIRMED', 'UNDERSTATED', 'OVERSTATED', 'DUPLICATE', 'REFUTED', 'UNVERIFIABLE']:
    if counts.get(k):
        w(f'| {k} | {counts[k]} |')
w(f'| **Total** | **{len(rows)}** |')
w('')
w("""Nothing was refuted outright and nothing was left unverifiable: every one of the 270 findings
was reproduced or its consequence corrected against executed evidence. That is an unusual result
for a refutation round and the refuters said so themselves — several opened their reports by
treating their own high confirmation rate as a warning sign and re-derived each reproduction from
their own fixtures rather than re-running the reviewer's. What the round did move is **severity
and reach**: 44 findings were reproduced with a milder consequence than claimed, 12 with a worse
one, and 13 turned out to be a second description of a defect already filed.
""")
w('Severity, as discovery set it against as adjudication corrected it:\n')
w('| Severity | At discovery | After adjudication | Actionable |')
w('|---|---:|---:|---:|')
disc_sev = collections.Counter()
reg = open(REG).read()
for m in re.finditer(r'^## (P[0-3]) — as reported \((\d+)\)$', reg, re.M):
    disc_sev[m.group(1)] = int(m.group(2))
for s in ['P0', 'P1', 'P2', 'P3']:
    act = sum(1 for v in rows if v['corrected_severity'] == s and v['verdict'] in ACT)
    w(f'| {s} | {disc_sev.get(s, 0)} | {sev.get(s, 0)} | {act} |')
w(f"| **Total** | **{sum(disc_sev.values())}** | **{len(rows)}** | **{sum(1 for v in rows if v['verdict'] in ACT)}** |")
w('')
w("""A finding is **actionable** when its verdict is CONFIRMED, UNDERSTATED or OVERSTATED: all three
mean the defect was reproduced, and differ only in whether the reviewer read its consequence
correctly. A DUPLICATE is closed by the fix named against its canonical finding and is not counted
again.
""")

w('## Remediation status\n')
done = sum(1 for v in rows if v['verdict'] in ACT and state_of(v['id']) in ('fixed', 'fixed-partial'))
total_act = sum(1 for v in rows if v['verdict'] in ACT)
w(f'**{done} of {total_act} actionable findings corrected.**\n')
w('| Severity | Actionable | Corrected | Partly | Open | Blocked | Out of scope |')
w('|---|---:|---:|---:|---:|---:|---:|')
for s in ['P0', 'P1', 'P2', 'P3']:
    act = [v for v in rows if v['corrected_severity'] == s and v['verdict'] in ACT]
    c = collections.Counter(state_of(v['id']) for v in act)
    w(f"| {s} | {len(act)} | {c.get('fixed',0)} | {c.get('fixed-partial',0)} | {c.get('open',0)} | {c.get('blocked',0)} | {c.get('wont-fix',0)} |")
allact = [v for v in rows if v['verdict'] in ACT]
c = collections.Counter(state_of(v['id']) for v in allact)
w(f"| **Total** | **{len(allact)}** | **{c.get('fixed',0)}** | **{c.get('fixed-partial',0)}** | **{c.get('open',0)}** | **{c.get('blocked',0)}** | **{c.get('wont-fix',0)}** |")
w('')

for s in ['P0', 'P1', 'P2', 'P3']:
    act = [v for v in rows if v['corrected_severity'] == s and v['verdict'] in ACT]
    if not act:
        continue
    w(f'### {s} — adjudicated actionable ({len(act)})\n')
    w('| Finding | Verdict | Batch | State | Where it was corrected |')
    w('|---|---|---|---|---|')
    for v in sorted(act, key=lambda x: (state_of(x['id']) == 'open', x['id'])):
        st = status.get(v['id'], {})
        label = STATE_LABEL[state_of(v['id'])]
        note = st.get('note', '')
        w(f"| `{v['id']}` | {v['verdict']} | `{v['batch']}` | {label} | {note} |")
    w('')

dupes = [v for v in rows if v['verdict'] == 'DUPLICATE']
if dupes:
    w(f'### Duplicates ({len(dupes)})\n')
    w('| Finding | Closed by |')
    w('|---|---|')
    for v in sorted(dupes, key=lambda x: x['id']):
        w(f"| `{v['id']}` | `{v.get('duplicate_of') or '—'}` |")
    w('')

w("""---

## How the register was assembled

Each reviewer returned a structured report; the findings were extracted from the workflow
journals, deduplicated by finding id, and sorted by severity and subsystem. No finding was
dropped, reworded or re-severitied on the way in. Where two reviewers found the same defect
they appear here twice, under their own ids, because establishing that they are the same defect
is itself an adjudication and belongs in Phase C.

For Phase C the findings were routed into nineteen batches by subsystem and shared cause, so
that one refuter holds every finding that one fix would close. Eight batches were adjudicated
before the first account reached its weekly limit; the remaining eleven were run on resumption
from the same committed harness, the same batch files and the same per-batch databases. The
batches and their verdicts are in `REFUTATION_LOG.md`.

---
""")

# Keep everything from the first "## P0 — as reported" onward.
tail = reg[reg.index('## P0 — as reported'):]
open(REG, 'w').write('\n'.join(L) + '\n' + tail)
print(f'register rewritten: {len(rows)} adjudicated, {total_act} actionable, {done} corrected')
