# The tables of what the workforce costs

There is one ledger, `ai_spend`, and one keeper, `Ai\Budget\BudgetKeeper`, for the workforce as for everything else.
What was added says whose work a call was for. Every table below names its office, never null, and is found only while
that office is in scope.

| What | Tables |
|---|---|
| What was paid: the office, department, employee, kind of work, project, order with everything it was cut from, run and skill beside the model, the provider and the source; how many calls; when a bill came late, who entered it and where it can be found again | columns of `ai_spend` |
| The limits the keeper holds, in dollars. One of the workforce has the scope `workforce` and names what it is over | columns of `ai_budgets` |
| What somebody asked for and another approved, by version, in the currency it was given in: money by month, day and run, tokens, calls, pages and seconds, how many at once, which sources may be paid. Never rewritten, only replaced or ended | `workforce_budgets` |
| What one run took and the most it may take. A run that is taken up again finds its own | `workforce_purses` |
| How a group divides what its office spent among its companies, by version and from a day on | `workforce_cost_shares` |
| A result that cost something, given again for some hours to the same person with the same rights over the same books | `workforce_kept_results` |
| The office of a group a request for approval belongs to | `approvals.workforce_office_id` |

Money stands in US dollars, as providers charge it, with six digits after the point. A budget keeps the amount as it was
given, its currency, the rate and the day of the rate.

## What is held, and the tests that hold it

| What is held | Test |
|---|---|
| Nothing is paid for until a budget of that office names that provider | `WhatAnOfficeMaySpendTest::paid_work_is_off_until_somebody_approved_a_budget_for_that_office_and_that_provider` |
| Limits of the office, the employee and the order hold together | `WhatAnOfficeMaySpendTest::the_limits_of_the_office_the_employee_and_the_piece_of_work_hold_together` |
| Cutting work in pieces, another role or another office opens nothing | `WhatAnOfficeMaySpendTest::work_cut_in_pieces_given_to_others_or_begun_anew_stays_under_the_limit_of_the_whole`, `WhatAnOfficeMaySpendTest::another_role_or_another_office_opens_nothing` |
| Many at the same moment cannot spend one dollar twice | `ManyAtOnceAgainstOneLimitTest::of_many_who_ask_at_the_same_moment_only_as_many_are_let_through_as_there_is_money_for` |
| A repeated, a cancelled and a half call count for what they were, and a late bill counts once | `WhatAnOfficeMaySpendTest::a_repeated_a_cancelled_and_a_half_call_each_count_for_what_they_were`, `WhatAnOfficeMaySpendTest::a_late_bill_is_told_counted_once_and_can_use_a_limit_up` |
| A restart forgets nothing | `WhatAnOfficeMaySpendTest::a_run_has_a_purse_that_says_why_it_has_to_stop_and_outlives_a_restart` |
| Every way of telling the costs apart comes to the ledger to the last digit | `WhatItCameToTest::every_way_of_telling_it_apart_comes_to_the_same_sum_as_the_ledger` |
| The parts of a group come to the whole, and are seen in the office of the group alone | `WhatItCameToTest::a_group_divides_by_the_rule_of_the_day_and_the_parts_come_to_the_whole` |
| Nobody reads the costs of an office that is not theirs | `BudgetsOfAnOfficeOverHttpTest::nobody_reaches_the_costs_of_an_office_that_is_not_theirs` |
| A kept result is given to nobody whose rights are other | `WhatWasPaidForIsUsedAgainTest::another_office_another_person_and_a_right_that_is_gone_get_nothing_of_it` |
| An office where nothing happens asks no model | `AnIdleOfficeCostsNothingTest::a_day_of_watching_while_nothing_happens_asks_no_model_and_takes_no_money` |
