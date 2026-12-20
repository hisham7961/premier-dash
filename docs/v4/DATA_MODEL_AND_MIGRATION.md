# V4 data model and migration plan

Required by `docs/specifications/MASTER_V4.md` §34. It covers the tables V4 adds, the ones it
reuses untouched, the constraints that put a rule of the specification into PostgreSQL rather than
into a service, and what a deployment has to do to apply them safely.

It describes what exists **now**, at M1. Tables that later milestones add are named in §7 as
planned, without pretending they are built.

---

## 1. The decision this model turns on

A legal entity is not a row in `companies`.

`companies` is the mirror of Odoo. Its shape says so:

```
odoo_connection_id  NOT NULL  → odoo_connections (FK)
odoo_id             NOT NULL
unique (odoo_connection_id, odoo_id)
```

— from `2026_01_01_000300_create_company_currency_tables.php`, which V3 wrote and V4 does not touch.

§5 of the specification asks for legal entities that Odoo does not hold: **planned** companies that
do not exist yet, and companies whose books live in a spreadsheet, at an accountant's office, or in
a system Premier does not read. Neither can be a row in a mirror.

Relaxing `companies.odoo_connection_id` to nullable was considered and rejected. Four consequences,
each independently sufficient:

1. `CompanyContext::connectionIds()` plucks the connection of every company a reader holds and
   passes the list to a `whereIn`. A null in that list is a silent hole in the second predicate of
   `CompanyScope` — the one V3 added specifically to stop one Odoo account's shared rows reaching
   another.
2. `unique (odoo_connection_id, odoo_id)` stops meaning anything once either column may be null:
   PostgreSQL treats nulls as distinct, so any number of rows could claim the same identity.
3. Every synchronisation path would have to learn the difference between a row it mirrors and a row
   a person typed, and would have to not overwrite the second with the first.
4. A planned entity would be indistinguishable from a real one. `is_active` does not say "this
   company does not exist yet".

So `legal_entities` stands beside `companies`, and `legal_entity_companies` is the audited link
between them. The reasoning is also written into the migration that creates the table, where an
engineer reaching for the shortcut will actually read it.

---

## 2. Tables V4 adds

Ten, in six reversible migrations. `migrate`, `migrate:rollback --step=N` and `migrate` again
were all executed; the rollback and re-application are not assertions.

### 2.1 Public legal knowledge — deliberately not company-scoped

§29 permits it: "Public legal knowledge may be shared without company facts." Neither table holds a
company fact, and scoping them would force every country lookup through a reader's company scope
for no gain.

#### `jurisdictions` — `2026_12_30_091000`

| Column | Notes |
|---|---|
| `parent_id` | self FK; a free zone's parent is an emirate, an emirate's parent is a country |
| `code` | unique, 48 |
| `level` | eleven, closed: `country` \| `federal` \| `state` \| `province` \| `emirate` \| `governorate` \| `region` \| `free_zone` \| `municipality` \| `local` \| `economic_bloc`. `country` and `federal` are **not** synonyms — a US federal obligation and a Wyoming obligation are siblings beneath `US`, not one beneath the other. There is no `other`: a level nobody can name is a level no rule can be written against |
| `country_code` | ISO-3166 alpha-2 |
| `name`, `name_ar` | both required; the centre is bilingual from the schema up |
| `currency_code`, `timezone` | |
| `fiscal_year_start_month`, `fiscal_year_start_day` | nullable where unresearched |
| `coverage_status` | `unknown` by default — see §5 |
| `is_active`, `notes`, `created_by` | |

CHECK constraints: `jurisdictions_level_known`, `jurisdictions_coverage_known`,
`jurisdictions_fiscal_month_real` (1–12), `jurisdictions_fiscal_day_real` (1–31),
`jurisdictions_not_own_parent`.

Four rules of §6 cannot be constraints, because a CHECK compares columns of one row. `JurisdictionRegistry`
(M1c) holds them, and `JurisdictionRegistryTest` holds it to them:

- **A cycle longer than one step.** `jurisdictions_not_own_parent` stops `parent_id = id`; a loop
  across three rows lives across three rows. Left in, every ancestor walk either loops or stops at an
  arbitrary depth.
- **A child's country matches its parent's**, except beneath `economic_bloc`, whose children are
  sovereign states with codes of their own — the one level exempt, and the reason the exemption exists.
