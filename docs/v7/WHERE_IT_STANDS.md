# Where everything of V7 stands

Written by `python3 tools/v7/where.py` out of the code. How the parts belong together and why stands in [the architecture](ARCHITECTURE_AND_REUSE.md).

## The way of a fact

1. A source answers a question its manifest names (`Connect`), or somebody brings in its file. Nothing else leaves the platform.
2. `Fabric\Intake\Intake` takes the page in whole or not at all: every state once, with who said it, when, and under which mapping.
3. What is one thing is linked, what follows from what is tied, who is believed is asked, and what happened is told once (`Fabric`).
4. `Intelligence` counts figures of the facts and of the books, with how sure each is. The older figures read nothing new.
5. `Enterprise` makes views, cases, findings, plans and scenarios of them, for the reader who asks and the companies they hold.
6. Guardians and employees read the same views, propose, and wait for a person. What came of a decision is written beside it.

## Folders of `app/Domain`

| Module | Folder | Files |
|---|---|---|
| Connect | Adapters | 45 |
| Connect | Build | 23 |
| Connect | Contracts | 21 |
| Connect | Files | 47 |
| Connect | Hooks | 9 |
| Connect | Life | 21 |
| Connect | Manifest | 11 |
| Connect | Ports | 3 |
| Connect | Reading | 21 |
| Connect | Registry | 2 |
| Connect | Runs | 21 |
| Connect | Way | 19 |
| Fabric | Authority | 8 |
| Fabric | Contracts | 23 |
| Fabric | Datasets | 6 |
| Fabric | Events | 20 |
| Fabric | History | 3 |
| Fabric | Identity | 18 |
| Fabric | Intake | 7 |
| Fabric | Keep | 3 |
| Fabric | Lineage | 4 |
| Fabric | Missing | 1 |
| Fabric | Reconcile | 28 |
| Fabric | Trust | 6 |
| Enterprise | Assurance | 15 |
| Enterprise | Center | 7 |
| Enterprise | Commerce | 16 |
| Enterprise | Connecting | 7 |
| Enterprise | Continuity | 14 |
| Enterprise | Contracts | 14 |
| Enterprise | Guard | 28 |
| Enterprise | Marketing | 39 |
| Enterprise | Metrics | 11 |
| Enterprise | Operations | 48 |
| Enterprise | Planning | 25 |
| Enterprise | Procedures | 12 |
| Enterprise | Reconciled | 3 |
| Enterprise | Search | 1 |
| Enterprise | Supply | 41 |
| Enterprise | Technology | 36 |
| Enterprise | Terms | 26 |
| Enterprise | Things | 13 |
| Enterprise | Tower | 44 |
| Enterprise | Treasury | 26 |
| Enterprise | Trust | 19 |
| Enterprise | Value | 24 |
| Enterprise | Views | 54 |
| Enterprise | WhatIf | 37 |
| Enterprise | Written | 7 |

## Tables, by migration

Each belongs to one legal entity unless the page about it says why not.

