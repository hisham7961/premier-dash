# The tables of projects and their plans

They stand on the ground in [base.md](base.md), and the work itself is the orders in [board.md](board.md).

| What | Tables |
|---|---|
| Every request that became a project: who asked in which words, on whose rights, who answers for it, how it stands and why, its result, who decided on it, what it led to and what came of it | `workforce_projects` |
| Every version of its plan in full: what was understood, the steps, who is missing, what it costs, what it will not do, its digest and who agreed to it | `workforce_plans` |
| The steps of a version, each with the piece of work it became, and whether the project went on without it | `workforce_plan_steps` |

`Plans\Book` alone moves a project from state to state, `Plans\ProjectDesk` writes the versions, `Plans\CarriesOut` the work behind a step. What a version says never changes once it is written: a change is a new version. An order of `workforce_orders` names its project by `project_id`.

## Who may open what, and the tests that hold it

| What is held | Test |
|---|---|
| A project of another office is not found, whatever is done with it | `ProjectsOverHttpTest::test_a_project_of_another_office_is_not_there` |
| Whoever only gives work asks for a yes, and whoever only looks changes nothing | `ProjectsOverHttpTest::test_whoever_only_gives_work_asks_for_the_yes_and_whoever_only_looks_changes_nothing` |
| Words in a request give nobody more than they may | `AskedTest::test_words_in_a_request_give_nobody_more_than_they_may` |
| Acts outside the house are left out of the plan and named | `AskedTest::test_acts_outside_the_house_are_left_out_and_named` |
| A company of another office is not answered about here | `AskedTest::test_a_request_that_names_another_company_is_not_answered_here` |
| Without a model nothing is missing, and one is asked only where the terms let it | `AskedTest::test_without_a_model_nothing_is_missing_and_one_is_asked_only_where_the_terms_let_it` |
| A yes of the board or of the gate is a yes to one result, and to no other of the same project | `WhichResultWasDecidedTest::test_a_yes_of_the_board_to_one_result_is_no_yes_to_the_next` |
| A legal result is decided by somebody who may approve legal matters and did not ask for it, wherever it is decided | `WhichResultWasDecidedTest::test_a_legal_result_the_gate_did_not_take_is_accepted_by_nobody_who_asked_for_it_and_laid_there_as_soon_as_it_can_be` |
| A kind of work keeps its risk and whoever decides on it in every plan | `RiskOfAStepTest` |
| A plan begins whole or not at all, and a yes that cannot begin says why | `AnotherVersionTest` |
| One hour or one change gives one project, also told again when it is over. `came_from`, `came_from_id` and `once_as` stand together or not at all | `ProjectsThatBeginByThemselvesTest::the_same_hour_told_again_after_its_project_is_over_makes_no_second_one`, `ProjectsThatBeginByThemselvesTest::what_is_critical_becomes_one_plan_however_often_it_is_told` |
| It begins by itself only where every step is routine and the terms let the Chief of Staff begin plans | `ProjectsThatBeginByThemselvesTest::an_hour_that_is_due_becomes_one_project_that_begins_where_all_of_it_is_routine`, `ProjectsThatBeginByThemselvesTest::what_is_not_routine_or_not_let_waits_for_a_yes_and_the_person_is_told` |

## What a version is held to

- **Its words.** `understood.request` and `understood.title` are those the version was made of. The project takes them on when the version is accepted, or at once while nothing is under way.
- **Its days.** `understood.period` is how the time was said and `understood.days` the two dates it meant when the version was made. Every step carries the dates, so that what was done for another month is not kept. A time that is named and not plain is asked for.
- **Its risk.** `Work\Method` says the least risk of a kind of work and who decides on it. A plan may put the risk up and never down.
- **What a model said.** `understood.known.proposed` keeps it with the words it was asked about, so that a model is asked once for them.
- **By what it is known again.** The same person asking in the same words about the same thing and the same days is led to the project that is open.
