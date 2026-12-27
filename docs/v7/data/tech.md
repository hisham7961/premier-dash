# What software brings, costs and holds

The pages under "SaaS and Technology". They read the facts that connectors told and what people decided; nothing at a provider is changed, and no page needs Odoo.

| What | Tables |
|---|---|
| A plan of a project: proposed by one, approved by another, each a version of its own | `enterprise_project_plans` |
| Its items: the step at which one is done, its weight, what shows it, and who saw it at work | `enterprise_project_plan_items` |
| Whose the costs with a label or of a service are, and by what costs that several projects share are divided, from a day on, approved the same way | `enterprise_cost_rules` |

## What is subscribed

What a subscription is worth by the month is worked out from the price, the time it is for and the reduction that holds on that day. A year is twelve months, and a month has the days `BillingPeriod` gives it (30.436875), so a subscription is worth the same here as in V2; a week is a part of the month. A trial, a pause and an end count for nothing. A failed card and an announced end still count, and are told beside it.

From one amount to the next lead these steps, each apart: new, back again, more, less, gone, moved here from another project or away to one, and the change of the exchange rate. A subscription that moves between projects is neither new nor gone. A reduction that ends is "more" of its own kind, without anybody new. What was first read long after it began is told by its dates and marked as inferred.

Billed, collected, credited, one-time and recognised amounts stand beside each other and are never added. The share of those who left is of those who paid when the days began, and nobody who came later is in it.

## What it costs

A cost belongs to a project where the source names the project, or where an approved rule says so of its label or service. The rest is told as "no project named". Costs that several share are divided only by an approved rule: by subscribers, by what is subscribed, by what each uses, or by shares written down. Without one they stay with nobody, and what is left of a project says so.

What a gateway of the own house counts of the calls of models is the same money as the bill of the provider. In a month in which a believed provider told what its models cost, only the bill counts, here and in every figure of the registry (`Intelligence\Told\Heard`).

What AI costs is read from the one ledger of the platform (`TellsWhatAiCost`) and stands beside the bill, never added to it. Whoever may not see the ledger sees neither.

## Idle, down and done

A rented server is called idle after 14 days that were told, each below 5% busy. With fewer days it is told as not known. Nothing is switched off.

A service is up for the part of the time in which somebody watched it. The part that was watched stands beside it. A promise is kept only where enough was watched to say so; one that was watched for a fifth of the day is not known. A service that was watched before and is not any more stays on the page as not watched.

How far a project is comes from its approved plan alone. An item is done at the step its plan names: committed, merged, tested, released or seen at work. The first four come from the source by the number of a change, a run or a release. The last is said by a person, with their name and how. Where a source does not tell a step, progress is a range. Without a plan there is activity and no progress. No line of code, title or author is read for it.

## Who

Reading asks for `enterprise.view_technology`. Proposing, ending and saying that an item was seen ask for `enterprise.plan_budgets`, and somebody else with that permission approves. Budgets, contracts and the ledger of AI ask for their own permission too. Two companies with the same keys and names stay apart, which `WhatAProjectBringsAndCostsTest::two_companies_with_the_same_keys_stay_apart_and_who_may_not_read_it_is_told_no` and `WhatPeopleSayOfProjectsTest::what_is_asked_for_is_said_whole_and_nothing_of_another_company_can_be_named` hold.