- **A fiscal year start is both halves or neither.** `fiscal_day_real` permits the 31st of April and
  the 29th of February; both are refused, because a fiscal year start has to arrive *every* year.
- **`coverage_status` is unwritable through the API.** The column defaults to `unknown` and the CHECK
  lists nine values; nothing in the database says who may move it. Only a published, sourced pack may,
  and until M2 exists nothing may at all.

#### `legal_authorities` — `2026_12_30_091000`

The bodies that issue registrations. `unique (jurisdiction_id, code)`. `kind` is checked against a
closed list (`tax`, `registrar`, `regulator`, `customs`, `labour`, `municipal`, `court`, `other`).

The uniqueness is **per jurisdiction and not global**, deliberately: two countries may each have a body
they call `MOF`, and refusing the second would be this platform deciding what another government may
name its ministry. `jurisdiction_id` is `ON DELETE CASCADE` — the one cascade in the registry — which
is why `JurisdictionRetention` refuses to remove a jurisdiction that holds any authority at all: the
cascade would delete those rows without the `LegalAuthority` `deleting` guard ever running.

#### `legal_sources` — `2026_12_30_095000`

§8's registry: one row per place law comes from.

| Column | Notes |
|---|---|
| `country_code` | NOT NULL, for the reason `legal_entities.country_code` is: a source with no country answers no question |
| `jurisdiction_id`, `authority_id` | both nullable, `nullOnDelete` — a source can be registered before anybody has built out that country's emirates, and a gazette is a publication rather than an authority |
| `kind` | the eight §8 names: `official_website`, `tax_authority`, `ministry`, `official_gazette`, `government_api`, `legal_pdf`, `user_supplied`, `expert_rule` |
| `url`, `fetch_host` | nullable together — an uploaded PDF has no URL. The host is stored rather than parsed on demand, so the allowlist is a column somebody can read instead of a regex somebody has to trust |
| `fetch_allowed` | `default false`, and **never settable from a create or update payload** |
| `original_language` | 2 characters, lowercase |
| `trust_tier` | `official` \| `semi_official` \| `secondary` \| `user_supplied` \| `expert`. §7: an authority publishing its own law is not the same kind of evidence as a consultant's note |
| `text_is_permitted`, `terms_note` | §8's "terms/licensing respect", recorded where the person who read the licence was, not assumed by whoever fetches next |
| `monitoring_state`, `staleness_days`, `last_checked_at`, `last_succeeded_at`, `consecutive_failures`, `last_failure_reason` | §8's "Monitor source outages/staleness". Written by M2's monitor; `not_monitored` is the honest default |
| `review_state`, `reviewed_by`, `reviewed_at`, `review_note` | `proposed` → `accepted` \| `rejected` \| `retired`. Registering is not accepting |
| `created_by` | |

CHECK constraints: `legal_sources_kind_known`, `_trust_tier_known`, `_monitoring_state_known`,
`_review_state_known`, `_fetch_names_a_host` (a permitted fetch must have a host),
`_review_is_attributed`, `_country_is_a_code`, `_language_is_a_code`.

#### `legal_source_versions` — `2026_12_30_095000`

The text itself, versioned. Frozen once accepted — see §2.4's argument about putting a rule in the
database rather than in a service, which applies here with more force because this is the table §30's
"no silent retroactive rewriting" is actually about.

| Column group | Columns |
|---|---|
| Identity | `legal_source_id` (cascade), `version_label`, `document_identifier`, `article_section` |
| The words | `original_text` **or** `evidence_reference` — at least one, never neither |
| The checksums | `content_digest`, `normalised_digest`, both computed in the registry and never accepted from a caller |
| Rendering and opinion, kept apart from the law | `translation` + `translation_language`, `interpretation` |
| The **legal** clock | `published_on`, `effective_from`, `effective_to` |
| The **system** clock | `retrieved_at`, `recorded_at` |
| Scope of application | `applicability_note`, `exceptions_note` |
| Evidence weight | `verification_state` (`unverified` \| `machine_checked` \| `human_verified` \| `disputed`), `confidence` |
| Lifecycle | `status`, `change_kind`, `supersedes_id`, `superseded_by_id`, `approval_id`, `reviewed_by`, `reviewed_at`, `recorded_by`, `source_note` |

