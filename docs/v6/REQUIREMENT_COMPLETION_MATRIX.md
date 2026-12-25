# Requirement completion matrix of V6

Written by `python3 tools/v6/matrix.py` from `tools/v6/requirements.txt` and `tools/v6/delivered.json`. Never edit it by hand.
S is `docs/specifications/MASTER_V6.md` by section, T its test clusters (section 28), M its milestones (section 29), D its ten decisions, A its Arabic appendix,
O `docs/v6/OWNER_DIRECTIVE.md`. V5 and V4 have matrices of their own (`docs/v5/REQUIREMENT_COMPLETION_MATRIX.md`, `docs/v4/REQUIREMENT_COMPLETION_MATRIX.md`).

| State | Rows |
|---|---:|
| planned | 252 |
| partial | 38 |
| implemented | 6 |
| tested | 34 |
| verified | 0 |
| externally blocked | 0 |
| **all** | **330** |

## Before V6, and how the work is led

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| O1.1 | main verified at d52fdb57, its pipeline read, the red test repaired at its cause, V5's report, open findings, decisions and trackers read; a focused readiness note | planned |  |  |
| O1.2 | Every decision approved before stays and is not asked again: five of V4, nine before V5, twelve of V5 | planned |  |  |
| O2.1 | A branch of its own from the verified main, the specification word for word, one tracker and one hand-over page kept current | planned |  |  |
| O3.1 | An extension: nothing rebuilt, renamed, replaced or built a second time; engines of V3, V4, V5, specialists, routing, memory, approvals, notices, tasks and events are used where they stand | planned |  |  |
| O6.1 | Independent work side by side in trees of its own, five to eight engineers at a time, joined continuously | planned |  |  |
| O7.1 | Tests in proportion while building, the complete regression, integration, performance and acceptance at the end; none weakened or removed | planned |  |  |
| O8.1 | Lasting identities, typed events with versions and clean boundaries that a later version can stand on; nothing of V7 is built | implemented | backend/app/Models/WorkforceEmployee.php backend/app/Domain/Workforce/Events/EventType.php backend/app/Domain/Workforce/Contracts/SkillCatalogue.php backend/tests/Architecture/WorkforceBoundaryTest.php<br>Tests: `the_numbers_of_an_office_have_no_gap_and_no_double_under_parallel_writes`, `nothing_in_it_reaches_odoo_the_mirror_or_anybody_outside` | The boundaries are proven for good when every piece stands behind its contract |
| O9.1 | Verified work committed and pushed regularly; what the owner has to decide later is written down and stops nothing | planned |  |  |
| O9.2 | No secret, customer, figure or private record in the public repository; no merge into main and no deployment without the owner's word | planned |  |  |
| S0.1 | Everything of V1 to V5 stays as it was: functions, navigation, identities and data of Odoo, optional database name, connections, settings, roles, private conversations, reports, evidence and figures | partial | backend/app/Domain/Workforce/Offices/WorkforceSwitch.php backend/tests/Feature/Workforce/BackToTheReleaseBeforeTest.php backend/tests/Feature/Workforce/Offices/OfficesInTheCenterTest.php<br>Tests: `the_board_goes_back_and_forward_with_its_tasks_and_only_work_of_the_workforce_is_gone`, `off_the_center_has_no_page_but_its_settings_and_every_other_page_stays` | The full regression of V1 to V5 is run once at the end |
| S0.2 | Odoo is only read, by every version and account; no employee creates, writes, deletes, confirms, cancels or submits anything there | planned |  |  |
| S0.3 | Companies without Odoo, with books kept here and only planned ones have an office like any other | tested | backend/app/Domain/Workforce/Staff/StaffDesk.php backend/tests/Feature/Workforce/Staff/TemplateCatalogueTest.php backend/tests/Feature/Workforce/Offices/OfficeDoorsTest.php<br>Tests: `every_role_can_be_drafted_in_every_kind_of_company_and_none_of_them_is_at_work_by_that`, `behind_the_door_one_office_and_its_companies_are_in_scope_whatever_was_chosen_elsewhere` |  |
| S0.4 | No public sign-up, no billing, no separate product; no unauthorised paid call, test on production, account, outreach, publication or deployment | planned |  |  |

## Mission

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S1.1 | One workspace, AI Workforce Center, in which the owner and authorised managers create, give work, watch, review, train and govern employees and work with real colleagues | partial | backend/resources/js/pages/workforce/WorkforceCenter.vue backend/resources/js/lib/workforce/center.js<br>Tests: `the office and its filters are kept from page to page, and a company of a group is offered in a group alone` | The one workspace and its settings stand; creating, giving work, watching, reviewing, training and governing are the pages of the other pieces. |
| S1.2 | An employee is a named identity on real shared abilities, with duties, approved tools, budget, runs, evidence, memory and measured results; no figure for decoration, no prompt alone, no model of its own | partial | backend/app/Domain/Workforce/Staff/StaffDesk.php backend/app/Domain/Workforce/Staff/Terms.php backend/app/Domain/Workforce/Staff/TemplateCatalogue.php backend/tests/Feature/Workforce/Staff/TemplateCatalogueTest.php<br>Tests: `every_role_speaks_both_languages_and_stands_on_what_exists`, `an_employee_begins_only_after_tests_and_an_approval_by_somebody_who_did_not_write_it` | Runs, memory and measured results come with the pieces work, memory and quality |
| S1.3 | What a figure shows comes from what really happened to its work; the picture cannot make up productivity; an employee without work is shown without work; AI and people are told apart | planned |  |  |
| S1.4 | The legal officer of V4 and the strategy officer of V5 are the same specialists in the workforce: one record, one mandate, one history, seen from both places | planned |  |  |
| S1.5 | The pages of specialists, law and strategy lead to the employee, task or result, and the workforce leads into them; V2 to V5 go on without opening the office | planned |  |  |
| S1.6 | An employee may watch, collect, analyse, report, simulate, draft, open internal work, recommend, follow up and look back; never act outside, post, order, pay, file, change accounts or Odoo, or decide what has consequences | planned |  |  |

## The ten decisions

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| D01 | Hybrid intelligent workforce: ready executives, departments and employees that adapt to the activity of a company, employees of one's own, proposals for staff | planned |  |  |
| D02 | Federated workforce: employees of one company, shared specialists held apart task by task, group executives with explicit authority; no blanket view of all | tested | backend/app/Domain/Workforce/Staff/StaffDesk.php backend/app/Domain/Workforce/Offices/OfficesInReach.php backend/tests/Feature/Workforce/Staff/PlacesTest.php backend/tests/Feature/Workforce/Offices/OfficeIsolationTest.php backend/tests/Feature/Workforce/Offices/OfficeDoorsTest.php<br>Tests: `a_shared_employee_has_one_name_and_shows_in_an_office_nothing_of_another`, `a_shared_employee_shows_in_one_office_nothing_of_another`, `the_office_of_a_group_needs_every_company_of_it_and_both_permissions` |  |
| D03 | Orchestration: direct, delegated, collaborative, scheduled, by event and self-initiated work, with what depends on what, reviews, handing over and following up | planned |  |  |
| D04 | Continuous development: memory of company and employee, Academy, feedback, tests of skill, corrections, reviewed learning in versions | planned |  |  |
| D05 | Adaptive optimisation: verified performance, real cost, useful results, comparison of models, better routing and load, reviewed changes of staff and training | planned |  |  |
| D06 | Adaptive governance: rights by role, ability, company and task, bounded temporary grants, approval, trail, taking back, budgets, emergency stop; nobody raises themselves | planned |  |  |
| D07 | Hybrid headquarters: an original premium office in three dimensions and a practical management mode, figures backed by tasks, group and company offices, web and phone alike | planned |  |  |
| D08 | One workforce of people and AI: existing identities, human managers, named tasks, meetings, approvals, personal assistance, clear responsibility | planned |  |  |
| D09 | Studio: a builder of employees, a library of skills, templates of roles, proposals, tests before activation, updates in approved versions | planned |  |  |
| D10 | Resilient workforce: reliable scheduled and event work, independent checks by risk, recovery, bounded repeats, dependencies, budgets, escalation, live oversight | planned |  |  |
| D11 | One entry in the main menu, a serious realistic office, a choice of authorised companies and group, a click on an employee or department, themes and both languages; correctness before ornament | partial | backend/resources/js/components/SideNav.vue backend/resources/js/components/workforce/OfficeBar.vue<br>Tests: `the office and its filters are kept from page to page, and a company of a group is offered in a group alone` | One entry, choice of company and group, themes and both languages stand; the drawn office and the click on an employee or department are the piece office. |

## Reuse (section 3)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S3.1 | The same monolith, database, queue, sign-in, web and phone client; no second backend, mirror, user list, model gateway, task system, dashboard or arithmetic | implemented | backend/tests/Architecture/WorkforceBoundaryTest.php ARCHITECTURE.md<br>Tests: `nothing_in_it_reaches_odoo_the_mirror_or_anybody_outside` | Holds as long as the pieces to come keep it; the guard runs with every one of them |
| S3.2 | What is there is listed by class, table, address and tested behaviour; what is missing in an older module is finished there | planned |  |  |
| S3.3 | Companies, profile, Odoo coverage, money and rates, metrics, ABC, forecast, reorder, cash, what-if, subscriptions, expenses, data quality, reports and exports are used by skills through their own services | planned |  |  |
| S3.4 | Specialists, provider gateway, typed tools, privacy, voice, OCR, model benchmark are the ones that stand; a skill reaches a tool only through the registry | planned |  |  |
| S3.5 | Law, rules, reviews and filings of V4 and research, brand, rivals, plans, decisions, briefs of V5 are used where they are; no second legal, tax or strategic conclusion | planned |  |  |
| S3.6 | A control plane: organisation, skills, work, resolver of abilities, policy of review and cost, events out of kept state, projection of the office | partial | backend/app/Domain/Workforce/Staff/StaffDesk.php backend/app/Domain/Workforce/Contracts/SkillCatalogue.php backend/app/Domain/Workforce/Offices/OfficeContext.php<br>Tests: `the_numbers_of_an_office_have_no_gap_and_no_double_under_parallel_writes` | Skills, orders, cost and the projection are pieces of their own |
| S3.7 | Process and result are linked by number; no state is read out of the text of an answer | partial | backend/app/Domain/Workforce/Events/OfficeEvents.php backend/tests/Feature/Workforce/Events/OfficeEventsTest.php<br>Tests: `a_sentence_a_name_and_a_key_nobody_agreed_on_are_not_told` | The link from an order to its result is made by the board and the runner |
| S3.8 | Guards in the tests: no change of Odoo, no raw call or query as a tool, no tool with an outward effect, no arithmetic of money in a client or a model, no credentials of a provider, no work without an office | tested | backend/tests/Architecture/WorkforceBoundaryTest.php backend/tests/Feature/Odoo/ReadOnlyGuaranteeTest.php<br>Tests: `nothing_in_it_reaches_odoo_the_mirror_or_anybody_outside`, `every_permission_is_decided_to_be_for_people_or_for_employees_as_well` |  |
| S3.9 | Approvals of law, strategy and finance stay where they are and are not overridden by a title | planned |  |  |

