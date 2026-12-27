# What advertising brings, and what nobody can know

Nine views of the area `marketing`, their engines in `Enterprise\Marketing`, and two things people write here. The figures are those of [metrics.md](metrics.md), the facts those of [ads.md](ads.md) and [shops.md](shops.md); neither is worked out a second time. Nothing here changes anything at a platform.

| What | Tables |
|---|---|
| What was tried: the question, what would show it, what was changed, where and when, who was left out and how, what was counted, its limits | `enterprise_experiments` |
| What a creative is about, in a word of the company | `enterprise_creative_themes` |

## The views

| View | Question of the owner |
|---|---|
| `marketing.overview` | What was spent, what was sold beside it, what is left, what to look at first |
| `marketing.campaigns` | Which campaign, set and advertisement, with the words of the platform; of one campaign also what was changed and what went on beside it |
| `marketing.budget` | How the month goes against its plan, and which budgets were moved |
| `marketing.claims` | What each platform claims, by window and model, beside what the shops sold |
| `marketing.creatives` | Which format, theme and advertisement, and where people tire of it |
| `marketing.funnel` | From being shown to being bought, each step with who measured it |
| `marketing.customers` | Who bought for the first time, who came back, by month of beginning and by country |
| `marketing.seasons` | What is coming, what sold in earlier seasons, which day of the week sells |
| `marketing.experiments` | What was tried and what was seen |

## What is held

- **A claim is not a sale.** `attributed_revenue` stands beside `store_sales` and is never added to it. Two platforms that claim one order are two claims and one sale. By how much they overlap is known only where platforms name their orders. They do not, so it is told as a range and called unknown.
- **A window beside its like.** Every window and model of a platform has its own line. Only the one its platform counts by goes into a figure.
- **A return over accounts** is all that was claimed over all that was spent, never the middle of theirs. Over nought there is no answer.
- **The money of an account** is shown in its own currency. A total over currencies needs a rate of each day, and without one there is none.
- **Money spent elsewhere.** Where five or more orders name a paid way that no connected account knows, spending is "at least", the return "at most", and the view names the way.
- **New customers** are certain only where the shop says so of each order. Otherwise the number is "at least", and the cost of one is told with that doubt.
- **People.** The sealed mark of a customer is counted and never told. Fewer than 20 people are no group, neither a month nor a country, and one small group alone is not told as "the others" either.
- **A budget that was moved** is one that jumped by 30 of a hundred or more, or several times within 14 days. What was before and after is compared over whole weeks, with the same weekdays, only over days that are final, and only from 30 claims on. What else went on is named beside it: a season, a promotion, an article that was out, the platform learning, another audience, days without an order. No cause is named and no day of recovery promised.
- **Tiredness** needs 14 days, 5,000 times shown, and that it is seen more often and clicked less. Where a season or missing stock says it better, that is said instead.
- **An experiment is randomised** only where chance decided who was left out, somebody wrote how before it began, and the groups came out as they were drawn. Anything else is "observed". The word follows from the record and is not a choice of whoever reads it. Its lesson is written with the decision on the board, and nowhere else.
- **Days of the moon** are reckoned after the calendar of Umm al-Qura for the year asked; where the moon is looked for they may differ by a day.

## What it does not say

- What would have been sold without advertising: only an experiment by chance comes near to that.
- That one person is behind two devices. Nobody is followed.
- Contribution by channel or campaign: costs other than advertising are told of a whole company, and no approved driver divides them.
- What another amount would bring: that is the what-if of `marketing_budget`.

## Findings for a guardian

`Marketing\Watch\Questions` holds five by their keys (`ALL`), and its `detector(key)` gives the detector of `Intelligence\Insights`: `ad_budget_was_moved`, `ad_people_tire_of_it`, `ad_spend_leaves_its_plan`, `ad_claims_beyond_sales`, `ad_new_customers_cost_more`. They ask the engines of the views, so an incident and a page never say two things. Their least samples stand in `usual()`.

## What is held by tests

- Nothing of one company in the pages, lists and records of another: `OneCompanyApartFromTheOtherTest::marketing_of_one_company_never_shows_another`, `WhatIsWrittenHereTest::an_experiment_is_of_one_company_and_is_written_by_who_may`.
- Two platforms and one order: `WhatAdvertisingBroughtTest::an_order_two_platforms_claim_is_two_claims_and_one_sale`.
- A budget halved and set back: `BudgetsAndTirednessTest::a_cut_from_fifty_to_twenty_five_thousand_and_back_is_held_against_its_ground`, `WhatAdvertisingBroughtTest::a_budget_that_was_halved_and_set_back_is_compared_and_no_cause_is_named`.
- A few people are nobody's group: `WhoBoughtAndHowTheyCameTest::a_group_of_a_few_people_is_not_told`.
- Orders in another currency by the rate of their day: `WhoBoughtAndHowTheyCameTest::orders_in_another_currency_are_worth_what_their_day_says_and_nothing_without_a_rate`.
- 300,000 orders within the time of a view: `OneCompanyApartFromTheOtherTest::three_hundred_thousand_orders_and_a_year_of_advertising_are_answered_in_time`.
