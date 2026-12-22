# Resume here

Read this file first. It is short on purpose. The long version is
`docs/v4/IMPLEMENTATION_TRACKER.md`; the scope is `docs/specifications/MASTER_V4.md`.

## The state

- **Branch:** `claude/intelligent-wright-6fygyy`. Never work on `main`.
- **Baseline:** `6818316`. The V3 release, merged at the owner's instruction.
- **Latest verified SHA:** `9c532d2`. §2 of `IMPLEMENTATION_TRACKER.md` says what was executed
  before each commit.
- **Done:** M0, M1, M2, M3, **M4a–M4e**, **M5a–M5d**, and all three of the owner's standing
  decisions (hostname privacy, evidence privacy, obligation-engine fault isolation). §13's P1 is
  closed; P2's blocking half is built.
- **Next:** **M6c** — §19's expansion advisor and §20's simulator. M6a and M6b are done: §21's risk
  register, the penalty roll-up with its bands and exclusivity groups, the server-side heatmap, the
  per-risk history, corrective actions on the shared task board, the §33 guardrails, the statutory
  deadline detector, the case file with the chain violation → penalty → objection → appeal, and the
  explainable projection. §21's SCREENS are deliberately not in M6: they are R21.23 and R21.24,
  which the matrix puts in M9 with the rest of the unified UX.
- **The one thing M6b left open, deliberately and on the record:** R21.13's dual control. A risk
  closure today refuses a missing required document by name and records the closer, the moment, the
  reason and a digest of the evidence set they saw — but not a SECOND person's approval, which the
  requirement asks for. `ApprovalGate`, `legal.approve_actions` and the digest all exist, so the
  remaining work is one operation and one pair of routes in M5c's `activation`/`activate` shape.
  The matrix records it as `partial` with exactly that, rather than counted as done.
- **Then:** M5's remainder (obligation merging with provenance, intercompany relationships whose
  consolidation half waits on §10's open owner decision, §16's product compliance), M6's remainder
  (§19, §20, §24, R4.10 and R4.18), then M7–M10, P1's adjacent limitations, P2's guided setup flow,
  and the matrix's 878 dispositions.
- **Merged into `main` under the owner's explicit authorization; not deployed.** Deployment still
  needs their word, and no deployment verification has been fabricated in its place.
- **The repository is PUBLIC**, and now carries no owner-specific identifier: see §9 of the tracker
  for the mapping, the two that were kept deliberately, and the historical exposure that no edit to
  the tip can undo.
- **Odoo is read-only.** V4 writes nothing to Odoo, ever.

## Testing cadence, as the owner set it

Targeted tests after each task — the modified functionality, its dependencies, the relevant
authorization and isolation tests, and the formatting and static checks. The **full regression suite
at the completion of each major milestone**, not after every sub-milestone or correction. Deep
adversarial and negative-control work is reserved for the high-risk list: financial and tax
calculations, company and Odoo connection isolation, authentication and authorization, legal
approval integrity, legal rule evaluation, sensitive evidence handling, AI privacy, and production
data migrations. Frontend suites run when frontend code changes. Full release verification happens
once, in M10.

Never weaken, disable or delete a test to go faster, and never report an unexecuted test as passed.

## What is already built — do not build it again

All of M1, all of M2, M3a and M3b's first five steps (step 5a, the web half): the identity foundation, the shared approval primitive, the versioned
source registry, the Country Builder's administration, the scope opt-out guard, the country packs
with the rule engine that reads them, the two registries that write the packs, the HTTP surface over
them, coverage derived from what the packs actually hold, the read-only fetcher with the change
monitoring that schedules it, the obligations an entity owes with the engine that derives them, the
deadlines those obligations carry (each traced to the reviewed rule that states it), the four
routes a reader meets them through, §7's workflow primitive with its caller and its surface, and
§4's Control Tower — twenty-three figures, none of them stored — and §35's navigation shell on the
web: one Compliance entry in the main menu, the centre's own module strip driven by
`resources/js/lib/legalModules.js`, the Control Tower page, and `/admin/tax` redirecting to
`/legal/tax`.
Twenty-one tables, twenty-one models, a fail-closed scope for each one that needs it, a
request-scoped context, a middleware, ten service classes, a gate, four rule classes, three fetch
classes, six obligation classes, two jobs, two scheduled commands, sixty-five API routes, eleven
permissions. The shape of it:

```
legal_entities            the canonical legal identity — NOT a companies row
  ├─ legal_entity_companies      the audited, person-verified link to an Odoo-mirrored company
  ├─ legal_entity_facts          dated facts, legal clock + system clock, with provenance
  ├─ legal_entity_establishments branches, offices, warehouses
  └─ legal_entity_registrations  registrations with an authority

legal_sources                 where law comes from — kind, host, fetch permission, review state
  ├─ legal_source_versions    the text, versioned and frozen once accepted; two digests; the
  │                           legal clock kept apart from the system clock
  └─ legal_source_checks      every look taken: outcome from a closed list, both digests, the version
                              compared against, and `changed` as a THREE-VALUED column

jurisdictions / legal_authorities   public legal knowledge — deliberately NOT company-scoped
                              curated by eight routes; `coverage_status` unwritable through them,
                              and nothing a source, registration or approval names can be removed
user_legal_entity_access            direct grants, only for entities no company reaches

country_packs                 one topic of one jurisdiction's law — (jurisdiction, topic, test_only)
  └─ country_pack_versions    what we believed and when; one active per pack, active needs an approval
legal_rules                   the question, held steady while the answer changes
  └─ legal_rule_versions      the answer in a period: expression + typed inputs + outcome, as jsonb
       └─ legal_rule_version_sources  the citation → legal_source_versions (RESTRICT, not null-out)

legal_obligations             what ONE entity owes, in ONE jurisdiction, for ONE period
  │                           identity = (entity, jurisdiction, obligation_key, period_key,
  │                           trigger_key) — §9's dedupe key as a unique index, entity FIRST
  │                           applicability / compliance_status / lifecycle_state are THREE separate
  │                           axes and nothing derives one from another
  └─ legal_obligation_evidence  what proves it was done — joined by a TWO-COLUMN foreign key onto
                              (id, legal_entity_id), so one entity's receipt cannot reach another's
                              obligation. A trigger refuses `compliant` with no row here.

approvals                 the shared approval record — payload digest, dual control, expiry, single use
  └─ approval_events             every transition, refusals included

tasks                     who is doing something about it — the OTHER half of §7's primitive
                          NO due_on, due_at or deadline. The statutory date belongs to the subject
                          and is read through it; `target_on` is the team's own target, which is a
                          different claim. One live task per (subject, kind), held by a PARTIAL
                          unique index — partial on the live states so settling frees the subject
```