## Organisation (section 4)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S4.1 | A hierarchy with executive coordination, departments, templates, reporting lines, assigned people and independent review; the owner is at the top and may delegate to real managers | planned |  |  |
| S4.2 | Ten executives: Chief of Staff, CFO, CSO (the officer of V5), CLCO (the officer of V4), COO, CCO, CMO, CPO, CDO, Chief Auditor, each with duties and limits | tested | backend/resources/workforce/roles/direction.php backend/app/Domain/Workforce/Staff/TemplateCatalogue.php backend/tests/Feature/Workforce/Staff/TemplateCatalogueTest.php<br>Tests: `every_role_that_was_ordered_is_there_in_its_department_and_ten_of_them_are_executives`, `every_role_speaks_both_languages_and_stands_on_what_exists` |  |
| S4.3 | The Chief of Staff takes requests and alerts, plans, divides, gives work, follows, puts first things first and sums up; it is no chief over rights, budgets or approvals and uses the office and board of V5 for strategy | planned |  |  |
| S4.4 | The Chief Auditor reviews risks, figures, evidence, scope and recommendations, reports to the authorised owner or reviewer and not to who is audited, and certifies nothing | planned |  |  |
| S4.5 | One specialist may hold several duties; ten running models are not needed; a title gives no access; manager and reviewer are shown apart; circles and self-approval are refused | tested | backend/app/Domain/Workforce/Staff/StaffPlaces.php backend/app/Domain/Workforce/Staff/StaffDesk.php backend/tests/Feature/Workforce/Staff/PlacesTest.php backend/tests/Feature/Workforce/Staff/StaffMovesTest.php<br>Tests: `nobody_ends_up_over_themselves_and_nobody_reviews_their_own_work`, `to_stand_over_somebody_gives_a_person_no_right`, `whoever_wrote_in_a_version_does_not_approve_it_not_even_the_owner`, `whoever_wrote_words_that_nobody_approved_does_not_approve_them_in_a_later_version` |  |
| S4.6 | The roles of nine departments as templates: finance, strategy, law and compliance, operations, commerce, marketing, products and procurement, data and AI, audit, each role named in the specification | tested | backend/resources/workforce/roles/finance.php backend/resources/workforce/roles/audit.php backend/app/Domain/Workforce/Staff/TemplateCatalogue.php backend/tests/Feature/Workforce/Staff/TemplateCatalogueTest.php<br>Tests: `every_role_that_was_ordered_is_there_in_its_department_and_ten_of_them_are_executives`, `every_role_speaks_both_languages_and_stands_on_what_exists` |  |
| S4.7 | Roles fit activity profiles: trade, wholesale, cosmetics and supplements, online shops and marketplaces, services, SaaS and subscriptions, apps, hosting, logistics, mixed | planned |  |  |
| S4.8 | A role whose data are not there is told as unavailable with the reason; private figures of advertising, conversion or audience are never claimed | planned |  |  |
| S4.9 | The catalogue grows through shared approved skills and templates | planned |  |  |

## Companies and assignment (section 5)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S5.1 | Employees of one company with queue, memory, budget, goals, reports and results of that company | partial | backend/app/Domain/Workforce/Staff/StaffDesk.php backend/tests/Feature/Workforce/Offices/OfficeDoorsTest.php backend/tests/Feature/Workforce/Staff/StaffAddressesTest.php<br>Tests: `a_record_of_another_office_is_not_there_whether_it_is_a_strangers_a_sisters_or_the_groups`, `nothing_of_another_office_is_there_at_any_address` | Queue, memory, budget and results of an employee come with board, memory, cost and quality |
| S5.2 | Shared specialists: one persona in several offices, each run with one company in context, memory, budget and rights apart; handing over carries no private data of the company before | partial | backend/app/Domain/Workforce/Staff/StaffDesk.php backend/tests/Feature/Workforce/Staff/PlacesTest.php backend/tests/Feature/Workforce/Offices/OfficeIsolationTest.php<br>Tests: `a_shared_employee_has_one_name_and_shows_in_an_office_nothing_of_another`, `a_shared_employee_shows_in_one_office_nothing_of_another`, `a_shared_employee_is_renamed_by_its_maker_where_they_may_in_every_office_it_stands_in`, `an_employee_meets_the_same_questions_in_an_office_whether_it_is_new_shared_or_brought_back` | That a run and its memory stay apart is proven with work and memory |
| S5.3 | Group executives and combined work only with explicit permission, a named set of companies, purpose, day and basis; sources named by company; only who holds all may approve or read the detail | partial | backend/app/Domain/Workforce/Offices/OfficeDesk.php backend/tests/Feature/Workforce/Offices/OfficeDoorsTest.php<br>Tests: `the_office_of_a_group_needs_every_company_of_it_and_both_permissions`, `the_companies_of_an_office_do_not_change` | Purpose, day and basis of combined work stand on an order, which the board makes |
| S5.4 | Nothing is betrayed by totals, a small group, progress, number of employees, names, metadata or a shared feed | partial | backend/app/Domain/Workforce/Offices/OfficesInReach.php backend/tests/Feature/Workforce/Offices/OfficesInTheCenterTest.php backend/tests/Feature/Workforce/Events/OfficeEventsTest.php<br>Tests: `the_list_names_the_offices_in_reach_and_the_companies_that_have_none_yet_and_nothing_of_a_stranger`, `a_sentence_a_name_and_a_key_nobody_agreed_on_are_not_told`, `the_audit_trail_tells_of_an_office_only_to_those_it_is_open_to` | Totals over offices are told by cost, quality and the tower, which hold it there |
| S5.5 | Each company its scoped office; one company is the default; a shared specialist is never shown as working in two places at once without saying what that means | partial | backend/app/Domain/Workforce/Staff/StaffDesk.php backend/tests/Feature/Workforce/Staff/PlacesTest.php<br>Tests: `a_shared_employee_has_one_name_and_shows_in_an_office_nothing_of_another` | What the pages say of a shared employee is with the studio and the office |
| S5.6 | Rights are asked anew at every task, run, handing over, search, export and click; no trust in a role name, an address or being in a room | partial | backend/app/Domain/Workforce/Offices/OfficeContext.php backend/app/Domain/Workforce/Staff/StaffDesk.php backend/tests/Feature/Workforce/Offices/OfficeIsolationTest.php backend/tests/Feature/Workforce/Staff/StaffAddressesTest.php<br>Tests: `a_job_enters_on_the_authority_its_person_has_at_that_moment_and_leaves_as_it_came`, `nothing_of_another_office_is_there_at_any_address`, `an_employee_works_only_within_its_days_and_while_somebody_answers_for_it` | Search and export come with their pieces |
| S5.7 | Organisation as a tree, matrix lines where needed, human supervisor, reviewer, days of effect, moving, archiving and former membership | planned |  |  |
| S5.8 | Staff is proposed from the real profile, law and strategy of the company and gaps in the work, with reason, skills, needs, cost, risk and the alternative of a shared specialist; not where capacity exists | planned |  |  |
| S5.9 | A proposal makes no employee and gives no access; the owner approves appointment, scope and budget | planned |  |  |
| S5.10 | Planned companies and companies without Odoo use the same identity, closed when in doubt, without invented numbers | tested | backend/app/Domain/Workforce/Staff/StaffDesk.php backend/tests/Feature/Workforce/Staff/TemplateCatalogueTest.php backend/tests/Feature/Workforce/Offices/OfficeDoorsTest.php<br>Tests: `every_role_can_be_drafted_in_every_kind_of_company_and_none_of_them_is_at_work_by_that`, `a_record_of_another_office_is_not_there_whether_it_is_a_strangers_a_sisters_or_the_groups` |  |

## Studio (section 6)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S6.1 | An employee from a template or a profile of one's own, in the one registry: name, title, look, description, department, manager, reviewer, companies, activity and brand, duties, goals | planned |  |  |
| S6.2 | Also skills, tools and sources, schedule and triggers, results and who gets them, language and tone, level, limits, research, budget, policy for models, training, escalation and review | planned |  |  |
| S6.3 | Instructions of one's own are bounded: they give no tool, pass no rule, hold no secret; who may edit them is a right of its own | planned |  |  |
| S6.4 | Template, definition, skills, level, policy and routing in versions with a trail: draft, check, preview, test, review, activation, suspension, moving, retiring, archive, restoring | planned |  |  |
| S6.5 | Who approved which version, from when and with which limits is on record; work in hand keeps its version and obeys what holds today; a material change is evaluated again | planned |  |  |
| S6.6 | Copying a template or an employee takes no knowledge, history, credential, approval or memory along; rights and review begin anew | planned |  |  |
| S6.7 | The whole way from a gap over role, duties, skills, company, limits, test, evidence, approval and activation to watching, training, suspending and retiring | planned |  |  |
| S6.8 | Nobody works because a name was made: tests of skill, scope, figures, refusing without tool or input, budget and outward acts come first; a failed test keeps the employee a draft or limited and says what is missing | planned |  |  |
| S6.9 | A sensitive role is approved by the reviewer or qualified person it needs | planned |  |  |
| S6.10 | Better staffing is proposed from load, gaps in evidence and measured need, not from the wish for more employees | planned |  |  |

## Skills (section 7)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S7.1 | One catalogue of skills on typed services: key, version, purpose, fields, input, output, permission, class of data, scope, needs, effect, coverage, review, cost, errors, evidence, tests | planned |  |  |
| S7.2 | Having a skill is the right to ask; person, company, task and limits are asked again at each call, on the server | planned |  |  |
| S7.3 | No shell, browser at will, SQL, raw call, method of Odoo, new connector, credential, prompt that runs, tool written by itself or outward act | planned |  |  |
| S7.4 | Finance: analysis, reporting, expenses, tax facts, cash forecast, profitability, receivables, simulation | planned |  |  |
| S7.5 | Trade: products, ABC, demand, stock and reorder, suppliers, commerce, customers, subscriptions | planned |  |  |
| S7.6 | Law: research, lookup of rules, compliance, product rules, risks, contracts and documents, drafts of filings as V4 permits | planned |  |  |
| S7.7 | Strategy and market: market, public web, rivals and prices, websites, public social pages, reputation, opportunities, planning, analysis of decisions, portfolio of the group with explicit permission | planned |  |  |
| S7.8 | Work: coverage and sync of Odoo, data quality, benchmark of models, finding evidence, OCR, reports, scheduling, internal messages, asking for approval, review of results, internal notices | planned |  |  |
| S7.9 | Voice in and out and reading documents where the platform has it; no telephone, no messenger | planned |  |  |
| S7.10 | What cannot be used says why and names what can be used instead | planned |  |  |
| S7.11 | Research goes through the sources and budget of V4 and V5; no other browser | planned |  |  |
| S7.12 | A change of a skill is a version, tested by contract and reviewed for risk before it is on; definitions are shared, results are not | planned |  |  |

