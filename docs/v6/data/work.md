# The tables of runs and results

They stand on the ground in [base.md](base.md) and beside the orders in [board.md](board.md).

| What | Tables |
|---|---|
| Every attempt at a piece of work: whose turn, who holds it until when, how far it came, how it ended and why, what it asked and was told, what it cost. One alive for each order | `workforce_runs` |
| The steps of an attempt in order, each written before it begins and when it ends, with what it was asked, what it gave, what that rests on and from which earlier step it was kept | `workforce_run_steps` |
| What came out, numbered for each order. Content, digest and the rights it rests on never change; what may change is whether it passed, went back, was refused or came too late | `workforce_deliverables` |

`Work\RunBook` alone writes the first two, `Work\Results` the third.

## Who may open what, and the tests that hold it

| What is held | Test |
|---|---|
| A result is found only by whoever holds every right it rests on, and its file asks for them again | `WorkOverTheWireTest::a_result_is_open_only_to_whoever_holds_what_it_rests_on_and_so_is_its_file` |
| Runs and results of another office are not found by a number | `WorkOverTheWireTest::another_office_and_whoever_may_not_answer_get_nothing` |
| Nothing is completed without a result that passed | `CarriedOutTest::it_waits_for_an_approval_an_answer_or_a_review_and_never_counts_as_done_before` |
| A worker that dies at any step is followed by one that goes on behind it | `CarriedOutTest::a_worker_that_dies_at_any_step_is_followed_by_one_that_goes_on_behind_it` |
| What leaves something behind is not done twice | `CarriedOutTest::what_leaves_something_behind_is_not_done_twice_when_it_was_cut_off` |
| A person who is gone, a right that was taken, a hold and a budget stop it at the next step | `TakenAwayInTheMiddleTest` |
| No office takes the whole lane | `TakenAwayInTheMiddleTest::no_office_takes_the_whole_lane_and_no_employee_does_more_at_once_than_it_may` |
