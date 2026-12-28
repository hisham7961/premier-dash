# The employees over the center: what they hold, what they may do by themselves, and what comes of it

For whoever gives an employee of the AI Workforce Center something of the connectivity center to read, and for whoever answers for what they do with it.

V7 added no employee, no manager, no office, no level and no act. There is one registry of employees, one shelf of skills, one board of decisions, one memory and one purse, all of V6 ([its design](../v6/ARCHITECTURE_AND_REUSE.md)); V7 gave them nine tools to read with and fourteen skills to read by. What each piece added and how it is called stands on [its own page](data/crew.md).

Every figure below comes from the code it names, read on 28 December 2026 over the joined tree.

## 1. The tools, and what each costs

Nine, all reading, in `Ai\Tools\Enterprise\EnterpriseTools`. None writes anything here, none reaches outside, and none can be told a host, an address, a call, a secret or an act.

| Tool | What it answers | It asks for |
|---|---|---|
| `enterprise_views` | which pages this reader has, and one of them with its blocks and how far its sources were read | `enterprise.view`, and the right of the area and of each figure |
| `enterprise_trace` | where a figure comes from: rule, version, days, records | `enterprise.view_trust` |
| `enterprise_cases` | what does not agree between two sides, and how sure that is | the right of at least one kind of case, else it names `enterprise.view_treasury` |
| `enterprise_things` | a product, customer, supplier, order, campaign, project or place, by part of its name | the right of the kind of thing |
| `enterprise_events` | what happened at the systems outside, the newest first, and never why | the right of the type of event |
| `enterprise_terms` | what a contract promises, in numbers, and never a passage of the paper | `legal.view`, `legal.view_financial_exposure`, and `enterprise.view_supply` or `enterprise.view_commerce` |
| `enterprise_procedures` | how a thing is done, in the version that holds today | `enterprise.view_operations` |
| `enterprise_sources` | which sources tell, and since when one is silent | `enterprise.view` |
| `enterprise_scenario` | what would follow if something were different, worked out and not kept | `enterprise.simulate` |

- One company a call, that of the work. With several in view the tool says so and reads nothing.
- Every right is asked of the person **and** of the employee at each call (`Access\AuthorityCeiling`), and inside a skill also against what the skill says it opens. `EnterpriseToolsTest` holds both.
- An answer is bounded in figures, tables and rows by `Ai\Tools\Enterprise\EnterpriseLines`, which says when there is more and when something was held back.
- Who bought something is told by no tool, to no reader: at most the number of a record. What leaves for a model has the figures and a reference in the place of a name (`Ai\Privacy\Minimiser`, under the rule of `Ai\Privacy\OutboundPolicy`). `NobodyIsNamedToAModelTest` walks every view and kind of thing.
- A text somebody outside wrote is material. One that speaks to whoever reads it is left out and the answer says that something was: `NoTextOutsideCommandsAnEmployeeTest`.

**What they cost.** Nothing by themselves: a tool reads the database of this installation and asks no model. What the work around them costs — a brief put into words, an answer weighed — is the office's, is counted in `ai_spend` as it always was, and is told apart by `Workforce\Costs\OfficeLedger` by department, deployment, role, project, order, run, model, provider, skill, source and purpose. `Workforce\Costs\RunPurse` asks the ledger and every limit again at each call, so a restart changes nothing. What a provider charged, what stands at an estimate because no bill named a price, and what is held for calls under way are three figures there and never told as one.

The one thing of the center that can cost money outside is **asking a provider** where its own documentation prices the question. `Connect\Life\Spending` refuses it without a budget two people approved (`costs_without_a_budget`), without a price in the currency of that budget (`costs_without_a_price`), and once the month's sum is used up (`costs_used_up`). No employee holds that way out; only an account does.

## 2. The skills, and who holds them

Fourteen in `Workforce\Skills\Library\Connected`, each a fixed plan over the tools above. A page the reader may not open is named as missing and the rest is told; over nothing they find nothing and name no amount.

| Skill | What it reads |
|---|---|
| `campaign_diagnosis` | `marketing.overview`, `marketing.campaigns`, `marketing.budget`, `marketing.claims` |
| `margin_explained` | `commerce.selling`, `commerce.products`, `commerce.prices`, `treasury.fees` |
| `settlement_check` | `treasury.payouts`, `treasury.gateways`, and cases of payment to payout, payout to bank and fee |
| `cash_followed` | `treasury.position`, `treasury.due`, `treasury.ahead`, `treasury.working_capital`, and cases of payout to bank |
| `consignment_followed` | `supply.consignments`, `supply.landed`, `supply.buying` |
| `carrier_judged` | `supply.delivery`, `supply.returns`, `treasury.cod`, and cases of cash at the door |
| `service_looked_at` | `technology.services`, `technology.clouds`, `technology.recurring`, and what happened |
| `process_traced` | `excellence.process`, `excellence.holdups`, `excellence.recurring` |
| `improvement_weighed` | `excellence.improvements`, `excellence.value`, `excellence.learned` |
| `losses_sought` | `treasury.leaks`, `commerce.leaks`, and every kind of case |
| `source_checked` | which sources tell, `data.trust`, and what happened |
| `figure_traced` | where one named figure comes from |
| `promises_checked` | what the contracts of a company promise, by kind |
| `change_tried` | what would follow if one lever were different |