| Day | What | New | Changed |
|---|---|---|---|
| 2027-08-01 | who may open the connectivity center | none | none |
| 2027-08-01 | an account at a provider and what is found in it | `connect_accounts`, `connect_sources` | none |
| 2027-08-01 | what this release sets aside waits in a table of its own | `set_aside_by_v7` | none |
| 2027-08-01 | the connectivity center is turned on for each company | `enterprise_switches` | none |
| 2027-08-02 | what a source said is kept with every state it had | `fabric_records`, `fabric_person_keys`, `fabric_keep_rules` | none |
| 2027-08-02 | what was sold | `fabric_orders`, `fabric_order_lines`, `fabric_returns`, `fabric_return_lines`, `fabric_listings`, `fabric_promotions` | none |
| 2027-08-02 | what was paid and paid out | `fabric_charges`, `fabric_refunds`, `fabric_disputes`, `fabric_payouts`, `fabric_payout_items` | none |
| 2027-08-02 | what the bank says | `fabric_balances`, `fabric_movements` | none |
| 2027-08-02 | what is on its way and in store | `fabric_parcels`, `fabric_parcel_events`, `fabric_stock`, `fabric_supplies`, `fabric_supply_lines`, `fabric_freights`, `fabric_freight_lines`, `fabric_freight_costs`, `fabric_defects` | none |
| 2027-08-02 | how it was found | `fabric_campaigns`, `fabric_creatives`, `fabric_ad_days`, `fabric_ad_claims`, `fabric_web_days`, `fabric_search_days` | none |
| 2027-08-02 | what runs and what it costs | `fabric_subscriptions`, `fabric_plans`, `fabric_bills`, `fabric_cost_lines`, `fabric_usage_days`, `fabric_service_checks`, `fabric_incidents`, `fabric_resources`, `fabric_work_items`, `fabric_case_events` | none |
| 2027-08-03 | the right to read an account and what was changed of it | `connect_secrets`, `connect_hosts`, `connect_changes`, `connect_evidence` | none |
| 2027-08-03 | a source is held back until it was seen again | none | `connect_sources`, `connect_changes` |
| 2027-08-04 | a source is read by a rhythm and each reading stands with what came of it | `connect_streams`, `connect_runs`, `connect_run_keys`, `connect_refused` | none |
| 2027-08-04 | reading can be stopped for an account a provider or a company | `connect_stops` | none |
| 2027-08-04 | a reading has one job and goes on where another broke off | none | `connect_runs`, `connect_streams` |
| 2027-08-05 | which things are one | `fabric_entities`, `fabric_entity_links`, `fabric_entity_changes` | none |
| 2027-08-05 | what was said of a thing is found by it | none | none |
| 2027-08-05 | when a company had a source before | none | `connect_sources` |
| 2027-08-06 | what follows from what and where it does not agree | `fabric_ties`, `fabric_tie_looks`, `fabric_case_rules`, `fabric_cases`, `fabric_case_steps` | none |
| 2027-08-07 | who is believed and whether they agree | `fabric_authorities`, `fabric_authority_voices`, `fabric_trust_targets`, `fabric_conflicts`, `fabric_drifts`, `fabric_told_figures` | none |
| 2027-08-07 | two that were held for one order are told apart | none | `fabric_conflicts` |
| 2027-08-08 | the parts of a fact are found by their source | none | none |
| 2027-08-08 | whose the moment of a state is stands with it | none | `fabric_records` |
| 2027-08-09 | a provider may knock with a message | `connect_hooks`, `connect_hook_refusals`, `connect_deliveries` | `connect_changes` |
| 2027-08-09 | what happened is told once to each who hears | `fabric_events`, `fabric_event_turns`, `fabric_event_follows`, `fabric_event_replays`, `fabric_event_replayed` | none |
| 2027-08-10 | statements and tables are brought in by hand | `connect_mappings`, `connect_imports`, `connect_import_rows` | none |
| 2027-08-10 | what the books of another program say | `fabric_ledger_lines` | `fabric_ledger_`, `fabric_ledger_entries` |
| 2027-08-10 | a file can be taken back whole | none | `connect_import_rows` |
| 2027-08-10 | what took a movement back is found by its name | none | none |
| 2027-08-10 | a person says again whose a source is | none | `connect_sources` |
| 2027-08-10 | a part of a payout names the order beside its payment | none | `fabric_payout_items` |
| 2027-08-10 | a claim says whether figures are made of it | none | `fabric_ad_claims` |
| 2027-08-12 | a connector is written here in versions | `connect_manifests`, `connect_proposals` | none |
| 2027-08-13 | an account has a life and asking may have a price | `connect_budgets`, `connect_spendings` | `connect_accounts`, `connect_changes` |
| 2027-08-14 | where a report lies somebody says yes to | `connect_storages` | `connect_changes` |
| 2027-08-15 | what an advertisement is about and what was tried | `enterprise_creative_themes`, `enterprise_experiments` | none |
| 2027-08-15 | the days a source tells of are found at once | none | none |
| 2027-08-15 | when the plan of an experiment was written down | none | `enterprise_experiments` |
| 2027-08-16 | the countries that ordered are found along an index | none | none |
| 2027-08-16 | a person says below what an article is not sold and why prices differ | `enterprise_price_rules` | none |
| 2027-08-17 | what a person says of money at the bank | `enterprise_restrictions`, `enterprise_movement_words`, `enterprise_account_journals` | none |
| 2027-08-17 | the last balance beside a movement | none | none |
| 2027-08-18 | what a company says of its stores and suppliers | `enterprise_supply_rules`, `enterprise_stock_looks` | none |
| 2027-08-18 | the days a source tells of parcels are found at once | none | `fabric_parcels` |
| 2027-08-18 | one parcel is found by its number whoever tells of it | none | `fabric_parcels` |
| 2027-08-19 | what a project is measured against and whose a cost is | `enterprise_project_plans`, `enterprise_project_plan_items`, `enterprise_cost_rules` | none |
| 2027-08-20 | how work is meant to run and what was agreed | `enterprise_processes`, `enterprise_targets`, `enterprise_target_exceptions`, `enterprise_hypotheses`, `enterprise_process_looks` | none |
| 2027-08-21 | what was improved and what it was worth | `enterprise_improvements`, `enterprise_improvement_links`, `enterprise_improvement_steps`, `enterprise_improvement_overlaps`, `enterprise_values` | none |
| 2027-08-21 | what should have come in and did not | `enterprise_leaks` | none |
| 2027-08-22 | what contracts promise in numbers | `enterprise_terms`, `enterprise_term_prices`, `enterprise_term_credits` | none |
| 2027-08-22 | what a credit is counted in and a list is priced in | none | `enterprise_term_credits`, `enterprise_term_prices` |
| 2027-08-23 | a budget has versions and what was approved stays | `budget_versions`, `budget_version_periods` | `budgets` |
| 2027-08-23 | where a year is going is kept with its day | `budget_outlooks`, `budget_outlook_periods` | none |
| 2027-08-23 | the amounts of what was approved are not taken away either | none | none |
| 2027-08-24 | what a company hangs on and how it goes on without | `enterprise_essentials`, `enterprise_dependencies`, `enterprise_recovery_plans`, `enterprise_recovery_plan_versions`, `enterprise_exercises` | none |
| 2027-08-24 | how things are done here in versions | `enterprise_procedures`, `enterprise_procedure_versions` | none |
| 2027-08-24 | a version keeps the reading it was agreed by and whom it opens to | none | `enterprise_procedure_versions` |
| 2027-08-25 | a scenario of the business is kept as it was tried | none | `what_if_scenarios` |
| 2027-08-25 | by which payment it came back and since when it is followed | none | `enterprise_leaks`, `enterprise_improvement_links`, `enterprise_improvements` |
| 2027-08-25 | what was forecast and what came stand beside each other | `enterprise_forecasts` | none |
| 2027-08-27 | the guardians of connected companies share what they see | none | `strategy_incidents`, `strategy_guardians`, `strategy_guard_runs` |
| 2027-08-28 | a line that is put off keeps what it held | none | `strategy_inbox_marks` |
| 2027-08-29 | reading can be stopped for one area | none | `connect_stops` |
| 2027-08-30 | what a guardian of before said stays where another takes its matter over | none | `strategy_incidents` |
| 2027-08-31 | the day an experiment was planned to end stays | none | `enterprise_experiments` |

