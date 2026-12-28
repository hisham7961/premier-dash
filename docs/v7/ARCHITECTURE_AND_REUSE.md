# V7: how the Enterprise Connectivity & Operational Intelligence Center is built, and what it stands on

Scope: `docs/specifications/MASTER_V7.md` and `docs/v7/OWNER_DIRECTIVE.md`. Rows: `tools/v7/requirements.txt`. Rules for whoever builds: `docs/v7/handoff/RULES.md`.
What exists and how it is called stands in the sheets under `docs/v5/handoff/reuse/`, `docs/v6/handoff/reuse/` and `docs/v6/handoff/STANDS.md`. This page is the design: what is new, where it lives, and the contracts that let the pieces be built side by side.
A contract here is fixed; whoever needs it changed says so to the lead. The columns of every dataset stand in `data/DATASETS.md`, how a connector is described in `data/MANIFEST.md`.

## 1. Decisions

| # | Decision | Why |
|---|---|---|
| C1 | Three modules. `Connect`: how a source is reached and read. `Fabric`: what the sources said, what belongs together, who is believed, what happened. `Enterprise`: what it means, the nine areas. Workforce stands above all three; law, strategy and the older modules know none of them | A credential, a fact and a conclusion have different guards. One door outward can be proven, three cannot |
| C2 | **The unit everything belongs to is a company**, a `legal_entities` row, as in V5. An account at a provider is held by one company. What is found in it (a store, an ad account, a bank account, a project) is a *source*, and a person gives each source to one company. A fact belongs to the company of its source. Nothing is given to a company by itself | §2.2.5, D01.03. One agency account often serves several companies of one owner |
| C3 | **One reader for every connector.** A connector is a *manifest*: data that says where, how signed, which pages, which fields. One engine reads it. What cannot be said as data (a signature, a report that is made first) is a small class behind the same contract. A managed connector, one written by the owner in the builder and one proposed by a model are the same thing with a different origin and review | §4, D01.02, .04, .05, .16. Paging, limits, refusal of redirects and read-only stand in one place and are tested once for all |
| C4 | **One way out**, `Connect\Way\Gate`. It asks only what the manifest in force names: these hosts, these paths, GET, or a POST the manifest names as a reading one with the reason. Another host, a redirect to one, a page of HTML, an error inside a success and a body of another shape are failures and never data. No tool of the assistant, no employee, no research worker and no controller can hold it | §2.2.1, §2.2.3, §4.2, T03, T20 |
| C5 | What arrives is kept twice: as a *record* (what the source said, only the fields the dataset declares, persons as keyed digests, every revision, only ever added to) and as a *fact* in a typed table. The same thing again changes nothing; an older one never replaces a newer one; what is gone at the source gets a day and is not deleted | §3.4, D01.09, D02.03, D02.09, §15.2 |
| C6 | **What Odoo holds stays in the mirror.** The fabric points at it and never copies it | §2.3. Two copies of one invoice are two truths |
| C7 | Things are linked, never merged. A link has its way (number, code, person), its evidence, how sure it is, its state and who decided. Certain ones hold inside one company only; all others wait for a person and can be taken back. Two companies share no identity; the digest of a customer is another in each | D02.02, D02.14, §5.2 |
| C8 | For each kind of fact of a company and for a span of days one source *speaks*, approved by a person, with versions. What the others say is kept and shown beside it | D02.04, D02.07, §5.1 |
| C9 | **One registry of figures.** Figures over the new facts are metrics of `Intelligence\MetricRegistry` with new fact sources, so statistics, explorer, reports, dashboards, budgets, goals, forecasts and the assistant have them at once. What needs an engine (contribution, landed cost, settlement, unit economics, paths of a process) is worked out in `Intelligence\…`, amounts in, `Metric` out. Nothing in `Connect`, `Fabric`, `Enterprise`, a client or a sentence adds money. One place is named here because it does and is no figure: `Fabric\Identity\Worth` puts the questions of the review in order by the money that hangs on each, in one currency | D02.15, §15.3 |
| C10 | **A page is told by the server.** A *view* is a class that answers with blocks of a closed list. The web, the phone, an exported file, a widget of a dashboard, the assistant and an employee read the same answer. A page of its own stands only where somebody acts or a shape needs it | D02.15, §15.4: one meaning on web, Android and iOS; one place for permission, coverage, stale, partial and refused |
| C11 | **One autopilot.** The guardians of V7 are guardians of `Strategy\Guard`, their questions are detectors over the new facts, what they find is an incident there: found once, told once, with ways, approval, follow-up and learning as they stand | D03.15, D04.16, D05.16, D06.18, D07.20, D08.20, D09.18: "not a second independent Autopilot" |
| C12 | One task board, one approval gate, one decision board, one life of an opportunity, one brief, one dashboard builder, one what-if library, one quality center, one budget module. V7 adds kinds, parts and versions to them | §2.3, §3.4 |
| C13 | One improvement, leak or saving is one record, whichever guardian saw it. Estimated, approved, carried out, measured and verified are different amounts in it, and only what somebody else verified counts as realised | D08.18, D11.01, §11.1 |
| C14 | The employees of V6 get skills over the tools of V7, in new versions of their roles. No new employee, no new manager, no new level. The closed list of acts stays; a fourth level outward does not exist in any form | D10, §13 |
| C15 | Off until somebody turns it on, for the installation and then company by company. An account reads only after a person has let it. Whatever costs is off without an approved budget | §15.1, §15.5, H |
| C16 | What is proven of a connector is worked out from evidence and typed by nobody: `catalogued, blocked_external, implemented, fixture_tested, sandbox_verified, live_verified, degraded, retired`, apart from how a connection does | §4.2, §17.1 |

