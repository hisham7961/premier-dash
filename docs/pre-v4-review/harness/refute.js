export const meta = {
  name: 'pre-v4-refutation',
  description: 'Pre-V4 review board, Phase C: adversarially refute one assigned batch of discovery findings',
  phases: [{ title: 'Refute', detail: 'one adversarial refuter per finding batch, read-only' }],
}

const SCHEMA = {
  type: 'object',
  properties: {
    role: { type: 'string' },
    batch: { type: 'string' },
    method: { type: 'string', description: 'How you adjudicated: what you ran, in what database, and what you could not run.' },
    verdicts: {
      type: 'array',
      items: {
        type: 'object',
        properties: {
          id: { type: 'string' },
          verdict: {
            type: 'string',
            enum: ['CONFIRMED', 'OVERSTATED', 'UNDERSTATED', 'DUPLICATE', 'REFUTED', 'UNVERIFIABLE'],
          },
          corrected_severity: { type: 'string', enum: ['P0', 'P1', 'P2', 'P3', 'none'] },
          duplicate_of: { type: 'string', description: 'The finding id this one duplicates; empty otherwise.' },
          root_cause: { type: 'string', description: 'One sentence naming the single underlying cause, so findings that share it can be fixed once.' },
          reproduced: { type: 'boolean' },
          reproduction_command: { type: 'string', description: 'The exact command you ran, with the database, or empty if you ran none.' },
          evidence: { type: 'string', description: 'What you actually observed: output, file and line, or the arithmetic. Not a restatement of the claim.' },
          existing_protection: { type: 'string', description: 'Any guard, scope, test or validation already in the tree that bears on the claim, named by file and line, and whether it is sufficient.' },
          real_impact: { type: 'string', description: 'What an owner would actually see or decide wrongly, on the default path, with the reachability stated.' },
          minimal_fix: { type: 'string', description: 'The smallest correct change, named by file. Not a redesign.' },
          regression_test: { type: 'string', description: 'The test that fails today and would pass after the fix, named by file and by what it asserts.' },
          owner_authorization_needed: { type: 'boolean' },
        },
        required: ['id', 'verdict', 'corrected_severity', 'reproduced', 'evidence', 'existing_protection', 'real_impact', 'root_cause'],
      },
    },
    new_root_causes: {
      type: 'array',
      description: 'Causes you found while adjudicating that no finding in your batch names. Each one sentence, with file and line.',
      items: { type: 'string' },
    },
    coverage: { type: 'string', description: 'Which verdicts rest on executed evidence and which rest on reading alone. Be explicit about every one you could not run.' },
  },
  required: ['role', 'batch', 'verdicts', 'method', 'coverage'],
}

const DIR = '/tmp/claude-0/s/419397467104/scratchpad/review'