## Addresses

294 ways in under `/api/v1/enterprise`, each with its permission in `docs/openapi.json`. By the first word after the company:

| Word | Reading | Changing something here |
|---|---|---|
| accounts | 8 | 24 |
| budgets | 4 | 5 |
| builder | 5 | 16 |
| cases | 3 | 5 |
| center | 2 | 3 |
| connectors | 2 | 0 |
| continuity | 4 | 14 |
| cost-rules | 1 | 2 |
| creative-themes | 1 | 1 |
| event-follows | 1 | 1 |
| event-replays | 1 | 0 |
| events | 2 | 2 |
| experiments | 2 | 6 |
| files | 5 | 8 |
| forget | 0 | 1 |
| holders | 1 | 0 |
| hooks | 1 | 2 |
| hosts | 1 | 3 |
| improvements | 2 | 16 |
| keeping | 1 | 1 |
| leaks | 1 | 3 |
| matches | 2 | 5 |
| messages | 1 | 1 |
| money | 3 | 3 |
| operations | 2 | 10 |
| price-rules | 2 | 2 |
| procedures | 2 | 6 |
| project-plans | 2 | 3 |
| reading-stops | 2 | 2 |
| refused-rows | 1 | 2 |
| runs | 2 | 2 |
| sources | 3 | 6 |
| stock-differences | 1 | 1 |
| supply-rules | 2 | 2 |
| switch | 0 | 1 |
| terms | 6 | 9 |
| things | 2 | 3 |
| tower | 2 | 7 |
| treasury | 2 | 5 |
| trust | 5 | 5 |
| views | 10 | 6 |