The rule engine is four classes under `app/Domain/Legal/Rules/`: `RuleExpression` (the closed grammar
— seven operators, six comparisons, no arithmetic, depth and size capped), `RuleInputs` (six types; a
PHP float is refused for every one), `RuleEvaluator` + `RuleVerdict` (Kleene's three-valued logic, a
full trace, units checked and never converted) and `RuleOutcome` (a closed field table per rule kind).
`docs/v4/RULE_ENGINE_AND_SOURCE_VERSIONING.md` is the full account.

The obligation engine is four classes under `app/Domain/Legal/Obligations/`: `FactEvidence` (recorded
facts → evidence a rule may read, with a **named reason for every gap** and no zero ever standing in
for an absence), `ObligationPeriod` (a frequency → a period key a person recognises, and `null` where
it cannot place one), `ObligationRegistry` (**the only writer** — a filed obligation is frozen, the
status is the engine's only while the lifecycle is `draft`, and an unchanged obligation is not written
at all) and `ObligationEngine` (the walk: jurisdictions and their ancestors → real packs active and in
force → rule versions active and in force → evaluate → write idempotently). `premier:evaluate-obligations`
queues one `EvaluateLegalObligations` per entity, daily at 03:20.

Scope is `LegalEntityContext` + `LegalEntityScope`: one NOT NULL predicate, fails closed to
`whereRaw('1 = 0')`, no nullable variant (and an architecture test that fails the build if one
appears). `ResolveLegalEntityContext` runs after `ResolveCompanyContext` and before
`SubstituteBindings`. `LegalEntityContext` lives in `Domain\Access` beside `CompanyContext`, not in
`Domain\Legal` — it is an access context, and leaving it in `Legal` made the shared approvals module
depend on one of its own callers.

`approvals` is the one table with nullable scope columns, and `scope_kind` plus two CHECK
constraints are what keep it closed: the kind says which column carries the scope, the database
guarantees that column is present whenever the kind names it, and `ApprovalScope` branches on the
kind instead of coalescing a null. `docs/v4/ISOLATION_AND_PERMISSIONS.md` §3 explains it in full.

One pre-existing system V4 had to extend rather than copy: `ConnectionRetention`, which enumerates
every table keyed by `odoo_connection_id` so that removing an Odoo account is a decision with
accurate numbers rather than a cascade. `legal_entity_companies` is keyed by one, so it is now a
fourth list there — `LEGAL_IDENTITY_TABLES` — reported under its own heading and refused with its
own message, because what is lost is specific: the legal entity survives, but its route to that
account's books does not. **If you add a table carrying `odoo_connection_id`, name it in one of
those four lists or the architecture test fails the build.**

`JurisdictionRetention` is the same idea for the other direction, added in M1c: every table keyed by
`jurisdictions.id` or `legal_authorities.id`, in four named lists, compared against
`information_schema` by `JurisdictionRetentionTest`. **If you add a column referencing either, name
its table in one of those lists or the build fails.** The one it exists for is quiet:
`approvals.jurisdiction_id` is ON DELETE SET NULL, so an unguarded delete leaves a record of an
authorisation that can no longer say which jurisdiction it was granted for — and nothing errors.

## The exact next step

**Not a V4 milestone. §13 of `IMPLEMENTATION_TRACKER.md` — the two production issues the owner
reported during V4.** Read §13 before anything else; it records what was reported and explicitly
records that nothing has been investigated. The order is the owner's:

**P1, first — invoice lines and quantity accuracy.** An invoice renders three lines per product, two
positive and one negative, one positive cancelled exactly by the negative; money reconciles,
quantities are counted three times. Produce a reproducible failing case from **synthetic** fixtures
before touching any code, then find the first stage that goes wrong — adapter, sync, mapper, schema,
aggregation, API, or presentation only. §13 lists the owner's hypotheses; they exist to be refuted.
Do not assume the defect reaches the analytics engine until you have shown that it does. Do not
assume an `account.move.line` with a `product_id` is a sale, or that a negative line is a return.

**P2, second — owner-managed authorization of Odoo hosts.** Adding an account fails on an allowlist
that has no administrative interface. **Read §13's "What the code actually says" before starting**:
the investigation's first question is already answered. There are two host checks by design —
`HostGuard` (may this server reach this address at all: HTTPS, port, allowlist, resolved address,
re-resolved per request) and `HostApprovals` (was this host approved for *this account*: database,
per connection, approve/revoke/audit, checked on every request). **The second is already built**,
from V3 §12, with routes and a page. The first reads `ODOO_ALLOWED_HOSTS` and nothing else, and has
no interface — deliberately, as its own docblock says: "two keys for one door", with the first
assumed to be a deployment decision. On a hosted installation the owner cannot turn that key, so the
door never opens.

The fix is a second, database-backed source for key one, **unioned with** the environment variable
and never replacing it, with the permission restriction, password reconfirmation, audit and
revocation that `approveHost` / `revokeHost` already demonstrate — reuse that pattern, do not build
a second one beside it. **Never disable the allowlist or weaken SSRF protection to make this work**,
and never auto-authorize a user-supplied URL. Constraints in full are in §13.

**Nothing from the owner's reports may be committed** — not the customer, the invoice number, the
Odoo host, the database name, the prices or the quantities. The repository is public and fixtures
are synthetic. This container has no live Odoo connection, so anything needing one is an
owner-gated verification and is recorded as such, never guessed.

**V4 resumes after both, at M3b step 5b/5c:** the Flutter half of §35 — the navigation entry and the
Control Tower screen on both handsets. The web half is done; its decisions are in §8 of the tracker
and its three expensive lessons are traps 25 and 26 below plus the `state` rule. §35 requires Arabic
RTL and English LTR, light and dark, on web and on both handsets — all four renderings, not three.

**§3's migration is done and is navigation only.** The four tax API routes keep their paths and
their own gates permanently: §3 says reuse them and in the same paragraph forbids duplicated tax
modules, and a second URL onto one controller method is such a duplicate.
`LegalBoundaryTest::OUTSIDE_THE_CENTRE` is therefore **not a list to empty** — an earlier comment in
that file said it was, and that was wrong. It is four routes with a standing reason, and
`the_migrated_tax_routes_keep_their_own_gate` pins their exact middleware so the migration cannot
become a widening.

The Control Tower's figures are the screen's content and are already shaped for it: **every figure
answers `state`, and a renderer that prints `value` without branching on `state` will print an empty
string where this platform means "not measured".** `Metric` is the contract. The two sentences §4
requires on the screen itself — `legal.tower_no_coverage_is_not_compliance` and
`legal.tower_score_publishes_its_denominator` — are in `lang/{en,ar}/legal.php` and come back in the
route's `meta`, composed per request locale, which is why a frozen screenshot fixture needs one file
per language.

