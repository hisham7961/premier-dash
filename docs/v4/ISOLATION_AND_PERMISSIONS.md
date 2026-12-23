# V4 isolation and permissions

Required by `docs/specifications/MASTER_V4.md` §34. §29 of that file is the requirement this
document answers: every legal record must carry the same fail-closed authorization as a financial
one, "legal entities without Odoo must have the same fail-closed authorization, not an unscoped
exception", and "shared source IDs are never globally unique".

It describes what is built and tested **now**, at M1. Where a control is planned rather than built,
it says so.

---

## 1. Three scopes, and what each one answers

| Scope | Question it answers | Resolved by | Applied by |
|---|---|---|---|
| Company | which `companies` rows may this reader cite? | `CompanyContext` | `CompanyScope` |
| Legal entity | which `legal_entities` rows may this reader cite? | `LegalEntityContext` | `LegalEntityScope` |
| Approval | which approvals may this reader see? | both of the above | `ApprovalScope` |

All three live in `App\Domain\Access` and `App\Models\Scopes`. The legal scope is a **sibling** of
the company scope, built the same way and failing closed the same way; it is not a filter layered on
top of it, and it is not a special case inside it.

### Resolution order

`bootstrap/app.php` registers the two resolvers in the api group and puts them in the priority list
before `SubstituteBindings`, in this order:

```
11  ResolveCompanyContext
12  ResolveLegalEntityContext
13  SubstituteBindings
```

Verified empirically, not from reading the file: the positions above are what the resolved priority
list actually contains. The order matters because the legal scope is derived from the company scope
(§2), and because a route-model binding must not resolve a legal entity before the scope that
decides whether this reader may see it.

---

## 2. How the legal entity scope is derived

A reader may cite a legal entity if **either** holds:

- a company in their `user_company_access` has a **verified** link to it, or
- they hold a direct grant in `user_legal_entity_access`.

The owner reaches all of them, as the owner does everywhere in this codebase.

Three consequences, each deliberate:

**A proposed link grants nothing.** `link_state IN ('proposed','verified')` is what the database's
one-live-link index treats as live, but only `verified` grants access. A proposal is a request for a
person to check, and a request that granted access before it was checked would be a request nobody
needed to check.

> This cost a bug. The first version of the "unattached entities" branch excluded any entity with a
> *live* link, so an entity whose first link had just been proposed fell into neither branch of the
> union and became unreachable — including to the person who had to verify it.
> `a_proposed_link_grants_nothing` caught it; verify answered 404 `unknown:link`. The fix narrowed
> the join to `verified` alone.

**A standalone entity needs a direct grant.** A planned entity, or one whose books are elsewhere, is
reachable through no company. It is invisible without a row in `user_legal_entity_access`, and
`LegalEntityDirectory::create()` grants the creator one when they are not the owner, so the person
who entered it can still see it.

**The company selector narrows the legal scope.** A reader holding two companies who selects one
sees that company's entities — and keeps the entities no company reaches, because those are not
narrowed by a selection over companies. `narrowing_the_company_scope_narrows_the_legal_scope_but_keeps_unattached_entities`
pins both halves.

---

## 3. Fail-closed, and what that means in SQL

`LegalEntityScope` has one predicate and no nullable variant:

```php
$ids = $context->ids();

if ($ids === []) {
    $builder->whereRaw('1 = 0');   // nothing, never everything

    return;
}

$builder->whereIn($model->getTable().'.'.$column, $ids);
```

`whereIn($column, [])` would also return nothing in PostgreSQL, but the explicit `1 = 0` is there so
the intent survives a refactor: an empty scope is a decision, not an accident of how an empty array
compiles.

### There is no nullable escape hatch, and a test enforces that

`CompanyScope` has a second predicate for rows Odoo shares inside one database — `company_id IS NULL`
paired with `odoo_connection_id IN (...)`. That pairing exists because a null says nothing about
which Odoo account produced the row, and `company_id IS NULL` alone is true of every shared row in
every account the installation has ever connected to.

No legal table has that shape. Every legal scope column is NOT NULL, there is no
`LegalEntityScopedNullable` trait, and `LegalSchemaScopeTest` fails the build if one appears:

| Test | What it refuses |
|---|---|
| `every_legal_scoped_model_has_the_column_its_scope_filters_on` | a scope column the table does not have |
| `every_legal_scope_column_is_not_null` | a nullable scope column — a row that belongs to nobody is shown to everybody |
| `no_legal_scoped_model_declares_a_nullable_escape_hatch` | a `LegalEntityScopedNullable` trait, or a `legalEntityColumnIsNullable()` method |
| `every_nullable_company_model_has_the_connection_column_the_scope_will_name` | the pre-existing company-side trap: a nullable-company model with no `odoo_connection_id`, which would make `CompanyScope`'s second predicate a SQL error or, worse, silently skipped |