## Views the server tells and both clients draw

| Area | Views | Which |
|---|---|---|
| treasury | 16 | treasury.ahead, treasury.cod, treasury.committed, treasury.currencies, treasury.due, treasury.fees, treasury.gateways, treasury.leaks, treasury.movements, treasury.outlook, treasury.payment_360, treasury.payouts, treasury.plan, treasury.position, treasury.refunds, treasury.working_capital |
| commerce | 16 | commerce.agreements, commerce.ahead, commerce.audit, commerce.catalogue, commerce.channels, commerce.customer_360, commerce.customers, commerce.leaks, commerce.marketplaces, commerce.order_360, commerce.orders, commerce.prices, commerce.product_360, commerce.products, commerce.returns, commerce.selling |
| excellence | 18 | excellence.ahead, excellence.beside, excellence.capacity, excellence.continuity, excellence.hangs_on, excellence.holdups, excellence.improvements, excellence.learned, excellence.plans, excellence.procedures, excellence.process, excellence.recurring, excellence.score, excellence.targets, excellence.today, excellence.twice, excellence.unused, excellence.value |
| integrations | 2 | integrations.connected, integrations.sources_today |
| marketing | 11 | marketing.ahead, marketing.budget, marketing.campaigns, marketing.claims, marketing.creatives, marketing.customers, marketing.experiments, marketing.funnel, marketing.overview, marketing.scaling, marketing.seasons |
| data | 4 | data.figure_origin, data.figures, data.report_made, data.trust |
| supply | 11 | supply.agreements, supply.ahead, supply.buying, supply.consignments, supply.delivery, supply.landed, supply.lots, supply.overview, supply.returns, supply.stores, supply.suppliers |
| technology | 13 | technology.ahead, technology.clouds, technology.interfaces, technology.licences, technology.models, technology.plans, technology.product, technology.projects, technology.recurring, technology.risks, technology.services, technology.staying, technology.work |
| tower | 11 | tower.ahead, tower.alerts, tower.areas, tower.chances, tower.companies, tower.decisions, tower.health, tower.report, tower.risks, tower.targets, tower.today |

## Pages of their own on the web

The phone has the same under `mobile/lib/ui/screens/enterprise`; `docs/v7/data/phone.md` says what is another there.