**What the rest of M3b must not do**, from §§2, 7, 9 and 29: present an AI reading as a verified legal
fact; show a jurisdiction with no pack as compliant; let anything but a person acting on evidence set
a status to `compliant` — `ObligationRegistry::markCompliant()` is the only path and it states its
three conditions with reasons; file, submit or send anything to an authority; build a legal-only
workflow engine beside the shared one; or print a figure's `value` without reading its `state`.

### What M3b's surface settled, so you do not re-litigate it

- **The scope is the model's; a refusal is a 404.** No controller filters by entity. `show`,
  `recordEvidence` and `close` cannot distinguish "gone" from "not yours", which §29 requires.
- **Three axes, three fields, never a dash.** `applicability`, `compliance_status` and
  `lifecycle_state` are always a word. Flattening `unknown` to an empty cell is the conversion §9
  forbids, made where no engine test would see it.
- **`no_due_date_because` is a field.** The reason a filing has no date travels beside the empty date.
- **`overdue` is computed on read, never stored.** The calendar turns over; the row does not change.
- **No endpoint sets a status alone.** Evidence and the move to compliant are one request.
- **`markCompliant()` mirrors the CHECK, not more.** A manual obligation has no rule version and its
  provenance stands in place of one — requiring a version made the API stricter than the database and
  left every hand-recorded obligation permanently non-compliant.

### What M3b's deadlines settled, so you do not re-litigate them

- **A filing names the rule that dates it.** `dated_by`, an optional field on the filing
  requirement's reviewed outcome, holding the key of a `due_date` rule in the same pack. Do not
  replace this with a runtime naming convention: a mis-linked deadline renders as a confident
  statutory date and nothing on screen looks wrong.
- **The rule is pinned, the version is not.** The engine takes whichever version of the named rule is
  active and in force on the day it runs. Pinning the version would force a new approval of every
  filing requirement each time an authority moved a date.
- **A rule key is a *dotted* identifier**, defined once in `RuleOutcome::KEY_SHAPE` and used by
  `LegalRuleRegistry`. A single word is refused on shape before anything looks for it. Do not add a
  second copy of that regex.
- **The dating rule is evaluated, not read.** Only `yes` yields a date; `no` and `unknown` are
  recorded as the reason there is none.
- **Six anchors resolve, three do not.** `event_date`, `notice_date` and `invoice_date` need a record
  of an event no table holds, and are refused by name. A test pins that division.
- **The offset order is month, day, months, days** — fixed and tested. Months clamp rather than roll
  over.
- **No weekend or holiday shift, ever, and `due_basis` says so.** A jurisdiction that moves a deadline
  off a non-working day states that in its own reviewed rule.
- **No zone in the chain means no date**, never UTC.
- **`due_rule_version_id` is a foreign key with a CHECK behind it.** A date that names no rule version
  is refused by PostgreSQL, not merely by the code.

### What M3a settled, so you do not re-litigate it

- **Three axes, never derived from one another.** `applicability` is what the law says,
  `compliance_status` is what is true of the work, `lifecycle_state` is where the work has got to.
  Three CHECKs keep them apart. Do not add a mapping from one to another: `unknown` applicability has
  no corresponding status except "we do not know", and any mapping would have to invent one.
- **The dedupe key begins with the legal entity**, and that order is load-bearing. A key beginning
  with the rule would have made one entity's obligation overwrite another's, by way of the unique
  index.
- **`trigger_key` is NOT NULL, default `''`.** A nullable column in a unique index makes every row
  distinct in PostgreSQL. Do not make it nullable to express "no trigger".
- **Only three rule kinds create an obligation**: `filing_requirement`, `record_keeping`,
  `registration_threshold`. A rate, penalty, exemption, due date or bare applicability describes the
  law, not a duty. Nobody is non-compliant with a rate.
- **Nothing derived is ever `compliant`.** `statusFor()` answers `pending` for yes, `not_applicable`
  for no, `unknown` for unknown. A machine finding that a duty applies has established that it is
  owed, never that it was discharged.
- **A filed obligation is frozen** — submitted, accepted, rejected, remedied, closed. The engine
  reports `left_as_filed` and touches nothing. §9's "preserve obligations already filed under
  historical versions" is one careless `UPDATE` away from being false.
- **A gap is never a zero.** `FactEvidence` returns only what it could answer, plus a named reason for
  each input it could not. Do not "helpfully" default an input.
- **`ai_proposed` facts cannot answer a rule.** The `authoritative()` scope is the gate. A proposal a
  person verifies becomes `verified` and is then read normally.
- **A multi-row fact kind answers a scalar only when exactly one row is in force.** Otherwise it is a
  gap. Picking the newest reads as the entity's position and is not one.
- **A fiscal year with no `fiscal_period` fact is declined, not assumed to start in January.**
- **The scope is lifted at `ObligationEngine::evaluateEntity`, `EvaluateLegalObligations::handle` and
  `EvaluateObligations::handle`, and nowhere else.** All three are listed in
  `LegalEntityScopeOptOutTest`'s second allowlist with a kind the test can check. If you add a
  `runUnscoped` caller, list it or the build fails.
- **`FactEvidence` never lifts the scope itself**, so a simulator reaching it from a controller sees
  only what the requester may see.

### What M2c settled, so you do not re-litigate it

- **`SourceFetcher` is the only thing that may reach a source URL.** It issues GET, has no method
  parameter, and a test asserts the signature takes one argument. If you need to read a legal source
  over the network, call it; do not write a second path.
- **Two authorisations, and both are required.** `legal_sources.fetch_allowed` is the reviewer's;
  `premier.legal.fetch.allowed_hosts` is the operator's, and it is **empty by default** — a fresh
  installation reaches nothing. A source's URL is a claim about where a law lives, never a permission.
- **The allowlist is matched against the stored `fetch_host`, not the URL as given.** A URL edited
  after permission was granted is refused `host_moved`, even when the new host is also allowed.
- **Redirects are followed by hand with every check re-run per hop.** Do not set `allow_redirects` to
  true to "simplify" it: an allowlist is worthless if the first hop can hand the fetcher anywhere.
- **`changed` on `legal_source_checks` is a NULLABLE boolean and must stay one.** NULL is "this check
  could not answer" — nothing was fetched, or there is no accepted version to compare against. §1
  forbids turning an unknown into a no, and `legal_source_checks_change_is_answerable` refuses the
  row if you try. Read `change_was_answered` before `changed`, in the API and in code.