The fourth passed on the first run. There is no live bug there; it is now guarded.

### `approvals` is the one table with nullable scope columns, and why that is still closed

`approvals.company_id` and `approvals.legal_entity_id` are both nullable, because an approval has
three kinds of subject: a company's, a legal entity's, and public legal knowledge that belongs to
neither (a country pack, a published rule version — §29 permits sharing these "without company
facts").

What keeps it closed is `scope_kind` plus two CHECK constraints:

```sql
(scope_kind = 'company')      = (company_id IS NOT NULL)
(scope_kind = 'legal_entity') = (legal_entity_id IS NOT NULL)
```

The kind says which column carries the scope; the database guarantees that column is present
whenever the kind names it; and `ApprovalScope` **branches on the kind** rather than coalescing a
null. A row cannot be company-scoped and have no company —
`the_database_refuses_a_scope_kind_whose_id_is_missing` proves the insert fails.

And each branch is built only when its id set is non-empty, so an empty company set adds no company
branch at all. `whereIn('company_id', [])` inside an `orWhere` would match nothing too, but omitting
the branch is what makes the intent legible: a reader with no companies sees no company-scoped
approvals, full stop. `a_reader_with_no_scope_at_all_sees_only_global_approvals` pins it.

### What a deletion must not be allowed to do to a scope column

The same CHECK that makes the nullable column safe is also what would have broken on a delete, and
noticing that found a bug. `approvals.company_id` was first written `nullOnDelete`. Deleting a
company would then have set it to NULL while `scope_kind` still said `company` — and the only two
outcomes are both bad:

- if the CHECK held, the DELETE fails, and one stale company-scoped approval is enough to block
  removing that company or purging the Odoo connection it hangs off;
- if the CHECK had not existed, the row would have become a company-scoped approval with no
  company, which `ApprovalScope`'s company branch no longer matches and whose `scope_kind` is not
  `global` either — a row visible to nobody, or, under a scope written to coalesce nulls, **a row
  visible to everybody**. That second reading is the leak this whole section exists to prevent.

So the key cascades. An approval for a company that no longer exists authorises an act with nothing
left to act on, and keeping it would only be keeping a row whose scope cannot be evaluated.

The actor columns go the other way, for a reason that is not about isolation at all.
`requested_by` was also written `cascadeOnDelete`, which meant that hard-deleting the person who
asked for an approval **silently deleted the record of the official act it authorised**. It nulls
now, as `audit_logs.user_id` does. `requested_at` is NOT NULL, so the moment survives with it, and
every comparison the gate makes against a live user fails closed on NULL, because `(int) null` is
`0` and no user has id `0`.

The attribution CHECKs stay strong, which means a hard delete of someone who *consumed* an approval,
or *verified* a link or a fact, is **refused**: `consumed_by` and `verified_by` are
`ON DELETE SET NULL`, and the CHECKs demand them. That is the intended direction of failure — loud
and recoverable, rather than a surviving row claiming an authority was spent by nobody. It does not
arise in ordinary operation, because `User` is soft-deleted everywhere in this codebase and nothing
in `app/` calls `forceDelete()`, unlike `Company`, `OdooConnection` and `LegalEntity`, which are
hard-deleted — which is exactly why the scope keys above had to be got right.

---

## 4. Provenance is not authority

The isolation bug worth recording, because it re-opened exactly what V3 closed.

`LegalEntityContext::connectionIds()` first derived its connections from the **entity**: every Odoo
connection any of the entity's linked companies belonged to. A legal entity legitimately holding
companies in two Odoo accounts therefore handed a reader who held only one of those companies
**both** connection ids — and a connection id is what `CompanyScope`'s shared-row predicate trusts.

`one_legal_entity_may_hold_companies_in_two_odoo_accounts` caught it. The fix intersects with
`CompanyContext::connectionIds()`, and the distinction is now written at the method:

> What a record's provenance **is**, and what a reader may **cite**, are two different questions. An
> entity spanning two accounts is a fact about the entity. It is not a grant.

---

## 5. Cross-account collision, proved rather than asserted

`LegalEntityIsolationTest` builds its fixtures from `seedTwoConnections()`, where both Odoo accounts
hold a company with `odoo_id` 1 and a company with `odoo_id` 2. The legal entities hang off those
colliding companies.

That collision is the whole point. §29: "shared source IDs are never globally unique." A test with
distinct ids passes on a system with no isolation at all.

| Proof | Test |
|---|---|
| A grant on one Odoo account does not reach the other's legal entity | `a_grant_on_one_odoo_account_does_not_reach_the_other_accounts_legal_entity` |
| One entity may legitimately hold companies in two accounts, without widening either reader | `one_legal_entity_may_hold_companies_in_two_odoo_accounts` |
| An approval raised in one account is invisible, undecidable and unconsumable in the other | `an_approval_for_another_odoo_account_is_invisible` |
| An approval bound to a legal entity follows the legal entity scope | `an_approval_for_a_legal_entity_follows_the_legal_entity_scope` |
| The scope is the only filter the query needs — no controller-side `where` is load-bearing | `the_scope_is_the_only_filter_the_query_needs` |
| Every model carrying the trait is in the data set | `every_scoped_model_is_in_this_data_set` |

---

## 6. An out-of-scope id answers 404, never 403

Every refusal in `LegalEntityController` for an id the reader cannot reach is a 404. A 403 would
confirm the row exists, which is the IDOR half of §29's threat list: an attacker who can tell
"forbidden" from "not found" can enumerate.

The exception is the re-authentication refusal, which is deliberately **403** with
`{error: 'reauth_required', …}` — that is V3's `EnsureRecentAuthentication` contract, and it says
nothing about whether any particular row exists.

---

## 7. The eleven permissions

| Key | Group | Sensitive | Refines |
|---|---|---|---|
| `legal.view` | legal | no | — |
| `legal.manage_entities` | legal | no | — |
| `legal.manage_rules` | legal | no | — |
| `legal.approve_rules` | legal | **yes** | — |
| `legal.manage_obligations` | legal | no | — |
| `legal.manage_filings` | legal | no | — |
| `legal.manage_documents` | legal | no | — |
| `legal.manage_advisors` | legal | **yes** | — |
| `legal.approve_actions` | legal | **yes** | — |
| `legal.view_sensitive_parties` | legal | **yes** | `legal.view` |
| `legal.view_financial_exposure` | legal | **yes** | `legal.view` |

A refinement cannot be held without the key it refines: `legal.view_sensitive_parties` without
`legal.view` grants nothing, which is how the existing refinement machinery works and why the two
sensitive-reading keys are modelled that way rather than as independent grants.

### What `legal.view_sensitive_parties` actually masks, field by field

`LegalEntityController::presentFact()` is the only place a fact value leaves this platform, and it
masks **two** fields for a reader who does not hold the key:

| Field | Masked | Why |
|---|---|---|
| `value` | yes — every key kept, every value `•••` | §5's four protected categories. Masked rather than omitted: a shareholder list that vanished would read as a company with no shareholders, which is a false fact rather than a withheld one |
| `source_note` | yes, and `source_note_masked` says so | Free text somebody typed beside the fact. Beside a shareholding, the natural thing to type is where it was read and whose it is — so publishing it returns the protected name one field below a visibly bulleted `value`. This leaked until M1d |
| `fact_key`, `sensitive`, `provenance`, `confidence`, the two clocks, `verified_at` | no | Metadata about the record, not about the fact. That somebody recorded a shareholder on a date is what `sensitive: true` already discloses |

**The field list is the control, and nothing enforces it.** Adding a field to that payload means
deciding explicitly which of those two groups it joins. `source_note` is what one field on the wrong
side looks like: the gate was right, the permission was right, the test that existed was right, and
the name came back anyway.

### No system role receives any of them

Every one of the eleven opens something that did not exist before. Adding them to `admin` or
`manager` would widen what those roles mean without anybody deciding to. That is the judgement
`finance.plan_cash` and `inventory.decide_reorder` already record in this codebase, and this follows
it.

The owner holds all eleven through `is_owner`, which short-circuits every permission check in the
codebase. Everybody else is granted deliberately. **Until the owner grants `legal.view` to somebody,
the centre is invisible.**

### Escalation still applies

`Escalation::beyond()` covers these keys automatically: a permission may only be granted by somebody
who holds it, and nobody edits the authority of their own account. An office manager who may add a
colleague cannot hand that colleague `legal.view_financial_exposure` unless they hold it themselves.

Two of the eleven decide in the name of the business, `legal.approve_rules` and `legal.approve_actions`.
They are given by an owner only, by name, with a role, with a new account or for one company, and it
makes no difference who holds them. `Permissions::givenByAnOwnerOnly()` is the list, with the seven that
came later beside them. What an account or a role has already stays when somebody else saves another
change of it, because only what is newly given is asked about.

---

## 8. Route gating

Twenty-nine routes, all under `api/v1/legal/`:

| Routes | Gate |
|---|---|
| all twenty-nine | `permission:legal.view` |
| `POST entities`, `PATCH entities/{entity}`, `POST entities/{entity}/facts` | `+ permission:legal.manage_entities` |
| `POST entities/{entity}/companies`, `PATCH .../companies/{link}`, `DELETE .../companies/{link}` | `+ permission:legal.manage_entities` `+ reauth` |
| `GET sources`, `GET sources/{source}`, `POST sources/normalise` | nothing further — a published law, and a function over a string the caller already holds |
| `POST sources`, `PATCH sources/{source}`, `POST sources/{source}/versions` | `+ permission:legal.manage_jurisdictions` |
| `POST sources/{source}/review`, `POST .../versions/{v}/acceptance`, `POST .../versions/{v}/reject` | `+ permission:legal.approve_rules` |
| `POST .../versions/{v}/accept`, `POST .../versions/{v}/withdraw` | `+ permission:legal.approve_rules` `+ reauth` |
| `PUT sources/{source}/fetch-permission` | `+ permission:legal.manage_settings` `+ reauth` |
| `GET jurisdictions`, `GET jurisdictions/{jurisdiction}` | nothing further — public legal knowledge about a country |
| `POST jurisdictions`, `PATCH jurisdictions/{j}`, `DELETE jurisdictions/{j}` | `+ permission:legal.manage_jurisdictions` |
| `POST jurisdictions/{j}/authorities`, `PATCH .../authorities/{a}`, `DELETE .../authorities/{a}` | `+ permission:legal.manage_jurisdictions` |

**Why the link routes ask for the password again.** Linking a legal entity to a company decides
which readers can see that entity's facts. That is an access change, and access changes in this
codebase ask for the password — the same `EnsureRecentAuthentication` the user administration routes
use, with the same 15-minute window from `premier.admin_reauth_window_minutes`.

**Why the source routes split across three permissions.** §8 asks for the fetch to be "separately
authorized", and the separation is the whole control: describing where a law is published
(`legal.manage_jurisdictions`), deciding that the source is trustworthy and that a text is in force
(`legal.approve_rules`), and sending this platform onto somebody else's network
(`legal.manage_settings`) are three different authorities. A person who may do the first is not
thereby a person who may do the third. `fetch_allowed` is additionally unreachable from any create
or update payload, so the only way to set it is the route that costs a password.

**Why no jurisdiction route asks for the password.** Re-authentication here guards two things: an
access change, and an act whose consequence leaves the building. A jurisdiction is neither — it names
a place, grants nobody anything, and §29 says in as many words that a "jurisdiction filter is not an
authorization grant". Adding `reauth` to it would train a curator to re-enter their password for
routine data entry, which is how a password prompt stops being read. The acts that *are* guarded are
the ones that put a text or a rule in force, and they are the source routes above.

What protects a jurisdiction instead is that the destructive direction is refused rather than
confirmed: `JurisdictionRetention` counts every dependent and answers 409 with the counts, as a model
`deleting` event so that a console script meets the same guard. And `coverage_status` — the one field
whose value a reader would act on — is unreachable from any payload at all.

Putting a text in force and taking it out of force are the two acts behind `reauth`, because every
statutory figure downstream is computed from them. **A caution for anyone writing a test here:**
`Reauthentication::isFresh(null)` returns **true** — a request with no Sanctum token has nothing to
be stale — so a reauth test written with `actingAs()` passes for the wrong reason.
`LegalSourceApiTest` uses real bearer tokens with `reauth_confirmed_at` set or deliberately unset,
and calls `forgetGuards()` between them because Sanctum's guard caches the first user it resolves.

`LegalBoundaryTest` holds three claims about this shape:

| Test | What it refuses |
|---|---|
| `every_legal_route_is_inside_the_one_centre` | a legal route outside `api/v1/legal/` — §3's single navigation destination, enforced on the server |
| `every_exemption_names_a_route_that_exists` | an exemption list that has rotted. The first version of that list named six tax routes by names it had invented, and the test passed anyway because `tax` was not yet in the vocabulary it searched |
| `every_route_in_the_centre_is_gated_by_legal_view` | a legal route reachable without `legal.view` |
| `the_public_knowledge_tables_hold_nothing_private` | a company, connection or user column creeping into `jurisdictions` or `legal_authorities` |
| `every_fact_key_in_the_codebase_is_declared` | a fact key typed as a string without an entry in `LegalFactKey` |

### A gap, named rather than glossed

There is **no `LegalHttpScopeTest` yet** — the legal twin of `HttpCompanyScopeTest`, which holds an
ALLOWED list of every deliberate scope opt-out so that an accidental one fails the build. Today the
`withoutLegalEntityScope()` calls in the codebase are all inside `Domain\Legal` and are all
deliberate, but nothing enforces that. It is listed in the tracker as part of M1's remainder.

---

## 9. Approvals: the four controls §29 asks to be tested

§29 names "stale approvals", "approval replay", "repeated external action attempts" and "file
substitution" among the required security scenarios. Each has a test by that name.

| Control | Mechanism | Test |
|---|---|---|
| A changed payload invalidates the approval | `payload_digest`, checked at decision and again at consumption | `a_changed_payload_invalidates_the_approval`, `file_substitution_is_the_digest_check_with_a_document_in_place_of_a_figure` |
| A stale approval authorises nothing | `expires_at`, set from the operation's declared window at approval | `stale_approvals_authorise_nothing` |
| An approval is spent once | `consumed_at`, claimed by one conditional `UPDATE` | `approval_replay_is_refused_the_second_time` |
| Refused attempts are written down | `approval_events` with action `refused` | `a_repeated_external_attempt_is_written_down_even_though_it_is_refused` |
| Dual control where a mistake is unrecoverable | `second_person` on the operation; **the owner is not exempt** | `dual_control_does_not_exempt_the_owner` |
| Only the gate writes a status | an architecture test greps `app/` for `'status' => Approval::…` outside `Domain/Approvals` | `only_the_gate_decides_a_status` |

On the digest being checked twice: once when the decider decides, against the digest they were
shown, and once when the act is performed, against the payload actually about to be acted on. One
check alone would leave the other half open — the first lets a payload change between decision and
act, the second lets a decider approve a description of something they never saw.

On dual control and the owner: `Escalation` exempts the owner from the escalation rule, because the
owner's authority is what everything else is measured against. Dual control is not about authority.
It is about a second pair of eyes on an act that cannot be undone, and one person is one person
whoever they are. Which operations require it stands in
[AI_CLCO_AND_APPROVALS.md](AI_CLCO_AND_APPROVALS.md), and for a single-owner business they are
unavailable until a second person holds the permission. That is the correct answer, not a gap: it is
better for the system to say "this needs a second approver" than to let one person authorise their own
enforcement rule.

Two accounts are not two people where one of them made the other, or set the password it is signed in to
with. `TwoPeople` answers that in the one gate and in the recovery of an account, `users.created_by` and
`users.password_set_by` keep it, and `TwoPeopleTest` proves it. Of an owner only the password counts.

---

## 10. What is not yet protected

Named because §34 asks for the blocked prerequisite, not only the built control.

- **No AI retrieval scoping.** §29 requires that "every message, summary, vector, embedding,
  retrieval result, file, tool result and cached answer must be scoped and reauthorized upon
  retrieval", and that revoked access must not leak through old conversations. V4 adds no AI surface
  yet, so there is nothing to scope; this arrives with M8 and must be built against the existing
  `Ai` module's privacy machinery rather than beside it.
- **No document encryption or data room.** §29's expiring grants, watermarking, revocation and access
  audit are M7.
- **No delayed-job revalidation.** §29 asks that permissions be revalidated on every delayed job,
  share, download, export and AI memory retrieval. No V4 job exists yet.
- **No egress restriction for legal sources.** The registry exists (M1b) and **nothing in it fetches
  anything**: `fetch_allowed` is stored and never consulted. `SourceRegistry::hostOf()` already
  refuses a URL this platform would never follow — a scheme other than http(s), credentials in the
  authority (`https://real.host:pass@evil.host/`, which parsers disagree about), a host with no dot,
  a bare IP address — but that is a registration check, not an egress control. §29's SSRF and
  malicious-rule-pack threats are M2's, and the environment's network allowlist is the only control
  today, which is an environment setting rather than an application one.
- **`legal_entities_registration_unique` has no service-level check.** Two entities claiming one
  registration number in one country are refused by the partial unique index, which surfaces as a
  500 rather than a 422. The index is the control; the message is missing.

None of these is a regression. They are the parts of §29 that later milestones own, listed so that
"isolation is done" is never read to mean more than it does.