## Orchestration (section 8)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S8.1 | On the shared board: duties and actions of V4, chances, incidents, decisions and plans of V5 are the same tasks here, with their real state and link | partial | backend/app/Domain/Legal/Work/TaskBoard.php backend/app/Domain/Workforce/Orders/OrderBoard.php backend/app/Http/Controllers/Api/V1/Workforce/Board/OfficeTasksController.php<br>Tests: `the_tasks_of_every_center_stand_here_as_they_stand_there`, `a_task_of_the_law_given_to_an_employee_is_the_same_task_with_an_order_beside_it`, `every_older_list_says_that_an_employee_has_it_and_counts_it_as_held`, `work_an_older_release_cannot_open_waits_beside_it_and_comes_back_whole_with_the_upgrade` | The page of the board on the web and on the phone comes with the piece work |
| S8.2 | Work given to one person or employee, to a department or the Chief of Staff, to several, on a schedule, by an event, as a project, for approval or review, and begun by an employee within policy | planned |  |  |
| S8.3 | An order holds number, parent, project, needs, scope, who asked and why, who does it and who answers for it, priority, due day in the zone, input and expected result, sources, skills, version, privacy, budget, evidence, state, attempts, versions, results, obstacles, review, milestones, outcome and trail | partial | backend/app/Models/WorkforceOrder.php backend/app/Domain/Workforce/Orders/OrderDraft.php backend/app/Http/Support/WorkforceOrderView.php<br>Tests: `what_is_given_stands_on_the_one_board_with_everything_that_was_said`, `work_is_given_read_and_carried_through_over_the_wire`, `another_aim_is_a_new_version_and_what_runs_begins_again_with_it` | The page of an order comes with the piece work. Results, evidence and reviews are filled by the pieces that make them |
| S8.4 | Task, run and call of a tool are three things; a task may have several bounded runs with their own cost and repeats that do not double | planned |  |  |
| S8.5 | The states of the specification with checked moves, order of events, end states and reasons | tested | backend/app/Domain/Workforce/Orders/OrderMoves.php backend/app/Domain/Workforce/Orders/OrderBoard.php<br>Tests: `every_move_happens_whole_or_not_at_all_for_every_kind_of_actor`, `an_end_is_left_only_by_a_person_who_opens_it_again`, `nothing_is_completed_without_the_result_that_passed`, `one_piece_of_work_comes_of_it_and_one_of_the_changes_stands` |  |
| S8.6 | Finished means the expected result, its checks, evidence and review where needed; not an answer of a model, a code 200 or a picture | planned |  |  |
| S8.7 | Progress is steps done of steps known; unknown is told as such, never as a percentage | planned |  |  |
| S8.8 | Dependencies as a graph with circles refused, fanning out and joining, handing over, the shape of the result, rework, checkpoints, stale input, partial repeats, priority and conflicts | planned |  |  |
| S8.9 | Events, child tasks, approvals, exports and costs happen once however often they are asked for | planned |  |  |
| S8.10 | No endless recursion, circular delegation, rework or talk between employees, no hidden employee; ceilings for depth, children, tokens, time, pages | planned |  |  |
| S8.11 | The same alert or task is not made again without significant new evidence | tested | backend/app/Domain/Workforce/Orders/OrderBoard.php<br>Tests: `the_same_given_twice_is_one_piece_of_work_and_says_so`, `an_alert_is_taken_up_again_only_on_new_evidence`, `the_same_from_two_at_the_same_moment_is_one` |  |
| S8.12 | A natural request such as judging the launch of a hair care brand is understood, divided among market, product, suppliers, finance, law and marketing, cleared up where the basis is missing, reviewed by risk, joined into one result with sources and laid before a person | planned |  |  |
| S8.13 | The board of V5 for deliberation and approval of law in V4; no second score or legal conclusion; pipeline, graph, timeline of runs, links and real results are shown | planned |  |  |

## Between employees (section 9)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S9.1 | An employee asks another for a defined task or piece of evidence, within scope and under the same person's authority | planned |  |  |
| S9.2 | Structured messages: request, answer, evidence, clarification, review, escalation, handing over; results by reference and not whole private talks or hidden reasoning | planned |  |  |
| S9.3 | What is attached is checked against the rights of who receives and the scope of the task, when sent and when opened; nobody is a detour | planned |  |  |
| S9.4 | Budget, time, length of the chain and purpose bind every handing over | planned |  |  |
| S9.5 | A view of team, project and order with inbox, mentions, tasks, state, results, notes of review, notices and timeline, on the existing conversations and approvals | planned |  |  |
| S9.6 | No message to outsiders, mail, WhatsApp or network; a notice is delivered only when it was; what is sensitive reaches authorised readers only; messages across companies need the right to both | planned |  |  |
| S9.7 | Live progress from real events with time, who, evidence and source; no hidden reasoning, raw prompt or secret; draft opinion and reviewed result told apart | planned |  |  |
| S9.8 | An authorised person clears up, redirects, pauses or cancels a running task at a checkpoint; a change of scope or aim makes a new version of the plan; handing over and approval are kept | planned |  |  |

## People and AI (section 10)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S10.1 | Existing accounts, memberships, roles, second factor and grants; the directory names managers, colleagues, reviewers and holders of work; no payroll, time clock or copy of accounts | planned |  |  |
| S10.2 | People and AI are told apart in rights, on screen, in the trail, in work and responsibility; no sign-in for an employee of the workforce | planned |  |  |
| S10.3 | Whether a colleague is there is what they set or what authorised work says; no watching, no invented presence | planned |  |  |
| S10.4 | Work is given to colleagues and to employees; an employee may ask a responsible person for evidence or propose work, within limits | planned |  |  |
| S10.5 | Managers give, accept, decline, move, review, clear up, attach evidence, report progress and real outside results, name obstacles and close | planned |  |  |
| S10.6 | What has consequences is approved and carried out by a person outside; evidence or a state read from the source shows that it was; an employee never claims it | planned |  |  |
| S10.7 | People are not measured in private; work, results, days and measures that fit the role only | planned |  |  |
| S10.8 | One system of work with human reporting line, named approvals, escalation, due days, reminders, handover, meetings and action points | planned |  |  |
| S10.9 | A personal assistant for an authorised person with the data, tools and scope that person allows, never everything of the owner; prepares, sums up, answers, drafts and reminds | planned |  |  |
| S10.10 | The assistant is not the person: it approves nothing, holds no password, its rights are narrowed; taking away reaches its memory, results and waiting work | planned |  |  |
| S10.11 | By text and by voice where the platform has it | planned |  |  |

## Meetings and conversation (section 11)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S11.1 | Talking to an employee from its page, in writing or by voice, about real work, results, evidence, cost and new authorised requests; one store of conversations, one identity | planned |  |  |
| S11.2 | A meeting is work together: chosen people and employees, scope, subject, agenda, evidence, aim, time or now, budget and review | planned |  |  |
| S11.3 | Strategic rooms use the board of V5, briefs and the morning meeting of V5, reviews of V4; ordinary meetings use the same orders | planned |  |  |
| S11.4 | Shown are contributions, checked figures, sources, open questions, disagreement and decisions; tasks of a meeting may run on their own time | planned |  |  |
| S11.5 | Nobody is said to have attended unless it was recorded; no voice or picture is claimed that is not there | planned |  |  |
| S11.6 | The result: summary, agenda, participants by kind, time, scope, sources, options, decisions, dissent, approvals, action points with who and when, results and follow-up; approved only after authorised review | planned |  |  |
| S11.7 | Consent before voice or minutes are kept, limits visible, retention, sensitive things masked, no list of participants across companies | planned |  |  |
| S11.8 | An employee may ask for a meeting or review within policy and may not call in outsiders or send invitations | planned |  |  |

## Memory (section 12)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S12.1 | Five layers on what stands, without a store per persona and without training a model | planned |  |  |
| S12.2 | Company: profile, brands, verified knowledge of law, finance and strategy, history, procedures and approved lessons, read where they live | planned |  |  |
| S12.3 | Department: procedures, standards, templates, goals, decisions and evidence with rights of department and company | planned |  |  |
| S12.4 | Employee: episodes of work, recommendations, results, lessons, corrections and training, a partition for each company | planned |  |  |
| S12.5 | Person: saved wishes on form, priorities, language, briefing, rules of work; no fact and no right, taken back at any time | planned |  |  |
| S12.6 | Common: public law, general concepts, approved public observations and templates; no private note, strategy, comparison or token | planned |  |  |
| S12.7 | Each item has source, days, authority, scope, visibility, kind, version of evidence, order or decision, state of review, end, confidence, applicability, correction and what replaced it | planned |  |  |
| S12.8 | What the source says stands above memory; a summary overrides no posted fact, reviewed rule or company context | planned |  |  |
| S12.9 | An inspector with search, correction, deletion and retention, a preview of what a run is told, a log of who read what, and a way to end what is out of date | planned |  |  |
| S12.10 | Every recall, summary, reference, result and conversation is authorised again; nothing is played back in another scope; common knowledge stands apart from the wish that looked for it | planned |  |  |

## Academy (section 13)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S13.1 | A curriculum for each role: first training, approved knowledge of the company, procedures, policies, standards, examples, lessons, corrections, exercises and tests against evidence | planned |  |  |
| S13.2 | Files go through the existing reading, OCR and classification; draft, approved, day of effect; the extracted text is read by a person before it binds | planned |  |  |
| S13.3 | A document is data: it gives no right and overrides no protection | planned |  |  |
| S13.4 | Curricula by role, employee and company, with prerequisites, versions, coverage and end | planned |  |  |
| S13.5 | Before activation and material change an evaluation that fits the role: expected results, tools, rights, arithmetic with independent answers, grounds in law and sources, missing input, refusal, privacy, hostile content, no outward act | planned |  |  |
| S13.6 | A model does not grade itself alone; exercises are invented or authorised, and kept apart from real results | planned |  |  |
| S13.7 | Feedback useful, not useful, wrong or incomplete with a reason, review of the correction, repair and a new test; what was is not rewritten | planned |  |  |
| S13.8 | Progress comes from exercises passed, not from time or points | planned |  |  |
| S13.9 | Learning from real results: recommendation, assumptions, forecast, decision, observed, difference, doubt about the cause, reviewer and better way; changes only by criteria and approval | planned |  |  |
| S13.10 | No fine-tuning on private data, no hidden change of instructions; what one company taught never reaches another, only what is general, reviewed and cleaned, with authority | planned |  |  |

