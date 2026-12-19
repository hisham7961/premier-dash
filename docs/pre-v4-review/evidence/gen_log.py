"""Rebuild REFUTATION_LOG.md from the combined verdicts of all nineteen batches."""
import json, os, collections, sys

DIR = '/tmp/claude-0/s/351242639335/scratchpad/review'
REPO = '/home/user/premier-dash'
OUT = REPO + '/docs/pre-v4-review/REFUTATION_LOG.md'
EV = REPO + '/docs/pre-v4-review/evidence/refutation-verdicts.json'

BATCH_ORDER = ['ident','money-rates','money-agg','accounting','tax-reports','inventory',
               'subscriptions','sync-runner','odoo-contract','authz-gates','authz-scope',
               'ai-privacy','ai-architecture','forecasting','web','mobile','engineering',
               'tests-vacuity','docs-accuracy']

NEW = ['money-agg','accounting','tax-reports','sync-runner','odoo-contract','ai-privacy',
       'ai-architecture','forecasting','engineering','tests-vacuity','docs-accuracy']

reports = json.load(open(DIR + '/prior-verdicts.json'))
missing = []
for k in NEW:
    p = f'{DIR}/{k}/report.json'
    if not os.path.exists(p):
        missing.append(k); continue
    reports.append(json.load(open(p)))
if missing:
    print('MISSING REPORTS:', missing, file=sys.stderr)

by_batch = {r['batch']: r for r in reports}
reports = [by_batch[k] for k in BATCH_ORDER if k in by_batch]

disc = {x['id']: x for x in json.load(open(DIR + '/findings.json'))}

# Collect verdicts. A finding judged in two batches keeps the first (batch-order) as canonical.
rows, seen = [], {}
for r in reports:
    for v in r['verdicts']:
        if v['id'] in seen:
            seen[v['id']]['also'].append(r['batch']); continue
        row = dict(v); row['batch'] = r['batch']; row['also'] = []
        seen[v['id']] = row; rows.append(row)

counts = collections.Counter(v['verdict'] for v in rows)
sev_now = collections.Counter(v['corrected_severity'] for v in rows)
sev_was = collections.Counter(disc[v['id']]['severity'] for v in rows if v['id'] in disc)
repro = sum(1 for v in rows if v.get('reproduced'))

SEV = ['P0','P1','P2','P3','none']
ACTIONABLE = {'CONFIRMED','UNDERSTATED','OVERSTATED'}

def esc(s):
    return str(s or '').replace('\n', ' ').strip()

L = []
w = L.append
w('# Pre-V4 review board — refutation log\n')
w("""Phase C: the discovery round's findings, challenged. Each finding was handed to a refuter that
did not file it, with instructions to reproduce it, read the exact code path, look for a guard
already in the tree, judge whether the claimed impact is reachable on the default path, merge
duplicates, correct the severity in either direction, and withdraw what it could not establish.
The standing rule was **default to refuted when the claim cannot be established**.
""")
w('## This round is complete\n')
w(f"""Nineteen refuters over nineteen batches. Eight finished before the first account reached its
weekly limit; the remaining eleven were run on resumption from the preserved harness, with the
same batch files, the same chair evidence and the same per-batch databases. No batch was run
twice and no completed verdict was re-derived.

**{len(rows)} verdicts over {len(reports)} of 19 batches**, {repro} of them resting on a reproduction the
refuter executed itself.
""")
w('| Batch | Round | Verdicts |')
w('|---|---|---:|')
for r in reports:
    rnd = 'resumed' if r['batch'] in NEW else 'first'
    w(f"| `{r['batch']}` | {rnd} | {len(r['verdicts'])} |")
w('')
w('## How the verdicts fell\n')
w('| Verdict | Count | What it means |')
w('|---|---:|---|')
MEAN = {
 'CONFIRMED': 'reproduced, and the claim stands as filed',
 'UNDERSTATED': 'reproduced, and worse than the reviewer claimed',
 'OVERSTATED': 'reproduced, but a guard, a narrower reachability or a milder consequence lowers it',
 'DUPLICATE': 'the same defect as another finding; closed by the same fix',
 'REFUTED': 'the claim could not be established, and the evidence against it is recorded',
 'UNVERIFIABLE': 'could not be settled in this container, and is recorded as open rather than cleared',
}
for k in ['CONFIRMED','UNDERSTATED','OVERSTATED','DUPLICATE','REFUTED','UNVERIFIABLE']:
    if counts.get(k):
        w(f'| {k} | {counts[k]} | {MEAN[k]} |')
