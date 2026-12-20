# Resume here

Read this file first. It is short on purpose. The long version is
`docs/v4/IMPLEMENTATION_TRACKER.md`; the scope is `docs/specifications/MASTER_V4.md`.

## The state, in six lines

- **Branch:** `claude/intelligent-wright-6fygyy`. Never work on `main`.
- **Baseline:** `6818316`. The V3 release, merged at the owner's instruction.
- **Milestone:** M1 — shared foundation and legal identity. Identity and the shared approval
  primitive are **done and green**; sources, jurisdiction administration and three named gaps remain.
- **Not merged, not deployed.** Both need the owner's explicit word.
- **The repository is PUBLIC.** No secrets, no customer data, no production figures.
- **Odoo is read-only.** V4 writes nothing to Odoo, ever.

## What is already built — do not build it again

M1's identity foundation **and** the shared approval primitive. Ten tables, ten models, a
fail-closed scope for each, a request-scoped context, a middleware, a directory service, a gate,
nine API routes, eleven permissions, and 109 tests that pass. The shape of it:

```
legal_entities            the canonical legal identity — NOT a companies row
  ├─ legal_entity_companies      the audited, person-verified link to an Odoo-mirrored company
  ├─ legal_entity_facts          dated facts, legal clock + system clock, with provenance
  ├─ legal_entity_establishments branches, offices, warehouses
  └─ legal_entity_registrations  registrations with an authority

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

Build `legal_sources` and `legal_source_versions` — immutable and content-digested, so a rule can
always name the version of the text it came from. §9 of the specification lists what a version must
carry:

> authority, URL, document identifier, article/section, permitted original text or immutable
> evidence snapshot/reference, original language, translation/interpretation **separately**,
> publication date, effective-from/to, jurisdiction, applicability/exceptions, verification and
> confidence, retrieval time, checksum, reviewer, and historical versions.

Keep the legal-effective clock apart from the system-recorded clock, as `legal_entity_facts`
already does. `ApprovalOperation::SOURCE_ACCEPT` exists for the moment a version is accepted, so
wire into the gate rather than adding a second decision path.

**M2 cannot start without these.** A country pack with no sourced text behind it is exactly the
fabrication §1 forbids.

Then, in order:

1. The jurisdiction and authority administration API. This also closes a named gap: two entities
   claiming one registration number in one country are refused by
   `legal_entities_registration_unique` and surface as a 500, because there is no service-level
   check behind the index.
2. `LegalHttpScopeTest` — the legal twin of `HttpCompanyScopeTest`, with an ALLOWED list of every
   deliberate `withoutLegalEntityScope()` opt-out, so an accidental one fails the build.
3. The route-level gate on sensitive fact values: `LegalFactKey::isSensitive()` and
   `LegalEntityFact::maskedValue()` exist, and nothing yet requires
   `legal.view_sensitive_parties` before a sensitive value is returned.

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
cd web && npm test && npm run build
```

```bash
cd mobile && flutter test
```

```bash
cd backend && php artisan premier:openapi --check && php artisan premier:metrics-doc --check && php artisan premier:ai-corpus --check
```

Baselines to beat, not to match, as verified at the M1a commit: **backend 4,379 passed / 2 skipped
/ 0 failed; web 503 passed; Flutter 1,338 passed.** `pint --test` passed and all three
`--check` commands reported their documents up to date.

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
