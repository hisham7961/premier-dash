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
- **Money spent elsewhere.** Where five or more orders name a paid way that no connected account knows, spending is "at least", the return "at most" wherever one is told, and the view names the way. A way of an account that is connected, whose campaigns nobody matched to the orders yet, is told as that: its money is in the figures.
- **What is left of the sales** stands on the basis of commerce: what was ordered without tax, less what was given back of these very orders, less the goods, the marketplaces, the payment ways and the parcels of the sales that were kept, less advertising. An order that was cancelled is in neither. What an ordered dinar leaves before advertising is taken from the orders whose cost is known, and the return that is needed, the most an order may cost and the months until a customer pays back all rest on that one share.
- **The day of an account and the day of the company.** Where they begin at different hours, the account is named wherever its days are held against orders. No figure is changed by it.
- **New customers** are certain only where the shop says so of each order. Otherwise the number is "at least", and the cost of one is told with that doubt. Who bought in another shop of the same company before is not new, whatever the second shop says.
- **People.** The sealed mark of a customer is counted and never told. Fewer than 20 people are no group, neither a month nor a country, nor those who are new or came back. Where one small group stands alone, the next larger one is held back with it, or stands with it among "other countries", so that it is not what is left of the whole.
- **A budget that was moved** is one that jumped by 30 of a hundred or more, or several times within 14 days. What was before and after is compared over whole weeks, with the same weekdays, only over days that are final, and only from 30 claims on. What else went on is named beside it: a season, a promotion, an article that was out, the platform learning, another audience, days without an order. Each store stands with its last count up to the day that is looked at. No cause is named and no day of recovery promised. Eight are looked at, those first where most money a day was moved, and how many were not is said on the page, among what to look at and to a guardian.
- **Tiredness** needs 14 days, 5,000 times shown, and that it is seen more often and clicked less. Where a season or missing stock says it better, that is said instead.
- **An experiment is randomised** only where chance decided who was left out, somebody wrote how before it began, and the groups came out as they were drawn. The moment the plan was last written is kept (`planned_at`): it has to lie no later than the first day, and the share to be left out has to be given. Anything else is "observed", with the reason. The word follows from the record and is not a choice of whoever reads it. The last day that was planned is kept beside the day it ended on (`planned_until`), and one that ended earlier says so in its record, in the list and in the question to the board. Its lesson is written with the decision on the board, and nowhere else.
- **A plan of the month** is held against what the companies of that plan spent. Those that advertise without one are named and left out. A plan without a rate is a plan. Too little is only said where all that was spent is known; too much stays true of a sum that may still grow.
- **Like days beside each other.** Claims are held against orders over the days all the shops are known for. A season is held against the weeks before it over the same shops.
- **Who may read what.** What rests on orders, on stock or on a plan is told on these pages to who may read orders, stock and targets. To others it is named as not looked at.
- **One account chosen.** Every figure of advertising is then of that account. What is claimed twice or by nobody, and the pace of the month, can only be told of all, and are not there.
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
- What is left is what commerce tells, less advertising: `WhatIsLeftOfTheSalesTest`.
- An experiment that ended before its day: `WhatIsWrittenHereTest::an_experiment_ended_before_its_planned_day_says_so_in_its_record_the_list_and_the_question`.
- What is not known, not looked at, not permitted or without a rate: `WhatIsNotKnownIsSaidTest`.
- Chance only of a plan that stood before its first day: `WhatIsWrittenHereTest::chance_is_only_told_of_a_plan_that_stood_before_its_first_day_and_said_how_many`.
- The same shops before and during a season, and one customer of two shops: `WhoBoughtAndHowTheyCameTest`.
- 300,000 orders within the time of a view: `OneCompanyApartFromTheOtherTest::three_hundred_thousand_orders_and_a_year_of_advertising_are_answered_in_time`.
