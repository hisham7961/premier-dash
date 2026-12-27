# Budgets in versions, and what is bound already

One person writes a budget and another approves it. What was approved is never written over: a revision is a version of its own, and both are read. Nothing is ordered, paid or changed outside by any of this.

| What | Tables |
|---|---|
| A version of the budget of one company for one year: its figure, what it is for, its state, who wrote, asked and answered, why, and what it was spread by | `budget_versions` |
| Its amount for each month, quarter or the whole year, and how many pieces are meant to be behind it | `budget_version_periods` |

A draft and its amounts change; the database refuses a change of one that was asked for or approved. `ABudgetHasVersionsTest::the_database_itself_keeps_what_was_approved` tries. Nobody reads the budgets of another company, or of a figure they may not see: `ABudgetHasVersionsTest::what_a_reader_may_not_see_is_no_budget_to_them`.

## One budget, on two pages

The rows of `budgets` stay what every older page, alert and report reads. When a version is approved, what holds is written there with the number of the version (`budgets.budget_version_id`), for the figures and parts that page knows. A budget for a department, a line of business, a project, a channel, a campaign, a supplier, a service or a kind of service cost has no row there: the release before would measure it against the whole company. A budget that was there before versions were kept stays as it is, and becomes version 1 when its first revision is approved. It says then that nobody approved it.

A row that belongs to a version is not changed, deleted or worked out anew on the older page. If the release before was put back for a while and changed one there, the approved amounts are written again when this one returns.

## When a revision holds

From the first period that was not over when it was approved. The periods before it keep their amount, so that a report about May says in July what it said in June. Asked for a day, the plan is what was known on that day.
