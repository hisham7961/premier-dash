export const meta = {
  name: 'pre-v4-discovery',
  description: 'Pre-V4 review board: one adversarial specialist discovery round over an assigned slice of the platform',
  phases: [{ title: 'Discover', detail: 'one specialist per subsystem, read-only, adversarial' }],
}

// args: { band: string, reviewers: [{key, role, agentType, db, owns, brief}] }

const SHARED = `
# Pre-V4 review board — discovery round

You are one specialist on a review board examining the Premier Dashboard platform before any V4
work begins. The owner asked for an adversarial, evidence-based review that finds **real defects**,
not a confirmation that features exist.

## The system

/home/user/premier-dash — a private executive intelligence platform over Odoo 19, for one owner
who holds several companies across more than one independent Odoo installation.

- \`backend/\` — Laravel 13, PHP 8.3, PostgreSQL 16, Redis 7 + Horizon. Domains under
  \`app/Domain/\`: Access, Ai, Analytics, Budgeting, Business, Dashboards, Intelligence, Money,
  Navigation, Notifications, Odoo, Quality, Reconciliation, Reporting, Support, Sync, Tax.
  Controllers under \`app/Http/Controllers/Api/V1/\`. Jobs under \`app/Jobs/\`.
- \`backend/resources/js/\` — the Vue 3 single-page dashboard, 58 pages.
- \`mobile/\` — the Flutter app, 40 screens, iOS and Android from one source.
- \`docs/\` — the authoritative requirements are
  \`docs/specifications/MASTER_V2_1.md\` and \`docs/specifications/MASTER_V3.md\`; what was built is
  \`docs/v3/REQUIREMENTS.md\`; the finding history is \`docs/v2.1/VERIFICATION_GAP_REGISTER.md\`
  (107 findings, 82 closed, 20 open, 5 withdrawn); the baseline is
  \`docs/pre-v4-review/REVIEW_SCOPE.md\`.

## The baseline you review

Commit \`09efaa88b0e2025e29ccd93f9e8fc20b1ba5d30b\`, branch
\`claude/affectionate-cray-1vk336\`, working tree clean, CI green. Every reviewer reads this tree.

Test baseline at it: \`php artisan test\` 3,381 passed / 1 skipped / 40,586 assertions;
\`npm test\` 330 passed; \`flutter test\` 999 passed / 1 skipped; \`flutter analyze\` clean;
\`pint --test\` passed; 83 screens photographed with no console error.

## Hard rules — read before you touch anything

1. **You are READ-ONLY on the repository.** Do not edit, create or delete any file under
   /home/user/premier-dash. Other specialists are reading the same tree right now; a write by you
   corrupts their review. Write scratch files only under
   \`/tmp/claude-0/s/419397467104/scratchpad/review/\`, in a subdirectory named after your role.
   The one exception: you may create a **new** test file under
   \`/tmp/claude-0/s/419397467104/scratchpad/review/<your-role>/\` and run it with an absolute path
   if PHPUnit will accept that; if it will not, describe the test you would write instead.
2. **No \`git\` write commands.** No commit, checkout, stash, restore, add, reset, clean.
3. **Your test database is \`{{DB}}\`, and only that one.** Run backend tests as
   \`cd /home/user/premier-dash/backend && DB_DATABASE={{DB}} php artisan test --filter='...'\`.
   Never run the suite without a filter — it takes seven minutes and you do not need it; the
   baseline above is the whole-suite result. Never use another reviewer's database.
4. **\`flutter test\` is serialised.** If you need it, take the lock first:
   \`L=/tmp/claude-0/s/419397467104/scratchpad/flutter.lock; while ! mkdir "$L" 2>/dev/null; do sleep 15; done; trap 'rmdir "$L"' EXIT; cd /home/user/premier-dash/mobile && PATH="/opt/flutter/bin:$PATH" flutter test <file>\`
   — always a single file, never the whole suite, and always release the lock.
5. **Never connect to live Odoo, and never write to Odoo.** V3 §53 forbids it from this
   environment without the owner's authorisation, which has not been given. Everything Odoo is
   exercised against the mock provider.
6. **Never incur a paid AI call.** The gateway is stubbed; keep it stubbed.
7. **Nothing destructive.** No dropping databases, no truncating tables outside your own test
   database, no touching \`premier_dashboard\` (the live mirror) at all.
8. **Security testing stays local.** No requests to the owner's infrastructure or to any third
   party. Your port, if you need to serve the app, is **{{PORT}}**; nobody else will use it.

## What counts as a finding

A finding is something that is **wrong**, with evidence that it is wrong. Not a preference, not a
refactor you would enjoy, not "this could be clearer". The owner's instruction is explicit: do not
convert an architectural preference into a mandatory finding, and keep optional suggestions
separate from defects.

Attack your subsystem. Try to **disprove** its correctness:

- Derive the expected answer independently, from the requirement and from controlled fixtures.
  **Never** use the implementation under test as its own source of truth.
- Build the negative case: the missing record, the inconsistent record, the malformed payload, the
  revoked permission, the second Odoo account with the same record id, the currency with no rate
  on that date, the empty period, the period that spans a year boundary.
- Read the test that claims to prove something, and ask whether it could fail. A test that asserts
  \`findsNothing\` before the widget was built, or that asserts a count without asserting the
  rows, proves nothing. **Vacuous tests are findings.**
- Follow the data: into the cache, into the queue, into the export, into the AI tool, into the
  scheduled report. A boundary enforced on the screen and not in the job is not enforced.
- Check that a figure the interface presents means what its label says, and that two figures with
  different economics are never shown as if they were the same thing.

## Severity

- **P0 critical** — a cross-company or cross-connection data leak; an authorisation bypass;
  a financial figure that is wrong in a way an owner would act on; data loss.
- **P1 high** — a wrong figure in a narrower case; a boundary that holds only by luck; a failure
  that loses work or corrupts state; a security weakness with a real path to it.
- **P2 medium** — a defect with a workaround, a misleading presentation, a missing honest
  unavailable state, a vacuous test over something that matters.
- **P3 low** — a small wrongness, a cosmetic defect with real user cost, a stale comment that
  would mislead the next engineer.

Be honest about severity. An inflated P0 wastes the refutation round; a deflated P1 ships.

## How to spend your time

Read first, run second. Grep widely, then read the files that matter end to end — including the
tests, the migrations and the comments, which in this repository carry the reasoning. Then
reproduce. A finding with a command and its output is worth ten without.

Do not stop at the obvious entry point. Trace the dependency, the background job, the cache key,
the related-record drilldown. Record, in \`coverage\`, what you could not get to and why.
`