CHECK constraints: `legal_source_versions_status_known`, `_change_kind_known`,
`_verification_known`, `_cites_something`, `_translation_names_its_language`,
`_confidence_is_a_reading` (a figure only beside `machine_checked`, and only 0–1), `_period_ordered`,
`_retroactive_is_declared` (effective before publication only as a declared `correction`),
`_digests_are_lowercase_hex`, `_language_is_a_code`, `_not_own_predecessor`,
`_acceptance_is_attributed`.

A partial unique index, `legal_source_versions_one_accepted_per_date ON (legal_source_id,
effective_from) WHERE status = 'accepted'`, and two plpgsql triggers that make the freeze real:
`..._accepted_is_frozen` (BEFORE UPDATE, refuses any change to twenty-six content columns, permits
`status`, `superseded_by_id` and `updated_at`) and `..._accepted_is_undeletable` (BEFORE DELETE,
`WHEN ... AND pg_trigger_depth() = 0`, so a direct delete is refused and the cascade from
`legal_sources` is not). `down()` drops both triggers, both functions and both tables.

### 2.2 Legal identity

#### `legal_entities` — `2026_12_30_092000`

| Column | Notes |
|---|---|
| `kind` | `registered` \| `planned` |
| `status` | `draft` \| `active` \| `dormant` \| `suspended` \| `liquidating` \| `dissolved` |
| `name`, `name_ar`, `short_name` | |
| `country_code` | NOT NULL — an entity with no country has no law |
| `jurisdiction_id` | nullable FK |
| `entity_form` | LLC, FZ-LLC, sole establishment … as text, because the taxonomy is per country and arrives with the country pack |
| `registration_number`, `tax_identification_number` | |
| `formation_date`, `dissolution_date` | |
| `functional_currency`, `tax_residency_country` | |
| `accent_color` | so the centre can colour an entity the way the dashboard colours a company |
| `notes`, `created_by` | |

Constraints that encode a rule rather than a type:

- `legal_entities_planned_is_unregistered` — a planned entity may not carry a registration number.
  A planned company has not registered; a number on one is either a mistake or a real entity
  mislabelled.
- `legal_entities_dissolution_agrees` — `(status = 'dissolved') = (dissolution_date IS NOT NULL)`.
  The status and the date cannot disagree in either direction.
- `legal_entities_dissolved_after_formed`.
- `legal_entities_registration_unique` — a **partial** unique index on
  `(country_code, registration_number) WHERE registration_number IS NOT NULL`. Two entities cannot
  claim the same registration in the same country; any number may have none.

#### `legal_entity_companies` — `2026_12_30_092000`

The audited link. `legal_entity_id`, `company_id`, `odoo_connection_id` (denormalised provenance),
`link_state` ∈ `proposed` | `verified` | `rejected` | `unlinked`, and who proposed, verified or
unlinked it, when, and why.

- `legal_entity_companies_one_live_per_company` — a partial unique index on `(company_id)` where
  `link_state IN ('proposed','verified')`. This is §5's "do not duplicate a real company", in the
  database. One Odoo company belongs to at most one legal entity at a time.
- The reverse is **deliberately unconstrained**: one legal entity may hold companies in two Odoo
  accounts. That is §5's multi-source case — the same legal company keeping two sets of books — and
  a unique index the other way would forbid it.
- `legal_entity_companies_verified_is_attributed`, `..._unlinked_is_attributed` — a verification or
  an unlink names a person and a time, or it has not happened.

#### `user_legal_entity_access` — `2026_12_30_092000`

Direct grants, `unique (user_id, legal_entity_id)`. It exists **only** for entities that no company
can reach — a planned entity, or one whose books are elsewhere. An entity reachable through a
verified company link needs no row here, and should not have one: two grant paths to the same
entity means two places to revoke.

### 2.3 Dated legal facts

#### `legal_entity_facts` — `2026_12_30_093000`

The table that carries §30's "effective-date and recorded-date semantics, explicit provenance".

| Column | Notes |
|---|---|
| `fact_key` | from `LegalFactKey`; see §4 |
| `value` | `jsonb` |
| `provenance` | `observed` \| `asserted` \| `ai_proposed` \| `verified` |
| `confidence` | `decimal(5,4)`, and only on an `ai_proposed` row |
| `effective_from`, `effective_to` | the **legal** clock: when the fact was true in law |
| `recorded_at` | `useCurrent()` — the **system** clock: when Premier learned it |
| `superseded_by_id` | self FK |
| `recorded_by`, `verified_by`, `verified_at`, `source_note` | |

