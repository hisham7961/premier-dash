# Several companies beside one another

What the companies say of themselves is read from the other parts of the center each time, company by company, and
kept nowhere. Kept here is what a company would use capital for, and what people write about several companies.

| What | Tables |
|---|---|
| One thing a company would use capital for: a plan by months or an amount somebody stated and where it is from, and whether it was asked for, went ahead or was turned down | `strategy_capital_options` |
| What two options have to do with each other, in the words of whoever said it. It is ended and not deleted. Read by whoever may see both ends | `strategy_capital_ties` |
| One record of several companies: a choice of them, a comparison, a scenario or a collaboration, with what its reader has to hold for each | `strategy_group_views` |
| The companies of a record. They never change: other companies are another record | `strategy_group_view_members` |
| Every state a record was in. The database refuses to rewrite it | `strategy_group_view_versions` |

## What is added and what is not

Nothing is added over companies. Each stands in the currency of its own books, and one with books in two accounts
is told book by book. What companies come to together is read from a finished report of a group, and only from one
that holds no other company; it says whether it is a consolidation or books laid together for management.

Capital that plans ask for is the one exception. It is turned into one currency at the rates of one day, to see
how far a sum somebody named goes, and it says that it is an estimate out of plans. Where one part is not known
there is neither a sum nor a share.

One investment is counted once wherever capital is added: in an order, in what a company asks for, in a scenario. The
ties that say so are followed to their end. What went ahead is there already: nothing more is taken for it under
another number, and what cannot stand beside it does not fit. Of two that do not go together there is no sum.

Which ties count depends on who reads. An order shown to somebody counts every tie they may know of. What is kept in
a record counts only what stands between the companies of the record, and a figure of one company only its own.

## Who may open what

| What has to hold | Tests |
|---|---|
| Whoever holds one of two companies learns nothing of the other, by name, count, order, sum or refusal | `PortfolioTest::a_reader_of_one_company_learns_nothing_of_another`, `CapitalTest::ties_between_companies_hold_the_order_and_count_one_investment_once` |
| A company turned off or given away is gone at once, and records about it as well | `PortfolioTest::a_company_turned_off_or_given_away_is_gone_at_once`, `GroupRecordsTest::a_record_is_there_for_whoever_holds_every_company_of_it_and_for_nobody_else` |
| Several companies need the right to combine, and figures the right to figures. What is withheld is told by the right and not by whether there is something | `PortfolioTest::without_the_right_to_combine_or_to_figures_the_door_stays_shut`, `CapitalOnTheSurfacesTest::what_is_asked_for_is_told_to_whoever_may_see_figures_and_to_nobody_else` |
| What several companies have with one another, a record or a tie, is in the trail for whoever holds them all and for nobody else | `GroupRecordsTest::what_several_companies_have_with_one_another_is_in_the_trail_for_whoever_holds_them_all`, `GroupRecordsTest::the_trail_of_each_company_names_no_other` |
| A kept proposal rests on the companies of its record and tells of no other | `OneInvestmentOnceTest::a_kept_proposal_rests_on_the_companies_of_its_record_and_tells_of_no_other` |
| A report of a group that holds a company outside the view is not told, nor that there is one | `ReportsOfTheGroupTest::a_report_that_holds_another_company_is_not_there_and_does_not_hint_at_it` |
| A file is withdrawn with any right it was written with | `PortfolioTest::a_file_holds_what_its_reader_saw_and_is_withdrawn_with_the_right_to_it` |