- **The monitor accepts nothing and has no `User`.** A difference is a candidate amendment that lands
  in the queue. Acceptance is `legal.approve_rules` plus an approval plus re-authentication, through
  `versions.accept`, and already works.
- **A revoked `fetch_allowed` records nothing**, not a refusal: writing one would march the source
  toward `unreachable`, which is a claim about an authority's site caused by a decision taken here.
- **`recheck_hours` is the cadence; `staleness_days` is the reviewer's window.** They are two settings
  on purpose. Do not derive one from the other.
- **The scan's ORDER BY is as load-bearing as its LIMIT.** Never-checked first, then longest
  unchecked, so a registry larger than `batch_size` rotates rather than half of it never being seen.
- **`FetchOutcome::REASONS` is closed, in PHP and in a CHECK constraint.** Adding a reason means
  adding it in both places and a migration; `refused()` throws on an unknown one.

### What M2b settled, so you do not re-litigate it

- **Coverage is derived, and there are exactly two writers.** The `unknown` a new jurisdiction is born
  with, and `CountryPackRegistry::refreshCoverage()`. `CoverageIsDerivedTest` fails the build on a
  third. This matters more than it looks: `Jurisdiction` is `$guarded = ['id']`, so mass assignment
  *can* reach the field and nothing in the model or the schema stops it. If you add a line that
  assigns `coverage_status`, that test will tell you — and the answer is almost always to route the
  change through `refreshCoverage()` instead.
- **`reviewed` counts as coverage, before anything is published.** Not a bug. It says somebody has
  researched and reviewed this country's law, which is true and different from both "unknown" and "in
  force". What is not in force is reported separately, by `is_active` on the version. A test asserts
  the whole progression, so changing this breaks it loudly.
- **Publication and activation are each two requests, and must stay two.** The approval has to be
  bound to a digest of what exists *before* it is granted; a single endpoint leaves nothing for it to
  have been granted against. Collapsing them would make "changes invalidate approval" a claim rather
  than a mechanism.
- **A simulation is offered on drafts, costs `legal.view`, and writes nothing.** Seeing what a rule
  would answer before it is law is the point of writing it down. The verdict is returned beside the
  version's own `status` and `is_active` precisely so a draft's answer cannot be read as a
  determination.
- **`unknown` is returned as `unknown`, with the evidence it lacked named.** Never as `no`. Evidence
  in the wrong unit is reported as *refused* rather than compared, for the same reason. If you ever
  find yourself mapping `unknown` to `false` at any layer, stop.
- **Nothing derives evidence yet.** `RuleInputs` declares `fact`, `derived` and `supplied`; only
  `supplied` has a path. A rule declaring a derived input can be written, reviewed and activated, and
  every simulation of it answers `unknown` with that input named missing. That is honest, and it means
  no rule is yet answered from the business's own figures. The derivation layer is M3/M4 work.
- **The 201 lives in the method the route names.** `OpenApiResponseContractTest` reads the controller
  method a route points at, so a status returned by a shared private helper is invisible to it. Two
  methods were restructured for this; do not re-collapse them.
- **Every new route needs a description in `GenerateOpenApi::DESCRIPTIONS`.** `premier:openapi` exits
  non-zero without one and `OpenApiDocumentTest` fails on that exit code — which is how the 24 new
  routes were caught. `--check` alone will *not* tell you: it compares the committed file and passes.

### What M2a settled, so you do not re-litigate it

- **A rule is a tree, never a string anybody runs.** §6 forbids eval, SQL and model-generated
  scripts. If a shape you need does not fit the grammar, grow the grammar in a commit a reviewer
  reads — do not add a free-text field beside it.
- **There is no arithmetic in the grammar, on purpose.** A computed threshold belongs in the typed
  input that supplies it. Putting it in the rule makes the rule the place where a number is invented.
- **`unknown` is a real answer and it propagates.** `all` can answer no and `any` can answer yes with
  evidence missing; neither answers the determinate way round while anything it reads is unknown.
  `RuleVerdict::isUnknown()` exists because `! isYes()` is how §9 gets broken. Replacing the Kleene
  branch with boolean logic fails six tests — that was checked, not assumed.
- **A unit mismatch is refused, never converted.** Conversion needs a rate, and a threshold decided by
  an unstated rate is a figure the engine invented. This is also why `Legal` does not import `Money`.
- **A float is refused everywhere, for every type.** Not rounded, not coerced.
- **A synthetic pack cannot become a real one.** `test_only` is part of the pack's identity, and the
  citation trigger exempts synthetic packs because a fixture has no official text to cite.
- **An `ai_proposed` rule version cannot be activated**, by CHECK constraint. The provenance must be
  rewritten to `human` by whoever takes responsibility. A `confidence` score is refused on anything
  that is not a proposal.
- **An active rule version is frozen** by trigger — expression, inputs, outcome, dates, digest,
  provenance and review. Status and `superseded_by_id` stay writable, because a version is superseded
  after the fact by definition. The way to change an active rule is to supersede it.

### What M1d found, and the lesson it carries

M1d was meant to build two things this file had listed since M1a. One of them **already existed**: the
route-level gate on sensitive fact values has required `legal.view_sensitive_parties` since M1a, and
`LegalEntityApiTest` already proved it through the endpoint. The note saying otherwise had been copied
forward for three milestones.

Checking it rather than building to it is what found a real disclosure: `presentFact()` masked `value`
and published **`source_note`** — free text a person types beside the fact, and the natural thing to
type beside a shareholding is whose it is. A reader without the permission got the protected name one
field below a visibly bulleted value. Fixed, with `source_note_masked` published so a screen can tell
"no note" from "a note you may not read".

**The lesson, and it applies to every remaining milestone: verify a claim in this file before you act
on it, including a claim that something is missing.** Three stale claims have now been found in one
session — this one, `LegalEntityScoped`'s "the list starts at zero", and two `Jurisdiction` docblock
references to tests that never existed. A note that says work remains is as capable of being wrong as
one that says it is done, and the second kind at least gets checked.

**Masking is per field and the field list is the control.** `presentFact()` masks `value` and
`source_note`; everything else it returns is metadata about the record, not the fact. If you add a
field to that payload, decide explicitly which side of the line it is on — nothing decides for you.

### What M1c left for M2 to build, deliberately

- **The registry is empty.** Not one jurisdiction row exists, in any environment, and there is no
  seeder. That is correct and should stay correct until M2: a seeder written now would be this
  platform asserting facts about countries nobody has researched. M1c built the thing that lets M2
  fill it honestly, plus the refusals that stop a half-filled row becoming a fabricated deadline — a
  fiscal year start is both halves or neither, a timezone exists or the row is refused.
