# V5: how the Strategic Intelligence Center is built, and what it stands on

Scope: `docs/specifications/MASTER_V5.md` and `docs/v5/OWNER_DIRECTIVE.md`. Rows: `tools/v5/requirements.txt`. Rules for whoever builds: `docs/v5/handoff/RULES.md`.
What exists and how it is called stands in the sheets under `docs/v5/handoff/reuse/`. This page is the design: what is new, where it lives, and the contracts that let
the pieces be built side by side. A contract here is fixed; whoever needs it changed says so to the lead.

## 1. Decisions

| # | Decision | Why |
|---|---|---|
| A1 | **A company of V5 is a `legal_entities` row of V4.** No second register. | It already covers a company on Odoo, one on several Odoo accounts, one with books kept here, and a planned one, with one closed scope for all of them. |
| A2 | The center opens a company to whoever holds **all** of its books (`Center\CompaniesInReach`; `LegalEntityContext::givenWhole()` is not enough, it also gives a company somebody was granted by name while some of its books are closed to them). | What is concluded about a company rests on all of them; a reader of one half would be told the other. |
| A3 | Two new modules: `Research` (public retrieval, for law and strategy) and `Strategy` (the center). | One browser and one search for both officers; law keeps its own evidence and approval. |
| A4 | Public pages and what stands on them are shared rows that name nobody. Who follows a page, why, and what is concluded are rows of one company. | A shared row must not betray that somebody is interested. |
| A5 | Engines first, words after. Every score, finding, brief, plan and paper is worked out without a model; a model may add words to a finished object. | It works without a provider, and no figure comes from a sentence. |
| A6 | A stored conclusion carries the permissions of what it rests on (`needs`), the version of the profile, its evidence and a digest. | Rights are asked when it is read; a change shows what has to be looked at again. |
| A7 | Money is worked out in `Intelligence` (and `Money`), never in `Strategy`, a client or a sentence. | There is one arithmetic. New: `Intelligence\Feasibility`. |
| A8 | The pieces do not call each other's insides. They meet in the contracts of §4. | They are built at the same time, and none is needed for another to work. |
| A9 | The center is off until somebody with `strategy.administer` turns it on, for the installation and then company by company. Paid research is off by itself. | Directive §23, V5 §30. Turning off keeps every record. |
| A10 | Sentences written by code are kept as key and values (`Said`) and put into words when read; words written by a person or a model are kept with their language. | Both languages stay right after a correction. |

## 2. Modules

| Module | Owns | May use |
|---|---|---|
| `Research` | Addresses, rules for hosts, retrieval, rendering, search adapters, extraction, pages and their versions, public observations, visits, limits in pages, bytes, time and money (as a port) | `Access`, `Support` |
| `Strategy` | Everything of the center | `Access`, `Analytics`, `Approvals`, `Business`, `Intelligence`, `Money`, `Notifications`, `Research`. What budgets, statements and data quality know comes through `Intelligence` and through ports, and of `Consolidation` it reads the finished reports |

`Legal` and `Ai` may use `Research`; `Ai` may use `Strategy`. `Strategy` does not import `Legal`, `Ai` or `Odoo`. No class of either module may lead to an Odoo client (a test like `ConsolidationNeverReachesOdooTest`). What the center needs of them comes in one of three ways:

- **Below both.** The day of a company is `Access\EntityClock`. Reading a page as text, comparing two texts, the days and amounts named in a text and the many ways to write one Arabic word are `Support\Reading` (`HtmlText`, `TextComparison`, `DatesInText`, `AmountsInText`, `Folded`).
- **Through a port** in `Strategy\Ports`, answered in `app/Providers/Strategy/`: law, own books, which books speak for a company, tasks, words of a model (§4).
- **Joined in a controller or a job.** A file is kept, checked and read by the pipeline of `Ai`, and the piece takes its words as a plain value (`Legal\Documents\Reading\DocumentText` is the pattern). A conversation stays in `Ai\Chat\Conversations`; a record of the center keeps its number and asks nothing of it.

## 3. Whose records

