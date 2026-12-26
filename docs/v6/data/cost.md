# The tables of what the workforce costs

There is one ledger, `ai_spend`, and one keeper, `Ai\Budget\BudgetKeeper`, for the workforce as for everything else.
What was added says whose work a call was for. Every table below names its office, never null, and is found only while
that office is in scope.

| What | Tables |
|---|---|
| What somebody asked for and another approved, by version, in the currency it was given in: money by month, day and run, tokens, calls, pages and seconds, how many at once, which sources may be paid. Never rewritten, only replaced or ended | `workforce_budgets` |
| What one run took and the most it may take. A run that is taken up again finds its own | `workforce_purses` |
| How a group divides what its office spent among its companies, by version and from a day on | `workforce_cost_shares` |
| A result that cost something, given again for some hours to the same person with the same rights over the same books | `workforce_kept_results` |
| Each use of a kept result: when, by whom and for which order. The kept result knows what it cost, charged and estimated apart, and up to which line of the ledger that is known | `workforce_result_uses` |
| An answer of a model that was paid for in a run that is not over, by a digest of the words that were sent, with the model that gave it. It goes with the end of the step, and a run that has ended keeps none | `workforce_paid_answers` |

The ledger says of a call: the office, department, employee, kind of work, project, order with everything it was cut
from, run and skill, beside the model, the provider and the source; how many calls it was; and when a bill came late,
who entered it and where it can be found again. A limit of the workforce the keeper holds has the scope `workforce` and
names what it is over. A piece of work is told under its own project, or else under the nearest one above it, and stands under the budget of every
project it was cut from; both are kept, in `workforce_projects` of the ledger and `projects` of the purse. A request for approval names the office of a group it belongs to, in `workforce_office_id`.

An order holds its money, tokens, calls and pages once, for all its runs and everything cut from it. The time it names is that
of each run, because several may work at the same moment. A bill entered by hand can be entered again; one below what counts
now gives room back to the limits and is for an owner. A budget keeps in `words` what it was called when it was asked for.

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
| A call nobody came back from counts as an estimate that waits for its bill, beside the one that was asked again | `WhatAnOfficeMaySpendTest::a_call_whose_worker_died_waiting_for_it_stays_as_an_estimate_beside_the_one_that_was_asked_again` |
| A limit in another currency holds at the rate of the day | `WhatAnOfficeMaySpendTest::a_limit_in_another_currency_holds_at_the_rate_of_the_day_and_gives_room_back_as_real_costs_come` |
| A restart forgets nothing | `WhatAnOfficeMaySpendTest::a_run_has_a_purse_that_says_why_it_has_to_stop_and_outlives_a_restart` |
| Every way of telling the costs apart comes to the ledger to the last digit | `WhatItCameToTest::every_way_of_telling_it_apart_comes_to_the_same_sum_as_the_ledger` |
| The parts of a group come to the whole, and are seen in the office of the group alone | `WhatItCameToTest::a_group_divides_by_the_rule_of_the_day_and_the_parts_come_to_the_whole` |
| Nobody reads the costs of an office that is not theirs | `BudgetsOfAnOfficeOverHttpTest::nobody_reaches_the_costs_of_an_office_that_is_not_theirs` |
| A kept result is given to nobody whose rights are other | `WhatWasPaidForIsUsedAgainTest::another_office_another_person_and_a_right_that_is_gone_get_nothing_of_it` |
| An office where nothing happens asks no model | `AnIdleOfficeCostsNothingTest::a_day_of_watching_while_nothing_happens_asks_no_model_and_takes_no_money` |
| What stands on a whole holds for its pieces, also where the person may not read the whole | `LimitsOfTheWholeHoldForEveryPartTest::the_money_the_project_and_the_urgency_of_the_whole_hold_for_a_piece` |
| Every project above a piece holds it, and an order has its pages once | `LimitsOfTheWholeHoldForEveryPartTest::a_piece_is_under_the_budget_of_every_project_it_was_cut_from`, `LimitsOfTheWholeHoldForEveryPartTest::an_order_has_its_pages_once_for_all_its_runs_and_all_its_pieces` |
| A bill that gives room back is for an owner, and a wrong one is put right | `ThePagesOfCostSayWhatHoldsTest::only_an_owner_enters_a_bill_that_gives_room_back_and_a_wrong_one_is_put_right_with_both_on_record` |
| The page of an order, an employee or a run shows the limits its calls are held to | `ThePagesOfCostSayWhatHoldsTest::an_order_an_employee_and_a_run_show_the_limits_that_stand_on_them` |
| Each use of a kept result stands with its day and what it did not cost again, and what is not known is said | `WhatWasPaidForIsUsedAgainTest::every_use_stands_with_its_day_and_with_what_the_result_had_cost_and_an_unknown_cost_is_said_to_be_one` |
| An answer that was paid for survives the worker that asked for it | `WordsOfAModelTest::a_worker_that_dies_after_the_model_was_paid_is_followed_by_one_that_does_not_pay_again` |
| Work that finds no room waits until there is some, and is paid once | `ARunFromItsOrderToItsEndTest::work_that_finds_no_room_today_waits_until_tomorrow_says_why_and_is_paid_once` |
| An employee asks no model its terms do not name | `WhichModelsAnEmployeeMayUseTest::no_money_is_held_for_a_model_its_terms_do_not_name_and_a_person_is_held_to_no_terms` |