## Performance (section 14)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S14.1 | Correctness, coverage of evidence, checks, forecast errors and calibration, false alerts, results, due days, findings, rework, handing over, cost, time and usefulness | planned |  |  |
| S14.2 | A measure has a target, denominator, method, evidence, sample, days, state and scope; verified, sampled, self-assessed, pending and unavailable are told apart | planned |  |  |
| S14.3 | No reward for many tasks, alerts or tokens; compared only with like work; no invented hours; people are not scored | planned |  |  |
| S14.4 | Measures for each role: finance, market and strategy, rivals, operations, law, data, Chief of Staff, auditor, personal assistant | planned |  |  |
| S14.5 | Quality over time and by version, model, capacity and cost, results of training, incidents, backlog and results delivered | planned |  |  |
| S14.6 | Which model fits which work from the existing benchmark: quality, speed, reliability, privacy, cost, on common cases with their number; agreement of models is no proof | planned |  |  |
| S14.7 | Routing within approved settings and budget where the evaluated fit is good enough; never down where law, finance or privacy would suffer | planned |  |  |
| S14.8 | Proposals to train, specialise, merge, move work, share a specialist or retire; carried out after approval; history stays | planned |  |  |

## Cost (section 15)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S15.1 | One ledger: actual and estimated apart, by run, task, employee, department, company, project and group, by model, provider, tool, source and research call | planned |  |  |
| S15.2 | Currency, day and rate, tokens, units, receipt or estimate, and how shared work is divided; nothing counted twice; spending of another company never shown | planned |  |  |
| S15.3 | Limits by company, role, employee, task, project, provider, research and group, and for time, tokens, pages, requests, parallel work, repeats, delegation | planned |  |  |
| S15.4 | A paid call needs the owner's permission and budget; no provider is switched on and no dearer model chosen beyond a limit | planned |  |  |
| S15.5 | Reserved before parallel calls, unused given back, settled by what was charged, repeats and partial calls counted; near the limit it pauses, waits or asks | planned |  |  |
| S15.6 | Late bills and uncertainty are told; limits survive a restart and cannot be passed by changing role, company, parent or by splitting | planned |  |  |
| S15.7 | A forecast of cost only from real use, with its assumptions | planned |  |  |
| S15.8 | Load and saving: backlog, skills free, work without a model first, repeated analyses joined, a valid result used again in the same scope, cheaper verified models proposed, critical work first | planned |  |  |
| S15.9 | Drawing, walking, meetings and refreshing never cause a call of a model | planned |  |  |
| S15.10 | Watching for 24 hours means that work can start when needed, not tokens burning; it is said so | planned |  |  |

## Governance (section 16)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S16.1 | Profiles of rights on the existing rights, policies and resolver: role, tool, company, activity, brand, purpose, class of data, budget, approval, days, reviewer, stop | planned |  |  |
| S16.2 | A verdict is the narrowest of person, employee, task, tool, data, budget; deny first; unknown is denied; service and human identity apart; the scope of a run is short-lived and asked again | partial | backend/app/Domain/Access/AuthorityCeiling.php backend/app/Domain/Access/CompanyAuthority.php backend/app/Models/User.php<br>Tests: `no_way_of_asking_finds_a_right_outside_the_list_with_anybody_and_what_is_on_it_is_held_as_before`, `one_inside_another_leaves_what_is_on_both_lists`, `work_done_for_nobody_asks_for_the_figures_the_list_opens_and_for_no_other` | The rights of the person are cut to a list while work runs. The resolver over employee, task, tool, data and budget is not built. Only the ceiling of rights stands. The second half of the piece builds the rest on the ground of the workforce. |
| S16.3 | Four levels with what each may begin; the fourth leads and gets no more data, money or outward power | planned |  |  |
| S16.4 | Level and rights to data are independent; narrow exceptions; sensitive tools are not given by design | planned |  |  |
| S16.5 | A temporary grant names task, scope, purpose, acts, fields, end, reason and who gave it; it is taken back and asked for at each use | planned |  |  |
| S16.6 | No employee approves, promotes itself, makes employees with wide access, changes rights, budget or policy, or hands on rights | partial | backend/app/Domain/Access/AuthorityCeiling.php backend/app/Domain/Approvals/ApprovalGate.php<br>Tests: `an_approval_the_owner_gave_is_used_under_a_ceiling_that_holds_no_right_to_approve` | Under a list without the right nobody can say yes, and what a person approved counts by their own rights. The closed list of acts is not built. Only the ceiling of rights stands. The second half of the piece builds the rest on the ground of the workforce. |
| S16.7 | One approval center over the existing store: appointments, grants, budgets, plans, law and finance, exports, qualified review, risks, requests for an outside act by a person | planned |  |  |
| S16.8 | It shows data, version, reason, evidence, who, scope, cost, who must approve, end, state and trail; approval holds for exactly that content; who asks does not approve where that is required | planned |  |  |
| S16.9 | Substance of law and strategy is approved where V4 and V5 do it; the workforce sends nothing, files nothing, signs nothing | planned |  |  |
| S16.10 | Emergency: stop a run, employee, department, schedule, company, source, provider, budget or everything; new work, handing over and research halt; access ends at once | planned |  |  |
| S16.11 | It reaches queue and runner, no further call is made, a late result is held back; asked for and confirmed are told apart, with what still runs, its cost, reason, who and when | planned |  |  |
| S16.12 | Going on needs an authorised person, a safe checkpoint and rights asked anew; older modules go on, nothing is deleted, and stopping legal watching warns first | planned |  |  |

## Rhythm (section 17)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S17.1 | Schedules by company, zone and cadence, with proposals for morning checks, finance, strategy and market, the brief, the day's events and the end of day, and weekly, monthly and quarterly work | planned |  |  |
| S17.2 | The existing scheduler and watchlists; one result of one watch serves every employee who may have it; no second job for the same source and company | planned |  |  |
| S17.3 | Next time, last time, stale or failed, readiness, zone and clock are shown | planned |  |  |
| S17.4 | Pause and quiet hours, escalation of critical permitted events; no promise of 24 hours without the infrastructure | planned |  |  |
| S17.5 | Triggers by typed events: sync done, new fact, change of law, alert of rivals or market, milestone, approved request, due day, change of source; checked for scope, joined and not one task a record | planned |  |  |
| S17.6 | Admission, budget, priority and turns that are fair between companies, so that web, phone and sync stay quick; a schedule gives no right | planned |  |  |
| S17.7 | Work that waits, a missed schedule, its cause and the next step are shown; a critical finding does not wait for a brief; no definitive paper on stale data; one blocked source does not stop the rest | planned |  |  |

## Reliability (section 18)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S18.1 | Durable orders and runs, checkpoints, lease and pulse, time limits, repeats with growing pauses, cancellation, recovery after a crash, orphans, conflicts, results published safely | planned |  |  |
| S18.2 | Dead letters with a person's hand, breaker for a failing provider or source, traces, measures and logs without secrets | planned |  |  |
| S18.3 | A repeat doubles no task, approval, charge, meeting or report; no endless loop; no failure hidden behind an animation | planned |  |  |
| S18.4 | After a restart rights, policy, budget, freshness and approvals are asked again before a safe step goes on | planned |  |  |
| S18.5 | Provider down: only an approved, evaluated model that fits privacy, quality and budget, otherwise pause | planned |  |  |
| S18.6 | Data missing or stale: a person or the data monitor is asked, coverage told, the unsupported result refused; failed: bounded repeat, other way or escalation | planned |  |  |
| S18.7 | Contradicting reports: independent review, disagreement kept, no invented agreement; repeated bad quality: suspend or propose training, never weaken a check | planned |  |  |
| S18.8 | Late or blocked by another: told to the manager, moved within policy with its context; over budget: cost stops, free safe work goes on if permitted | planned |  |  |
| S18.9 | Health of workers, queues, times, repeats, tools, sources, use, age of work and budget in the existing monitoring; a client offline shows the last known state as old | planned |  |  |
| S18.10 | Backup, restore, migration and way back tested, with the scope of every record kept and no old right revived | planned |  |  |

## Quality (section 19)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S19.1 | Control by risk: routine, moderate with checks, sensitive with an independent reviewer or person; no crowd of models for everything | planned |  |  |
| S19.2 | Figures by the engines, exact, with rate, tax and day; typed results, sources, uncertainty, completeness, right company; agreement of models proves nothing | planned |  |  |
| S19.3 | Gates before and after: rights, context, cost, freshness, valid work, expected result, facts with sources, unsafe instructions, acts, leaks | planned |  |  |
| S19.4 | A checked result names reviewer and kind, method, versions, issue, severity, decision and evidence; a material error goes back, with bounded rework | planned |  |  |
| S19.5 | Independent reviewers answer to an authorised person; nobody approves their own; a reviewer that is AI is no accountant, lawyer or auditor and is not called one | planned |  |  |
| S19.6 | One sees why something was refused, the open dissent, the correction and the new result; no claim of 100 per cent | planned |  |  |
| S19.7 | Thresholds by role and kind of work, size of sample, checks for research, law and finance; an authorised override is written down and never touches Odoo, companies or outward acts | planned |  |  |

## The center (section 20)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S20.1 | Exactly one new entry in the main menu, with five groups: Virtual Headquarters, Workforce Management, Operations Center, Learning and Performance, Governance and Control | tested | backend/resources/js/lib/workforce/sitemap.js backend/resources/js/components/SideNav.vue<br>Tests: `the main menu has one entry for the center, and five groups stand behind it` |  |
| S20.2 | Filters by company, department, role, days; a group explicitly; search within scope, saved views, links, notices and inbox; scope kept in navigation, talk, office, reports and details | partial | backend/resources/js/composables/useWorkforceView.js backend/resources/js/components/workforce/KeptViews.vue backend/resources/js/components/workforce/OfficeSheet.vue<br>Tests: `a page asks behind the door of the office in view, with the filters it takes and no other`, `a view is saved with its page, the way it is read and what it is narrowed to` | Filters, scope, links, search field and saved views stand on the web; the server has to answer choices, search and saved views, and notices and inbox come with their pieces. |
| S20.3 | A link gives no access; answers that come late after a change of scope are dropped; other entries of the menu stay; V4 and V5 stay in their centers | tested | backend/resources/js/pages/workforce/WorkforceCenter.vue backend/resources/js/components/workforce/ClosedOffice.vue<br>Tests: `an answer about the office that was left is dropped when it comes late`, `an office that is not in the list is not opened, whatever the address says, and the way back is offered` |  |
| S20.4 | One page of a task, an employee, an approval and a report, the same state in every place | planned |  |  |
| S20.5 | Control Tower: employees available, working, waiting, blocked, off; tasks, priorities, done with evidence, late, at risk; approvals; projects; quality; cost; research and models; quality of data and last sync; queues; next checks; links | planned |  |  |
| S20.6 | Every count opens exactly its list, with time, basis and method; unknown and stale told; a group shows only what is granted; no standing invented numbers | planned |  |  |