- **`coverage_status` is unwritable through the API**, by design, and naming it is a 422 with its own
  message rather than a silent drop. M2's published pack is the only thing that may move it. Do not
  add a route that sets it by hand, however convenient a backfill would be.
- **`jurisdictions.name_ar` is nullable in the schema and required by the registry.** Safe only while
  no row predates the registry. If M2 adds an import or a seeder, backfill before making it NOT NULL.
- **A jurisdiction's `currency_code` is checked for shape, never membership in `currencies`.** §6 names
  Syria and Iraq as research targets and a membership rule would make them unrecordable. That is only
  safe while the field stays a label: when a statutory amount is computed in a jurisdiction's
  currency, check membership **there**, with `Currency::codeRules()`. `ModuleBoundaryTest` and
  `JurisdictionApiTest::the_legal_http_layer_never_turns_a_jurisdiction_currency_into_a_money_figure`
  hold the boundary meanwhile.

### What M1b left for M2, and what is still open after M2c

- ~~Nothing fetches anything~~ — **built in M2c.** `SourceFetcher` is the only path to a source URL.
  Do not reach for `file_get_contents`, `curl_exec` or `Http::get()` on one from anywhere else.
- ~~Nothing monitors anything~~ — **built in M2c.** `premier:check-legal-sources` runs hourly and
  `CheckLegalSource` records through `SourceRegistry::recordFetch()`.
- **Semantic diff is still not built**, and is the one piece of §8 that M2 does not deliver. The
  normalised-hash half of the change detection is built and tested; the semantic half is not. A
  reviewer told "this differs" can see *that* it differs and not *how* — the fetched text is never
  stored, only its digests. Whoever builds it: a diff is a reading of two texts, so it explains a
  difference and never decides one away.
- `hasMeaningfullyChanged()` returns **`null`** where nothing is in force, and `legal_source_checks`
  carries the same three-valued answer in `changed`. Keep both apart from `false`: "never read" and
  "unchanged" are different answers, and the database now refuses the collapse.

## Thirty-four traps this codebase has already caught

Worth knowing before you write the next test, because each one lets a suite pass while the code is
broken:

1. **`Reauthentication::isFresh(null)` is `true`.** A request with no Sanctum token has nothing to be
   stale, so a `reauth` test written with `actingAs()` passes without proving anything. Use a real
   bearer token with `reauth_confirmed_at` set or deliberately unset, and call `forgetGuards()`
   between two tokens in one test — Sanctum's guard caches the first user it resolves.
2. **An eager load that names a missing column only fails on rows that have the relation.**
   `LegalSourceController` loaded `authority:...,country_code`, which `legal_authorities` does not
   have; every fixture left `authority_id` null, so Laravel skipped the query and the suite was
   green while the endpoint would have 500'd in production. `EagerLoadColumnTest` catches it — do
   not disable it, and give each relation at least one fixture that actually populates it.
3. **`forceFill` with a value a row already holds sends no UPDATE.** A trigger or constraint test
   written that way asserts nothing. Make the patch a real change.
4. **A partial eager load that omits a column a *walk* needs 500s on the second hop.** Distinct from
   trap 2: the column exists on the table, it just was not selected. `JurisdictionController::show()`
   loaded `parent:id,code,...` and then walked `lineage()` up the chain; reading the grandparent needs
   `parent_id` on that partial model, and Laravel raises `MissingAttributeException`. Every M1b fixture
   was one level deep, so nothing caught it until a test built three. **If a relation is walked rather
   than read, select its own foreign key**, and give the test a hierarchy deeper than two.
5. **A `static` cache in a test survives `RefreshDatabase`.** PHPUnit keeps one process for the class
   while the tables are emptied between tests, so a cached fixture user outlives its own row and every
   `created_by` after the first test is a foreign key to nothing. Use an instance property.
6. **A correct masking test proves the field it names and nothing beside it.** `LegalEntityApiTest`
   asserted the protected name was absent from the shareholder's `value`, and it was — while
   `source_note`, two fields down, carried the same name in prose. A payload is masked field by field,
   so when you add one to a response that has a masked field, say which side of the line it is on.

7. **A savepoint rolls back the fixtures created inside it, too.** The `refused()` helper below
   rolls back to a savepoint, so an `approvals` row created *inside* the closure is gone afterwards —
   and the next statement referencing it fails on a foreign key that looks unrelated. Create the row
   the later assertions need **before** the refused attempt.
8. **The layer you are testing may not be the layer that refuses.** `CountryPackSchemaTest` set out to
   prove that a citation's foreign key will not let go of the text it cites — and M1b's
   `premier_legal_source_version_is_undeletable` got there first, because an accepted version cannot be
   deleted at all. The test now asserts both, the foreign key on a draft text that M1b *would* have let
   go. If you assert a constraint name, check which guard actually fired.

And one of plumbing: `RefreshDatabase` wraps each test in a transaction, and PostgreSQL aborts the
whole transaction at the first refused statement, so a test checking several refusals gets
`SQLSTATE[25P02]` for every one after the first. `SourceRegistryTest::refused()` wraps each attempt
in a nested transaction — a savepoint — and rolls back to it.

And one of PHP: **`*/` inside a docblock ends it.** Writing a path like `lang/*/legal.php` in a comment
closes the comment mid-sentence, and the file may still parse — `php -l` passed on one that had done
exactly that, because what followed happened to be valid PHP. `pint --test` reported it as a parse
error. Write out both paths instead.

9. **`premier:openapi --check` passes while `premier:openapi` fails.** `--check` compares the
   committed document to a freshly generated one; a route with no entry in
   `GenerateOpenApi::DESCRIPTIONS` still generates, so `--check` reports "up to date" and the
   *generate* path exits 1. The failure surfaces as `OpenApiDocumentTest` at the line asserting that
   exit code, which reads like an unrelated document problem. If you add a route, add its
   description, and run `php artisan premier:openapi --output=/tmp/x.json` to see the complaint.

10. **A status returned from a shared private helper is invisible to the contract test.**
    `OpenApiResponseContractTest` statically reads the controller method a route points at. Two
    methods here delegated their `201` to a common `writeVersion()`, so the scan found no literal,
    the document declared `200`, and nothing complained until the status was declared by hand. Keep
    the response — and its status — in the method the route names.

11. **`Http::fake()` merges its stubs instead of replacing them, and the first match wins.** Calling
    it again in a loop with the same `'*'` key adds a second stub that never matches, so every
    iteration asserts the first one. One such loop here failed loudly (asserting 404 is 410) and
    another **passed while testing one branch twice and the other never** — a false pass that reads
    as two cases. Register one `Http::fake([...])` with a path per case, or vary the URL. `fake()`
    does reset `recorded`, so `assertNothingSent()` after a later call only sees requests since it.

