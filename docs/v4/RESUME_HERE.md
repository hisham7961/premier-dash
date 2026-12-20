# Resume here

Read this file first. It is short on purpose. The long version is
`docs/v4/IMPLEMENTATION_TRACKER.md`; the scope is `docs/specifications/MASTER_V4.md`.

## The state, in six lines

- **Branch:** `claude/intelligent-wright-6fygyy`. Never work on `main`.
- **Baseline:** `6818316`. The V3 release, merged at the owner's instruction.
- **Latest verified SHA:** the newest row of §2 in `IMPLEMENTATION_TRACKER.md`, which also says what
  was executed before it. As of M2c that is the fetcher and change monitoring commit.
- **Milestone:** **M1 and M2 are done — M2a, M2b and M2c.** Identity, the shared approval primitive,
  the versioned source registry, the Country Builder's administration, the scope guard, the country
  packs, the declarative rule DSL, the three-valued engine, both pack registries, fifty-six routes,
  coverage derived from the packs, simulation on the wire, and now the read-only fetcher behind
  `fetch_allowed` with the change monitoring that schedules it. **M3 — obligations, the Control
  Tower, and the one legal navigation entry — is next.**
- **Not merged, not deployed.** Both need the owner's explicit word.
- **The repository is PUBLIC.** No secrets, no customer data, no production figures.
- **Odoo is read-only.** V4 writes nothing to Odoo, ever.

## What is already built — do not build it again

All of M1 and all of M2: the identity foundation, the shared approval primitive, the versioned source
registry, the Country Builder's administration, the scope opt-out guard, the country packs with the
rule engine that reads them, the two registries that write the packs, the HTTP surface over them,
coverage derived from what the packs actually hold, and the read-only fetcher with the change
monitoring that schedules it. Eighteen tables, eighteen models, a fail-closed scope for each one that
needs it, a request-scoped context, a middleware, seven service classes, a gate, four rule classes,
three fetch classes, a job, a scheduled command, fifty-six API routes, eleven permissions. The shape
of it:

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

approvals                 the shared approval record — payload digest, dual control, expiry, single use
  └─ approval_events             every transition, refusals included
```

The rule engine is four classes under `app/Domain/Legal/Rules/`: `RuleExpression` (the closed grammar
— seven operators, six comparisons, no arithmetic, depth and size capped), `RuleInputs` (six types; a
PHP float is refused for every one), `RuleEvaluator` + `RuleVerdict` (Kleene's three-valued logic, a
full trace, units checked and never converted) and `RuleOutcome` (a closed field table per rule kind).
`docs/v4/RULE_ENGINE_AND_SOURCE_VERSIONING.md` is the full account.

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

**M3 — obligations, the Control Tower, and the one legal navigation entry.** M2 is finished. Fifty-six
`api.v1.legal.*` routes exist and the centre still has no screen, on either Web or Flutter.

Read §35 of the specification before the first line. It is binding on the navigation: **one legal
main-menu entry, one unified workspace, several internal modules.** Not a second tax area beside the
existing one, and not a legal item per module.

Three things, in the order they unblock each other:

1. **Obligations (§9).** What a legal entity owes, derived from the rules a pack holds and the facts
   the entity has. The three-valued applicability has to survive end to end: an obligation whose
   applicability is `unknown` appears as unknown, never as absent and never as "does not apply". This
   is where `RuleEvaluator`'s verdict stops being a simulation and becomes a statement about a real
   entity — so it is also where `LegalEntityContext` and `ApprovalScope`'s `legal_entity` branch
   finally earn their keep.
2. **The task half of the workflow primitive**, which M1's §7 still owes: assignment, due date,
   progress. Deliberately not built speculatively; it belongs to the obligation tasks and has no other
   caller.
3. **§3's tax migration.** `LegalBoundaryTest::OUTSIDE_THE_CENTRE` names four tax routes with the
   reason each is still outside the centre, and **that list is the work order**: a route inside the
   centre plus a compatibility redirect from the old one, keeping `finance.view_tax` so no existing
   reader silently loses the tax screen. When the list is empty, §3's migration is done.

**What M3 must not do**, from §§2, 7 and 29: present an AI reading as a verified legal fact — the
distinction is already in the schema and has to survive reaching a screen; file, submit or send
anything to an authority — a filing needs a person and an approval; or build a legal-only workflow
engine beside the shared one — `ApprovalGate` is the primitive and `approvals` is the table.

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

## Twelve traps this codebase has already caught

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
cd mobile && flutter test
```

```bash
cd backend && php artisan premier:openapi --check && php artisan premier:metrics-doc --check && php artisan premier:ai-corpus --check
```

Baselines to beat, not to match: see the newest row of §2 in `IMPLEMENTATION_TRACKER.md`, which
records what was executed before each commit. (Backend: 4,820 at M2c; 4,776 at M2b; 4,696 at M2a;
4,544 at M1d; 4,535 at M1c; 4,482 at M1b; 4,379 at M1a. Web 503 and Flutter 1,338 have been flat
since M1a.)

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

## Two things still owed to the owner

Neither blocks development. Both must stay in the tracker until they are met.

1. Real deployment verification of the updated application image. Needs authorization.
2. The performance benchmark, repeated on the original benchmark hardware. This container is not
   that hardware.

## Two decisions still owed by the owner

1. The cross-Odoo consolidation methodology and its authorization policy.
2. Account recovery for a colleague who loses both their phone and their recovery codes. The
   design constraints are in the tracker, §10. No insecure MFA bypass will be built.