- `legal_entity_facts_confidence_is_a_proposal` — a confidence figure may exist only where
  `provenance = 'ai_proposed'`, and only in [0, 1]. An observed fact has no confidence; it has a
  source. This is the schema half of §1's "distinguish verified legal facts from AI
  interpretations".
- `legal_entity_facts_period_ordered`, `..._verified_is_attributed`, `..._not_own_successor`.
- **Sensitivity is not a column.** It is derived from `fact_key` by `LegalFactKey::isSensitive()`.
  A stored flag drifts per row; a derived one cannot, and an unrecognised key reads as sensitive.

#### `legal_entity_establishments` — `2026_12_30_093000`

Branches, establishments, offices, warehouses, factories, retail outlets, representative offices,
with an optional FK to a `warehouses` row so a legal branch can point at the stock location V3
already mirrors.

#### `legal_entity_registrations` — `2026_12_30_093000`

`jurisdiction_id`, `authority_id`, `kind`, `number`, `status` ∈ `pending` | `active` | `suspended` |
`deregistered` | `expired`, `registered_on`, `effective_from`, `effective_to`,
`filing_period_days`, `notes`. `unique (legal_entity_id, authority_id, kind, number)`.

`filing_period_days` is nullable **on purpose**: where the filing period has not been researched it
is null, not a plausible-looking 30. §1 forbids inventing a deadline, and a default would be one.

### 2.4 Approvals — `2026_12_30_094000`

Shared, in `Domain\Approvals`, not under `Domain\Legal`. §2's reuse table asks for shared
primitives and forbids "a legal-only competing workflow engine"; the legal centre is this table's
first caller, not its owner.

#### `approvals`

§4 requires an approval be "specific to recipient, payload, company, jurisdiction, version, expiry
and operation". Seven bindings, seven columns:

| Binding | Column |
|---|---|
| operation | `operation` |
| payload | `payload` (jsonb) + `payload_digest` (char 64) |
| company | `scope_kind` + `company_id` |
| jurisdiction | `jurisdiction_id` |
| version | `subject_version` |
| recipient | `recipient` |
| expiry | `expires_at` |

Plus `subject_type` / `subject_id`, `status`, the requester and decider with their times and notes,
`decider_qualification`, `consumed_at` / `consumed_by` / `consumption_reference`, and
`idempotency_key`.

- `approvals_company_scope_agrees`, `approvals_entity_scope_agrees` —
  `(scope_kind = 'company') = (company_id IS NOT NULL)`, and the same for the legal entity. These
  two are what make the nullable scope columns safe: the kind says which column carries the scope,
  and the database guarantees the id is there whenever the kind names it. `ApprovalScope` branches
  on the kind and never coalesces a null.
- `approvals_decision_is_attributed` — `(status = 'pending') = (decided_by IS NULL AND decided_at IS NULL)`.
- `approvals_consumption_follows_approval` —
  `consumed_at IS NULL OR (status = 'approved' AND consumed_by IS NOT NULL)`. Nothing is consumed
  before it is approved, and a consumption is attributed. Since `consumed_by` is
  `ON DELETE SET NULL`, a hard delete of that user is **refused** by this CHECK. Deliberate: a row
  saying an authority was spent, by nobody, is worse than a refusal.
- `approvals_digest_is_lowercase_hex` — `payload_digest ~ '^[0-9a-f]{64}$'`.
- `approvals_idempotency_key_unique` — a partial unique index on `(idempotency_key)` where the key
  is not null **and the status is pending**. A retried request finds the row it already raised; once
  the request is decided the key is free again, which is what makes it a request identifier and not
  a lock nobody can release.

##### What each foreign key does when its target is deleted

Not incidental. Two of these were wrong when first written, and the CHECK constraints above are
what made the error visible. Which way each should fail turns on one fact about this codebase:
**`User` is soft-deleted everywhere and nothing in `app/` calls `forceDelete()`, while `Company`,
`OdooConnection` and `LegalEntity` are hard-deleted.** So the company and entity keys fire in real
operation and had to be got right; the actor keys decide what happens the day an erasure path
exists.