| Address | Page | Piece |
|---|---|---|
| /enterprise/agreements | enterprise/terms/AgreementsPage.vue | terms |
| /enterprise/agreements/:term | enterprise/terms/AgreementPage.vue | terms |
| /enterprise/authority | enterprise/trust/AuthorityPage.vue | trust |
| /enterprise/budgets | enterprise/plan/BudgetsPage.vue | plan |
| /enterprise/budgets/:version(\\d+) | enterprise/plan/BudgetPage.vue | plan |
| /enterprise/cases | enterprise/ties/CasesPage.vue | ties |
| /enterprise/cases/:case(\\d+) | enterprise/ties/CasePage.vue | ties |
| /enterprise/cases/tolerances | enterprise/ties/TolerancesPage.vue | ties |
| /enterprise/commerce/price-rules | enterprise/commerce/PriceRulesPage.vue | commerce |
| /enterprise/connect/back | enterprise/connect/BackPage.vue | center |
| /enterprise/connectors/writing/:proposal(\\d+) | enterprise/builder/WritingPage.vue | builder |
| /enterprise/connectors/written | enterprise/builder/ConnectorsPage.vue | builder |
| /enterprise/connectors/written/:version(\\d+) | enterprise/builder/VersionPage.vue | builder |
| /enterprise/events | enterprise/hub/EventsPage.vue | hub |
| /enterprise/events/:event(\\d+) | enterprise/hub/EventPage.vue | hub |
| /enterprise/events/follows | enterprise/hub/FollowsPage.vue | hub |
| /enterprise/excellence/hangs-on | enterprise/keep/HangsOnPage.vue | keep |
| /enterprise/excellence/improvements/:improvement(\\d+) | enterprise/assure/ImprovementPage.vue | assure |
| /enterprise/excellence/improvements/new | enterprise/assure/BeginImprovementPage.vue | assure |
| /enterprise/excellence/plans | enterprise/keep/PlansPage.vue | keep |
| /enterprise/excellence/plans/:plan(\\d+) | enterprise/keep/PlanPage.vue | keep |
| /enterprise/excellence/procedures/:procedure(\\d+) | enterprise/keep/ProcedurePage.vue | keep |
| /enterprise/excellence/procedures/:procedure(\\d+)/writing | enterprise/keep/WriteProcedurePage.vue | keep |
| /enterprise/excellence/procedures/new | enterprise/keep/WriteProcedurePage.vue | keep |
| /enterprise/excellence/processes | enterprise/ops/ProcessesPage.vue | ops |
| /enterprise/integrations/accounts/:account(\\d+) | enterprise/connect/AccountPage.vue | center |
| /enterprise/integrations/accounts/:account(\\d+)/connect | enterprise/connect/ConnectPage.vue | center |
| /enterprise/integrations/catalogue | enterprise/connect/CataloguePage.vue | center |
| /enterprise/integrations/catalogue/:provider([a-z][a-z0-9_]*) | enterprise/connect/ProviderPage.vue | center |
| /enterprise/integrations/files | enterprise/files/FilesPage.vue | files |
| /enterprise/integrations/files/:id | enterprise/files/FilePage.vue | files |
| /enterprise/integrations/hosts | enterprise/connect/HostsPage.vue | center |
| /enterprise/integrations/sources/:source(\\d+) | enterprise/connect/SourcePage.vue | center |
| /enterprise/leaks/:leak(\\d+) | enterprise/assure/LeakPage.vue | assure |
| /enterprise/marketing/experiments | enterprise/marketing/ExperimentsPage.vue | marketing |
| /enterprise/marketing/experiments/:experiment(\\d+) | enterprise/marketing/ExperimentPage.vue | marketing |
| /enterprise/marketing/themes | enterprise/marketing/ThemesPage.vue | marketing |
| /enterprise/matches | enterprise/links/MatchesPage.vue | links |
| /enterprise/matches/:match(\\d+) | enterprise/links/MatchPage.vue | links |
| /enterprise/messages | enterprise/hub/MessagesPage.vue | hub |
| /enterprise/money | enterprise/ties/MoneyPage.vue | ties |
| /enterprise/money/:kind([a-z]+)/:origin/:key | enterprise/ties/WayPage.vue | ties |
| /enterprise/questions | enterprise/trust/QuestionsPage.vue | trust |
| /enterprise/questions/conflicts/:conflict(\\d+) | enterprise/trust/ConflictPage.vue | trust |
| /enterprise/settings | enterprise/SettingsPage.vue | base |
| /enterprise/settings/holders | enterprise/connect/HoldersPage.vue | center |
| /enterprise/settings/keeping | enterprise/connect/KeepingPage.vue | center |
| /enterprise/settings/stops | enterprise/connect/StopsPage.vue | center |
| /enterprise/supply/rules | enterprise/supply/SupplyRulesPage.vue | supply |
| /enterprise/technology/cost-rules | enterprise/tech/CostRulesPage.vue | tech |
| /enterprise/technology/plans | enterprise/tech/PlansPage.vue | tech |
| /enterprise/technology/plans/:plan(\\d+) | enterprise/tech/PlanPage.vue | tech |
| /enterprise/things/:thing(\\d+) | enterprise/links/ThingPage.vue | links |
| /enterprise/tower/alerts/:alert([a-z][a-z._]*-\\d+) | enterprise/tower/AlertPage.vue | tower |
| /enterprise/tower/requests/:request(\\d+) | enterprise/tower/RequestPage.vue | tower |
| /enterprise/tower/weights | enterprise/tower/WeightsPage.vue | tower |
| /enterprise/treasury/accounts | enterprise/treasury/AccountsPage.vue | treasury |

