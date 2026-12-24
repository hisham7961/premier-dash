# What is kept of plans

A plan of a company has versions. The one that was approved is the baseline: the database refuses to change it, and
whoever wants something else writes a new version that says why and what is given up. How far it has come is noted
beside it, so that nobody has to approve that something is late.

| What | Tables |
|---|---|
| A plan, whose way to which end it is, the question it was made of, and which version is in force | `strategy_plans` |
| Its versions: days, places, themes, assumptions, risks, the reasons of a change, what it was read out of, and the mark of the law it was handed in against, which says nothing of it. Not changed after it was handed in | `strategy_plan_versions` |
| What is wanted, and what it is measured by: a figure of the books over a span, or something a person counts, with where it began, the target and the day | `strategy_objectives`, `strategy_key_results` |
| The work, its days, budget, means, milestones and what it waits for, with a calculation of the feasibility engine where somebody made one | `strategy_initiatives` |
| Each reading of a key result, and each word on how the work stands | `strategy_plan_readings`, `strategy_plan_steps` |
| What was found when a plan was looked at again, and the draft that came of it | `strategy_plan_reviews` |
| Which records of other parts hang on a theme, an objective or a piece of work, by a key that stays through every version | `strategy_plan_links` |
| Analyses, and their points with place, day, standing and what each rests on. A point is replaced and never changed | `strategy_analyses`, `strategy_analysis_items` |

Budgets, targets and scenarios of the product are used and not kept a second time. What the law or a tax asks for is
read from the compliance center each time and stands in no table here.

## How it is worked out

An even way from the start to the target says where a goal should stand today. Behind it is behind, whatever is hoped
for. A forecast is carried forward from the months that were measured and never from the target; with too few of them
there is none. A review compares what was assumed with what is measured now, and touches no target.

Strategic health has seven parts. Each is turned into points in one stated way: the share of months with a profit,
twelve months against the twelve before with no change at 50, the last score of the brand, deliveries on time, places
where nothing legal stands in the way, and goals that are as they should be. A part nobody can work out is missing,
and under half of the weight there is no value. It compares a company with itself.

A matrix of growth and share is drawn only from figures somebody published, with what they count, or from stand-ins
that are marked as such. Otherwise it is refused, and the growth, margin and share of our own sales are given.

## Who may open what

| What has to hold | Tests |
|---|---|
| A plan of one company is not there for another, and writing takes a permission of its own | `PlansAreWrittenAndApprovedTest::a_plan_of_another_company_is_not_there` |
| A yes is given with a password, by somebody who did not write it, to exactly what was read | `PlansAreWrittenAndApprovedTest::a_yes_is_given_by_somebody_else_with_a_password_to_exactly_what_was_read` |
| What was approved stays as it was, in the database too | `PlansAreWrittenAndApprovedTest::what_was_approved_cannot_be_changed_in_the_database_either` |
| Whoever may not see a part is told that there is one, and can neither change nor approve it | `PlansAreWrittenAndApprovedTest::whoever_may_not_see_a_part_is_told_so_and_can_neither_change_nor_approve_it` |
| Where the law stands in the way nobody can approve, and why is told only to whoever may read it | `PlansAreWrittenAndApprovedTest::where_the_law_stands_in_the_way_nobody_can_say_yes` |
| Law and tax are kept nowhere in an analysis | `AnalysesTest::law_and_tax_are_read_from_the_compliance_center_and_kept_nowhere_here` |
| Health is withheld whole from whoever may not see all it is made of | `WhatPlansTellTest::what_stands_in_the_way_is_told_beside_any_value_and_only_to_whoever_may_see_it` |