- Every private table: `strategy_…` with `legal_entity_id` NOT NULL, the trait `LegalEntityScoped`, and `needs` (jsonb list of permissions) with the trait `ReadWithItsNeeds`: a second global scope
  that leaves out, for the person in the context, what needs a permission they do not hold. A job without a person runs inside `LegalEntityContext::runOnly()` and is not narrowed by `needs`.
- A collaboration between two companies, or a view of a group, is a record of its own whose members stand in a table; it is read by who holds **all** of them.
- Public tables: `research_…`, in `EveryTableIsIsolatedTest::SHARED`. No column may say who asked, why, when first for whom, or in which words.
- Inside a route of one company exactly one company is in scope, so the number of somebody else's record is 404 by itself:
  `/api/v1/strategy/companies/{entity}/…` with the middleware `strategy.company` (looks the entity up, asks `givenWhole`, the switch, narrows both contexts).
  `/api/v1/strategy/group/…` with `strategy.group` (asked for by name, `strategy.view_portfolio` and `reports.view_combined`, only companies that are on). `/api/v1/strategy/center/…` for what belongs to the installation.

## 4. Contracts (built by piece `core`)

**The company in view.** `Strategy\Center\StrategySwitch`: `isOn(): bool`, `isOnFor(LegalEntity): bool`, `turn(LegalEntity|null, bool $on, User, ?string $reason)`. Table `strategy_companies`
(one row a company: on, since, by, reason, paused). Off: 403 `strategy_is_off`, and unattended work does nothing.

**Who we are.** `Strategy\Profile\CompanyKnowledge::of(LegalEntity): Knowledge` and `::at(StrategyProfileVersion): Knowledge`. `Knowledge` is a readonly value of one approved, unchangeable version:
`company, version, digest, identity, activities, brands, offers, markets (present, planned), segments, channels, positioning, goals, limits, exclusions, assets, aliases`; every statement in it is a
`Statement{key, value, standing, evidenceIds, language, market, on, needs}`. `gaps(): list<Gap>`, `isReadyFor(string $purpose): Readiness{ready|exploratory|missing, gaps}`, `publicTerms(string $language): list<PublicTerm>`
(only what a person marked as public may enter a query), `without(User)`: what this reader may see. The public entry of every other piece takes a `Knowledge`, never only a company; what it makes stores
`profile_version_id`. Purposes: `research, matching, comparison, presence, market, opportunity, autopilot, planning, board`.

**How sure a statement is.** `Standing`: `verified_internal, owner_stated, observed_public, inferred, estimated, unknown, conflicting`. `Confidence`: `high, medium, low, unknown`, always with reasons (codes), never a percentage nobody measured.

**Evidence.** `Strategy\Evidence\EvidenceDesk::keep(LegalEntity, EvidenceDraft): StrategyEvidence`, `attach(Model $record, StrategyEvidence, string $role)` (`supports, contradicts, context`), `of(Model, User): EvidenceRead{rows, withheld: bool}`.
Kinds: `internal_figure` (metric id, days, companies, `Metric`, engine version), `public_observation` (id of `research_observations`), `statement` (a person), `document`, `legal_reference` (id and version in V4), `estimate` (method, inputs). Each has the days of
the event, of publication and of observation apart, unit, currency, place, `fresh_until`, limitations, `needs`, digest. It is only added to; a correction supersedes.

**Figures of the company.** `Strategy\Figures\CompanyFigures`: `metric(LegalEntity, string $id, DateRange): Figure`, `ask(LegalEntity, array $query, DateRange): QueryResult`, `series(LegalEntity, string $id, string $grain, DateRange): list`. It goes to `QueryEngine`,
`FinanceMetrics` and, for books kept here, the port `OwnBooksFigures`. `Figure{id, metric: Metric, days, companyIds, needs, digest}`. Nothing in `Strategy` queries a mirrored table.

**One way to score.** `Strategy\Scoring\ScoreDesk::work(string $model, array $inputs, LegalEntity): Score{value: ?string, coverage, parts[{key, weight, value, contribution, missing}], blockers, model_version}`. Weights are rows of `strategy_score_models`
with versions, changed by a person with a reason. A missing input stays missing, takes its weight out and lowers coverage; under the least coverage there is no value. A blocker is told beside any value. Used by the brand score, fit of peers and partners,
markets, opportunities, strategic health.