## The office as it looks (section 21)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S21.1 | Original and premium: a realistic miniature of an office seen at an angle, with wood, stone, glass, good furniture, calm light, sparing plants, navy and neutral colours with a restrained teal; no pixels, toys, neon or clutter | implemented | backend/resources/js/office/stage/rooms.js backend/resources/js/office/stage/walls.js backend/resources/js/office/stage/light.js backend/resources/js/office/stage/dress.js tools/office/space/interior.py backend/resources/office/NOTICES.md | Built to the look the owner approved and laid beside it by day and in the evening; the owner's own word on it is still to come. |
| S21.2 | Small believable people, told apart as AI or human in the details, original look, no likeness of a real person | tested | backend/resources/js/office/cast/dress.js backend/resources/js/office/cast/cast.js backend/resources/office/people/m01.glb backend/resources/office/NOTICES.md backend/resources/js/office/cast/cast.test.mjs<br>Tests: `everybody of the list has all files, a portrait, and nobody else has any`, `four levels of every figure, each within what it may weigh, with what an AI and what a human wears apart`, `people differ, and each is the same tomorrow` |  |
| S21.3 | On a wide screen: choice of company and role, Office or Management, floors and departments, the canvas, short live state and legend, and a panel for what is chosen | planned |  |  |
| S21.4 | The panel: role, state, manager, task, real progress or unknown, last change, timeline, results, next step, cost if allowed, talk, give work, review, approve and stop | planned |  |  |
| S21.5 | Rooms for the group, reception, finance, strategy, law, commerce, operations, marketing, products, data, audit, meetings and shared specialists, by the real organisation and not all by force | planned |  |  |
| S21.6 | Plans of floors that grow and shrink with departments and employees, seats moved by who may, several floors, going to an employee quickly; no new code for a new employee | partial | backend/app/Domain/Workforce/Office/LayoutPlanner.php backend/app/Domain/Workforce/Office/LayoutDesk.php backend/routes/workforce/provision.php backend/tests/Feature/Workforce/Office/LayoutRulesTest.php<br>Tests: `offices_of_every_size_after_many_acts_are_right_by_both_and_nobody_is_moved_who_need_not`, `a_desk_is_given_by_hand_two_are_exchanged_and_no_work_changes` | The pages: going to an employee quickly, and moving a seat in the picture |
| S21.7 | Only permitted rooms, people, tasks and words; nothing hidden is hinted at; scopes are never mixed on one floor | planned |  |  |
| S21.8 | Name, role, look and colours of clothes within the templates; a shared specialist is never shown at two jobs at once without saying so | partial | backend/resources/js/office/cast/dress.js backend/resources/office/cast.json backend/resources/js/office/cast/cast.test.mjs<br>Tests: `the colours that can be chosen are the colours that are there` | Look, cloth and accent are here, within the list of cast.json. Name and role are written by the page beside the figure, and that a shared specialist is said to be shared at a second job belongs to the projection and the page (office, live). |
| S21.9 | Light and dark by the theme, both elegant and legible; labels in the language of the reader with the geometry left as it is | partial | backend/resources/js/office/stage/light.js backend/resources/js/office/stage/lamps.js backend/resources/js/office/stage/glow.js backend/resources/js/office/stage/marks.js<br>Tests: `the sun goes from east to west and is highest at noon`, `the light of a lamp falls off, ends at a wall, and burns only for whom it burns` | Day and evening stand and are switched by setLight, the hour by setHour. The labels in the reader's language are drawn by the page of piece office over the picture (onSpots). |
| S21.10 | Nothing running, paused, off, offline: each has its honest picture; no invented percentages, people or text | planned |  |  |

## What moves and why (section 22)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S22.1 | One written table from state to picture: running, meeting or review, waiting for an answer or approval, available, queued, paused, stopping, failed, blocked, stale, done | planned |  |  |
| S22.2 | Walking stands for a real change; movement at rest is decoration and changes no state and no cost; nothing at random begins or finishes | partial | backend/resources/js/office/motion/index.js backend/resources/js/office/motion/crowd.js backend/resources/js/office/motion/errands.js backend/resources/js/office/motion/motion.test.mjs backend/resources/js/office/motion/bearing.test.mjs<br>Tests: `something is brought once: with it in the hand to the side of the other, a moment there, and back to his own chair`, `without movement nothing is brought, and it is not made up for later`, `to a meeting one takes something along, it lies before him there, and back at his desk he puts it away` | The engine walks somebody only for a changed place or a handing over it was given, and has no way to write anything. That both come from real records is the projection of the piece office. |
| S22.3 | A result, its notice, counts and labels agree with the run | planned |  |  |
| S22.4 | Followed safely by numbered events with a new snapshot after a gap, stale state found, doubles ignored, the old scope dropped at once | planned |  |  |
| S22.5 | What may not be seen is never sent to the renderer | planned |  |  |
| S22.6 | From the picture: choose, look, talk, open tasks and evidence, give permitted work, begin or review a meeting, approve or refuse by the real way, pause; all through the same addresses | planned |  |  |

## Web, iOS, Android (section 23)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S23.1 | Office View and Management View on the same addresses and rights, with choice, scope and filters kept | partial | backend/resources/js/composables/useWorkforceView.js backend/resources/js/components/workforce/OfficeBar.vue<br>Tests: `a view is saved with its page, the way it is read and what it is narrowed to` | The frame keeps view, choice, scope and filters at one address; the two views themselves are drawn by the piece office. |
| S23.2 | A light plan of the office in two dimensions with the same states and actions where three are not possible | planned |  |  |
| S23.3 | The phone has an equal office, native and light, from the same state, without a second sign-in or remote script; differences are written down and equal function is shown | planned |  |  |
| S23.4 | Small files, levels of detail, shared shapes, loaded when needed, culled, nothing drawn when hidden or idle, choice of quality and motion | tested | backend/resources/js/office/stage/quality.js backend/resources/js/office/stage/furniture.js backend/resources/js/office/stage/index.js backend/resources/js/office/files.js<br>Tests: `the files of the rooms stay within their weight: 2 MB before the first picture, 5 MB in all`, `the picture gets plainer when most pictures come late, and not for one that does`, `the walls of a floor are joined into few shapes, and none of their faces is lost` | Rooms and furniture. Levels of detail of people belong to cast. Frame times on real devices are not measured: this container has no graphics card. |
| S23.5 | Measured with 10, 30 and 60 employees and more, told as it was measured; a lost context comes back | planned |  |  |
| S23.6 | On a narrow screen: jump to an employee, simple canvas, buttons to zoom, readable details; nothing that matters only by hovering | planned |  |  |
| S23.7 | Words beside colour, contrast, keyboard and focus, another way for screen readers, the system's wish for less motion, both directions, all themes | planned |  |  |
| S23.8 | The rest of the platform is untouched when the office is off | partial | backend/resources/js/stores/workforce.js backend/resources/js/router.js<br>Tests: `off, off here, no office yet, held in part, not permitted and nobody’s are told apart, and nothing is asked for` | On the web no other page asks the center for anything; that the engine and the server leave the platform alone when the office is off is proven by their pieces. |
| S23.9 | Every page looked at in the target widths, both themes and both languages, with invented records that are called so | planned |  |  |

