# What a page of the center is made of

No table of its own. A page is worked out from the facts, the sources and Odoo each time it is asked, and its answer is kept outside the database until something it rests on moves.

| What is written elsewhere | Where |
|---|---|
| A file of a page, with the question, the companies and the rights it rests on | `report_exports`, `report_key` is `enterprise_view` |
| A planned file: the page, its companies and its question, never its answer | `report_schedules.definition`, `report` is `enterprise_view` |
| Which part of which page a widget shows | `dashboards.widgets`, `kind` is `enterprise_view` |

| What is held | Test |
|---|---|
| Every view of every piece keeps to the contract, whatever its company has, within its questions to the database and its time | `Enterprise\Views\EveryViewKeepsTheContractTest` |
| A brand, a source or a project of another company is not there; two companies ask for the right to see them together | `Enterprise\Views\AViewIsAskedTest` |
| An answer is worked out again after a new fact, a decision and a change of rights, and not otherwise | `Enterprise\Views\AViewIsAskedTest` |
| A block that throws harms itself, a view that throws its page | `Enterprise\Views\AViewIsAskedTest` |
| A right taken away closes a file that is made already, and a planned one is judged each time | `Enterprise\Views\AFileOfAViewTest` |
| What the web and the phone are drawn from is what the server sends | `Enterprise\Views\EveryBlockIsWrittenDownTest` |
| A dashboard keeps the name of a part and nothing of its answer | `Enterprise\Views\APartOfAViewOnADashboardTest` |

## What holds it

| What is held | Test |
| --- | --- |
| A brand, a source or a project of another company is not there; two companies need the right to see them together | `AViewIsAskedTest::a_brand_a_source_and_a_project_of_another_company_are_not_there`, `AViewIsAskedTest::two_companies_need_the_right_to_see_them_together_and_a_view_that_takes_several` |
| What a reader may not see is named and not worked out | `AViewIsAskedTest::what_a_reader_may_not_see_is_named_and_not_worked_out` |
| A kept answer goes when a right, a source, a fact or a decision moves | `AViewIsAskedTest::an_answer_is_kept_until_something_it_rests_on_moves` |
| The right to a file is asked when it is made and when it is taken | `AViewAsAFileTest::the_right_to_a_file_is_asked_when_it_is_made_and_when_it_is_taken` |
| Every page keeps to the contract, and nobody gets one without the right | `EveryViewKeepsTheContractTest` |
