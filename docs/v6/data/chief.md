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