12. **A branch re-evaluated after the thing it depends on was just reset is dead code wearing the
    clothes of a safety net.** `recordCheck()` re-checked `isStale()` only after a *successful* check,
    where `last_succeeded_at` has just been set to `now()` — so the branch could never fire, and the
    live case (a source that fails while its window elapses) read `healthy` up to its third failure.
    It looked like belt and braces in review and passed every test, because no test asked for the
    state in the case it did not cover. When a guard reads a value its own caller just wrote, work out
    which value it actually sees.

13. **PostgreSQL's `jsonb` does not preserve key order, so comparing two encodings of "the same"
    structure reports a difference every time.** `ObligationRegistry` compared a stored
    `applicability_reason` with a freshly derived one by `json_encode`; the stored copy came back with
    its keys sorted, so the comparison never matched, every nightly run reported a refresh, and
    `updated_at` and `determined_at` stopped meaning anything. M3's "scheduled evaluations are
    idempotent" would have been false in the one way nobody notices, because the data was right and
    only the write was spurious. Canonicalise both sides first — recursively, with `ksort` so a list
    keeps the order it was built in. If you need to know *which* column a comparison thinks changed,
    print it from inside the loop; guessing costs more than the two minutes of instrumentation.

14. **`LegalEntity::live()` filters on status and says nothing about kind.** Not dissolved, not an
    unfinished draft — that is all it means. A *planned* entity whose status is `active` passes it, so
    `live()` alone will queue work for a company nobody has formed. Use `registered()` **and**
    `live()`, and read a scope before trusting its name. (`scopeRegistered` and `scopePlanned` sit
    directly above `scopeLive` in the model, which is how the wrong assumption survived writing the
    docblock that stated it.)

15. **Pint's `fully_qualified_strict_types` turns a resolvable docblock reference into a `use`
    statement — including a test class.** Writing `{@see \Tests\Architecture\...}` in
    `app/Domain/Access/LegalEntityContext.php` made pint import a test into production code. `pint
    --test` then passed, because the file was correctly formatted; nothing in the suite objected
    either. Read the formatter's diff when it touches a file you did not expect, and name a test in
    backticks rather than with `{@see}`.

16. **A refusal helper that calls `self::fail()` inside its own `try` can never fail.** PHPUnit's
    failure is a `Throwable`, so a `catch (\Throwable $e)` catches it, and the usual next line —
    asserting that `$e->getMessage()` contains the constraint's name — is satisfied by the fail
    message itself, which names the constraint. Both of `DeadlineResolverTest`'s database-refusal
    tests passed with the constraint dropped. Record the message, roll back in a `finally`, and raise
    the failure *after* the catch. The same shape is worth checking anywhere a test asserts that
    something was rejected.

17. **Editing a migration proves nothing about a test run.** `RefreshDatabase` reuses the schema it
    already migrated, so commenting out a constraint and re-running the suite is not a negative check
    — it is a no-op that reads as a passing guard. To prove a test rests on a database constraint,
    drop the constraint inside the test's own transaction, where `RefreshDatabase` will roll it back.

18. **An API guard stricter than the database constraint it protects is a bug that reads as
    caution.** `ObligationRegistry::markCompliant()` required `determined_rule_version_id`, which a
    manual obligation does not have by definition —
    `legal_obligations_compliant_rests_on_a_rule` accepts a manual origin and its stated provenance
    instead. The effect was that a hand-recorded obligation could never be marked compliant, and the
    code looked more careful than the schema while being wrong. When you add a check in PHP that a
    CHECK constraint already makes, read the constraint and match it rather than guessing at it.

**19. A scope context nobody resolved is scoped to *nothing*, not unscoped.** `CompanyContext::$unscoped`
starts `false`, so `isUnscoped()` is false in a fresh test and in any queue worker, and
`TaskScope`/`ApprovalScope` therefore filter everything but the global rows. The consequence in tests
is worse than the consequence in production: a bare `Model::query()->count()` answers **zero**, so an
assertion like "no duplicate was created" passes whatever the writer actually did. Count past the
scope deliberately (`withoutGlobalScope(TaskScope::class)`) when the question is "how many rows exist",
and resolve a real reader when the question is "what can this reader see". `TaskBoardTest::taskCount()`
exists for the first and says why. Being unscoped is something a caller *asks* for, with
`runUnscoped`, and the asking is the audit trail.

**20. A relation read through a scoped model answers null for a caller who cannot reach it — which is
not the same as absent.** `Task::statutoryDueOn()` reads the date through `subject`, and
`LegalEntityScope` fails closed, so a queue worker gets null for a task whose obligation falls due next
week. Presented as "no deadline" that is a false clean bill. The fix is not to lift the scope but to
name the absence: `Task::deadlineAbsence()` returns one of four reasons and
`the_subject_is_out_of_this_callers_reach` is one of them. Anywhere a derived value can be absent for
*two different reasons*, say which — §4 forbids a missing figure shown as a settled one, and a date is
a figure.

**21. A negative check that leaves the suite green has two possible meanings, and you have to find out
which.** Removing the `$entityIds !== []` condition from `TaskScope` broke nothing — not because the
tests are weak but because this query builder compiles `whereIn($column, [])` to `0 = 1`, so the branch
matches nothing either way. One command settles it:
`DB::table('tasks')->whereIn('legal_entity_id', [])->toRawSql()`. Do that before recording either
"tested" or "gap", and when it turns out the code was defensive rather than load-bearing, fix the
docblock that claimed otherwise — `ApprovalScope`'s still says the unconditional form would match
*everything*, which is wrong. The same run also found a genuine gap the other way: the first
"idempotency lookup left scoped" check passed because every test had resolved a reader who could see
the task, so the scheduled-run path the lift exists for was never exercised. One check, two different
lessons; neither visible without looking.


**22. `Brick\Math\RoundingMode` is an enum in this version, not a class of constants.**
`RoundingMode::HalfUp` and `RoundingMode::Down`, never `RoundingMode::HALF_UP`. The fatal is
immediate and unmistakable, so this costs minutes rather than hours — but it costs them in every
file that does arithmetic, and `Money` and `MoneySum` are the house convention precisely so most
code never touches it directly.

**23. Permissions are asked with `$user->hasPermission($key)` and never with Laravel's `can()`.**
This codebase registers no gate ability by permission key, so `can()` answers **false for everybody**,
including the owner. A check written that way looks exactly like working authorization: the test
asserting that a reader *without* the permission is refused passes, and so does every test that never
checks the other side. What it actually does is withhold the data from the readers who are entitled to
it. Found in `LegalControlTowerController` by the one test that asserted both sides of the same
permission in a single case. Assert both sides, always.