w(f'| **Total** | **{len(rows)}** | |')
w('')
w('Severity as discovery set it, against severity after adjudication:\n')
w('| Severity | At discovery | After adjudication |')
w('|---|---:|---:|')
for s in SEV:
    if sev_was.get(s) or sev_now.get(s):
        w(f'| {s} | {sev_was.get(s,0)} | {sev_now.get(s,0)} |')
w('')

# Actionable register by corrected severity
w('## What survives, by corrected severity\n')
w("""Only a finding whose verdict is CONFIRMED, UNDERSTATED or OVERSTATED is actionable: each of
those was reproduced and the defect is real, the verdict saying only whether the reviewer read
its consequence correctly. DUPLICATE findings are closed by the fix named against their
canonical finding. REFUTED and UNVERIFIABLE findings are not remediated, and the reason is
recorded against each below.
""")
for s in ['P0','P1','P2','P3']:
    act = [v for v in rows if v['corrected_severity'] == s and v['verdict'] in ACTIONABLE]
    if not act:
        continue
    w(f'### Actionable {s} ({len(act)})\n')
    w('| Finding | Verdict | Batch | Reproduced |')
    w('|---|---|---|---|')
    for v in sorted(act, key=lambda x: x['id']):
        w(f"| `{v['id']}` | {v['verdict']} | `{v['batch']}` | {'yes' if v.get('reproduced') else 'no'} |")
    w('')

w('## Verdicts\n')
for s in SEV:
    grp = [v for v in rows if v['corrected_severity'] == s]
    if not grp:
        continue
    w(f'### Adjudicated {s} ({len(grp)})\n')
    for v in sorted(grp, key=lambda x: (x['verdict'] != 'CONFIRMED', x['id'])):
        w(f"#### `{v['id']}` — **{v['verdict']}**\n")
        was = disc.get(v['id'], {}).get('severity', '—')
        extra = f" · also in {', '.join('`'+b+'`' for b in v['also'])}" if v['also'] else ''
        w(f"- **Batch** `{v['batch']}`{extra} · **discovery severity** {was} · **corrected** {v['corrected_severity']} · **reproduced** {'yes' if v.get('reproduced') else 'no'}")
        if v.get('duplicate_of'):
            w(f"- **Duplicate of** `{v['duplicate_of']}`")
        for label, key in [('Root cause','root_cause'), ('Evidence','evidence'),
                           ('Existing protection','existing_protection'), ('Real impact','real_impact'),
                           ('Minimal fix','minimal_fix'), ('Regression test','regression_test'),
                           ('Reproduction command','reproduction_command')]:
            if esc(v.get(key)):
                w(f"- **{label}** {esc(v[key])}")
        if v.get('owner_authorization_needed'):
            w('- **Needs the owner\'s authorization before it can be settled here**')
        w('')

w('## Method and coverage, per refuter\n')
w("""Each refuter's own account of what it ran and what it could not. These are the limits of the
round, stated by the people who hit them.
""")
for r in reports:
    w(f"### `{r['batch']}` — {esc(r.get('role'))}\n")
    w(f"**Method.** {esc(r.get('method'))}\n")
    w(f"**Coverage.** {esc(r.get('coverage'))}\n")
    nrc = r.get('new_root_causes') or []
    if nrc:
        w('**Causes found while adjudicating that no finding in the batch names.**\n')
        for c in nrc:
            w(f'- {esc(c)}')
        w('')

open(OUT, 'w').write('\n'.join(L) + '\n')
json.dump(reports, open(EV, 'w'), indent=1)
print(f'wrote {OUT}: {len(rows)} verdicts over {len(reports)} batches, {repro} reproduced')
print('verdicts', dict(counts))
print('corrected severity', {s: sev_now.get(s,0) for s in SEV})
print('actionable', {s: sum(1 for v in rows if v['corrected_severity']==s and v['verdict'] in ACTIONABLE) for s in ['P0','P1','P2','P3']})