const COMMON = `
You are a member of the Premier Dashboard pre-V4 review board, in **Phase C: independent finding
refutation**. A discovery round has just produced 211 findings from 23 specialist reviewers. You
are not one of those reviewers. Your job is to **challenge** a batch of their findings.

Read your batch here, in full, before anything else:

    ${DIR}/batches/__BATCH__.json

Each entry carries the original reviewer's id, severity, title, files, reproduction, expected,
observed, evidence, impact and proposed correction. Treat all of it as a **claim**, not as a
fact. An AI reviewer asserting something confidently is not evidence.

Also read, once:

    ${DIR}/chair-findings.md

That file holds two root causes the chair verified directly. Do not re-derive those two from
scratch. Where a finding in your batch is an instance of one of them, say so in \`root_cause\` and
spend your effort on **blast radius** — every call site that shares the cause — and on whether
any downstream guard already blunts it.

## What you must do for each finding in your batch

1. **Attempt to reproduce it.** Write a test, run a query, or execute the reviewer's own stated
   reproduction. A finding you did not try to reproduce is \`UNVERIFIABLE\`, not \`CONFIRMED\`.
2. **Inspect the exact code path**, by file and line, at the review baseline.
3. **Check existing protections.** A scope, a gate, a database constraint, a validation rule, an
   architecture test — anything already in the tree that bears on the claim. Name it by file and
   line and say whether it is sufficient. This is the most common reason a confident finding is
   wrong.
4. **Determine whether the claimed impact is real**, and whether it is reachable on the **default
   path** a real owner takes, or only under a contrived scope. State the reachability.
5. **Identify duplicates**, including duplicates of findings outside your batch — the full set is
   at \`${DIR}/findings.json\` and you may read it to check.
6. **Correct overstated severity.** Most P0 claims are not P0. A defect is P0 only if it is a
   confirmed cross-company or cross-connection data leak, a wrong figure an owner would act on, a
   security or authorization failure, or silent data loss. Downgrade freely. Upgrade too, if a
   reviewer undersold something.
7. **Withdraw refuted findings** with the evidence that refutes them.
8. **Confirm actionable defects** with the minimal fix and the regression test that fails today.

**Default to REFUTED when you cannot establish the claim.** The cost of a false confirmation is a
remediation round spent on nothing and a readiness decision built on noise. The cost of a false
refutation is one finding re-raised later. Prefer the second.

Severity scale: P0 release blocker; P1 must fix before V4; P2 should fix; P3 minor or cosmetic.

## Ground rules — these are the owner's, and they are absolute

- **The repository tree is READ-ONLY to you.** Do not edit, create or delete ANY file under
  \`/home/user/premier-dash\`. Remediation is Phase D and is not yours. Other agents are reading
  the same tree and your edits would move the lines under them. Write every scratch file —
  tests, queries, notes — under \`${DIR}/__KEY__/\` and run PHPUnit tests from there by absolute
  path. If a tool refuses to run a test from outside the package, say so in \`coverage\` and rest
  that verdict on static evidence; do not copy the file into the repository.
- **Your database is \`__DB__\`.** Run \`DB_DATABASE=__DB__ php artisan test …\` from
  \`/home/user/premier-dash/backend\`. Never run a test against another database; another agent
  owns it and you will corrupt its run.
- **\`flutter test\` is not safe to run concurrently.** Take the mutex first:
  \`L=/tmp/claude-0/s/419397467104/scratchpad/flutter.lock; while ! mkdir "$L" 2>/dev/null; do sleep 15; done; trap 'rmdir "$L"' EXIT\`
  then run it, from \`/home/user/premier-dash/mobile\` with \`export PATH="/opt/flutter/bin:$PATH"\`.
- **No live Odoo, ever.** Fixtures and mocked providers only. Odoo is read-only and you issue no
  live probe of any kind, least of all a mutation. Do not claim real-instance behaviour from a
  fixture; say "fixture only" where that is what you have.
- **No paid AI calls.** Deterministic fixtures and mocked providers only.
- **No destructive operations** on any live data or mirror. Do not reset, delete or reseed.
- **Never publish or quote credentials, real business records or security secrets.**
- Security work stays inside this isolated development container. Nothing is aimed at the
  owner's live infrastructure or any external service.
- If a tool or a build is unavailable, say so plainly. Never claim an execution you did not
  perform. An honest \`UNVERIFIABLE\` is worth more than a confident guess.

## What the platform is

Laravel 13 / PHP 8.3 / PostgreSQL 16 / Redis backend at \`backend/\`, a Vue 3 client at
\`backend/resources/js\`, a Flutter client at \`mobile/\`. It mirrors several **independent** Odoo
19 Enterprise accounts read-only and presents one owner's several companies. Company and Odoo
connection isolation is the highest architectural priority: a confirmed cross-company or
cross-connection leak is a release blocker. Money is exact decimal; Gulf currencies take three
decimals. Missing data must never be presented as zero. Forecasts and history must never be
fabricated.

Return one verdict per finding in your batch — every one, none omitted — plus any root cause you
found that no finding names.
`

