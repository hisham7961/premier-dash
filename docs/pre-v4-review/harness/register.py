import json, collections, html, re, textwrap, io

SEV_ORDER = {'P0': 0, 'P1': 1, 'P2': 2, 'P3': 3}
rows = json.load(open('findings.json'))
rows.sort(key=lambda f: (SEV_ORDER.get(f['severity'], 9), f['subsystem'] or '', f['id'] or ''))

RENAME = {
 'bi-architect': 'Business Intelligence and Reporting Expert',
 'web-designer': 'Enterprise UI/UX Specialist, web',
 'mobile-designer': 'Enterprise UI/UX Specialist, handset',
 'Application Security Red Team Engineer': 'Application Security Red Team Engineer',
}

def short(role):
    role = (role or '?').split('—')[0].split('(')[0].strip()
    role = RENAME.get(role, role)
    return role[:52]

def clean(s, limit=None):
    if not s:
        return ''
    s = ' '.join(str(s).split())
    if limit and len(s) > limit:
        s = s[:limit].rsplit(' ', 1)[0] + ' …'
    return s

def files(f, limit=4):
    out = []
    for p in (f['files'] or [])[:limit]:
        out.append('`' + p.replace('/home/user/premier-dash/', '') + '`')
    extra = len(f['files'] or []) - limit
    if extra > 0:
        out.append(f'and {extra} more')
    return ', '.join(out)

o = io.StringIO()
w = o.write

counts = collections.Counter(f['severity'] for f in rows)
reviewers = sorted({short(f['reviewer']) for f in rows})
import split as _split
_b = _split.batches(json.load(open('findings.json')))
BATCH_OF = {}
for _k, _v in _b.items():
    for _f in _v:
        BATCH_OF[_f['id']] = _k
BATCH_TITLE = {
 'ident': 'Identity across Odoo connections',
 'money-rates': 'Currency, rates, precision and translation',
 'money-agg': 'Money aggregation, margins and cash position',
 'accounting': 'Journal semantics, ageing, collections and reconciliation',
 'tax-reports': 'Tax presentation and the reports centre',
 'inventory': 'Inventory valuation, units of measure and reorder',
 'subscriptions': 'Subscription analytics and the observation boundary',
 'sync-runner': 'The sync runner and its mechanics',
 'odoo-contract': 'What the platform believes about Odoo 19',
 'authz-gates': 'Authorization gates',
 'authz-scope': 'Company scope, session state and admin surfaces',
 'ai-privacy': 'AI outbound minimisation and classification ceilings',
 'ai-architecture': 'AI orchestration, benchmark integrity and cost',
 'forecasting': 'Forecasting, seasonality and anomaly baselines',
 'web': 'The Vue client',
 'mobile': 'The Flutter client',
 'engineering': 'Backend engineering and dead code',
 'tests-vacuity': 'Tests that may not be able to fail',
 'docs-accuracy': 'Documents and labels that may not describe the tree',
}

w('# Pre-V4 review board — findings register\n\n')
w('Phase B of the pre-V4 review board: one adversarial discovery round over the whole platform.\n')
w('Twenty-three specialist reviewers read an assigned slice of the tree at the review baseline and\n')
w('each returned findings against a fixed schema. This document is the consolidated register of\n')
w('what they reported, before adjudication.\n\n')
w('**Everything in this register is a claim.** A finding here has been asserted by one reviewer\n')
w('and has not yet been challenged. Phase C refutes them: each is reproduced or not, its severity\n')
w('corrected, its duplicates merged, and the refuted ones withdrawn with the evidence that refutes\n')
w('them. The adjudicated outcome is in `REFUTATION_LOG.md`, and only what survives there is\n')
w('remediated. Read that document before acting on anything written here.\n\n')
w('## Baseline\n\n')
w('| | |\n|---|---|\n')
w('| Baseline commit | `09efaa88b0e2025e29ccd93f9e8fc20b1ba5d30b` |\n')
w('| Branch | `claude/affectionate-cray-1vk336` |\n')
w('| Reviewers | 23, each with its own PostgreSQL database and its own port |\n')
w('| Tree access during discovery | read-only; no reviewer created, edited or deleted a repository file |\n')
w('| Odoo | not contacted; fixtures and mocked providers only |\n')
w('| Paid AI | not called |\n')
w(f'| Findings recorded | **{len(rows)}** |\n\n')

w('## What was reported\n\n')
w('| Severity | Count | What the severity means here |\n|---|---:|---|\n')
w(f"| P0 | {counts.get('P0',0)} | Claimed release blocker: a cross-company or cross-connection leak, a wrong figure an owner would act on, an authorization failure, or silent data loss |\n")
w(f"| P1 | {counts.get('P1',0)} | Claimed must-fix before V4 |\n")
w(f"| P2 | {counts.get('P2',0)} | Claimed should-fix |\n")
w(f"| P3 | {counts.get('P3',0)} | Claimed minor, cosmetic, or a documentation inaccuracy |\n")
w(f"| **Total** | **{len(rows)}** | |\n\n")