## 2. Modules, folders, routes

| Module | May use |
|---|---|
| `Fabric` | `Access`, `Analytics`, `Approvals`, `Money`, `Quality`, `Support` |
| `Connect` | `Access`, `Approvals`, `Fabric`, `Money`, `Support` |
| `Enterprise` | `Access`, `Analytics`, `Approvals`, `Budgeting`, `Business`, `Connect`, `Consolidation` (finished runs), `Dashboards`, `Fabric`, `Intelligence`, `Legal`, `Money`, `Notifications`, `Quality`, `Reporting`, `Research`, `Strategy`, `Support` |

`Ai` and `Workforce` may use `Enterprise` and `Fabric`; only `Enterprise` uses `Connect`. `Strategy`, `Legal`, `Odoo`, `Sync`, `Intelligence` import none of the three: what an older module must hear comes through a contract of its own, answered in `app/Providers/Enterprise`. The tables of the fabric are read by `Intelligence` as those of the mirror are, through its fact sources.

- PHP: `app/Domain/{Connect,Fabric,Enterprise}/<Area>/…`, `app/Http/Controllers/Api/V1/Enterprise/…`, `app/Http/{Requests,Resources}/Enterprise/…`, `app/Providers/Enterprise/<Piece>Provider.php`, jobs `app/Jobs/Enterprise/…`, models `app/Models/{Connect…,Fabric…,Enterprise…}.php`.
- Connectors: `resources/connect/<provider>.php`, what is only known of a provider `resources/connect/catalogue.php`, invented answers `tests/Fixtures/connect/<provider>/…`.
- Routes `routes/enterprise/<piece>.php`, giving back up to three functions as in V6: `company`, `views`, `center` (§3).
- Texts `lang/{en,ar}/enterprise_<piece>.php`; web `resources/js/i18n/enterprise/<piece>.{en,ar}.js`; phone `mobile/lib/l10n/enterprise/<piece>.dart`.
- Web `resources/js/pages/enterprise/<piece>/…Page.vue`, `resources/js/components/enterprise/…`, `resources/js/lib/enterprise/…`; phone `mobile/lib/ui/screens/enterprise/<piece>/`, `mobile/lib/data/enterprise/…`.
- Tests `tests/Feature/Enterprise/<Area>/…`, `tests/Unit/Enterprise/…`; the world `tests/Support/EnterpriseWorld.php`: two companies of one owner with the same order number `1001`, the same SKU `ABC` and the same customer, one with Odoo and one without, two stores and two ad accounts each, a gateway, a bank, a carrier, a company of another owner, a reader of one company, a reader of all, an adviser.

## 3. Doors and scope

