# What research may take and what it took

One ledger holds all the money: `ai_spend`, with a row for each paid call, whoever asked for it. Everything
that is counted and not paid, such as pages and searches, stands beside it. A budget is of one company and is
never changed: another one is the next version.

| What | Tables |
|---|---|
| What a company may take and pay for its research, one row for each version, with who asked and who decided | `research_budgets` |
| What was taken of pages, bytes, seconds, rendered pages and searches, by day, run, kind of work and watchlist, and how often a kept copy answered or a page refused | `research_usage` |
| What stands still for a company, since when and why: somebody stopped it, or a budget is used up, and then the kind of work, the watchlist or the paid source it is for | `research_pauses` |
| What several companies may take together in a month, and which they are | `research_ceilings`, `research_ceiling_companies` |

The limits of free reading for every company and the pause of all of it are settings and no tables. The amounts
of a budget that was approved stand in `ai_budgets` as well, because there the ledger is held to them.

## Who may open what

| What has to hold | Tests |
|---|---|
| Without an approved budget nothing is paid, and what is free goes on | `PaidResearchOfACompanyTest::without_an_approved_budget_nothing_is_paid_and_what_is_free_goes_on` |
| A budget holds once somebody other than whoever asked for it approved exactly that, or an owner did both | `BudgetIsAskedForTest::what_was_asked_for_pays_from_the_moment_somebody_else_approves_it`, `BudgetIsAskedForTest::an_owner_asks_and_approves_in_one_step_and_nobody_else_does` |
| No company spends or sees the budget of another | `PaidResearchOfACompanyTest::one_company_never_spends_the_budget_of_another`, `BudgetIsAskedForTest::nobody_reaches_a_budget_of_a_company_they_do_not_hold` |
| A provider that was not approved is never asked in place of one that was | `PaidResearchOfACompanyTest::a_provider_that_is_not_among_the_paid_sources_is_never_asked_instead` |
| Whoever does not hold every company under a common ceiling neither sets it nor learns of it | `CeilingOverSeveralTest::who_does_not_hold_every_company_under_it_neither_sets_it_nor_learns_of_it` |
| Limits for every company are set by whoever administers the center, with a password | `BudgetPageTest::limits_for_everybody_are_set_by_who_administers_the_center` |
| Another model is asked first only after a person accepted it | `ModelAdviceTest::a_model_that_clearly_answers_better_is_proposed_and_put_first_by_a_person_alone` |