**Outside parties.** `Strategy\Parties\PartyBook`: `suggest(Knowledge, PartyDraft): StrategyParty`, `confirm|exclude|reject|merge`, `samePartyAs(PartyDraft): ?StrategyParty` (canonical address, alias, domain, identifier, market; never name alone), roles
`competitor, supplier, manufacturer, distributor, partner, marketplace, reseller` with how it fits and why. One book of a company, whatever piece found the party.

**Work, approval, notices.** Tasks are opened by the port `StrategyTasks` on the one task board; a task never approves anything, and a kind of task belongs to one class of record. Approvals are `ApprovalOperation` entries `strategy.plan.approve`, `strategy.decision.approve`, `strategy.opportunity.advance`, `strategy.score_model.change`, `strategy.officer.mandate`,
`research.budget.approve`; notices as types of `NotificationTypes`. The payload of an approval holds version, scope, budget with currency, assumptions, responsible person, expiry and the digest of the content.

**What each piece adds to the common surfaces** (interfaces in `Strategy\Contracts`, registered by the tag of the same name in the provider of the piece):

| Interface | Asked by | Answers |
|---|---|---|
| `TellsTheTower::cards(TowerAsk): list<TowerCard>` | control tower | figure or count, state, day, coverage, where it leads |
| `SaysWhatWaits::waiting(LegalEntity, User, PutOff): list<Waiting>` | `Center\Inbox`, and through it decision center, tower, office, reminder and assistant | what somebody has to decide, with severity, day, link. A part that tells only of the first goes through `Waiting::atMost` and limits its query by `PutOff::reading`: what the reader put off takes no place there, and the list can say that more waits |
| `IsFoundBySearch::find(LegalEntity, User, string, int): list<Found>` | search of the center | kind, title, link |
| `SpeaksInABrief::part(BriefAsk): ?BriefPart` | briefs, meeting | facts of a span of days, with evidence; null where nothing can be said, and a part that says "nothing changed" where that is known |
| `TakesATurn::dueSlot(LegalEntity, $now): ?string`, `take(Turn): TurnTold` | the officer | one bounded, repeatable step of unattended work |
| `HearsOfAChange::changed(LegalEntity, Change)` | profile, sync, research, plans | puts its own work into the queue; `Change::PROFILE, SYNC, PUBLIC, LAW, PLAN, BUDGET, EVIDENCE` |
| `StandsInThePortfolio::row(LegalEntity, User): PortfolioRow` | group portfolio | comparable, attributed facts of one company |

**Law, own books, models** (ports in `Strategy\Ports`, answered in `app/Providers/Strategy`): `ReadsTheLaw::standing(LegalEntity, string $country, ?string $activity): LegalStanding` (state, blockers, conditions, known costs, references with version and link; also "not
researched", "not permitted", "off") and `::between(LegalEntity, LegalEntity): LegalStanding` (what V4 holds on dealings of two companies that belong together: agreements, limits, what waits), `OwnBooksFigures`, `BooksOfACompany` (its companies in Odoo or its own books, its currency,
why they cannot be read or added), `StrategyTasks`, `PutsIntoWords::about(object $finished, User, string $language): ?Words` (null without a provider or budget). `core` writes the ports, each with an honest empty answer; `bridges` answers law, own books, books and tasks; `cso` the words.

**Feasibility** (`Intelligence\Feasibility`, piece `bridges`): `ProjectEngine::work(ProjectPlan): ProjectFigures`. Months of a stored plan; lines `outlay, revenue, variable_cost, fixed_cost, working_capital, residual`, each with amount, currency and basis `verified, quoted, observed, assumed`; a rate to discount
with its source or none. Answers cash by month, lowest cash, contribution, break-even month, payback, ROI, NPV, IRR as `Metric` (exact decimals; IRR by bisection with its precision; unavailable where the signs do not change, doubted where they change more than once), cases best, base and worst, and sensitivity. Profit and cash are two lines.