- `/api/v1/enterprise/companies/{entity}/…` with the middleware `enterprise.company`: who may not know the company is told 404, without `enterprise.view` that, who holds only part of its books why it is closed, off is told as off. Behind it one company is in scope (`Strategy\Center\CompaniesInReach` decides, `InsideOneCompany` narrows).
- `/api/v1/enterprise/views/…` with `enterprise.scope`: `companies=3,5` or `all`. A number that is not in reach is 404. More than one asks for `reports.view_combined`. Those that are off are left out by name. Behind it `LegalEntityContext` and `CompanyContext` stand on these companies and nothing else.
- `/api/v1/enterprise/center/…` for the installation: the switch, the catalogue of connectors, manifests written here.
- `/api/v1/hooks/{door}` without a user, for what a provider sends (§8).
- `Enterprise\Center\EnterpriseSwitch::isOn()`, `isOnFor(LegalEntity|int)`, `turn(?LegalEntity, bool, User, ?string)`; `worksFor(int)` is false too while a stop holds. `Connect` asks through its contract `SaysWhetherToRead`.
- Every table of a company has `legal_entity_id` NOT NULL and `LegalEntityScoped`. Where more than the door is needed, `needs` and `ReadWithItsNeeds`. A file, a job, a kept answer, a search, an event and a skill ask again when they are used.
- Unattended work: `InsideOneCompany::run($entity, …)`; in the name of a person `Legal\Officer\OnBehalfOf`.

Permissions (all rest on `enterprise.view`; none is in a role, the owner holds them as owner): `enterprise.view`, `.view_marketing`, `.view_commerce`, `.view_customers`, `.view_treasury`, `.view_bank_details` (sensitive), `.view_supply`, `.view_technology`, `.view_operations`, `.view_trust`, `.simulate`, `.connect` (sensitive: accounts, secrets, files), `.assign_sources` (sensitive), `.build_connectors` (sensitive), `.approve_connectors` (sensitive), `.reprocess` (sensitive), `.match` (links between things), `.reconcile` (cases), `.set_authority` (sensitive), `.improve`, `.verify_value` (sensitive), `.plan_budgets`, `.keep_terms`, `.keep_procedures`, `.keep_continuity`, `.administer` (sensitive: the switch, the stop).
A figure keeps the permission of what it rests on besides: profit needs `finance.view_profit`, a customer `sales.view_customers`, cash `finance.view_bank_balances`.

## 4. `Fabric`: what the sources said

**Datasets.** `Fabric\Datasets\Datasets::all(): list<Dataset>`, `get(key)`. `Dataset{key, names, table, model, fields, key_of, moment, children, permissions, keeps_days}`, `Field{key, type, required, is_personal, about}`, types `text, code, integer, decimal, money, currency, date, moment, flag, digest, list, map`. The list and its columns are `data/DATASETS.md`. A new dataset is a definition, a migration and a model, and nothing else.

**Taking in.** `Fabric\Intake\Intake::take(ConnectSource $source, string $dataset, iterable<Row> $rows, Taking $how): Taken`.
`Row{key, observed_at, values, children, digest, is_gone}`; `Taking{run, mode: full|incremental|backfill|reconcile|replay|file|hook, by: manifest and version, whole_of: ?Span}`; `Taken{seen, fresh, changed, same, older, gone, refused: list<{key, why}>}`.
In one transaction for a page: the record with its revision, the fact, its children, and an event where the dataset tells of one. Twice the same page changes nothing. Two that write the same row at once are put in turn by the database, not by hope. `whole_of` says that the source gave everything of a span, and only then is what is missing marked as gone. A row whose source has no company, whose currency is not known or that breaks its field is refused with a reason and kept aside (`connect_refused`); the page goes on.
Persons: `Fabric\Intake\Persons::digest(int $company, string $kind, string $value)`: normalised, then a keyed digest with the company in it. Names, addresses, telephone numbers and messages are not taken in at all; country and city are.

**What belongs together.** `Fabric\Identity\Things`: `of(kind, company)`, `linkedTo(Reference): ?FabricEntity`, `link|reject|split|undo(...)`, kinds `product, customer, supplier, order, campaign, project, place`. A `Reference` is `{kind, origin: 'source:12'|'odoo:3', key}`. `Fabric\Identity\Matcher::propose(company, kind)`: certain ones (the same verified GTIN or SKU inside the company, a reference one side names) are linked by a rule with its version; everything else is a proposal with its evidence.
**What follows from what.** `fabric_ties`: from, to, `how` (reference, batch, amount_and_day, person), share (an amount), sure or not, state. Order, invoice, payment, refund, payout, movement of the bank and parcel are tied in this table, those of Odoo by their number in the mirror. `Fabric\Reconcile\Tying::work(company, Span)` is the one that writes them.

**Who is believed.** `Fabric\Authority\Authorities::for(company, fact, on): Speaks{origin, version, since, approved_by}|null`, `propose(...)`, approval `enterprise.authority.approve`. Facts: `order_state, order_amount, recognised_revenue, capture, processor_fee, settlement, bank_movement, delivery_state, stock, unit_cost, ad_spend, attributed_sales, subscription_state, service_cost`. Until somebody decides, the usual one speaks and is told as "usual, not approved".

