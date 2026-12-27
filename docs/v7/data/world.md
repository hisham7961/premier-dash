# The invented business

It has no table of its own and no migration. It writes into the tables of [facts](facts.md), [connect](connect.md), [runs](runs.md) and [links](links.md), as those who use the center do.

| What | Where |
|---|---|
| The business: what happens on each day, and what every provider would tell of it | `tools/v7/world/Business.php`, without a database |
| Its stories, each once, with the figure a person works out by hand | `tools/v7/world/Stories.php`, [STORIES.md](../../../tools/v7/world/STORIES.md) |
| The invented providers, each with a manifest that is held to the same check as a real one | `tools/v7/world/InventedProviders.php` |
| The world for the eye, `small` and `usual` | `tools/screens/demo/EnterpriseCenter.php`, and the sections beside it that begin with `e_` |
| The world for the clock, `large` | `tools/v7/world/Large.php`, `ByCopy.php` |

## How it goes in

| Size | Months | Orders | Way |
|---|---|---|---|
| `small` | 2 | 3,000 | readings of the center, one intake, 500 rows to a page |
| `usual` | 14 | 45,000 | the same |
| `large` | 24 | 1,000,000 in five companies | the strict reader of the intake, then COPY. Not compared, not told to the hub, not matched |

What `large` leaves is row for row what the intake would have left: records, digests, facts, parts. `WhatWasInventedPassesTheIntakeTest` compares them. It says nothing about how fast an intake is.

## What holds

- One seed and one day make one business. A second run over a world that stands adds nothing.
- Orders, payments, payouts and the bank agree to the last fils; a difference is a story, and it is named.
- A person is a digest from the first row on. Every name ends in `example`, every host in `.example`.
- The marketplace was read until a week ago and is refused since: whatever counts it calls itself estimated.
- The mirror of Odoo gets references of orders and nothing else. No amount in it changes.

## Held by

| What | Test |
|---|---|
| Nothing in it looks like a person, a company or an address that exists | `TheInventedBusinessAgreesWithItselfTest::nothing_in_it_looks_like_somebody_or_leads_anywhere` |
| What it writes past the intake is what the intake would have left, each row under its own company | `WhatWasInventedPassesTheIntakeTest::written_past_the_intake_it_is_what_the_intake_would_have_left` |
| The money in the database is the money it told | `WhatWasInventedPassesTheIntakeTest::what_stands_in_the_database_is_the_money_the_business_told` |
