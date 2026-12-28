# Budgets in versions, and what is bound already

One person writes a budget and another approves it. What was approved is never written over: a revision is a version of its own, and both are read. Nothing is ordered, paid or changed outside by any of this.

| What | Tables |
|---|---|
| A version of the budget of one company for one year: its figure, what it is for, its state, who wrote, asked and answered, why, and what it was spread by | `budget_versions` |
| Its amount for each month, quarter or the whole year, and how many pieces are meant to be behind it | `budget_version_periods` |
| Where an approved one was seen to go on a day, who kept that, and why | `budget_outlooks` |
| Each of its periods: what happened, what was worked out ahead with its range, or what a person wrote | `budget_outlook_periods` |

A draft and its amounts change; the database refuses a change of one that was asked for or approved, and nothing is added to its amounts or taken away. `ABudgetHasVersionsTest::the_database_itself_keeps_what_was_approved` tries. Nobody reads the budgets of another company, or of a figure they may not see: `ABudgetHasVersionsTest::what_a_reader_may_not_see_is_no_budget_to_them`.

## One budget for the same days

A figure of a company, a department or a channel has one approved budget for any day, whatever its periods and its first month are. Another one over the same days is refused when it is asked for, and again at the moment of approval. What a source tells, such as advertising, belongs to the whole company: a company with several sets of books has one budget of it and is not asked which books. A budget set by hand becomes version 1 when the first version is approved. Set while a draft waits, or in another currency, it sends the draft back to be read again.

## One budget, on two pages

The rows of `budgets` stay what every older page, alert and report reads. When a version is approved, what holds is written there with the number of the version (`budgets.budget_version_id`), for the figures and parts that page knows. A budget for a department, a line of business, a project, a channel, a campaign, a supplier, a service or a kind of service cost has no row there: the release before would measure it against the whole company. A budget that was there before versions were kept stays as it is, and becomes version 1 when its first revision is approved. It says then that nobody approved it.

A row that belongs to a version is not changed, deleted or worked out anew on the older page. No recurring plan is begun or changed over approved months, and the pages that show their amounts name the version. While the center is off for a company, the refusal says that a revision is written there. If the release before was put back for a while and changed one there, the approved amounts are written again when this one returns.

## When a revision holds

From the first period that was not over when it was approved. The periods before it keep their amount, so that a report about May says in July what it said in June. Asked for a day, the plan is what was known on that day.

## What stands on both sides of a line

A budget is measured by its own figure, so it says once whether an amount counts when it is ordered, billed, recognised or paid, and whether tax is in it. Several companies are added only for the same figure over the same days, at one table of rates on the first day of the plan, and the page names each rate. What the companies have with each other is read from a report of the group over the same books and days, or is said to be unknown.

The difference is told apart into days still to come, another rate, more or fewer pieces, other pieces than planned, and dearer or cheaper ones. A part is told only where both of its sides are known. The rest stands as not explained.

## What is bound

| Kind | Where it is read | When it stops counting |
|---|---|---|
| Orders | the part of an order in Odoo that is not billed; an order only a source tells of, less the bills that name its number, in the currency of the order | with the bill |
| Bills | open lines of the ledger and bills entered but not posted yet, less what was paid to the supplier and not matched yet | with the payment |
| Services | what is rented by the month, one for each month until it ends | when the source tells the cost of the month, or a bill of the seller came for it |
| Rents | costs the books show to come back | when the next one is booked. What a source tells as a service is taken off, and never more than that |
| Tax and law | the tax days and agreed legal costs the forecast of cash takes | when they are paid |
| Payouts | what a payer still owes. It comes in and is taken off no budget | with the arrival |

`APlanBesideWhatHappenedTest::an_order_that_becomes_a_bill_counts_once` holds it. `OnePaymentCountsOnceTest` holds what stands in several places at once. Where nobody can say whether two are one, they are counted once, the amount is an estimate and a sentence says how many. Each kind asks for its own right, and a kind the reader may not see is named.

## Where it is going

Periods that are over are told by what happened, the others by the one engine of forecasts out of the months on record, or by hand. An outlook is kept with its day and never changes the budget: `APlanBesideWhatHappenedTest::an_outlook_is_kept_with_its_day_and_never_written_over_the_budget`.