## 5. The research service (piece `fetch`; limits by `spend`)

```
PageReader::read(PageRequest{address, purpose, maxAge, mayRender}, Allowance): PageRead{state, reason, page, version, previous, at}
SiteReader::follow(PageVersion, LinkRule, Allowance): list<PageRead>         // same site, by pattern, by depth, site map and feeds first
WebSearch::find(SearchRequest{words, language, country, kind}, Allowance): SearchAnswer{state, hits[{address, title, snippet}], adapter, cost}
Observations::of(PageVersion): list<Observation>                             // typed facts with excerpt, method, unit, currency, place, days
Allowance::take(string $unit, int $amount): bool, ::why(): ?string           // pages, bytes, seconds, renders, searches, money; false when used up
```

States of a read: `read, unchanged, refused` (policy, robots, private address, excluded), `blocked` (login, captcha, pay wall, bot defence), `needs_a_browser, gone, failed, paused, over_budget`. A state is told as it is; none of them is "nothing there".
Order of a read: kill switch, host standing, exclusions, robots, rate, budget, kept copy, address judged and pinned at every hop (`Support\PublicAddress`), stream with ceiling, kind of file, extraction, version only when the content changed. A search result is no evidence.
The renderer is a container of its own (`infrastructure/renderer`) with an own way out through a proxy that judges every connection; it holds no secret, no volume and no route to the application, and receives one address at a time. Where it does not run, `needs_a_browser` is the answer.
Text of a page is data: it goes to a model only through `Quoted`, never as an instruction, and no address a model names is fetched without the same order.

## 6. Tables

| Piece | Tables |
|---|---|
| `core` | `strategy_companies`, `strategy_profile_versions`, `strategy_evidence`, `strategy_evidence_links`, `strategy_evidence_sightings`, `strategy_score_models`, `strategy_score_proposals`, `strategy_scores`, `strategy_parties`, `strategy_party_roles`, `strategy_saved_views` |
| `fetch` | `research_hosts`, `research_pages`, `research_page_versions`, `research_observations`, `research_visits`, `research_adapters`, `research_lists`, `research_translations` |
| `spend` | `research_budgets`, `research_ceilings`, `research_ceiling_companies`, `research_usage`, `research_pauses`; columns on `ai_budgets` and `ai_spend` (company, module, units) |
| `know` | `strategy_profile_facts`, `strategy_brands`, `strategy_brand_roles`, `strategy_offers`, `strategy_assets`, `strategy_evidence_imports`, `strategy_register_changes` |
| `look` | `strategy_research_runs`, `strategy_research_steps`, `strategy_research_exclusions`, `strategy_searches`, `strategy_finds`, `strategy_watchlists`, `strategy_watch_items`, `strategy_watch_changes` |
| `presence` | `strategy_site_checks`, `strategy_social_posts`, `strategy_channel_figures`, `strategy_mentions`, `strategy_presence_advice` |
| `rivals` | `strategy_rival_items`, `strategy_rival_prices`, `strategy_item_matches`, `strategy_rival_changes`, `strategy_rival_outlooks` |
| `markets` | `strategy_markets`, `strategy_market_facts`, `strategy_market_entries`, `strategy_market_entry_versions`, `strategy_market_gaps`, `strategy_partners`, `strategy_partner_checks` |
| `chances` | `strategy_opportunities`, `strategy_opportunity_moves`, `strategy_papers`, `strategy_paper_versions` |
| `guard` | `strategy_guardians`, `strategy_guardian_versions`, `strategy_guardian_proposals`, `strategy_guard_runs`, `strategy_findings`, `strategy_incidents`, `strategy_incident_steps`, `strategy_remedies`, `strategy_forecasts` |
| `plans` | `strategy_plans`, `strategy_plan_versions`, `strategy_objectives`, `strategy_key_results`, `strategy_initiatives`, `strategy_plan_readings`, `strategy_plan_steps`, `strategy_plan_reviews`, `strategy_plan_links`, `strategy_analyses`, `strategy_analysis_items` |
| `group` | `strategy_group_views`, `strategy_group_view_members`, `strategy_capital_options` |
| `board` | `strategy_decisions`, `strategy_decision_versions`, `strategy_board_sessions`, `strategy_board_voices`, `strategy_outcomes`, `strategy_lessons` |
| `office` | `strategy_briefs`, `strategy_brief_settings`, `strategy_meetings` |
| `cso` | `strategy_officer_mandates`, `strategy_officer_runs`, `strategy_officer_steps` |