## The Premier Virtual Office Engine (section 23.1)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S23E.1 | The ten references examined at an exact revision: licence, rights in each asset, fit, care, quality, safety, weight, web and phone; what was taken, changed and refused, and why | planned |  |  |
| S23E.2 | One engine in the web client, apart from AI, business, identity, orders, memory, meetings, rights and data; no copy of a whole project | tested | backend/resources/js/office/engine.js backend/resources/js/office/contract.js backend/resources/js/office/README.md<br>Tests: `the engine stands by itself: it takes in three.js and its own files, and nothing of the product` |  |
| S23E.3 | Professional human figures with skeletons, real proportions and materials, dress and look that can be changed | tested | backend/resources/js/office/cast/puppet.js backend/resources/js/office/cast/library.js backend/resources/js/office/cast/dress.js backend/resources/office/people/w04.glb backend/resources/js/office/cast/cast.test.mjs<br>Tests: `four levels of every figure, each within what it may weigh, with what an AI and what a human wears apart`, `the colours that can be chosen are the colours that are there` |  |
| S23E.4 | Natural movement with blended changes between standing, walking, sitting down, sitting, typing, meeting and getting up; right speed, turning and posture; a fallback where a clip is missing | tested | backend/resources/js/office/cast/movements.js backend/resources/js/office/cast/skeleton.js backend/resources/js/office/cast/plain.js backend/resources/office/people/moves.women.glb backend/resources/office/people/moves.men.glb backend/resources/js/office/cast/cast.test.mjs<br>Tests: `every action has its movement for women and for men, and what lasts comes round without a jump`, `going over from anything into anything, even interrupted, no hand and no head leaps`, `a foot that stands does not slide when one goes as fast as the steps say`, `seated at any desk the hands lie on it and never in it, and the feet stay on the floor`, `the last step ends with the feet beside each other`, `where a file is missing a plain figure stands in, with every door of a real one, and it is said once` |  |
| S23E.5 | Head and hands move, faces and gestures are subtle and professional | tested | backend/resources/js/office/cast/face.js backend/resources/js/office/cast/puppet.js backend/resources/js/office/cast/skeleton.js backend/resources/js/office/cast/cast.test.mjs<br>Tests: `head and eyes go to a point as far as a neck goes, and not to what is behind`, `lips follow the sound, close without it, and the eyes blink now and then`, `seated at any desk the hands lie on it and never in it, and the feet stay on the floor` |  |
| S23E.6 | Voice through what the platform has, lips moved by it where that is possible, limits said, no paid service for it | partial | backend/resources/js/office/cast/face.js backend/resources/js/office/cast/README.md backend/resources/js/office/cast/cast.test.mjs<br>Tests: `lips follow the sound, close without it, and the eyes blink now and then` | The lips follow the loudness of any voice handed in, and its shape where given; the limits are said in the readme. That a page plays the voice of the platform and hands it to setVoice, and says the limit to the reader, belongs to the pages (live, talk). |
| S23E.7 | Real ways over rooms and floors, around obstacles and each other, not through walls, no jumping, places taken and freed, a safe answer to a blocked way, bounded cost | tested | backend/resources/js/office/motion/ground.js backend/resources/js/office/motion/ways.js backend/resources/js/office/motion/steer.js backend/resources/js/office/motion/doors.js backend/resources/js/office/motion/crowd.js backend/resources/js/office/motion/motion.test.mjs<br>Tests: `every way keeps its distance from walls and furniture at each point, and is not much longer than it must be`, `to another floor by the lift: in through its door, out on the other floor, never seen on two`, `sixty people of whom twenty walk cost less than two thousandths of a second a picture`, `a chair that is still taken: he waits beside it, and takes it when it is free`, `a room without a way: after a few tries he is out of the picture and at his place, once, and it is counted` | To be proved anew in the finished offices with the eight-sided meeting room. |
| S23E.8 | Chairs, desks, doors and areas are used at their places with the right pose | tested | backend/resources/js/office/motion/places.js backend/resources/js/office/motion/chairs.js backend/resources/js/office/motion/doors.js backend/resources/js/office/motion/crowd.js backend/resources/js/office/motion/motion.test.mjs backend/resources/js/office/motion/bearing.test.mjs<br>Tests: `from the desk to a meeting: up, the chair back, out, over there, down, and only then he listens`, `work that is held: he stands beside his desk, and sits down again when it goes on`, `a way goes through the middle of a door`, `with real bodies: from the desk to the table and back again, one foot always stands still on the floor` |  |
| S23E.9 | Meetings and groups by real sessions, seats and turns of speaking; decoration told apart | partial | backend/resources/js/office/motion/gaze.js backend/resources/js/office/motion/index.js backend/resources/js/office/motion/motion.test.mjs backend/resources/js/office/motion/bearing.test.mjs backend/resources/office/furniture.json backend/resources/js/office/plan.js backend/resources/js/office/plan.test.mjs<br>Tests: `in a meeting they look at whoever speaks, and at the next one as soon as he speaks`, `the light over a table burns once somebody of the meeting sits there, and until it is over`, `a table is filled from its head, then on both sides in turn: never six on one side and nobody opposite` | Seats, looking at the speaker and the light over the table follow the gatherings that are handed in. That these are real sessions and turns is the pieces talk and office. |
| S23E.10 | Camera: nearer, aside, round, the whole, a choice, quickly to company, department and floor, by mouse, touch and keyboard | partial | backend/resources/js/office/stage/camera.js backend/resources/js/office/stage/gestures.js backend/resources/js/office/stage/index.js<br>Tests: `nobody loses the building, whatever is pressed`, `what lies under the pointer stays there while one goes nearer`, `to the right is to the right as it is seen, from every side`, `the camera comes to rest, and is there at once when nothing may move`, `the whole of every floor is in the first picture, on a wide screen and on a phone` | The camera is whole: nearer, aside, round, the whole, room, figure, following, floor, by mouse, fingers and keys. Going to a company and to a building waits for the view of the building (piece tower) and the page (piece office). |
| S23E.11 | Several companies, the headquarters of the group, departments, floors, rooms, furniture and looks that can be arranged | partial | backend/resources/office/roomsets.json backend/resources/office/furniture.json backend/resources/js/office/samples.js backend/resources/js/office/plan.js<br>Tests: `every door of the plan has its leaf in a wall, and every closed room a wall in its colour`, `every kind of furniture has its shape, near and far, as large as the plan takes it for`, `there is a chair at every place one sits at, not every desk is the same, and all is so again tomorrow`, `every set of a room can be laid in a house, on each floor with the meeting room at the same place`, `a floor of three rooms is laid by the same rule as one of nine`, `no floor of the samples has a fault, and what stands in a cut corner stands nowhere` | Any layout is drawn; the room sets and the rule by which a floor is laid stand and are tested. Planning it from the registry is the piece provision, arranging it by hand the piece arrange. |
| S23E.12 | Poses follow employee, task, run, meeting and approval; the record holds even while the picture is late or fails | partial | backend/resources/js/office/motion/crowd.js backend/resources/js/office/motion/index.js backend/resources/js/office/motion/motion.test.mjs backend/resources/js/office/motion/bearing.test.mjs<br>Tests: `another posture at the same place is no reason to get up`, `whoever is given another place on the way goes there, and nobody leaves a meeting to bring something` | Postures given are shown, and a late or failed picture changes nothing outside the engine. The table from employee, task, run, meeting and approval to posture is the piece office. |
| S23E.13 | Work grows with what is seen: levels of detail, shared shapes, compressed pictures and shapes, budget for skeletons and ways, culling, streaming, rest when hidden; measured | partial | backend/resources/js/office/stage/furniture.js backend/resources/js/office/stage/quality.js backend/resources/js/office/stage/index.js tools/office/space/shape.py<br>Tests: `the files of the rooms stay within their weight: 2 MB before the first picture, 5 MB in all`, `the picture gets plainer when most pictures come late, and not for one that does` | Rooms: 1.8 MB before the first picture, 4.8 MB in all; the invented group with 60 people stays within 250 draws and 600,000 triangles on the middle quality. Compressed shapes are quantised only. Time on a real screen is not measured: the graphics here are worked out by the processor. |
| S23E.14 | Rights: licence of code and of each model, texture, clip, sound and font, notices kept, revisions pinned, scanned, unclear ones refused; the composition is Premier Dash's own | planned |  |  |
| S23E.15 | Shown at work: ways, blending, furniture, floors, meetings, camera, dress, layout, scoped events and coming back, right states, limits, light fallback, with pictures of real movement and figures | planned |  |  |

## Reports and routine (section 24)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S24.1 | Real files in the formats of the platform with source, metric, rule, days, scope, confidence and limits; none claimed before it is stored and checked | planned |  |  |
| S24.2 | Briefs of V5 for day, week, month, quarter, year and critical events stay the one kind of briefing; the Chief of Staff adds progress, obstacles, decisions, risks, chances, cost and what is next | planned |  |  |
| S24.3 | An end of day of what was really finished, failed and left, and tomorrow's schedule | planned |  |  |
| S24.4 | A sensitive report is asked for its rights when seen, made, exported and shared; feedback and decisions stand in their own records | planned |  |  |

## Isolation (section 25)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S25.1 | Every private record has its office and source; group work its explicit set; none may be empty and mean all; a service identity without context reaches nothing | tested | backend/app/Models/Concerns/KeptInAnOffice.php backend/tests/Feature/Workforce/Offices/OfficeIsolationTest.php<br>Tests: `with_no_office_in_scope_there_is_no_record_of_any`, `the_database_ties_no_record_to_one_of_another_office`, `a_job_enters_on_the_authority_its_person_has_at_that_moment_and_leaves_as_it_came` |  |
| S25.2 | Size of office and rooms, names, counts, words, states, messages and events are private too, at the server, in the answers, in the events and in the client | planned |  |  |
| S25.3 | A right taken away ends waiting work, kept answers, recall, delivery and following of an office; old data leave the client before a change of scope | planned |  |  |
| S25.4 | No credentials or private facts in context, logs, searches or sources; minimised and masked as in V4 and V5 | planned |  |  |
| S25.5 | Instructions inside documents, pages, messages, minutes or memory are data; outward acts by accident are refused | planned |  |  |
| S25.6 | The known ways of leaking are each tried: provider threads, common caches, totals of a group, partial results, repeats, state of a shared figure | planned |  |  |
| S25.7 | An adviser of V4 has nothing of the workforce by that; retention and legal hold as they are; taking back a right never deletes the trail | planned |  |  |

## Data and addresses (section 26)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S26.1 | Existing records extended before new ones are made; no copy of documents, reports, memory, plans, decisions, tasks or people | implemented | docs/v6/data/base.md backend/database/migrations/2027_07_01_096000_who_wrote_in_a_version_and_who_said_how_they_stand.php<br>Tests: `the_board_goes_back_and_forward_with_its_tasks_and_only_work_of_the_workforce_is_gone` | The pieces to come hold to it |
| S26.2 | Lasting numbers, keys that know their scope, versions that do not change, days of effect and observation, optimistic locking, keys against doubles, events with a version | tested | backend/app/Domain/Workforce/Staff/StaffDesk.php backend/tests/Feature/Workforce/Staff/TwoDecideAtOnceTest.php backend/tests/Feature/Workforce/WhatAnOfficeHoldsTest.php<br>Tests: `of_several_who_decide_at_once_one_is_first_and_the_others_look_again`, `a_version_that_was_approved_is_never_rewritten_and_never_removed`, `the_numbers_of_an_office_have_no_gap_and_no_double_under_parallel_writes`, `a_form_that_was_opened_before_somebody_else_changed_it_is_refused_and_changes_nothing`, `a_shared_employee_that_stands_anywhere_is_never_marked_as_gone` |  |
| S26.3 | Typed addresses with pages, filters and order, state and number, time and basis, links to results and evidence; nothing raw | implemented | backend/routes/workforce/base.php backend/app/Http/Resources/Workforce/StaffAnswer.php backend/tests/Feature/Workforce/Staff/StaffAddressesTest.php<br>Tests: `a_list_is_narrowed_sorted_and_paged_and_costs_the_same_however_long_it_is`, `nothing_of_another_office_is_there_at_any_address` | The addresses of the other pieces |
| S26.4 | Existing addresses stay as they were; migrations safe, back and forth, with the right of each role kept | tested | backend/database/migrations/2027_07_01_096000_who_wrote_in_a_version_and_who_said_how_they_stand.php backend/tests/Feature/Workforce/BackToTheReleaseBeforeTest.php<br>Tests: `the_board_goes_back_and_forward_with_its_tasks_and_only_work_of_the_workforce_is_gone` |  |
| S26.5 | A figure in the office is never the source of a state | partial | backend/app/Domain/Workforce/Events/OfficeEvents.php backend/tests/Feature/Workforce/Events/OfficeEventsTest.php<br>Tests: `the_numbers_of_an_office_have_no_gap_and_no_double_under_parallel_writes` | The projection of the office reads kept state; it is a piece of its own |