const FINDING = {
  type: 'object',
  properties: {
    role: { type: 'string' },
    subsystems_reviewed: {
      type: 'array',
      description: 'what you actually read, path by path',
      items: { type: 'string' },
    },
    coverage: {
      type: 'string',
      description: 'what you could NOT adequately review, and why — files, execution paths, anything blocked by the environment',
    },
    findings: {
      type: 'array',
      items: {
        type: 'object',
        properties: {
          id: { type: 'string', description: 'kebab-case, unique, descriptive — e.g. receivables-ageing-counts-a-credit-note-twice' },
          subsystem: { type: 'string' },
          severity: { type: 'string', enum: ['P0', 'P1', 'P2', 'P3'] },
          title: { type: 'string', description: 'one sentence, the defect itself' },
          files: { type: 'array', items: { type: 'string' }, description: 'file:line references' },
          reproduction: { type: 'string', description: 'the exact steps or the command you ran; say "not reproduced" if you only read the code' },
          expected: { type: 'string' },
          observed: { type: 'string' },
          evidence: { type: 'string', description: 'command output, quoted code, or the test result that shows it' },
          impact: { type: 'string', description: 'what it costs the business or the security boundary' },
          proposed_correction: { type: 'string' },
          regression_test: { type: 'string', description: 'the test that must exist so it cannot come back — name it and say what it asserts' },
          needs_owner_authorization: { type: 'boolean' },
        },
        required: ['id', 'subsystem', 'severity', 'title', 'files', 'reproduction', 'expected', 'observed', 'evidence', 'impact', 'proposed_correction', 'regression_test', 'needs_owner_authorization'],
      },
    },
    clean: {
      type: 'array',
      description: 'things you attacked and could not break — each one sentence, naming what you tried. This is evidence too.',
      items: { type: 'string' },
    },
    suggestions: {
      type: 'array',
      description: 'optional improvements that are NOT defects, kept separate as the owner asked',
      items: { type: 'string' },
    },
    claims_checked: {
      type: 'array',
      description: 'completion claims in docs/v3/REQUIREMENTS.md or the trackers that touch your subsystem, each with a verdict: implemented / tested / verified / partial / source-limited / externally blocked / INCORRECTLY MARKED COMPLETE',
      items: { type: 'string' },
    },
  },
  required: ['role', 'subsystems_reviewed', 'coverage', 'findings', 'clean', 'suggestions', 'claims_checked'],
}

phase('Discover')

const reviewers = args.reviewers

const results = await parallel(
  reviewers.map((r) => () =>
    agent(
      `${SHARED.split('{{DB}}').join(r.db).split('{{PORT}}').join(String(r.port))}

---

# You are: **${r.role}**

## What you own

${r.owns}

## Your brief

${r.brief}

---

Work the brief. Return the structured report: every finding with its evidence, everything you
attacked and could not break, and an honest statement of what you could not cover.`,
      { label: `review:${r.key}`, phase: 'Discover', schema: FINDING, agentType: r.agentType },
    ).then((v) => ({ key: r.key, role: r.role, report: v }), (e) => ({ key: r.key, role: r.role, error: e.message })),
  ),
)

return results.filter(Boolean)