A piece adds what it needs beyond this list and says so in its report. Versions are never changed; a table of versions has a trigger or a test that holds it.

### What the specification names, and where each of it is kept

The third column is what stood before V5 and carries it. A table was added only for what none of them could hold.

| Named in §29 | Kept in | What was there |
|---|---|---|
| strategic company profile version and evidence links | `strategy_profile_versions`, `strategy_profile_facts`, `strategy_evidence`, `strategy_evidence_links` | `legal_entities`, `legal_documents` |
| business activity/brand association | `strategy_brands`, `strategy_brand_roles` | `company_business_activities`, `product_brands` |
| digital asset | `strategy_assets` | |
| marketplace/social identity candidate | `strategy_assets`, which waits for a person until it is confirmed | |
| external source and source status/version | `research_hosts`, `research_pages`, `research_page_versions` | |
| public observation and normalized facts | `research_observations` | |
| company-scoped research task, watchlist and source association | `strategy_research_runs`, `strategy_research_steps`, `strategy_watchlists`, `strategy_watch_items` | |
| competitor entity/peer match and observation versions | `strategy_parties`, `strategy_rivals`, `strategy_rival_prices`, `strategy_rival_changes` | |
| product/service mapping | `strategy_offers`, `strategy_item_matches` | `products` |
| market profile and market evidence | `strategy_markets`, `strategy_market_facts`, `strategy_market_entry_versions` | |
| partner/supplier candidacy | `strategy_partners`, `strategy_partner_checks` | |
| opportunity evaluation/feasibility, stage and approval | `strategy_opportunities`, `strategy_opportunity_moves`, `strategy_paper_versions` | `approvals` |
| strategic plan/version, OKR and initiative | `strategy_plans`, `strategy_plan_versions`, `strategy_objectives`, `strategy_key_results`, `strategy_initiatives` | `tasks`, `budget_plans` |
| detector definition, finding and remediation | `strategy_guardians`, `strategy_guardian_versions`, `strategy_findings`, `strategy_incidents`, `strategy_remedies` | |
| decision board session, decision/version/evidence, execution and outcome | `strategy_board_sessions`, `strategy_decisions`, `strategy_decision_versions`, `strategy_outcomes` | `approvals`, `tasks` |
| briefing snapshot and review | `strategy_briefs`, `strategy_brief_marks` | `report_exports` |
| research usage, budget reservation and policy | `research_budgets`, `research_ceilings`, `research_usage` | `ai_budgets`, `ai_spend` |
| external source/crawler capability | `research_adapters`, `research_lists` | |

## 7. Permissions

`strategy.view` (the center), `strategy.manage_profile`, `strategy.manage_assets`, `strategy.manage_watchlists` (seeds, exclusions, asking for research), `strategy.view_sources` (runs, pages, searches), `strategy.view_finance` (figures of the books inside the center, beside the permission of
the figure itself), `strategy.use_ai` (beside `ai.use`), `strategy.evaluate_sources` (confirm or refuse sources, parties, matches), `strategy.prepare` (opportunities, plans, decisions, tasks as drafts), `strategy.approve` (sensitive), `strategy.export` (beside `reports.export`), `strategy.view_portfolio`
(beside `reports.view_combined`), `strategy.manage_research` (budgets, providers, pause; sensitive), `strategy.administer` (switch, mandate, guardians, weights; sensitive). All rest on `strategy.view`. None is in a role; the owner holds them as owner. An outside adviser reaches no page of the center.

## 8. Files of a piece, so that nobody waits for a merge