| Column | On delete | Why |
|---|---|---|
| `company_id` | **cascade** | `approvals_company_scope_agrees` forbids a `company`-scoped row without a company, so `nullOnDelete` would make deleting the company fail — one stale approval would block a connection purge. An approval for a company that no longer exists authorises an act with nothing left to act on |
| `legal_entity_id` | cascade | Same argument, via `approvals_entity_scope_agrees` |
| `jurisdiction_id` | null | Not a scope column and not in any CHECK. A jurisdiction is public knowledge and is not deleted in the ordinary course; if one is, the approval keeps its meaning |
| `requested_by` | **null** | Cascading here deleted the record of the official act because the person who asked for it left the company. §4 calls this row the one record an official act hangs on; it cannot be keyed to a current employee. `requested_at` stays NOT NULL |
| `decided_by` | null | Same convention as `audit_logs.user_id`. `approvals_decision_is_attributed` still holds: it compares `status` against `decided_by IS NULL AND decided_at IS NULL`, and a nulled `decided_by` beside a set `decided_at` leaves both sides false |
| `consumed_by` | null | …but `approvals_consumption_follows_approval` demands it, so a hard delete of the consumer is **refused**. The loud failure is the intended one |
| `approval_events.approval_id` | cascade | The events are that approval's own history and mean nothing without it. What §29 needs beyond them is in `audit_logs`, which nulls rather than cascading |

#### `approval_events`

Every transition, **including the refusals**. An approval's own columns record the decision that
stands; they cannot record the four attempts to consume it that came after it was spent. §29 asks
for "approval replay" and "repeated external action attempts" to be tested, and a test can only
assert on something that was written down.

Not scoped: it carries no company fact of its own, and every read goes through its parent, which is
scoped.

---

## 3. Tables V4 reuses and does not touch

Named because §30 asks for the actual schema to be inventoried before anything is added, and
because "did not touch" is a claim worth being able to check.

`companies`, `odoo_connections`, `currencies`, `currency_rates`, `currency_rate_days`,
`users`, `roles`, `permissions`, `permission_role`, `permission_user`, `user_company_access`,
`personal_access_tokens`, `audit_logs`, `warehouses`, `products`, `partners`, `invoices`,
`invoice_taxes`, `taxes`, `tax_groups`, `tax_category_assignments`, `company_tax_settings`,
`fiscal_positions`, `accounting_accounts`, `accounting_entries`, `accounting_entry_lines`,
`report_exports`, `report_schedules`, `notifications`, `notification_rules`, `ai_conversations`,
`ai_messages`, `ai_message_sources`.

The one change to an existing table is **row-level, not structural**: eleven rows inserted into
`permissions`. See §6.

---

## 4. Fact keys

Seventeen, declared in `App\Domain\Legal\LegalFactKey`, each with the fields its value requires and
accepts and whether it is sensitive.

| Key | Sensitive |
|---|---|
| `shareholder` | yes |
| `ultimate_beneficial_owner` | yes |
| `director` | yes |
| `bank_account` | yes |
| `accounting_source` | yes |
| `assigned_advisor` | yes |
| `legal_name`, `trade_name`, `registered_address`, `head_office_address`, `activity`, `licence`, `share_capital`, `fiscal_year`, `tax_residency`, `employee_count`, `auditor` | no |

`LegalBoundaryTest::every_fact_key_in_the_codebase_is_declared` fails the build if a key appears
anywhere in the codebase without an entry here, so the catalogue cannot be bypassed by typing a
string.

---

## 5. Coverage is a column, and it starts at `unknown`

`jurisdictions.coverage_status` defaults to `unknown` for every row and stays there until a
researched, sourced, approved country pack sits behind it. §8 of the specification: "No coverage
means unknown, not 100% compliance." §34: "country added does not mean country certified."

**At M1 every jurisdiction row is `unknown`, because there are no jurisdiction rows.** The table
exists; nothing has been seeded into it. Seeding it with real statutory content is M2's work and
needs official sources and qualified review, neither of which this repository can supply.

---

## 6. The permission migration on a live database

`2026_12_30_090000_the_eleven_legal_permissions_on_a_live_database.php` is insert-only. It reads
`Permissions::catalogue()`, inserts the keys the `permissions` table does not yet hold, and
continues `sort_order` from the current maximum.

Its `down()` deliberately does nothing. Dropping a permission row cascades to `permission_role` and
`permission_user`, so an accidental `migrate:rollback` on a live database would silently revoke a
colleague's access and there would be no record of what they had. The pattern is
`2026_12_18_040000`'s, which V3 established for the same reason.