**Do they agree.** `Fabric\Reconcile\Cases`: kinds `order_invoice, invoice_payment, payment_payout, payout_bank, refund, cod, stock, fee`. `FabricCase{expected, observed, difference, currency, tolerance, reason: timing|discrepancy|not_enough_evidence|fee|fx|split|reserve|…, state: open|explained|settled|accepted|reopened, evidence, steps}`. One case for one thing, found again it is the same one. An amount that is equal proves nothing by itself.
**Contradictions.** `fabric_conflicts`: two sources or two revisions that say different things of one fact; a material one lowers what rests on it.

**How it came about.** `Fabric\Lineage\Lineage::of(FigureReference): Trace`: figure → metric and version → facts counted, by source, with span and coverage → records with their revision, mapping and moment. The reader sees only what they may.

**How good it is.** `Fabric\Trust\Trust::of(company, ?dataset): TrustRead{state: verified|estimated|inferred|incomplete|conflicting|stale|unavailable, completeness, validity, freshness, uniqueness, consistency, of (what the whole is measured against, or null), limits}`. No denominator, no percentage. New conditions are `QualityCheck`s of the existing center.

**What happened.** `fabric_events` (§8).

## 5. `Connect`: how a source is read

Tables: `connect_accounts` (an account at a provider: company, provider, name, state, settings without a secret, manifest and version, evidence, health), `connect_secrets` (encrypted; kind, ends_at, scopes granted, given by, taken back), `connect_sources` (what is in it, its company, brand, zone, currency, tax inside or not), `connect_streams` (source × dataset: on, mode, rhythm, cursor, mark, coverage, health), `connect_runs`, `connect_refused` (rows and messages kept aside), `connect_manifests` (written here, versions), `connect_proposals`, `connect_mappings` (versions), `connect_imports`, `connect_hooks`, `connect_deliveries`, `connect_hosts` (approved destinations of an owner's own systems), `connect_changes` (what was changed of an account, without the secret), `connect_evidence`.

**The manifest** (`data/MANIFEST.md`): `Connect\Manifest\Manifest::of(array)`, `ManifestCheck::problems(array): list`. Closed lists for signing, paging, turning a value and reading an error. No code, no expression, no address from an answer except the next page on the same host and path.
**The way out**: `Connect\Way\Gate::ask(ConnectAccount, Call): Reply`. In this order: the stop, the state of the account, the manifest in force names this call, the host is approved, limits and turn, the address judged and pinned (`Support\PublicRequest`; a private address never: the list of approved ones is Odoo's alone, and a system inside the network comes as a file or under a public name), signed, asked without following redirects, the body bounded, the answer judged (`Judged::of`): kind of content, shape, error inside a success, sign-in page. It writes how the account did; a secret never enters an exception, a log or a trace.
**Reading**: `Connect\Reading\Reader::pages(ConnectSource, string $dataset, Wanted): Generator<Page{rows, cursor, whole}>`; `Connect\Reading\FixturePlayer` answers the same calls from invented files.
**Running**: `Connect\Runs\RunDesk::ask(ConnectStream, mode, ?Span, ?User): ConnectRun`, `Runner::take(run)`: a lease, bounded slices, the cursor moves with the transaction of its page, retry with jitter only of what may be asked again, breaker by account, quota by provider, one live run for a stream, turns between companies. A run that did not reach the end says `partial` and what is missing. A span is played again as a run of its own (`RunDesk::ask` with the mode `replay`), single rows by their keys (`RunDesk::askForThese`), events to whoever hears them (`Fabric\Events\Again`).
**Life**: `Connect\Life\AccountDesk` is the only writer of an account: `draft → validated → authorised → tested → active`, `paused`, `needs_authority`, `disconnected`, `retired`; `authorise, test, activate, pause, resume, rotate, disconnect, moveTo(manifest version), back`. Active needs a reading that worked. More scopes than before stop it until somebody approves. Each step stands in `connect_changes` and on the trail.
**Files**: `Connect\Files\Imports`: csv, xlsx, ofx, mt940, camt.053, json; look first (`preview`), then `take`; formulas and macros are text; the same file twice is known by its digest, the same row by its key.
**Built here**: `Connect\Build\Builder` (a manifest by steps, with a preview that keeps nothing), `Connect\Build\FromOpenApi` (reads a published description without a model), port `Connect\Ports\ReadsDocumentation` (a model proposes, with the passage each line rests on). A proposal is never in force before a person with `enterprise.approve_connectors` approved the version, and nobody approves their own.

## 6. Figures

- `MetricContext` learns `entityIds` (companies of the center in this question) beside `companyIds`. A fact source of V7 is narrowed by the first, one of the mirror by the second, both from the context and never from the request. `FactSource` gets `store_orders, store_lines, store_returns, charges, payout_items, movements, parcels, ad_days, ad_claims, cost_lines, usage_days, service_checks, subscriptions_elsewhere`; dimensions `business` (the company of the center), `source`, `provider`, `campaign`, `creative`, `carrier`, `service`, `project`, `payment_method`, `listing` beside those that exist (`company`, `product`, `country`, `city`, `sales_channel`, …), which join over the links of the fabric.
- **Different words for different money**, never added: `store_sales` (ordered), `invoiced_revenue`, `ledger_revenue` (recognised), `captured`, `settled`, `received` (bank), `attributed_revenue` (claimed by a platform). A ratio over two of them names both.
- Engines in `Intelligence`: `Contribution` (order, line, product, channel, campaign: net sales less each cost with its basis and coverage), `Settlement` (expected against paid), `Landed` (allocation by quantity, value, weight, volume or a named share), `UnitEconomics`, `Attribution` (claims, overlap, known and unknown), `Allocation` (shared costs by an approved driver, the rest unallocated), `Intelligence\Process` (paths, variants, waiting, rework, conformance), `Response` (sales against spend with saturation, only where the history carries it), `Savings`. Each is a pure function over amounts with their basis, exact decimals, `Metric` out, unknown stays unknown.
- What-if: the library of V3 takes a `model` (`marketing_budget, commerce, treasury, supply, saas, operations, group`) with its levers and its version; a saved scenario is never changed, only followed by another.
- `Enterprise\Metrics\Dictionary::all()`: every figure of the center with its words, formula, basis, permission, source and version, also those that are not metrics of the registry.

## 7. Views (piece `ground`)

```php
interface View { public function definition(): ViewDefinition; public function answer(Ask $ask): Answer; }
ViewDefinition{key, area, names, about, permissions, filters, datasets, fits (activities), blocks, opens (where a row leads), is_exported, version}
Ask{reader, companies, days, against: none|previous|last_year, currency, tax: net|gross, sources, brand, project, channel, country, page, more: map}
Answer{blocks: list<Block>, state: ready|partial|stale|empty|withheld|unavailable, coverage: list<Coverage>, gaps: list<Said>, as_of, method}
```

`Enterprise\Views\Views::of(Ask, key): Answer` is the one way to a view: permission, the company is on, filters read, answer kept for as long as nothing it rests on changed, told with its coverage. `GET enterprise/views`, `GET enterprise/views/{view}`, `POST enterprise/views/{view}/file`.

Blocks, a closed list (`Enterprise\Views\Blocks\*`), each with `key`, `title`, `says` (what it shows and how it is read), `needs`:

| Kind | Carries |
|---|---|
| `figures` | tiles: label, `Metric`, what it was before, better or worse, small course, where it leads |
| `course` | up to three series over days, weeks or months, marks (events on a day), a band for what is expected |
| `bars` | a ranking with one or two measures |
| `shares` | parts that really add up to a whole |
| `steps` | from one amount to another, each step signed (waterfall) |
| `funnel` | steps with number, share of the step before, and which step is not measured |
| `table` | typed columns, rows, sums only where they are true, next page |
| `cohorts` | matrix by month of beginning |
| `points` | two measures of the same things |
| `paths` | activities and ways between them with number and time |
| `beside` | two to five things beside each other |
| `timeline` | what happened, by day |
| `found` | open incidents of this area |
| `said` | sentences with a tone |
| `trust` | sources with state, span, delay and what is missing |
| `leads` | acts and pages from here |

A block without its figure carries the reason (`Unavailable`), a block a reader may not see is not in the answer but named in `withheld` with its key, as one that failed is in `gaps`: `Building::add` takes the key from the end of its title, `Building::block` where it is another one. A page of which nothing is open is `withheld`, and one with a block of which no figure is known is `partial`. Rows past the last page are answered with the last page, and `asked.page` says so. A nought is only a nought where something was read.

## 8. What happened (piece `hub`)

`fabric_events`: company, source, type and version, occurred_at, received_at, correlation, severity, `key` unique in the company, facts (codes, numbers, moments; never words of a payload), state. `Fabric\Events\Hub::tell(EventDraft): FabricEvent` inside the transaction of what it tells of. Types stand in `Fabric\Events\EventType`: `order.placed, order.cancelled, payment.failed, payout.short, payout.late, chargeback.opened, parcel.failed, cod.late, campaign.budget_changed, subscription.ended, service.down, alert.opened, source.stale, source.refused, source.authority_ended, source.shape_changed, source.recovered, case.opened, value.verified`. A type stands there once somebody tells it. Stock that expires, spending and costs that jump and a service nobody watches are found by the guardians on their own days (§9), and are no events beside that.
Who hears: classes with the tag `fabric.hears` (`kinds(): list`, `hear(FabricEvent): Heard`); each hears each event once (`fabric_event_turns`), a failing one is tried again with growing distance, then lies aside with its reason, and holds up nobody else's. The guardians hear through `Strategy\Contracts\HearsOfAChange` (`Change::SOURCE`), employees through `Workforce\Contracts\Triggers`. An event never carries an instruction, and after a source was taken away nothing of it wakes anybody.
**Inbound**: `POST /api/v1/hooks/{door}`: `door` is a long random name of one `connect_hooks` row and says whose it is; the signature is checked over the raw body with the scheme of the manifest, then moment, then "seen before", then it is put away and answered; the work is done in the queue. A payload names nobody and nothing by itself: what it points at is read again at the source, or taken in as a row like any other.

## 9. Guardians, improvements, decisions

- New guardians: `marketing, commerce, treasury, supply, technology, excellence, sources` beside the eight of V5; `enterprise` stands over all of them and only puts together what they found. A question is a class with the tag `strategy.guard.questions` (`Strategy\Contracts\AsksForAGuardian`: `questions()`, `detector(key)`); a detector is one of `Intelligence\Insights` and may read `$context->entityIds`.
- `Enterprise\Value\Improvements`: `open(ImprovementDraft): Improvement` (one for one cause, scope and span: `cause_key`), stages `discovered, investigated, measured, simulated, recommended, approved, assigned, carried_out, verified, learned, dropped`; amounts in `enterprise_values` by kind `estimated (from, to), approved, carried_out, measured, verified` with baseline, what else happened, what it cost, days measured and who looked. It hangs on incidents, cases, an opportunity, a decision and tasks and copies none of them. Totals count one improvement once and only what is verified as realised.
- Revenue that is missing (D11.01) is a case of `Enterprise\Assurance` over cases of the fabric and the terms of a contract, and its amount stands in the same ledger.
- Decisions: `Strategy\Board`, with drafts from here (`kind: enterprise`). Outcomes as there. Experiments (D03.11) are records of `Enterprise\Marketing` whose result says whether anybody was left out by chance.

## 10. Pieces

See `handoff/briefs/README.md` for who builds what and in which order. Tables: `Fabric` belongs to `facts` (records, datasets), `links` (entities and their links), `ties` (ties and cases), `trust` (authorities, conflicts), `hub` (events); `Connect` to `wire`, `runs`, `files`, `hub`, `builder`; `Enterprise` to the piece of each area.

## 11. What V7 stands on

| What | Where | How V7 uses it |
|---|---|---|
| Companies, grants, several companies | `Access\*`, `Strategy\Center\*` | §3 |
| Odoo, read only, several accounts and releases | `Odoo\*`, `Sync\*` | untouched; its accounts stand in the integration center beside the others, told from `AccountHealth` |
| Metrics, comparison, forecast, ABC, reorder, cash, what-if, feasibility, subscriptions | `Intelligence\*`, `Analytics\*`, `Business\Subscriptions` | §6 |
| Kinds of business | `Business\Profiles\ActivityRegistry` | which views and parts of a score fit |
| Quality center | `Quality\*` | new conditions, one page |
| Guardians, incidents, opportunities, board, plans, briefs | `Strategy\*` | §9 |
| Law, tax, contracts, products, recalls, calendar | `Legal\*` | customs and tax from its rules, terms from its contracts, recalls and claims there; nothing concluded about law here |
| Consolidation | `Consolidation\*` | finished runs beside management figures, never mixed |
| Budgets | `Budgeting\*` | versions, revisions, commitments and rolling outlook are added there |
| Approvals, tasks, trail, notices, files, dashboards | `Approvals`, `Legal\Work`, `Access\AuditLogger`, `Notifications`, `Reporting`, `Dashboards` | new operations, kinds, types, packages, widgets |
| Files of outsiders | `Ai\Attachments`, `Legal\Intake\TableFile`, `Support\WorkbookClaims` | size and kind checked there, tables read by one reader |
| Public pages | `Research\*` | documentation of a provider; that worker holds no account and no secret |
| Employees, skills, triggers, stops, costs | `Workforce\*` | C14 |

## 12. Threats and what holds them

| Threat | What holds it | Tried by |
|---|---|---|
| Something is changed at a provider | No code for it; the gate asks only declared readings; scopes that write are refused where the provider tells them; a test walks every manifest | `EveryQuestionOfAConnectorReadsTest`, `NothingOfWhatIsConnectedIsChangedTest`, and every test that plays a provider |
| An address leads inside, or a redirect takes the credential along | Hosts from the manifest in force, address judged and pinned at every call, no redirect followed, credential bound to its host | `TheOneWayOutTest` |
| A sign-in page or an error taken for data | `Judged`, tried for every connector with the same set of hostile answers | `EveryConnectorKeepsTheContractTest` |
| One company sees another's store, bank or customer | Company of the source on every row, scope from the door, digests by company, tests with equal numbers in two companies | `EveryWayInTest`, `NothingOfAnotherCompanyIsToldTest` |
| One sale counted four times | Different words for different money, ties, one source that speaks, tests of §5.2 | `TheSameIsTakenInOnceTest`, `TwoThatContradictTest` |
| A platform's claims taken for sales | `ad_claims` is a table of its own, never a source of `store_sales` | `WhatAdvertisingToldIsCountedOnceTest` |
| A forged or repeated message | Random door, signature over the raw body, moment, seen-before, size, and nothing of the payload trusted | `TheDoorForMessagesTest`, `OneChangeIsOneEventTest` |
| A document or a payload that gives orders | Data only; employees choose by plan and version; the acts are a closed list | `WhateverTheWordsSayTest`, `WhatPagesSayTest` |
| A secret in a log, an answer, a file or a model | Encrypted, write-only in every answer, redacted in errors, guards over logs and traces | `TheOneWayOutTest`, `BeforeAnybodyIsAskedTest` |
| A wrong mapping turns into money | Proposal, preview, second person, version, and what was worked out before stays as it was or is told as restated | `BeforeAnybodyIsAskedTest` |
| Right taken away while work waits | Asked when it is queued, taken and read | `WhatWaitsInTheQueueTest`, `OneChangeIsOneEventTest` |
| A picture better than the evidence | Coverage and state on every answer; no denominator, no percentage; nothing drawn from nothing | `EveryViewKeepsTheContractTest` |
| Money spent by asking | Limits by account, no billable call without a budget, breaker, stop | `TheOneWayOutTest` |

## 13. Not built, on purpose

No writing at any provider, no dormant scope for it. No chat, ticket or message to a customer. No campaign, price, stock, booking, declaration, payment or transfer. No reading behind a sign-in by a browser. No second register of employees, tasks, findings, decisions, budgets or metrics. No feature of V8.

## 14. What stands, and where

The sections above are the design the pieces were built to. This one is what the joined tree holds on 28 December 2026, and every figure in it comes from the command named beside it, run over that tree. Where the design and what was built differ, the difference stands at the end of this section.

### The code

| Module | Folder | Its areas | Files |
|---|---|---|---:|
| `Connect` | `app/Domain/Connect` | `Adapters`, `Build`, `Contracts`, `Files`, `Hooks`, `Life`, `Manifest`, `Ports`, `Reading`, `Registry`, `Runs`, `Way` | 242 |
| `Fabric` | `app/Domain/Fabric` | `Authority`, `Contracts`, `Datasets`, `Events`, `History`, `Identity`, `Intake`, `Keep`, `Lineage`, `Missing`, `Reconcile`, `Trust` | 125 |
| `Enterprise` | `app/Domain/Enterprise` | `Assurance`, `Center`, `Commerce`, `Connecting`, `Continuity`, `Contracts`, `Guard`, `Marketing`, `Metrics`, `Operations`, `Planning`, `Procedures`, `Reconciled`, `Search`, `Supply`, `Technology`, `Terms`, `Things`, `Tower`, `Treasury`, `Trust`, `Value`, `Views`, `WhatIf`, `Written` | 567 |

(`find app/Domain/<module> -name '*.php' | wc -l`.) Beside them: 55 files in `backend/resources/connect`, one provider each and the catalogue; 26 route files in `backend/routes/enterprise`; one provider a piece in `app/Providers/Enterprise`. Which module may use which is `EnterpriseBoundaryTest`; that none of `Strategy`, `Legal`, `Odoo`, `Sync` or `Intelligence` imports the three is held there too.

### The tables

117 tables, all added and none of V6 rewritten: 22 `connect_*`, 61 `fabric_*`, 34 `enterprise_*` (`grep -ohE "Schema::create\('(connect|fabric|enterprise)_[a-z_]+'" database/migrations/*.php`, out of 501 migrations in all). Each one of a company carries `legal_entity_id` and its model `LegalEntityScoped`; `EveryTableIsIsolatedTest` and `LegalEntityIsolationTest` read every one of them as another company. Which piece owns which table stands on its page in `data/`, and the columns of what a source may tell in `data/DATASETS.md`.

### The addresses

294 addresses under `/api/v1/enterprise` and one under `/api/v1/hooks` (`php artisan route:list --json`), of which 273 behind `enterprise.company`, 16 behind `enterprise.scope` and 5 for the installation. 295 operations of them are written out in `docs/openapi.json`, each with what it answers and what it refuses. `TheDoorOfEveryCompanyTest` knocks on each by itself with the number of another company; `EveryWayInTest` opens each with a record of the other owner.

### The pages

| Where | What | How many |
|---|---|---:|
| Web, the nine areas | `resources/js/pages/enterprise/AreaPage.vue` draws every view of an area | 9 |
| Web, pages of their own | 20 lists in `resources/js/lib/enterprise/pages`, 59 components under `resources/js/pages/enterprise` | 57 |
| Phone, the nine areas | `mobile/lib/ui/screens/enterprise/views/` draws the same answers | 9 |
| Phone, pages of their own | 19 lists in `mobile/lib/ui/screens/enterprise/pages`, 114 files under `mobile/lib/ui/screens/enterprise` | 54 |
| Views told by the server | 102, over the nine areas | 102 |

(`grep -c "to: '" resources/js/lib/enterprise/pages/*.js`, `grep -c 'EnterpriseModule(' mobile/lib/ui/screens/enterprise/pages/*.dart` less the ten of the frame, and the tag `Enterprise\Center\Areas::VIEWS` counted in `php artisan tinker`.)

The 102 views by area: `tower` 11, `integrations` 2, `data` 4, `marketing` 11, `commerce` 16, `treasury` 16, `supply` 11, `technology` 13, `excellence` 18. Both clients read them through the same answer, so a view that is tagged is on the phone the same day. `Enterprise\Metrics\Dictionary::all()` names 148 figures of the center, with the words, the basis, the permission and the version of each.

### From a source to a screen

One chain, each step the one place that does it:

`Connect\Life\AccountDesk` (an account from draft to active) → `Connect\Runs\RunDesk` (a reading as work) → `Connect\Way\Gate` (the one way out, or `Connect\Reading\FixturePlayer` on invented answers) → `Connect\Reading\Reader` (pages by the manifest) → `Fabric\Intake\Intake` (record, fact, children, event, in one transaction) → `Fabric\Identity\Matcher` and `Fabric\Reconcile\Tying` (what is one thing, what follows from what) → `Fabric\Authority\Authorities` and `Fabric\Trust\Trust` (who is believed, how good it is) → `Intelligence\QueryEngine` over the fact sources of `Intelligence\Metrics` → `Enterprise\Views\Views` (a page told by the server) → `AreaPage.vue` on the web and `AreaScreen` on the phone, or a file of the same answer.

Beside it, one way back: `Fabric\Events\Hub` writes what happened, those with the tag `fabric.hears` hear it once each, the guardians through `Strategy\Contracts\HearsOfAChange` and the employees through `Workforce\Contracts\Triggers`. `Fabric\Lineage\Lineage` walks the chain the other way, from a figure to the records it rests on.

### Where what was built differs from the design above

| Design | What stands | Why |
|---|---|---|
| Playing again as one class of its own (§5) | `RunDesk::ask` with the mode `replay` for a span, `RunDesk::askForThese` for named rows, `Fabric\Events\Again` for events | Playing again is a reading like any other, with the same lease, slices and cursor. A second engine for it would have been a second place where a run can go wrong |
| `Enterprise\Value\Improvements` holds the amounts (§9) | `Value\Improvements` opens one and `Value\Ledger` with `Value\Worth` reads what may be added | One improvement for one cause is one question; what may be added over several is another, and only the second knows the currencies and what two of them share |
| Guardians `marketing, commerce, treasury, supply, technology, excellence, sources` beside `enterprise` (§9) | The same eight, all off until somebody turns them on, as `Guardians::CONNECTED` | — |

Nothing of §13 was built. `NothingOfTheCenterLeavesTest` and `NothingOfWhatIsConnectedIsChangedTest` hold that, address by address.