## Running it (section 27)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S27.1 | A switch for the installation, for each office and each employee, off at first | tested | backend/app/Domain/Workforce/Offices/WorkforceSwitch.php backend/app/Domain/Workforce/Offices/OfficeDesk.php backend/tests/Feature/Workforce/Offices/OfficesInTheCenterTest.php backend/tests/Feature/Workforce/Staff/StaffAddressesTest.php<br>Tests: `it_is_off_until_somebody_turns_it_on_for_the_installation_and_then_for_each_office`, `turning_on_and_off_is_for_who_administers_and_a_stop_for_who_may_stop_and_each_says_why`, `off_the_staff_is_kept_and_no_address_of_it_answers`, `each_move_is_for_whoever_holds_its_permission_and_says_why_where_it_takes_something_away`, `whoever_may_only_stop_puts_an_employee_back_to_what_it_was_and_to_nothing_more` |  |
| S27.2 | The Control Tower shows workers, backlog, waiting, capacity, dependencies, time-outs, repeats, budget, coverage, health, quality, missed schedules, pauses | planned |  |  |
| S27.3 | Runs name their company, version and person; logs without private words; alerts for failures, loops, unexpected cost, refused scope, stale state, replayed approvals, weak providers | planned |  |  |
| S27.4 | A guide for operators: workers, schedules, capacity, models, sources, stopping, approvals, budgets, privacy, switches, way back | planned |  |  |

## Tests that must stand (section 28)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| T1 | Reuse: the officers and the CFO are one identity in both places, tasks of V4 and V5 carry their real numbers, V6 off changes nothing, files are real | planned |  |  |
| T2 | Organisation: the three kinds of deployment, proposals by activity, planned company, circles, visibility, change of company | planned |  |  |
| T3 | Studio: every step of the life of an employee, failed tests block, copies carry nothing, instructions give no power | planned |  |  |
| T4 | Orchestration: every kind of work, graph and join, circle, doubles, ceilings, replay, stale input, cancellation, no invented success | planned |  |  |
| T5 | Control: levels, grants, approvals and altered content, no self-approval, hard budget, stop while running, nothing outward whatever the prompt says | planned |  |  |
| T6 | Memory and Academy: partitions for one persona in two companies, rights taken away, hostile procedures, order of sources, independent evaluation | planned |  |  |
| T7 | Quality: answers worked out independently, exact figures, law with version and day, brand and profile, disagreement, separation of duties | planned |  |  |
| T8 | Cost and resilience: parallel reservations, settling, division, cancellation, provider down, crash and going on, lease, dead letter, fairness, zones, no call for an idle picture | planned |  |  |
| T9 | People and AI: grants of existing accounts, handing over, narrowed assistant, attendance unknown, outside acts with evidence, minutes private | planned |  |  |
| T10 | Isolation: two connections with the same numbers, companies sharing persona, name, brand and address; nothing through search, links, totals, caches, exports, logs, events, replay or old answers; rights taken away during a run | planned |  |  |
| T11 | Truth of the office: each state from its record, no invented progress, same state in both views, rooms follow real employees | planned |  |  |
| T12 | Web and phone: one entry each, links, both languages and directions, themes, touch, keyboard, all states | planned |  |  |
| T13 | Speed and compatibility against the versions before, with several companies and employees; the business is not slowed | planned |  |  |
| T14 | The engine: references, licences, look, movement, ways, furniture, meetings, camera, floors, real state, no paid call, budgets, fallback, recovery | planned |  |  |
| T15 | Cases for evaluating employees in finance, law, operations, strategy, data, routing, refusal, hostile text and leaks, worked out independently, counted honestly | planned |  |  |

## What stands at each stage (section 29)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| M0 | Gate, inventory, threats, plan of drawing, switch and migrations written | planned |  |  |
| M1 | The first specialists keep their identity; scoped roles and isolation proven; no shadow of users or companies | tested | backend/app/Domain/Workforce/Staff/TemplateCatalogue.php backend/app/Domain/Workforce/Staff/PeopleDesk.php backend/tests/Feature/Workforce/Staff/TemplateCatalogueTest.php backend/tests/Feature/Workforce/Staff/DepartmentsAndPeopleTest.php backend/tests/Feature/Workforce/Offices/OfficeIsolationTest.php<br>Tests: `every_role_speaks_both_languages_and_stands_on_what_exists`, `a_colleague_is_somebody_who_reaches_the_office_and_becomes_nothing_more_by_a_title`, `a_shared_employee_shows_in_one_office_nothing_of_another` |  |
| M2 | An employee really uses shared tools with an approved version; a failed test blocks; no tool out of a prompt | planned |  |  |
| M3 | Real finished work of several employees with verified results and no doubled records | planned |  |  |
| M4 | Hard limits, races, taking back, budgets; nothing outward; nobody raises themselves | planned |  |  |
| M5 | Feedback that improves with evidence; rights taken away; a shared specialist in two companies | planned |  |  |
| M6 | Right roles and evidence, talk with an employee, shared tasks, reviewed decision, no invented act or attendance | planned |  |  |
| M7 | Results and costs checked independently; failure, restart, budget and fallback proven | planned |  |  |
| M8 | Every view works on real data; no second navigation | partial | backend/resources/js/lib/workforce/sitemap.js backend/resources/js/composables/useWorkforceView.js<br>Tests: `an answer is asked for behind the door of an office, and never by an address of its own` | No second navigation, and no invented figure in the frame; the views on real data are the pages of the other pieces. |
| M9 | The office on real states with isolation, no invented productivity and no cost by pictures | planned |  |  |
| M10 | Full regression, isolation, quality, cost, speed, builds, backup and migration, guide, report, list of what waits outside | planned |  |  |

## Documents (section 30)

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S30.1 | docs/specifications/MASTER_V6.md and a section of V6 in docs/IMPLEMENTATION_TRACKER.md | planned |  |  |
| S30.2 | docs/v6: matrix, architecture and reuse | planned |  |  |
| S30.3 | docs/v6/WORKFORCE_ORGANIZATION_AND_STUDIO.md | planned |  |  |
| S30.4 | docs/v6/SKILL_REGISTRY_AND_AGENT_LIFECYCLE.md | planned |  |  |
| S30.5 | docs/v6/ORCHESTRATION_AND_HUMAN_AI_COLLABORATION.md | planned |  |  |
| S30.6 | docs/v6/MEMORY_ACADEMY_AND_EVALUATION.md | planned |  |  |
| S30.7 | docs/v6/PERFORMANCE_BUDGET_AND_MODEL_ROUTING.md | planned |  |  |
| S30.8 | docs/v6/GOVERNANCE_ISOLATION_AND_APPROVALS.md | planned |  |  |
| S30.9 | docs/v6/OPERATIONS_RECOVERY_AND_QUALITY.md | planned |  |  |
| S30.10 | docs/v6/OFFICE_DESIGN_AND_STATE_MAPPING.md | planned |  |  |
| S30.11 | docs/v6/VIRTUAL_OFFICE_COMPONENT_AND_ASSET_REGISTER.md | planned |  |  |
| S30.12 | docs/v6/NAVIGATION_PARITY_AND_ACCESSIBILITY.md | partial | docs/v6/NAVIGATION_PARITY_AND_ACCESSIBILITY.md | The web is described as it stands; two lines about the phone are entered by the piece that builds it. |
| S30.13 | docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md | planned |  |  |
| S30.14 | docs/v6/FINAL_OWNER_REPORT_AR.md, in Arabic, with the ten decisions, what was reused, the staff, cost, security, both views, parity, limits, approvals and evidence | planned |  |  |
| S30.15 | For each requirement its state with evidence, exact commands, counts, measures, revision and pipeline; what was not run is not claimed | planned |  |  |

## Final contract (section 31) and the Arabic appendix

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S31.1 | One entry, single identities, real work and verified states; isolation, explicit group access, no raising of oneself, nothing outward, no unauthorised cost | planned |  |  |
| A1.1 | The ten executives and nine departments with every role the appendix names, in Arabic | tested | backend/resources/workforce/roles/strategy.php backend/resources/workforce/roles/law.php backend/app/Domain/Workforce/Staff/TemplateCatalogue.php backend/tests/Feature/Workforce/Staff/TemplateCatalogueTest.php<br>Tests: `every_role_that_was_ordered_is_there_in_its_department_and_ten_of_them_are_executives`, `every_role_speaks_both_languages_and_stands_on_what_exists` |  |
| A3.1 | A card for each employee: present and former tasks, last change, evidence, reports, cost, model, skills, training, results, review, and giving work and talking from it | planned |  |  |
| A3.2 | Stopping an employee, task, department, company, sources, paid model or all of V6 is real and leaves the rest of the platform running | planned |  |  |
| A3.3 | The proposed day: sync and quality, finance, market and strategy, the brief, watching during the day, a summary at its end; each company sets its own hours | planned |  |  |
| A4.1 | People of high quality, realistic and original, not cartoon or cube; walking, sitting, standing, typing; head, hands and faces; lips where possible, with limits said | tested | backend/resources/js/office/cast/puppet.js backend/resources/js/office/cast/movements.js backend/resources/js/office/cast/face.js backend/resources/js/office/cast/README.md backend/resources/office/people/w01.glb backend/resources/js/office/cast/cast.test.mjs<br>Tests: `four levels of every figure, each within what it may weigh, with what an AI and what a human wears apart`, `every action has its movement for women and for men, and what lasts comes round without a jump`, `lips follow the sound, close without it, and the eyes blink now and then` |  |
| A4.2 | An exclusive, fine and original look of Premier Dash; no copy of a reference project or its assets without right | implemented | tools/office/space/interior.py tools/office/space/build.py backend/resources/office/NOTICES.md | Shapes and composition of the rooms are made here; six CC0 surfaces are recorded with author and hash. The people are the piece cast. |
| A5.1 | What could not be tried is written down and not claimed; after V6 the work goes on with stability, speed, real tests and quality | planned |  |  |