**24. A negative check written against text that is not in the file proves nothing, and looks like
proof.** Three of step 4's twelve breaks came back green because the replacement matched nothing —
`$user?->hasPermission` where the file says `$request->user()?->hasPermission`, a constant where the
file says `'yes'`, a direct property write where the file uses `forceFill`. A replacement that matches
nothing changes nothing and the suite passes for the most boring possible reason, which is
indistinguishable from "the code is defensive" and from "the tests are weak". **Read the line you mean
to break, from the file, immediately before you break it** — and if a break comes back green, confirm
the file actually changed before you record a single word about what it means.

**25. `UiCard` puts your slot inside `card__body`, so a layout class on the component lays out one
child.** A `class` written on `<UiCard>` lands on its outer `<section>`; the slot content sits one
level deeper. `display: grid` on that section therefore has exactly one child — the body — and
arranges nothing. The symptom is a two-column card that renders as one column with two-thirds of the
hero empty, which reads as a CSS bug anywhere but where it is. Put the layout on a wrapper `<div>`
inside the slot.

**26. Concatenating translated fragments around a figure renders correctly in English and in the
wrong order in Arabic.** A template that writes `{{ t('a') }}` `<span class="num">{{ n }}</span>`
`{{ t('b') }}` lays the fragments out in source order, which is the reading order in LTR and not in
RTL. The fix is one key per sentence with placeholders — `{counted}`, `{total}`, `{n}` — rendered
through `isolateFigures()`, which wraps each figure in U+2066/U+2069 so the bidi algorithm cannot
reorder across it. And the two classes are not interchangeable: **`.num` is for a bare figure** —
tabular plus `direction: ltr; unicode-bidi: isolate` — and **`.figures` is for a sentence that
contains one**, tabular only. Using `.num` on a sentence forces the whole sentence left-to-right.
There are no `--space-*`, `--focus`, `--brand` or `--text-<size>` CSS tokens in this codebase either;
spacing is literal px. Read `resources/css/app.css` before inventing a token name.

**27. `pkill -f "artisan test"` does not stop the test run.** `php artisan test` is a thin wrapper
that execs PHPUnit as a child; killing the parent by that pattern leaves
`vendor/phpunit/phpunit/phpunit` alive, still holding its connections to `premier_dashboard_test`.
The next suite you start then deadlocks against a process you believe you killed, and the failures it
reports are `QueryException` and `DeadlockException` on `DROP TABLE … CASCADE` — which look like a
regression in whatever you most recently touched and are not. It cost two runs here, nine minutes and
ten minutes, before `pgrep -af phpunit` showed the orphan. **Check `pgrep -af "phpunit|artisan"` and
see it empty before starting another suite**, and remember that `php artisan serve`, if you started
one for screenshots, is also still holding a connection.

**28. A query scope whose first condition is an `or` is grouped for you, so a test asserting the
grouping proves nothing.** `scopeCommercialLines()` was written with a top-level `->orWhereNull()`,
which would have leaked past any earlier `where` on the query. A test was written to assert the
parenthesis — and the negative check came back **green**, because Eloquent wraps the whole set of
conditions a scope adds whenever one of them is an `or`. The test was proving Laravel's behaviour,
not the code's. On a **raw** query builder there is no such protection, which is where
`InvoiceItem::commercialLineCondition()` lives and where the grouping genuinely had to be written by
hand. Assert a grouping on the path that has no safety net, and distrust a negative check that passes
when you expected it to fail: it usually means the thing you removed was never load-bearing.

**29. `display_type` is NOT NULL on `account.move.line` from Odoo 16.0 and nullable on
`sale.order.line`.** They are different fields with the same name: the move line's is a required
technical field with thirteen values in Odoo 19, the order line's is an optional presentation marker
with three. So `whereNull` is correct for `sales_order_items` and would be dead weight on
`invoice_items` — except that this mirror's own rows carry null for everything written before the
column existed, and Odoo answers `false` for it before 16.0, which `OdooValue::string()` stores as
null. The rule that follows: **null means "nobody recorded it", never "an ordinary line"**, and a
check that treats the two alike reports a clean bill where it should report an unknown.

**30. A model query in a test's arrange step runs under a closed company scope and touches
nothing.** `CompanyContext::$unscoped` defaults to false, so until something resolves a context —
`actingAs` with a resolved user, or `runUnscoped()` — `CompanyScope` compiles to `1 = 0` and every
Eloquent read and write is scoped to nothing. In a test that means
`AccountingEntryLine::query()->where(...)->delete()` deletes zero rows and reports success, and
`->count()` returns zero whatever the table holds. Both were written in this session: the delete
left the fixture intact and the test failed loudly, which was lucky — the count would have passed,
asserting that a cache was empty when nothing had been looked at. **In a test's arrange and assert
steps, go through `DB::table(...)`**, which has no global scopes, and keep Eloquent for the code
under test. Where a delete is meant to remove a known number of rows, assert the number it removed.

**31. Array unpacking renumbers integer keys, so spreading cURL options pins nothing.** `CURLOPT_*`
are integers. `[...['allow_redirects' => false], ...[CURLOPT_RESOLVE => [...]]]` keeps the string
key and turns `10203` into `0` — a Guzzle option nobody reads, set without an error, with every
test still green. The entry belongs under `'curl' => [...]`, which is where Guzzle takes cURL
options and where `SourceFetcher` already writes the same one. `php -r` it if you are ever unsure;
it takes ten seconds and the alternative is a security control that silently does nothing.

And the larger lesson from the same change: **a control nothing can drive is a control nothing
protects**. `HostGuard`'s whole return value could be deleted without a single test failing,
because every host in this suite is a `.test` name with no A record and the address path could
only be driven by putting a literal in the host position. If a security check depends on a lookup,
inject the lookup — `HostResolver` says exactly this about the Legal fetcher, and the Odoo guard
had to learn it separately.

32. **CI runs `dart format --set-exit-if-changed`, and nothing you run locally tells you.**
    `flutter test` passes on unformatted code and so does `dart analyze`, so a mobile change can be
    verified three ways and still turn the job red. Thirteen files had been unformatted since M3b's
    handset half and the branch's own CI was never read. `cd mobile && dart format .` before you
    claim the mobile suite green — it reflows long string literals onto one line, which is purely
    the formatter's preference and changes nothing.