## What is described where

- [What a source can tell: the datasets of the fabric](data/DATASETS.md)
- [How a connector is described: the manifest](data/MANIFEST.md)
- [Marketing of one's own](data/OWN_MARKETING.md)
- [A shop of one's own](data/OWN_SHOP.md)
- [Parcels, stock and supplies of one's own](data/OWN_SUPPLY.md)
- [Advertising, the web and the search (`ads`)](data/ads.md)
- [What is improved and what it is worth, and money that seems to be missing](data/assure.md)
- [What stands under all of it](data/base.md)
- [Connectors written here (`builder`)](data/builder.md)
- [The area of connected systems (`center`)](data/center.md)
- [Code, servers, models, apps and watching (`cloud`)](data/cloud.md)
- [What selling comes to](data/commerce.md)
- [The tables of a connection](data/connect.md)
- [The employees over the center: what they read, who has which part, and what they never can](data/crew.md)
- [What the sources said, and what stands of it](data/facts.md)
- [The tables of what people bring by hand](data/files.md)
- [What a page of the center is made of](data/ground.md)
- [The guardians of the connected areas](data/guard.md)
- [What happened, and who hears of it](data/hub.md)
- [What we hang on, and how things are done here](data/keep.md)
- [The life of an account (`life`)](data/life.md)
- [Which things are one](data/links.md)
- [What advertising brings, and what nobody can know](data/marketing.md)
- [What the figures of the center mean](data/metrics.md)
- [How work runs, what was agreed on it and what it comes to](data/ops.md)
- [Payment providers, wallets, banks and settlements (`pay`)](data/pay.md)
- [The pages of the center on the phone](data/phone.md)
- [Budgets in versions, and what is bound already](data/plan.md)
- [Reports that are made first (`reports`)](data/reports.md)
- [Reading as work: by rhythm, by hand, halted and gone on with](data/runs.md)
- [Carriers, fulfilment and supplies](data/ship.md)
- [Shops and marketplaces](data/shops.md)
- [Goods on their way: what they cost once here, where they lie, who brings them](data/supply.md)
- [What software brings, costs and holds](data/tech.md)
- [What contracts promise in numbers](data/terms.md)
- [What follows from what, and where it does not agree](data/ties.md)
- [The tower: what wants a hand, how each company does, and the pages that lead to the rest](data/tower.md)
- [Money that is there, on its way, held back and owed](data/treasury.md)
- [How far the data can be trusted](data/trust.md)
- [The way from the release before, and back](data/upgrade.md)
- [The walls between companies and to the outside](data/walls.md)
- [What if, and what may come](data/whatif.md)
- [The right to read an account, and the one way out](data/wire.md)
- [The invented business](data/world.md)
