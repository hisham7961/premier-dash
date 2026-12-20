# Resume here

Read this file first. It is short on purpose. The long version is
`docs/v4/IMPLEMENTATION_TRACKER.md`; the scope is `docs/specifications/MASTER_V4.md`.

## The state, in six lines

- **Branch:** `claude/intelligent-wright-6fygyy`. Never work on `main`.
- **Baseline:** `6818316`. The V3 release, merged at the owner's instruction.
- **Milestone:** M1 — shared foundation and legal identity. Identity, the shared approval primitive
  and the versioned source registry are **done and green**; jurisdiction administration and three
  named gaps remain.
- **Not merged, not deployed.** Both need the owner's explicit word.
- **The repository is PUBLIC.** No secrets, no customer data, no production figures.
- **Odoo is read-only.** V4 writes nothing to Odoo, ever.

## What is already built — do not build it again

M1's identity foundation, the shared approval primitive **and** the versioned source registry.
Twelve tables, twelve models, a fail-closed scope for each one that needs it, a request-scoped
context, a middleware, two service classes, a gate, twenty-one API routes, eleven permissions, and
211 tests that pass. The shape of it:

```
legal_entities            the canonical legal identity — NOT a companies row
  ├─ legal_entity_companies      the audited, person-verified link to an Odoo-mirrored company
  ├─ legal_entity_facts          dated facts, legal clock + system clock, with provenance
  ├─ legal_entity_establishments branches, offices, warehouses
  └─ legal_entity_registrations  registrations with an authority

legal_sources                 where law comes from — kind, host, fetch permission, review state
  └─ legal_source_versions    the text, versioned and frozen once accepted; two digests; the
                              legal clock kept apart from the system clock

jurisdictions / legal_authorities   public legal knowledge — deliberately NOT company-scoped
user_legal_entity_access            direct grants, only for entities no company reaches

approvals                 the shared approval record — payload digest, dual control, expiry, single use
  └─ approval_events             every transition, refusals included
```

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

## The exact next step

Build the **jurisdiction and authority administration API** — the Country Builder's own CRUD, at
`legal.manage_jurisdictions`. `jurisdictions` and `legal_authorities` have existed since M1a and
nothing can curate them, so every source registered today leaves `jurisdiction_id` and
`authority_id` null. §6 of the specification is the scope. Four things it must get right:

- A jurisdiction cannot be its own ancestor, and a child's country must match its parent's.
- **`coverage_status` is not settable here.** A country present in the table is not a country that
  is supported; only a published, sourced pack may move that field, and that is M2's.
- Removing a jurisdiction or authority that a source or a registration names is refused with a
  reason, never cascaded.
- It closes a named gap: two entities claiming one registration number in one country are refused by
  `legal_entities_registration_unique` and surface as a 500, because there is no service-level
  check behind the index.

Then, in order:

1. `LegalHttpScopeTest` — the legal twin of `HttpCompanyScopeTest`, with an ALLOWED list of every
   deliberate `withoutLegalEntityScope()` opt-out, so an accidental one fails the build.
2. The route-level gate on sensitive fact values: `LegalFactKey::isSensitive()` and
   `LegalEntityFact::maskedValue()` exist, and nothing yet requires
   `legal.view_sensitive_parties` before a sensitive value is returned.

That finishes M1. **Then M2 may start** — and `legal_sources` / `legal_source_versions` are already
there for it, which is what M2 needs: a country pack with no sourced text behind it is exactly the
fabrication §1 forbids. §8 of the specification (not §9 — an earlier revision of this file cited the
wrong section) lists what a source version carries, and every item of it is a column already.

### What M1b left for M2 to build, deliberately

- **Nothing fetches anything.** `fetch_allowed` is stored and never consulted. M2 builds the
  read-only fetcher behind it: allowlist, SSRF, redirect, size and TLS controls. Do not reach for
  `file_get_contents` on a source URL from anywhere else.
- **Nothing monitors anything.** `SourceRegistry::recordCheck()` is written and tested and has no
  caller, so every source reads `not_monitored`.
- **Semantic diff is not built.** The normalised-hash half of §8's change detection is; the semantic
  half is not. `hasMeaningfullyChanged()` answers whether, never what.
- `hasMeaningfullyChanged()` returns **`null`** where nothing is in force. Keep that apart from
  `false`: "never read" and "unchanged" are different answers.

## Three traps this codebase has already caught, twice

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

And one of plumbing: `RefreshDatabase` wraps each test in a transaction, and PostgreSQL aborts the
whole transaction at the first refused statement, so a test checking several refusals gets
`SQLSTATE[25P02]` for every one after the first. `SourceRegistryTest::refused()` wraps each attempt
in a nested transaction — a savepoint — and rolls back to it.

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

Baselines to beat, not to match, as verified at the M1b commit: **backend 4,482 passed / 2 skipped
/ 0 failed (47,726 assertions, 652s); web 503 passed and built; Flutter 1,338 passed.**
`pint --test` passed and all three `--check` commands reported their documents up to date. (At M1a
the backend figure was 4,379.)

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