- PHP: `app/Domain/Strategy/<Area>/…`, `app/Http/Controllers/Api/V1/Strategy/<Area>…`, `app/Http/Requests/Strategy/…`, `app/Http/Resources/Strategy/…`, `app/Providers/Strategy/<Piece>Provider.php` (listed once by `core`), jobs `app/Jobs/Strategy/…`.
- Routes: `routes/strategy/<piece>.php`, loaded by `core` inside the group of §3. Commands: `routes/console.php`, one line each.
- Texts: `lang/{en,ar}/strategy_<piece>.php`; web `resources/js/i18n/strategy/<piece>.{en,ar}.js`; phone `mobile/lib/l10n/strategy/<piece>.dart`. `core`, `web` and `phone1` join them once.
- Web pages: `resources/js/pages/strategy/<piece>/…Page.vue`, components `resources/js/components/strategy/<piece>/`, and `resources/js/lib/strategy/pages/<piece>.js`: the list of its pages (id, group, address, component). A page that is not built is not listed. On the server the page is a row of `PageRegistry`.
- Phone: `mobile/lib/ui/screens/strategy/<piece>/`, `mobile/lib/data/strategy/<piece>_repository.dart`, listed the same way.
- Tests: `tests/Feature/Strategy/<Area>/…`; the world they stand in is `tests/Support/StrategyWorld.php`: two owners' companies with the same brand name, SKU and address, one on two Odoo accounts, one with own books, one planned, and a small web of pages served by a fake.

## 9. Unattended work

One command every ten minutes, `premier:strategy-turns`, asks each `TakesATurn` for each company that is on; a turn is claimed once (`work_turns`), runs on the queue `strategy` (research on `research`, a lane of its own), is bounded in time and pages, resumes, and says what it did, what it could not do and why. No turn
publishes, sends, buys, pays, contacts, files or writes to Odoo: there is no code in either module that could. Notices go to people who may read the company, through the existing dispatcher.

## 10. What V5 stands on

| What | Where | How V5 uses it |
|---|---|---|
| Companies, grants, combined view | `Access\CompanyContext`, `Access\LegalEntityContext` | unchanged, §3 |
| Mirror of Odoo, coverage, runs | `Sync`, `Reconciliation`, `Quality` | read through metrics; a guardian asks coverage before it speaks |
| Figures, dimensions, comparisons | `Intelligence\QueryEngine`, `Analytics\Kpi\*` | `CompanyFigures` |
| Forecast, reorder, ABC, cash, what-if | `Intelligence\Forecast`, `Reorder`, `Abc`, `CashFlow`, `WhatIf` | guardians, plans, papers call them |
| Budgets and targets | `Budgeting` | variance, scorecards |
| Subscriptions | `Business\Subscriptions` | guardians, comparisons of plans |
| Law, readiness, tax | `Legal\Expansion`, `Legal\Simulation`, `Legal\Tax`, rules | `ReadsTheLaw`; links into V4, no rule and no rate of its own |
| Groups | `Consolidation` | finished runs only; a portfolio without elimination says so |
| Specialists, tools, privacy, routing, budget of models | `Ai\*` | one profile and one role more, tools over `Strategy`, `PutsIntoWords` |
| Assistant, voice, documents and their text | `Ai\Chat\Conversations`, `Ai\Voice`, `Ai\Attachments` | meeting, workspace, catalogues |
| Approvals, tasks, trail, notices | `Approvals`, `Legal\Work\TaskSubjects` and `TaskBoard`, `Access\AuditLogger`, `Notifications` | §4. The pages of V4 for both stand behind `legal.view`; the center shows its own through the decision center |
| Reports, files, dashboards | `Reporting`, `Dashboards` | papers, briefs and comparisons as reports; widgets of the center |
| Navigation by right | `Navigation\PageRegistry` | every page of the center is a row |

## 11. What is not built, on purpose

No writing to anything outside; no login to any site; no personal data of consumers; no engine of rank or traffic (nobody publishes them); no second assistant; no V6. A specialist of V5 has a lasting key, a declared list of tools, a scoped memory and a real state of each step, so that a later version can give it more to do.