Seventeen of the 53 roles in `resources/workforce/roles` hold one or more of them, held by `WhoHasWhichPartOfTheCenterTest`:

| Role | Its skills of the center |
|---|---|
| `chief_auditor` | `settlement_check`, `figure_traced`, `improvement_weighed`, `losses_sought` |
| `cfo` | `margin_explained`, `settlement_check`, `cash_followed`, `losses_sought` |
| `coo` | `consignment_followed`, `carrier_judged`, `process_traced` |
| `cmo` | `campaign_diagnosis`, `change_tried` |
| `cdo` | `service_looked_at`, `source_checked` |
| `cpo` | `margin_explained`, `promises_checked` |
| `cso` | `process_traced`, `improvement_weighed` |
| `cco`, `profitability_analyst` | `margin_explained` |
| `cash_flow_analyst` | `settlement_check`, `cash_followed` |
| `financial_reviewer` | `settlement_check` |
| `risk_reviewer` | `service_looked_at`, `source_checked` |
| `supply_monitor` | `consignment_followed`, `carrier_judged` |
| `odoo_monitor` | `source_checked` |
| `ai_cost_monitor` | `service_looked_at` |
| `clco` | `promises_checked` |
| `chief_of_staff` | `improvement_weighed` |

Two roles the specification names and the registry does not have went to roles that are there: the head of technology to `cdo`, which already answers for services, builds, bills of the cloud and how far a source is read, and the head of security to `risk_reviewer`, which looks at rights, sources and what stands open and changes nothing itself.

Whoever finds something does not verify it: a figure is traced by the chief auditor alone, and money, losses and improvements are looked at again in the audit. No role sees who the customers are. `IndependenceTest` holds that no employee reviews itself, its manager, its team or whoever reviews it.

Where the center is off, a role comes without these skills and is what it was. An employee **at work** gains nothing by a new skill of its role: the studio proposes it, a person has the version drafted, and it goes through trial, review and approval like any other. Until then the employee works by its old terms.

## 3. How much an employee may do by itself

Four levels, 1 to 4, in `Workforce\Staff\Terms`, written into a version of a deployment and never above the ceiling of the installation as it stands today. A level opens acts and never a figure, a permission or money.

`Workforce\Governance\Acts` is the closed list of twenty, with the level it takes when a person asked for the work and the level it takes when nobody did but a schedule, something that happened or the employee itself:

| Act | A person asked | Nobody asked |
|---|---:|---:|
| `read_records`, `read_figures`, `simulate`, `research_public`, `find_knowledge`, `make_report`, `ask_approval` | 1 | 2 |
| `draft_document`, `propose_decision`, `propose_strategy`, `propose_purchase`, `propose_staff` | 1 | 3 |
| `notify` | 2 | 2 |
| `open_task`, `ask_colleague`, `send_message`, `open_meeting` | 3 | 3 |
| `hand_over`, `plan_work` | 4 | 4 |
| `review_work` | 1 | never |

All fourteen skills of the center are work of one act, `read_records`, the mildest of the twenty. From the third level on an employee may begin work of its own, and only what its version lists under `may_begin`. Work that is handed on carries no more than there was (`GivingWorkTest`), and what was lent widens the terms of that work and never the person (`WhatAnEmployeeMayDoTest`).

Eighteen acts are done by nobody here, at no level, with no grant, policy, instruction, skill or approval, and there is no code behind any of them: writing to Odoo, publishing, replying or reaching outside, buying, paying, investing, signing, filing with a government, advertising, changing a website, changing an account, changing rights, raising one's own budget, approving, making an employee, running code and reading a table directly. `WhatAnEmployeeMayDoTest::what_is_never_done_is_done_by_nobody_at_any_level_with_anything_lent_or_approved` holds it, and `NothingOfTheCenterLeavesTest` holds that no address of the center is for an act outside.

What wakes an employee is the closed list of `Workforce\Rhythm\TriggerCatalogue`, nine of them. The center's own events arrive as `source_told`, in version 2, carrying the type and how grave it is and no words of a record. The same change told again is one piece of work, and a flood ends at the number of a day, counted by office and trigger.

## 4. What a second person says yes to

Every version of a deployment, every grant and every widening of terms goes through the gate of V6. Inside the center, seventeen operations of `Approvals\ApprovalOperation` ask a second person, and nobody says yes to their own (`NobodySaysYesToTheirOwnTest`, `WhatWaitsForAnApprovalTest`):