The consequence for a deployment: **rolling back the legal migrations does not remove the eleven
permission rows.** They are inert without the routes, and re-applying is a no-op. If they must go,
they go by hand, deliberately, with the grants noted first.

---

## 7. What later milestones add

Named so the shape is visible, not built. None of these tables exists.

| Milestone | Tables |
|---|---|
| M2 | `country_packs`, `country_pack_versions`, `legal_rules`, `legal_rule_versions`, `rule_activations` — `legal_sources` and `legal_source_versions` were brought forward into M1b and are built (§2.1) |
| M3 | `obligations`, `obligation_instances`, `obligation_tasks`, `obligation_evidence`, `legal_calendar_events` |
| M4 | `tax_computations`, `tax_computation_lines`, `closing_periods`, `closing_checks`, `filings`, `filing_validations`, `filing_submissions` |
| M5 | `governance_records`, `activity_profiles`, `product_market_compliance`, `intercompany_records` |
| M6 | `legal_risks`, `legal_cases`, `penalty_estimates`, `legal_scenarios` |
| M7 | `legal_documents` (or an extension of the existing file engine), `document_extractions`, `advisor_grants`, `data_room_shares`, `correspondence` |
| M8 | `legal_memory`, `legal_benchmark_cases`, `guardrail_policies`, `policy_overrides` |

Each is to be designed under the same rules as the tables above: scope column NOT NULL and the
scope fails closed, a CHECK for every closed vocabulary, effective-date and recorded-date kept
apart, and provenance explicit.

---

## 8. Applying this on a live database

What a deployment does, in order. Nothing here has been run against production — §35 and the
owner's handoff both forbid it without authorization — so this is the instruction, not a record.

1. **Back up.** `pg_dump` of the whole database, verified restorable into a scratch database before
   anything is applied. The legal migrations create tables and insert permission rows; they do not
   alter or drop an existing column, so the risk is low and the backup is still not optional.
2. **Apply.** `php artisan migrate --force`. Five migrations, in the order
   `090000` → `094000`. The permission insert is first, so the catalogue is populated before any
   route can reference a key.
3. **Verify.** `php artisan migrate:status` shows all five as ran; `\dt legal*` and `\dt approval*`
   show eight tables; `SELECT count(*) FROM permissions WHERE key LIKE 'legal.%'` returns 11.
4. **Restart workers.** `php artisan horizon:terminate` — the supervisor restarts them with the new
   code. No V4 job exists yet, so nothing is queued that needs draining first.
5. **Grant nothing yet.** No system role receives a legal permission. Until the owner grants
   `legal.view` to somebody, the centre is invisible and inert, which is the right state for a
   feature with no user interface.

### Rolling back

```bash
php artisan migrate:rollback --step=4
```

removes the four legal-table migrations and the approvals one in reverse order, dropping eight
tables. **It does not remove the eleven permission rows** (§6). Rolling back loses any legal entity,
link, fact, establishment, registration or approval that had been entered — which at M1 is nothing,
because there is no interface through which to enter one.

### Identity conflicts

§30 asks that a migration "detect identity conflicts". The two that can arise here, and what
happens:

- **A planned entity carrying a registration number.** Refused twice: by
  `LegalEntityDirectory::problemsWith()` with `planned_entity_cannot_be_registered:<field>`, so the
  owner is told what is wrong, and by `legal_entities_planned_is_unregistered`, so a path that
  skipped the service still cannot write it. Proved by
  `LegalEntityIsolationTest::the_database_refuses_a_planned_entity_carrying_a_registration_number`.
- **Two legal entities claiming one Odoo company.** Refused by
  `legal_entity_companies_one_live_per_company`, and before that by `LegalEntityDirectory::propose()`
  with `company_belongs_to_another_legal_entity` (or `already_linked` where the live link is this
  entity's own), which the controller answers as 409. Proved by
  `LegalEntityIsolationTest::the_database_refuses_a_second_live_link_on_one_company`.
- **Two legal entities claiming one registration number in one country.** Refused by the partial
  unique index `legal_entities_registration_unique`. There is no service-level check for this one
  yet: the insert fails and the request answers 500 rather than 422. Recorded as a known
  limitation rather than described as handled; the service check belongs with the jurisdiction
  administration API in M1's remainder.

Neither is handled by inference. Nothing in V4 guesses that two entities are the same, and nothing
merges them; a person decides, and the decision is recorded with their name on it.