const ALL = [
  { key: 'ident', batch: 'ident', agentType: 'currency-specialist', db: 'premier_v1',
    role: 'Cross-connection identity refuter',
    focus: `Your batch is the cross-connection identity cluster: six P0 claims and seven more that
may share their cause. This is the single most consequential cluster in the review, so it gets
the most adversarial treatment.

The chair has already established that the identity *key* is the bare Odoo id while the row
*filter* is correctly connection-scoped. Your job is not to confirm that again. It is to answer,
with executed evidence:

- **Which call sites actually merge.** Enumerate every place a bare Odoo id is used as an
  identity — \`PartnerIdentity\`, \`DimensionRegistry\`, \`MetricRegistry\`, \`CustomerDirectory\`,
  \`SupplierDirectory\`, \`CustomerMetrics\`, \`QueryEngine\`, budget subjects, report groupings, the
  AI dimension path. For each, does a merge actually occur, or does something downstream save it?
- **Is a two-connection scope reachable by a real reader?** Build the fixture and prove it.
  \`CompanyContext::resolve(null)\` grants every company the user may see. Does a real owner's
  grant span two connections, and does the UI let them land there without choosing it?
- **What exactly does the owner see?** A merged name, a doubled figure, a receivable under the
  wrong business — show the actual output, not the mechanism.
- **Is the supplier side affected as well as the customer side?** The CFO reviewer inferred it
  and did not reproduce it. Settle it.
- **Deduplicate ruthlessly.** Six P0s may be one defect with six symptoms, or they may be three
  distinct ones. Say which, and give the fix per distinct cause, not per symptom.
- Check \`tests/Feature/Access/PartnerIdentityIsolationTest.php\` and \`CrossConnectionLinkTest.php\`:
  they pass today. Say precisely what they assert and why they do not catch this.` },

  { key: 'money-rates', batch: 'money-rates', agentType: 'auditor', db: 'premier_v2',
    role: 'Currency and rate refuter',
    focus: `Your batch is conversion, rates, precision and translation. Re-derive the arithmetic by
hand on a controlled fixture before accepting or rejecting any claim, and write the arithmetic
out. Particular care on: the direction of a rate; whether a historical figure is converted at the
historical rate or today's; the missing-rate path, which must never read as zero and must tell
the reader; staleness; the reporting-currency leg; and whether any money anywhere is a float.
Gulf currencies take three decimals — check the rounding points and how many times rounding
happens.` },

  { key: 'money-agg', batch: 'money-agg', agentType: 'cfo', db: 'premier_v3',
    role: 'Money aggregation refuter',
    focus: `Your batch is aggregation, margins, cash position and the money figures themselves.
Two P0 claims: that money figures count rows Odoo no longer has (a dropped
\`PresentInOdooScope\`), and that cash position converts a balance movement by movement. Both are
arithmetic claims and both must be settled by re-derivation on a fixture, with the numbers
written out. Check whether the dashboard and the BI engine genuinely disagree, and if they do,
which one is right.` },

  { key: 'accounting', batch: 'accounting', agentType: 'accountant', db: 'premier_v4',
    role: 'Journal semantics refuter',
    focus: `Your batch is journal-level semantics: credit notes, ageing boundaries, collections,
intercompany transfers, cancelled and draft documents, reconciliation direction, payment
allocation. Derive each expected answer the way an accountant would, by hand, before you run
anything. An ageing boundary claim is settled by arithmetic, not by reading.` },

  { key: 'tax-reports', batch: 'tax-reports', agentType: 'tax-specialist', db: 'premier_v5',
    role: 'Tax and reporting refuter',
    focus: `Your batch is tax presentation and the reports centre. For tax: inclusive versus
exclusive, the taxable base figures, whether the presentation switch reaches every component of a
comparison including percentage denominators, and whether any rate is assumed anywhere rather
than read from a tax line. For reports: export drift under concurrent writes, dropped run
options, the queue a worker may not read, and provenance.` },

  { key: 'inventory', batch: 'inventory', agentType: 'inventory-accountant', db: 'premier_v6',
    role: 'Inventory and reorder refuter',
    focus: `Your batch holds two P0 claims about units of measure in the reorder position and in
quantity on hand — that kilograms are added to bottles, and that a product's own unit is mixed
with its category's reference unit. Settle both by building a fixture with two units in one
category and deriving the correct position by hand. Then the rest: valuation cost basis, lot
expiry, partial receipts, packaging multiples, warehouse pooling.` },

  { key: 'subscriptions', batch: 'subscriptions', agentType: 'crm-specialist', db: 'premier_v7',
    role: 'Subscription analytics refuter',
    focus: `Your batch is MRR, churn, cohorts and the observation boundary. The governing
constraint is that Odoo hands over no contract history and the platform must not fabricate it:
it observes forward instead. For each claim, establish whether the metric is a snapshot or a
history measure, and whether the defect is a real arithmetic error or the honest consequence of
absent history correctly reported. A claim that the platform "cannot answer churn before
observation began" is not a defect if it says so to the reader — check whether it does.
The P0 claim that a renewal into a successor reads as total churn is the one to settle first.` },

  { key: 'sync-runner', batch: 'sync-runner', agentType: 'odoo', db: 'premier_v8',
    role: 'Sync runner refuter',
    focus: `Your batch is the sync runner's mechanics. The P0 claim is that the keyset resume
cursor is truncated to the second and loses records permanently on a page boundary inside a
shared second — settle it with a fixture that puts several records in one second across a page
boundary, and say whether the loss is permanent or repaired by a later pass. Then: a cycle in
which no step ran reporting success, per-record mapper failures never written to \`sync_errors\`,
and the retention and worker claims. The chair has already established the eleven mapper sites
that resolve a parent by \`odoo_id\` alone (see chair-findings.md); establish the blast radius and
whether any of the eleven is in fact safe because its table is single-connection. Fixtures only —
no live Odoo, no probe, no write.` },

  { key: 'odoo-contract', batch: 'odoo-contract', agentType: 'odoo', db: 'premier_v18',
    role: 'Odoo contract refuter',
    focus: `Your batch is what the platform believes about Odoo 19: field and model semantics,
capability discovery, the \`check_access\` fallback chain, error classification (any 404 read as
"model not installed", a company-scope 403 reported as a model-permission problem), and comments
or state lists said to name things Odoo does not have. For each, cite the Odoo 19 behaviour you
are relying on and say whether you are relying on documentation or on the repository's own
fixtures. Mark anything you cannot settle without a live instance as \`UNVERIFIABLE\` with the
reason — do not guess at real-instance behaviour, and do not connect to anything.` },

  { key: 'authz-gates', batch: 'authz-gates', agentType: 'security', db: 'premier_v9',
    role: 'Authorization gate refuter',
    focus: `Your batch is permissions and gates. Authorization must be enforced in application
code, never by a frontend filter and never by a system prompt. The P0-or-near claims to settle
are the BI dimension parameter said to bypass \`sales.view_customers\`, and an owner sign-in
identity said to be mutable by a non-owner admin — both are reproduced or refuted with an actual
request, not by reading. For each gate claim, write the request that would exploit it and run it.
A gate that is merely *absent in one layer* while another layer enforces is not a vulnerability;
say which layer enforces.` },

  { key: 'authz-scope', batch: 'authz-scope', agentType: 'security', db: 'premier_v10',
    role: 'Scope and session refuter',
    focus: `Your batch is company scope, session state and the admin surfaces. Claims include a
read request rewriting the reader's default company scope, a filter store surviving sign-out, an
ask-panel subject leaking across sign-out, notification detectors combining companies without the
permission, and admin pages offered in the navigation that always refuse. Settle each with an
executed request or an executed client test. Distinguish a **security** leak, where one reader
reaches another's data, from a **tidiness** defect, where stale state survives but is scoped
correctly on the server — only the first is high severity.` },

  { key: 'ai-privacy', batch: 'ai-privacy', agentType: 'ai-privacy', db: 'premier_v11',
    role: 'AI privacy refuter',
    focus: `Your batch is outbound data minimisation and classification ceilings: two P0 claims
that a counterparty dimension is not treated as an identity so partner names leave unmasked, and
that only the first identifying dimension is tokenised; plus a claim that a specialist ceiling
lets a confidential attachment reach an internal-only provider. These are the findings most
likely to be real and most likely to be overstated, both. Settle each by constructing the payload
and inspecting what would actually leave, with the audit row beside it — a payload that carries a
real name while the audit says \`minimised: true\` is a confirmed P0. Mocked providers only; no
paid call. Do not treat a system prompt as a boundary.` },

  { key: 'ai-architecture', batch: 'ai-architecture', agentType: 'ai-architect', db: 'premier_v12',
    role: 'AI architecture and cost refuter',
    focus: `Your batch is orchestration, benchmark integrity and cost accounting: a budget that
never accrues unreported cost, a benchmark that publishes cost known as nought for a paid run,
paid turns discarded when a later turn fails, a report artefact dropped when a second tool is
called, and a benchmark pass reservable twice. Settle the cost claims by tracing the accounting
path end to end — an unbilled call is a real defect because it lets the platform exceed a budget
the owner set. Mocked providers only.` },

  { key: 'forecasting', batch: 'forecasting', agentType: 'forecasting-expert', db: 'premier_v13',
    role: 'Forecasting refuter',
    focus: `Your batch is seasonality, anomaly baselines and projections. The governing constraint
is that forecasts must not be fabricated and a method must not claim a confidence it cannot
support. For each claim, establish what the code does on a short series — three observations, a
within-cycle trend, a negative projection — and whether the interface tells the reader the
method's limits. A method that degrades honestly is not a defect; one that presents a fabricated
seasonal component as measured is.` },

  { key: 'web', batch: 'web', agentType: 'web-designer', db: 'premier_v14',
    role: 'Vue client refuter',
    focus: `Your batch is the Vue client: a coverage tab reading keys the API does not send, a
datatable rendering forbidden and offline as a generic error, a control centre that cannot read
the fallback chain, an admin page scrolling sideways at phone width, a donut accepting
non-additive metrics. Settle each by rendering — the repository has a screenshot tool,
\`tools/screens/shoot.mjs\`, which needs
\`PLAYWRIGHT_PATH=/opt/node-tools/node_modules/playwright/index.js\` and takes \`SHOT_DIR\` to move
its output outside the repository. Run the web test suite with \`npm test\` from
\`/home/user/premier-dash/backend\`; it is \`node --test\`, not vitest. Source review is not
verification for a rendering claim.` },

  { key: 'mobile', batch: 'mobile', agentType: 'flutter-engineer', db: 'premier_v15',
    role: 'Flutter client refuter',
    focus: `Your batch is the Flutter client, including the P0 claim that a non-JSON payload
escapes the API layer and strands the app on the splash screen — settle that one first, with a
widget or unit test that feeds the layer an HTML error body. Then the generation guard on async
refresh, a refused refresh keeping the previous scope's figures, and the filter sheet's twenty-four
questions. \`flutter test\` needs the mutex named in the ground rules and
\`export PATH="/opt/flutter/bin:$PATH"\`. If you cannot execute a test from outside the package,
say so in \`coverage\` and rest on static evidence — do not write into \`mobile/test/\`.` },

  { key: 'engineering', batch: 'engineering', agentType: 'laravel-engineer', db: 'premier_v16',
    role: 'Backend engineering refuter',
    focus: `Your batch is backend engineering and dead code: an eager load said to name a missing
column, shared dashboard record routes said to name another Odoo account, a push notification
said to skip company re-authorisation, saved-analysis routes said not to check the row kind, money
through a float in the HTTP layer, dead config and a dead table. Several of these are the kind of
claim that is either plainly true at one line or plainly false; settle each quickly and spend the
time you save on the two P1s, which bear on isolation.` },

  { key: 'tests-vacuity', batch: 'tests-vacuity', agentType: 'qa', db: 'premier_v17',
    role: 'Test vacuity refuter',
    focus: `Your batch is the claim that a test cannot fail. Settle each the only way it can be
settled: **mutate the implementation the test claims to protect so the test *should* fail, run
it, and report whether it did.** Then restore the file byte-for-byte and verify with \`md5sum\`
before and after. That mutation is the one exception to the read-only rule in these ground rules,
and the verdict is void unless you restore and verify — say the md5 in your evidence. A weak
mutation that breaks the parse rather than the behaviour proves nothing; change the behaviour,
precisely and minimally. If a test fails after your mutation, the vacuity claim is REFUTED and
you should say which assertion caught it.` },

  { key: 'docs-accuracy', batch: 'docs-accuracy', agentType: 'general-purpose', db: 'premier_v19',
    role: 'Documentation accuracy refuter',
    focus: `Your batch is the claim that a document, a matrix, a catalogue entry, an OpenAPI
response or an interface label describes something the tree does not do. Settle each by quoting
the document line and the tree line **side by side** in your evidence. These are mostly low
severity and mostly quick; be fast and be exact. Two distinctions matter: a document that is
*stale* (it described the tree correctly once) differs from one that was *never* true; and a
claim the tree makes about **itself to a reader** — a method sentence under a figure, an
unavailable reason, a permission label — is more serious than a claim in a developer document,
because the owner acts on the first. Raise severity where a reader would be misled about a
figure, lower it where only a developer would.` },
]

const WANT = (args && args.keys) || ALL.map((r) => r.key)
const REFUTERS = ALL.filter((r) => WANT.indexOf(r.key) !== -1)

phase('Refute')

const results = await parallel(REFUTERS.map((r) => () =>
  agent(
    COMMON.split('__BATCH__').join(r.batch).split('__KEY__').join(r.key).split('__DB__').join(r.db) +
    `\n## Your assignment\n\nYou are the **${r.role}**. Your batch key is \`${r.batch}\`.\n\n${r.focus}\n`,
    { label: `refute:${r.key}`, phase: 'Refute', schema: SCHEMA, agentType: r.agentType },
  ).then(
    (v) => ({ key: r.key, role: r.role, report: v }),
    (e) => ({ key: r.key, role: r.role, error: String(e && e.message || e) }),
  )))

const ok = results.filter((x) => x && x.report)
log(`refuted ${ok.length} of ${REFUTERS.length} batches`)
return results
