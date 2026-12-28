# The guardians of the connected areas

There is one autopilot, `Strategy\Guard`. This piece gave it eight guardians more and the questions they ask. It is no second engine: finding, limits, learning, ways out, notices and pages are the ones that stood.

| What | Kept in |
|---|---|
| What each guardian saw of one matter: how grave, its own sentence, what it takes to read it | `parts` of `strategy_incidents` |
| What a guardian of before last said of a matter only a new one goes on with, for a release that knows no other | `as_before` of `strategy_incidents` |
| How long a guardian may look and how many tasks it may open in a day, set by the company | `minutes_a_day` and `tasks_a_day` of `strategy_guardians` |
| How long it worked in a look, without what others did meanwhile | `worked_ms` of `strategy_guard_runs` |

Everything bears its company and stands behind the isolation of the companies: `HowLoudTheGuardiansAreTest::test_two_companies_with_one_name_and_one_store_name_hear_nothing_of_each_other`.

## Who asks what

| Guardian | Looks at | Questions |
|---|---|---|
| `sources` | accounts and what they tell | 2 |
| `marketing` | budgets, plans, new customers, claims, campaigns that tire, advertising without stock, its part of what is left of a sale | 7 |
| `commerce` | sales by the same days of the week, what is left of a sale, prices, offers, returns, unpaid orders | 8 |
| `treasury` | payouts, cash at the door, fees, disputes, money nobody explains, cash ahead, approved budgets that are used up or bound, money that should have come, its part of what is left | 13 |
| `supply` | stock, lots, suppliers, carriers, dearer goods, what was bought beside a verified contract, its part of what is left | 8 |
| `technology` | costs, subscriptions, services, projects, models, what is paid and idle | 7 |
| `excellence` | work that waits, targets, agreements, processes | 7 |
| `enterprise` | nothing of its own: what the others found | 2 |

A piece brings questions with one class that answers `Strategy\Contracts\AsksForAGuardian`, tagged `strategy.guard.questions`. These stand in `Enterprise\Guard\Questions`, and what they ask was handed in by the areas: `SellingAudit`, `CommercialAudit`, the five of `Marketing\Watch`, those of supply and of the treasury. How far a source is read is asked of `Enterprise\Guard\HowItIsRead`.

## One cause is one matter

A matter is known by its company, its cause, and what it is about. A question may say that its cause is the one of another guardian. What is left of a sale is asked by four: commerce tells the whole, marketing advertising, treasury fees, and supply goods and carriage, each once its part is large enough. They are four parts of one matter with one notice. The gravest part gives it its sentence. Among equally grave parts the one that tells the whole comes first, then the one it was told by until then. A guardian that joins later is written into its history and rings nobody, unless the matter is graver by it. It is over when the last of them no longer sees it, and opens again with what it was before. A guardian that is off, or is not asked about it any more, has no part in it.

Whoever may read the gravest part opens the matter. Whoever may read only another one gets that part by itself in the list and never the matter. The parts somebody may not read are counted and not named.

## When a matter is over, and when it is another one

- It is over when its question was asked in full and did not find it, or when a person says so. A question that is held, not answered or without a source leaves everything open. What one of several sources told before it fell silent stays open while the others are read.
- A payout, a movement nobody explains, a dispute and a contract are asked about until they are put right, however many days are looked at. Of a dispute or a contract whose day went by it is told that the day went by.
- A lot that passed its last day unsold is the same matter until the store no longer counts it. One that is held under doubt is told of while its last day comes.
- What came by file is read as far as the last day of its lines. A question that rests on it is held after that day, and the look says so.
- A detector names each of which it cannot say anything (`SaysWhatItCouldNotCompare`): a service whose watching is silent, a process whose sources were not read, a bill of which nothing is known before.
- What a guardian did not see in its last look is told as "last known on" that day, on the page, in a notice and to a model (`LastSeen`).
- What somebody judged is not told again. What they did not judge is: each payout, movement, warning, outage and difference bears its own name (`happened` of an `Insight`), and is told by itself. Where a matter is a sum, it is back once there is twice as much as was judged. What was gone for longer than the quiet days is another time of it. While a matter is open, more of the same rings nobody.

## What it does not say