33. **Declaring an `ext-` requirement in `composer.json` is a change to `infrastructure/Dockerfile`
    too, in two places.** The vendor stage runs `composer install` on the `composer:2` image, which
    carries almost no extensions, so each one has to be named in `--ignore-platform-req` there or
    the image stops building; the runtime stage has to install it for real or the image builds and
    fatals in production. Neither failure is visible from the suite, which runs on a machine that
    has the extension. `ext-bcmath` taught this once and `ext-intl` taught it again — the second
    time the deployment job stayed red for the whole of M1b through M5d, because the job reports
    against the default branch and the work was on a branch.
    `PlatformRequirementsTest::the_production_image_installs_and_unpacks_every_declared_extension`
    is that job's verdict in a second.

34. **A guard that reads source as text cannot tell code from a comment, in either direction.**
    Both halves bit in one afternoon. `PhysicalQuantityFilterTest` asserted a file *mentions*
    `physicalQuantityPredicate`, and a `CustomerProducts` with the predicate's SQL written out by
    hand still passed — because a docblock in that file said the word. And
    `mobile/test/data_quality_test.dart` scrapes every quoted array key out of
    `app/Domain/Quality/Checks` and demanded a name for one that only ever appeared inside a
    docblock *explaining the scrape*. Tokenise and drop comments when the guard is about the code;
    when you are writing prose about a pattern a guard matches, describe it instead of quoting it.

## Rules that are not negotiable

Taken from the owner's handoff. These are not preferences.

- Preserve every V1/V2/V2.1/V3 behaviour. Do not weaken a test to make one pass.
- Strict company and Odoo connection isolation. **Do not consolidate figures across independent
  Odoo connections.** The architecture may be extensible; the calculation stays disabled until the
  owner approves a methodology.
- Never fabricate a legal obligation, a regulation, a deadline, or a financial figure. A country
  present in `jurisdictions` is not a country that is supported — `coverage_status` says which.
- Separate verified legal facts from AI interpretation. An AI proposal carries a confidence; an
  observed fact carries a source. A proposal is never authoritative.
- Require human approval for anything official: legal, tax, financial, external.
- Do not fabricate deployment verification or performance results.
- One unified Legal & Compliance Center in the main navigation. Not two. Not a second tax workspace.
- Do not implement V5 or V6. Design so they can be added without a rebuild.
- Never bypass password re-authentication to make something easier on the handset.

## How to verify you have not broken anything

```bash
cd backend && vendor/bin/pint --test && php artisan test
```

```bash
cd backend && npm test && npm run build
```

There is **no top-level `web/` directory** — the Vue application lives in `backend/resources/js` and
`npm test` there runs `node --test "resources/js/**/*.test.mjs"`. Flutter is at `/opt/flutter/bin`,
so `export PATH=$PATH:/opt/flutter/bin` before `flutter test`.

```bash
cd mobile && dart format --output=none --set-exit-if-changed . && dart analyze && flutter test
```

All three, in that order. `dart format` is the one CI runs that nothing else here implies, and it
is the one that has actually been red: see trap 32.

```bash
cd backend && php artisan premier:openapi --check && php artisan premier:metrics-doc --check && php artisan premier:ai-corpus --check
```

Baselines to beat, not to match: see the newest row of §2 in `IMPLEMENTATION_TRACKER.md`, which
records what was executed before each commit. (Backend: 5,087 at §13's P2 host authorisation and pinning; 5,056 at P1's journal items; 5,048 at its line detail; 5,034 at its data half; 5,018 at M3b step 4; 4,971 at step 3; 4,927 at step 2; 4,906 at step 1; 4,879 at M3a; 4,820 at M2c; 4,776 at
M2b; 4,696 at M2a; 4,544 at M1d; 4,535 at M1c; 4,482 at M1b; 4,379 at M1a. Web 503 and Flutter 1,338
were flat from M1a until P1: web 504 since step 5a, Flutter 1,371 since M3b's handset half.)

The obligation tests need no network and no pack data: `ObligationEngineTest` builds the whole chain
— jurisdiction, pack, pack version, rule, rule version, approvals, an accepted source text — because
nothing shorter produces a rule the engine will read. An active rule version needs a person's
approval and a cited accepted text, and the database enforces both, so there is no shortcut to
fixture one.

The fetcher's tests need **no network**: `HostResolver` is bound to a fake and `Http::fake()` stands
in for the transport. If a run of `SourceFetcherTest` ever makes a real request, something has
replaced the binding — read trap 11 and the resolver's docblock before touching it.

Add `php artisan premier:openapi --output=/tmp/x.json` to that list when you have added a route: see
trap 9 for why `--check` alone will not tell you.

**`pint --test` is not optional and not cosmetic.** It is the only check in this list that caught a
docblock whose `*/` ended it mid-sentence — `php -l` reported that file clean.

**Never run two test processes against `premier_dashboard_test` at once.** `RefreshDatabase` issues
`DROP TABLE … CASCADE`, and a second process — a `--filter` run, or a subagent with a shell —
deadlocks against it and leaves hundreds of unrelated failures that look like a regression. One
suite at a time, and nothing else touching the database while it runs.

## What P2's protocol work changed about running the test suite

Two shared fixtures now write a **verified capability ladder**: `TestCase::readyToSynchronise` and
`OdooSetupGuideTest::readyForCompanies`. An account that is "fully set up" has been probed and
passed, because `capabilities_verified` is a prerequisite of synchronisation — before it was, an
account could reach the end of the setup guide having never discovered a field. A new fixture that
builds a ready account and omits the ladder is blocked by the preflight, which is the guard working.

`Json2OdooProvider` is now **`LiveOdooProvider`**, and its `name()` returns the protocol in use
rather than the constant `'json2'`. Anything comparing a stored `full_import_provider` against it
treats a run over XML-RPC as different provenance from one over JSON-2, which is correct and
deliberate.

`ProtocolAdapterTest` sets `odoo.allowed_hosts` in `setUp()`, not in a fixture.
`HostGuard::fromConfig()` reads the allowlist once, when the container builds the guard, so setting
it after anything has resolved one changes nothing — an hour lost to that is an hour available to
whoever reads this first.

## Two things still owed to the owner

Neither blocks development. Both must stay in the tracker until they are met.

1. Real deployment verification of the updated application image. Needs authorization.
2. The performance benchmark, repeated on the original benchmark hardware. This container is not
   that hardware.

## Three decisions still owed by the owner

1. The cross-Odoo consolidation methodology and its authorization policy.
2. Account recovery for a colleague who loses both their phone and their recovery codes. The
   design constraints are in the tracker, §10. No insecure MFA bypass will be built.
3. Who may read tax settings. The page wants `admin.view` + `admin.manage_settings`, the read API
   wants `finance.view` + `finance.view_tax`. Both predate V4 and the navigation migration carried
   each across unchanged; choosing between them decides who sees tax settings and is not a technical
   call.
