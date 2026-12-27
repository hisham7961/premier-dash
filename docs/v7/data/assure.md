# What is improved and what it is worth, and money that seems to be missing

| What | Tables |
|---|---|
| An improvement of one company, from what was seen to what was learned: its cause and thing, stage, options, figure it is judged by, people, days, lesson | `enterprise_improvements` |
| What it hangs on: a case, a leak, an incident, an opportunity, a decision, a task, a project, a hypothesis, a scenario | `enterprise_improvement_links` |
| Every step of it, with who and why; nothing here is changed | `enterprise_improvement_steps` |
| What it is worth: one row for each saying of one of five words, with what it rests on | `enterprise_values` |
| That two of them may be, share or do not share the same money | `enterprise_improvement_overlaps` |
| Money expected that is not there, and what makes it right | `enterprise_leaks` |

No reader sees a row of a company that is not theirs: `LegalEntityIsolationTest::the_scope_is_the_only_filter_the_query_needs` goes through every table above, and `AnImprovementIsFollowedTest::test_the_companies_of_a_group_add_up_to_its_sum` adds up a group.

Held by the database: whoever approves did not ask; what is verified has somebody who verified it and what else happened; one record of missing money hangs on one improvement at a time (`holds`); a lesson is agreed by somebody who did not write it; what is suspected is never smaller than what came back; the steps are only added to.

## The ledger (`Enterprise\Value`)

One improvement is one cause of one thing at one company (`cause_key`). Seen again by another area, it is the same one with one more area.

Five words: estimated, approved, carried out, measured, verified. They are the same money at different times, stand beside each other and are never added. Each is a range from the least to the most, with its cost. A cost nobody said is "not known" and not nought. A new saying ends the one before, which stays to be read.

The stages follow what happened: approved comes of a yes of somebody else (the approvals or the decision board), carried out of a person who says what was done outside. The platform carries nothing out.

Measured is read from the figure it is judged by (the same number of days before and after), from what came in of the missing money, or said by a person. That something changed at the same time does not prove why, so what else happened is always written beside it. Verified is said by somebody who neither led it, nor carried it out, nor wrote the result, after their password. It may be nothing or a loss, and a loss is told as large as what was won.

When the figure behind a result says something else later, the verified amount stays and is marked, with what the figure says now.

Overlaps are proposed by night for two of the same thing or on the same record. Until somebody says how much is shared, only the larger one counts. Said to share a half, a half counts once. Said to be one, one ends and goes over into the other.

Whoever may not see a figure an improvement rests on (`needs`), the profit for example, does not see the improvement, and is told that there are some they may not see.

## Missing money (`Enterprise\Assurance`)

Differences between orders, bills, payments, payouts and the bank are the cases of `ties` and are not found here a second time. Found here (`WhatIsMissing`): an order or a bill not paid, a subscription not billed, billed too little, a service not billed, a reduction over what was agreed on the paper, a commission over its promise, a credit that did not come.

What makes it right is asked before anything is called suspected: a trial, days that were agreed (grace), a credit, written off, only the tax apart, not late yet, too little evidence. Only the rest is "suspected", which proves nothing. No bill is written and nobody is asked for money.

To let go of one takes a second person, whatever the amount. What is let go stays to be read and is not counted as back.

What an agreement promised is asked of `Contracts\WhatWasPromisedUs`. Until `terms` answers, commissions and credits are told as not looked at.

## The views

| Key | Area | Answers |
|---|---|---|
| `excellence.improvements` | `excellence` | What is improved, where it stands, what waits for whom, and what the center saw that nobody follows |
| `excellence.value` | `excellence` | What it is worth in the five words, each once |
| `excellence.learned` | `excellence` | What was learned, also of a loss |
| `treasury.leaks` | `treasury` | Money that seems to be missing, what came back, what explains the rest |
| `commerce.leaks` | `commerce` | The part of it that is about selling |