- A question is held while a source it rests on is not read to the end, and the look says which. The fall of sales rests on 42 days at least, however few are looked at. A question that holds these days against the days before is held where a source knows nothing of those. The account itself is one matter of the guardian `sources`.
- Too little to judge is a note beside the look and no alert. Nothing told is told as not known.
- A week is held against the same days of nine weeks before it, and a day of a season against days of that season.
- What else changed in the same days (a season, a promotion, articles that were gone, a change at the source) stands beside a matter as what could explain it, never as its cause.
- What came of a way out is measured where it has a figure. Where it has none, it is told that nobody knows whether it worked.

## Over all of them

`Strategy\Guard\Together` lays matters beside each other that may follow from one another, says with which to begin, and tells whoever administers the center when nobody took one for 48 hours, or 12 where it is critical. It tells people of the house alone, once for each time a matter opens.

A guardian may open one task inside the house by itself where the company said so (`opens_tasks`, off), of light work with low risk, once for a matter. What found no room in its day has its turn on one of the next seven. An employee that listens to alerts gets one order for a matter, and one more when it is graver or comes back.

## What it costs

All eight are off until somebody turns them on, and their page says before that what a day costs. No model is asked, nothing outside is asked and nothing is written at a source. A look reads the database of the house.

Measured on the invented company below, with about 1,400 orders, on the machine of the tests: `sources` 0.04 seconds a look, `marketing` 0.14, `commerce` 0.32, `treasury` 0.53, `supply` 0.12, `enterprise` 0.01. That is 0.05 seconds a question at most. A guardian that never looked is told with 0.2 seconds a question, and from its first look on with what its last ten took. Each looks once a day, and after changes at most twice more. With all eight that is a few seconds of work a day for a company of this size. Nobody measured it on a company with many orders. The ceiling is 10 minutes a day each, and the company may set it from 1 to 240.

What is read of the sources is read once for all guardians of one look. Before that a look of five asked the database 5,000 times, and now 740.

## Half a year of alerts

`HalfAYearOfAlertsTest` lives 26 weeks of an invented company, with ups and downs, one day of a promotion and two feasts, and looks each Monday with six guardians. Four things happen to it. The weeks that are not in the table raised nothing.

| Week | Alerts | What it was | Right |
|---|---|---|---|
| 5 | 1 | the stores sell half since week 4 | right |
| 6 | 1 | half the sales at the same advertising leave less of each sale: true, and told by the first alert already | wrong |
| 7 | 1 | the same, graver as the month fills with it | wrong |
| 14 | 1 | the payment company keeps more since the week before | right |
| 17 | 1 | the dearer fee now weighs on a month: opened again with what it was in February | right |
| 18 | 1 | the goods cost more since the week before: the same matter, graver | right |
| 23 | 1 | the right to read the stores had ended | right |

7 alerts in 26 weeks, 5 of them right, all four things heard of in the first look that could know them. The day of the promotion and both feasts raised nothing. In week 23 `commerce` held its tongue, because the stores were not read. The figures are of one invented company and promise nothing about another.

## What holds it

`WhatEachQuestionFindsTest` (each question finds what it is for, and has words in both languages, ways out and links that open), `OneMatterSeenByManyTest` (four guardians, one matter; back again; not worth it; a silent source), `HowLoudTheGuardiansAreTest` (a budget, a feast and empty shelves at once; a hundred events; off; stopped in the middle; the minutes and tasks of a day; nobody took it), `WhatIsOverAndWhatIsNotTest` (what settles a matter, what a judgement covers, what is told while nobody can see), `AnOlderReleaseKnowsNoneOfItTest`, and the tests of the autopilot that stood before.

## What came from the later areas

- `plan`: what is bound uses up an approved budget. What was spent of it is asked by the guardian of profit where the older page of budgets knows it, and here where it does not, so one budget is told once.
- `assure`: money that should have come, one matter for each kind and currency, told only to whoever may read both sides of it. Orders nobody paid stay with `commerce`.
- `terms`: bought above the agreed price, less than the agreed least, or with a bill due before the agreed day. It says how often, and names neither the contract nor an amount. A privileged contract is left out.
- `whatif` brings none: a scenario is tried by a person, and money that runs short ahead is asked by `treasury` already.