w('Severities in this table are **as the discovering reviewer set them**. Discovery severity is\n')
w('known to run high: a reviewer who has just built a reproduction tends to read its consequence\n')
w('at its worst, and nothing in a discovery round forces it to check whether a guard downstream\n')
w('already blunts what it found. Phase C exists to correct that in both directions.\n\n')

w('## Where the findings fall\n\n')
w('Grouped as they were routed for adjudication: one refuter holds every finding in a row, so that\n')
w('findings one fix would close are settled together.\n\n')
w('| Group | P0 | P1 | P2 | P3 | Total |\n|---|---:|---:|---:|---:|---:|\n')
for _k in BATCH_TITLE:
    g = [f for f in rows if BATCH_OF.get(f['id']) == _k]
    c = collections.Counter(f['severity'] for f in g)
    w(f"| {BATCH_TITLE[_k]} | {c.get('P0',0) or ''} | {c.get('P1',0) or ''} | {c.get('P2',0) or ''} | {c.get('P3',0) or ''} | {len(g)} |\n")
w(f"| **Total** | **{counts.get('P0',0)}** | **{counts.get('P1',0)}** | **{counts.get('P2',0)}** | **{counts.get('P3',0)}** | **{len(rows)}** |\n\n")

w('## How the register was assembled\n\n')
w('Each reviewer returned a structured report; the findings were extracted from the four workflow\n')
w('journals, deduplicated by finding id, and sorted by severity and subsystem. No finding was\n')
w('dropped, reworded or re-severitied on the way in. Where two reviewers found the same defect\n')
w('they appear here twice, under their own ids, because establishing that they are the same defect\n')
w('is itself an adjudication and belongs in Phase C.\n\n')
w('For Phase C the findings were routed into nineteen batches by subsystem and shared cause, so\n')
w('that one refuter holds every finding that one fix would close. The batches are listed in\n')
w('`REFUTATION_LOG.md`.\n\n')

w('---\n\n')

for sev in ['P0', 'P1', 'P2', 'P3']:
    group = [f for f in rows if f['severity'] == sev]
    if not group:
        continue
    w(f'## {sev} — as reported ({len(group)})\n\n')
    if sev in ('P0', 'P1'):
        for f in group:
            w(f"### `{f['id']}`\n\n")
            w(f"**{clean(f['title'])}**\n\n")
            w(f"- **Reported by** {short(f['reviewer'])}, severity {f['severity']}\n")
            w(f"- **Subsystem** {clean(f['subsystem'], 160)}\n")
            if f['files']:
                w(f"- **Where** {files(f)}\n")
            if f['expected']:
                w(f"- **Expected** {clean(f['expected'], 420)}\n")
            if f['observed']:
                w(f"- **Observed** {clean(f['observed'], 420)}\n")
            if f['reproduction']:
                w(f"- **Reproduction claimed** {clean(f['reproduction'], 360)}\n")
            if f['impact']:
                w(f"- **Claimed impact** {clean(f['impact'], 360)}\n")
            if f['proposed_correction']:
                w(f"- **Reviewer's proposed correction** {clean(f['proposed_correction'], 360)}\n")
            if f.get('needs_owner_authorization'):
                w("- **Reviewer flagged this as needing the owner's authorization**\n")
            w('\n')
    else:
        w('| Finding | Title | Where | Reported by |\n|---|---|---|---|\n')
        for f in group:
            w(f"| `{f['id']}` | {clean(f['title'], 200)} | {files(f, 2)} | {short(f['reviewer'])} |\n")
        w('\n')

w('---\n\n')
w('## The twenty-three reviewers\n\n')
for r in reviewers:
    n = sum(1 for f in rows if short(f['reviewer']) == r)
    w(f'- {r} — {n} findings\n')
w('\n')
w('## What discovery did not cover\n\n')
w('Every reviewer was required to state what it could not establish. The limits they reported in\n')
w('common, which bound this whole review and are carried into the readiness decision:\n\n')
w('- **No live Odoo.** Every Odoo claim rests on fixtures and the mocked provider. Nothing here is\n')
w('  evidence about a real Odoo 19 installation, and no reviewer claimed otherwise.\n')
w('- **No paid AI call.** The AI findings rest on constructed payloads, the tool definitions and the\n')
w('  audit rows, not on generated answers.\n')
w('- **No iOS toolchain and no physical device.** The handset findings rest on widget tests and the\n')
w('  Android configuration; nothing is device-verified.\n')
w('- **No production.** Nothing was deployed, and the restore path was read rather than exercised\n')
w('  against live data.\n')
w('- **Partial reading.** Several reviewers named directories they surveyed structurally rather than\n')
w('  read line by line — `Domain/Ai`, the insight detectors, and forty-four of the fifty-four report\n')
w('  definitions among them. Those are gaps in this review, not statements that the code is sound.\n')

open('/home/user/premier-dash/docs/pre-v4-review/FINDINGS_REGISTER.md', 'w').write(o.getvalue())
print('lines:', o.getvalue().count('\n'), 'bytes:', len(o.getvalue()))