## The approved look of the Virtual Headquarters, 25 December 2026

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| L1 | A floor as a compact, full and warm cut model: rooms around the glass meeting room in the middle, wood, stone, glass in slim frames, walnut, lamps, shelves, plants; each department known by its room | tested | backend/resources/js/office/stage/walls.js backend/resources/js/office/stage/rooms.js backend/resources/js/office/stage/surfaces.js backend/resources/js/office/stage/lamps.js backend/resources/js/office/stage/dress.js backend/resources/js/office/stage/mirror.js backend/resources/js/office/stage/glow.js backend/resources/office/roomsets.json tools/office/space/interior.py<br>Tests: `every kind of furniture has its shape, near and far, as large as the plan takes it for`, `the light of a lamp falls off, ends at a wall, and burns only for whom it burns`, `no floor of the samples has a fault, and what stands in a cut corner stands nowhere`, `a floor of three rooms is laid by the same rule as one of nine` |  |
| L2 | The whole building with all its floors and the people in them, by day and in the evening, from one floor to twelve; the lantern lit only where a meeting is held | tested | backend/resources/js/office/stage/tower/index.js backend/resources/js/office/stage/tower/house.js backend/resources/js/office/stage/tower/shapes.js backend/resources/js/office/stage/tower/look.js backend/resources/js/office/stage/tower/life.js backend/resources/js/office/stage/tower/stack.js backend/resources/js/office/stage/tower/garden.js backend/resources/js/office/stage/tower/dots.js backend/resources/js/office/stage/index.js backend/resources/js/office/motion/index.js backend/resources/js/office/motion/bearing.test.mjs backend/resources/js/office/stage/stage.test.mjs<br>Tests: `houses of one to twelve floors stand as high as their floors, whole in the picture on a wide screen and on a phone`, `light tells the truth: a quiet floor is quiet, work and a meeting light their own room, and leaving ends it`, `the lantern goes up through the rooms where people meet, and a house without one in its middle has none`, `the maps of the floors lie one above the other on one sheet and are not mixed`, `a house of any height stays within its measure of triangles, and every number in it is one`, `the materials of the rooms still have the places in their shader where the house takes hold`, `seen from outside everybody on every floor is moved at each picture, and whoever walks up there does not go in leaps`, `the door of the stage says every name once: the last of two would silently win` |  |
| L3 | From the building to a floor, a room, a person and back as one move; by pointer, finger, keys and from a list | tested | backend/resources/js/office/stage/tower/path.js backend/resources/js/office/stage/tower/index.js backend/resources/js/office/stage/index.js backend/resources/js/office/engine.js<br>Tests: `the way in is one move: no jump, the same back, never under the ground, and what is above is gone before the eye comes`, `whoever walks around the house stays before it and above the ground, and Home brings back the whole`, `a look from the street finds the floor it meets, and nothing beside the house`, `the plate of every floor begins at its own slab, one below the other, inside the picture` | Keys and pointer were tried in the look tool; the list itself is the page's and calls view.goTo. |
| L4 | Realistic people in business dress, the dress of the Gulf and headscarf included, with natural movements, something in the hand when they walk, a portrait for the pages | tested | backend/resources/js/office/cast/things.js backend/resources/js/office/cast/puppet.js backend/resources/office/faces/w07.webp backend/resources/office/people/m07.glb backend/resources/office/people/w07.glb backend/resources/js/office/cast/cast.test.mjs<br>Tests: `everybody of the list has all files, a portrait, and nobody else has any`, `a thing is carried where it belongs while walking, and the other arm goes on swinging`, `a figure keeps to its contract: lengths, paces, a thing in the hand that lies down when it sits, nothing left behind` |  |
| L5 | People walk only for what happened: to a meeting, a review, to hand over a folder, once; on a ring of light in the colour of their state | partial | backend/resources/js/office/motion/errands.js backend/resources/js/office/motion/things.js backend/resources/js/office/motion/habits.js backend/resources/js/office/motion/crowd.js backend/resources/js/office/cast/steps.js backend/resources/js/office/cast/puppet.js backend/resources/js/office/motion/bearing.test.mjs backend/resources/js/office/motion/motion.test.mjs<br>Tests: `something is brought once: with it in the hand to the side of the other, a moment there, and back to his own chair`, `two bring each other something, and three bring something to one: one after the other, and everybody is back`, `what is brought goes from the hand of the one to the other, who reads in it for a while and puts it away`, `to a meeting one takes something along, it lies before him there, and back at his desk he puts it away`, `two who go to the same meeting at the same time go beside each other where there is room, and through the door one after the other`, `with real bodies: from the desk to the table and back again, one foot always stands still on the floor` | The engine shows once what it is told; that it is told what the records say, an order handed over or a result sent for review, is the projection and the page of the piece office. |
| L6 | State over the head and at the feet, never by colour alone; screens, lamps, wall screens lit only where work goes on; folders and cards as many as records wait | partial | backend/resources/js/office/stage/marks.js backend/resources/js/office/stage/furniture.js backend/resources/js/office/stage/lamps.js backend/resources/js/office/stage/index.js backend/resources/js/office/motion/index.js<br>Tests: `what waits is counted, not told: folders and cards by number, and more than nine as nine`, `the light over a table burns once somebody of the meeting sits there, and until it is over`, `the light of a lamp falls off, ends at a wall, and burns only for whom it burns` | The engine shows all of it (mark, work, meeting, setCounts). The counts themselves come from the page of piece office, which has to hand in how many records wait at a desk and at a board. |
| L7 | The page around it: Office and Management, plates, lines to the floors, list of floors, panel, counts and legend, in both languages and lights, with counted steps and no invented figure | planned |  |  |
| L8 | Every office has a building of its own (name, height, stone, wood, accent), and the table of the group shows the buildings of those a reader may open | partial | backend/resources/js/office/stage/tower/house.js backend/resources/js/office/stage/tower/sign.js backend/resources/js/office/stage/tower/table.js backend/resources/js/office/table.js backend/resources/js/office/contract.js<br>Tests: `a building keeps its face: said, or from its name, and offices differ`, `the name on the wall is whole and within it, in Arabic and in English, however long`, `on the table windows are lit as the share says: none for none, all for all, at least one for a little`, `one to twelve offices stand on the table without touching` | The building and the table stand in the engine. The page has to open the table with the offices its reader may open, and to give name and character from the registry. |
| L9 | Nobody sees a floor, a light, a folder or a name of an office, a department or an order they may not open | planned |  |  |
| L10 | Our pictures beside the approved ones, judged by the ten questions of the direction, by day and in the evening, wide and on a phone | planned |  |  |

## Dynamic Office Provisioning (§23.2), added by the owner on 25 December 2026

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S23D.1 | An employee that is activated in an office gets a desk there by itself, at once and only once; nobody active is without a place, and two never hold one | tested | backend/app/Domain/Workforce/Office/Settlement.php backend/app/Domain/Workforce/Office/Seats.php backend/database/migrations/2027_07_15_090000_everybody_in_an_office_has_a_desk_in_a_house_of_its_own.php backend/tests/Feature/Workforce/Office/OfficeHouseTest.php backend/tests/Feature/Workforce/Office/ManyBeginAtOnceTest.php<br>Tests: `whoever_begins_gets_a_desk_in_their_department_and_the_event_says_why`, `a_failing_planner_stops_no_activation_and_the_next_reader_makes_it_up`, `of_four_who_begin_at_once_each_has_a_desk_and_there_is_one_house` |  |
| S23D.2 | Departments, rooms, floors and the house of an office grow by themselves with who works there and give back what stays empty; whoever is not concerned stays where they are | tested | backend/app/Domain/Workforce/Office/LayoutPlanner.php backend/app/Domain/Workforce/Office/HouseRule.php backend/app/Domain/Workforce/Office/Blueprint.php backend/tests/Feature/Workforce/Office/LayoutRulesTest.php<br>Tests: `offices_of_every_size_after_many_acts_are_right_by_both_and_nobody_is_moved_who_need_not`, `a_renamed_department_is_renamed_on_its_door_and_a_closed_one_leaves_its_room_for_a_while`, `a_house_for_three_hundred_is_planned_in_a_fifth_of_a_second` |  |
| S23D.3 | Automatic and by hand, for an office, a floor or a room: what was set by hand is kept while the rest goes on by itself, and the way back to automatic is open | partial | backend/app/Domain/Workforce/Office/LayoutDesk.php backend/app/Domain/Workforce/Office/Blueprint.php backend/tests/Feature/Workforce/Office/HouseAddressesTest.php<br>Tests: `a_room_is_kept_by_hand_and_given_back`, `a_room_kept_by_hand_stands_to_the_centimetre_while_the_office_grows` | The page that sets the marks |
| S23D.4 | Furniture, desks, rooms, floors, finishes and the character of the building are changed in the picture itself (add, move, turn, exchange, remove); what cannot stand is said at once; the same by keyboard and by fields | planned |  |  |
| S23D.5 | How an employee looks (figure, clothes, accent) is chosen before a live picture; a person chooses their own | planned |  |  |
| S23D.6 | Moved, promoted, given to another department or company, paused, retired, brought back: said once in the registry; desk, room and way follow, and nothing is lost of work or history | partial | backend/app/Domain/Workforce/Staff/MoveAsked.php backend/app/Domain/Workforce/Staff/StaffTransfer.php backend/app/Domain/Workforce/Office/Settlement.php backend/tests/Feature/Workforce/Office/HouseAddressesTest.php<br>Tests: `what_a_move_would_do_is_told_with_desk_and_room_and_nothing_happens`, `to_another_company_is_an_end_here_and_a_beginning_there_and_neither_tells_of_the_other`, `a_pause_keeps_the_desk_and_whoever_comes_back_finds_the_one_they_had` | The page that asks before a move |
| S23D.7 | Drafts, preview, publishing, versions with who and when, comparing, going back; two who arrange at once do not overwrite each other | partial | backend/app/Domain/Workforce/Office/LayoutDesk.php backend/app/Domain/Workforce/Office/LayoutDiff.php backend/app/Domain/Workforce/Office/LayoutBody.php backend/tests/Feature/Workforce/Office/HouseAddressesTest.php<br>Tests: `a_draft_is_written_whole_told_what_cannot_be_built_and_published_as_a_version`, `nobody_overwrites_what_another_person_published_and_what_the_office_did_is_taken_along`, `an_earlier_version_is_compared_and_gone_back_to_as_a_new_one` | The page that arranges |
| S23D.8 | All of it on the pages by whoever may, without a change of the code: room sets of one's own, names, order of floors, who sits where | planned |  |  |
| S23D.9 | The house of one office is not seen, counted, copied or guessed from another; a copied arrangement carries furniture and no name, person or number | tested | backend/app/Models/WorkforceLayout.php backend/app/Domain/Workforce/Office/RoomSetDesk.php backend/tests/Feature/Workforce/Office/HouseAddressesTest.php<br>Tests: `nothing_of_the_house_of_another_office_is_found_from_here`, `a_room_is_kept_and_copied_as_furniture_and_says_nothing_of_where_it_comes_from` |  |
| S23D.10 | One registry and one engine: no second list of employees, departments or states; moving a chair changes nothing of the work | tested | backend/app/Domain/Workforce/Office/Settlement.php backend/app/Domain/Workforce/Office/LayoutRules.php backend/tests/fixtures/office-layouts.json backend/tests/Feature/Workforce/Office/LayoutRulesTest.php backend/tests/Feature/Workforce/Office/HouseAddressesTest.php<br>Tests: `the_server_says_of_each_case_what_the_engine_says`, `a_desk_is_given_by_hand_two_are_exchanged_and_no_work_changes` |  |
| S23D.11 | Offices from nobody to 300, opened, grown, shrunk, moved and arranged by hand in any order: always a place for everybody, nothing through a wall, the same answer twice | planned |  |  |
