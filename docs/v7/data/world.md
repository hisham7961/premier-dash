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

## The registers of the center

Every register of the center holds rows in `small` and in `usual`, so that a page can be judged on more than its
empty state: a name that runs past its column, figures far apart, more than one currency where the table carries
money, days over months, and one row whose state is not the usual one. Each company's rows stay inside that company.

The rows are written on four rungs over the months a world reaches back — the `RUNGS` of
`tools/screens/demo/EnterpriseCenter.php` — and not on a day of their own, because the clock does its work at the
end of every day a world lives and that costs minutes. What
a row is *about* — the stretch an improvement covers, the day a table was written, the months a budget plans, the
years a term runs — is free, and differs from row to row.

| Register | Rows, trading + service | Written by | The row that is not like the rest |
|---|---|---|---|
| `enterprise_improvements` | 14 = 10 + 4 | `e_assure.php` | one was dropped, and one carries no figure of its worth at all |
| `enterprise_essentials` | 16 = 10 + 6 | `e_keep.php` | the telephone application bears being gone for half a year, where the rest bear hours |
| `enterprise_recovery_plans` | 8 = 5 + 3 | `e_keep.php` | one waits for a second person and one is still a draft |
| `enterprise_procedures` | 12 = 8 + 4 | `e_keep.php` | one waits for a second person and one is still a draft |
| `enterprise_project_plans` | 6 = 3 + 3, with 19 items | `e_tech.php` | one is proposed and waits |
| `enterprise_cost_rules` | 7 = 4 + 3 | `e_tech.php` | one divides the shared machines by the hours each took, and waits |
| `budget_versions` | 11 = 7 + 4, with 2 outlooks | `e_plan.php` | one is a draft nobody was asked about, one waits, one was replaced |
| `connect_imports` | 7 = 5 + 2, with 32 rows | `e_files.php` | one was looked at and left, and one was taken and then undone |
| `connect_proposals` | 6 = 4 + 2 | `e_builder.php` | one was never handed in |
| `connect_manifests` | 5 = 4 + 1 | `e_builder.php` | one was refused, one waits, three are in force |
| `enterprise_terms` | 11, all trading, with 2 credits | `e_terms.php` | one was dropped and one waits; a term of every kind the register knows |

Three things this cannot show. `enterprise_terms` holds nothing for the second company, because a term is read out
of a contract and that company has no papers in this world; a company without contracts holds no terms, and its page
says so rather than inventing an agreement nobody signed. `enterprise_terms.read_at` carries the day the world was
made and not the day of the world, because the column takes `CURRENT_TIMESTAMP` from the database, which the clock
of a lived day does not reach; what the page reads from is `holds_from`, and that is spread — in `small`, whose
whole business is two months long, the earliest rungs have nowhere to spread to and sit on its first day.

And `fabric_conflicts` stays empty, which no section can mend. A conflict of two sources about one order needs one
order linked from two sources, and the rule that links an order (`named_order` in `Fabric\Identity\Rules`) matches
a source against the mirror and never against another source: *the number of an order in two stores is only ever a
question to a person*. So `twoAboutOneOrder` of `Conflicts` finds no pair, even though the business does plant the
story — `Selling.php` makes the hand-typed table differ from the shop by ten dinars on one order. Filling that
register would take a change to the matching, not to the world.

### Connectors written here, and the invented providers

The accounts of the invented providers (`invented_shop`, `invented_pay`, …) cannot answer for their provider: those
manifests are bound only inside the process that makes the world, so a served page asks `connectors/<key>` and is
told there is no connector of that name. The page of a provider and the wizard of a connection answer 404 for them,
and nothing a generator writes can change that — the manifests are shipped files, not rows.

A connector **written here** is a row in `connect_manifests`, which the product reads at every request. So
`e_builder.php` writes five of them from the contracts the product ships, and opens three accounts on the three that
hold. Those accounts have a provider page and a connect wizard that answer.

## Held by

| What | Test |
|---|---|
| Nothing in it looks like a person, a company or an address that exists | `TheInventedBusinessAgreesWithItselfTest::nothing_in_it_looks_like_somebody_or_leads_anywhere` |
| What it writes past the intake is what the intake would have left, each row under its own company | `WhatWasInventedPassesTheIntakeTest::written_past_the_intake_it_is_what_the_intake_would_have_left` |
| The money in the database is the money it told | `WhatWasInventedPassesTheIntakeTest::what_stands_in_the_database_is_the_money_the_business_told` |