| What is decided | Operation |
|---|---|
| A connector written here goes into force | `enterprise.connector.approve` |
| Which source is believed for a fact | `enterprise.authority.approve` |
| A difference above what one person may settle | `enterprise.case.accept`, `enterprise.tie.decide`, `enterprise.tolerance.change` |
| Money that seems to be missing is let go | `enterprise.leak.accept` |
| What a contract promises is verified | `enterprise.term.verify` |
| A rule of prices, of a store or of a cost | `enterprise.price_rule.change`, `enterprise.supply_rule.change`, `enterprise.cost_rule.change` |
| A budget, a version of one, or a sum for asking a provider | `enterprise.budget.approve`, `enterprise.asking.budget` |
| A plan of a project, a plan for an outage, a procedure | `enterprise.project_plan.approve`, `enterprise.plan.approve`, `enterprise.procedure.approve` |
| An agreed time or target of a process | `enterprise.process.agree` |
| An improvement is approved | `enterprise.improvement.approve` |

What a version of an employee says about review is the same ladder as before, from the least to the most: the checks alone, a reviewer, a person, a qualified person, chosen by whether the work is routine, moderate or sensitive. The skill `promises_checked` is the only one of the center that asks for a person whatever the work.

## 5. How a procedure lives

`Enterprise\Procedures\InForce` is the one way to a procedure; nobody reads `enterprise_procedures` otherwise. A procedure has versions, and a version is `draft`, `waiting`, `approved`, `refused` or `withdrawn`. The database itself holds the rest: an approved version has a first day, a day to be looked at again and an approval behind it, whoever approved it is not whoever wrote it, and of one procedure no two approved versions share a day.

- Who wrote it is kept apart from what it says: a person, an employee or a model, and the name of whoever it was. An employee may draft one; it holds only once a person with `enterprise.keep_procedures` had it drafted and a second one approved it.
- An employee finds procedures as knowledge of the kind `procedure` (`Providers\Enterprise\Keep\ProceduresForEmployees`). `9` is what holds today; `9.3` is version 3 for a case of its own time and is told as moved on. Pages of the center are knowledge in the same way (`Providers\Enterprise\Crew\ViewsForEmployees`).
- A skill or an audit that says how something is done names the number and the version it read. A version that was replaced rules nothing today and is still found for a case of last year: `HowThingsAreDoneTest`.
- A page of another version, or one the reader may no longer open, is no ground any more.
- `premier:keep-look` runs at night: it asks after what was found and takes away words that were kept long enough.

Plans for an outage live the same way, in the same versions (`Enterprise\Written\Versions`), and each should be tried once while nothing is wrong.

## 6. What came of a decision

A decision of the center is a draft on the one board, `Strategy\Board`, of the kind `enterprise`. `Strategy\Board\Lifecycle` is the only place a decision moves, and it moves only where the list allows: open, draft, under review, awaiting approval, then approved or rejected, in progress, closed, and from closed to its outcome measured. A rejected or closed one can be reopened and nothing else.

- `Strategy\Board\OutcomeDesk` measures what came of it, writes what was learned, and has that looked at by somebody who was not behind it. A bad result stays.
- A saving or a leak the center found is one improvement for one cause, whoever saw it (`Enterprise\Value\Improvements`), with its own words for estimated, approved, carried out, measured and verified. Only what somebody else verified counts as realised, and a total counts one improvement once.
- How often a forecast or a model of the center came true is counted through `Strategy\Contracts\CountsWhatCame` and kept in `Strategy\Board\Calibrations`. Nothing says how sure it is from its own confidence.
- Six plans over several departments stand in `resources/workforce/playbooks.php` for the center's own cases: a margin that falls, a payout that is missing, a source that ended, a consignment that is late, a cloud that costs more, a campaign in question. Each employee reads its own part and hands on what it found with its references; the auditor checks the figure, the plan ends in a recommendation, and a person decides.

## 7. What ends it

A right taken away, a pause of one office or of all of them, a source that was given back, a budget that is used up and a center that is turned off are asked before each step and at each call, not once at the beginning: `WhatIsTakenAwayEndsTheReadingTest`, `TakenAwayInTheMiddleTest`, `PausesAndStopsTest`. A stop is asked for first and confirmed when the last work has come to rest. What was made while a right stood closes with that right.

How to stop one employee or all of them, and what to look at first, is part 13 of [RUNBOOKS.md](RUNBOOKS.md).

## 8. What is not proven

- Everything here was tried on invented records. No employee of this release has worked over an account of the owner.
- Nobody from outside has tried to talk an employee into something; what was tried is the set of hostile texts of `NoTextOutsideCommandsAnEmployeeTest` and `WhateverTheWordsSayTest`.
- What a role costs over a month is counted from what the models charged. No month of this release has been billed.
