# What the figures of the center mean

A figure over what connected sources tell is a metric like any other: it stands once, in `Intelligence\Metrics\Of<Area>`, and each door of the product (explorer, reports, dashboards, budgets, goals, forecasts, the guardians, the assistant) has it by its name. This page is read with `DATASETS.md`, which says what the facts are.

It has no table of its own: the figures read the facts by query builder. Its one migration adds an index on `connect_source_id` to the lines of orders, the items of payouts and the claims of advertising.

## How a figure comes about

1. **Whose.** `$entityIds` of a `MetricContext` are the companies of the center that are on, that the reader holds and that were asked for. More than one are added up only with `reports.view_combined`. A figure of the books never reads them, so it is to the digit what it was: `EveryOlderFigureIsWhatItWasTest`. Another company's sources are in no figure and in no list behind one (`TheWordsOfAFigureTest::nothing_of_another_company_is_told`), nor are those of a company the center is off for (`FiguresAgainstATableTest::a_company_that_is_turned_off_tells_nothing`). A figure that asks for two rights asks for both at every door (`EveryNewFigureGoesThroughEveryDoorTest::a_budget_is_no_way_around_a_right`).
2. **Who speaks.** `Told\SaysWhoSpeaks` answers for a company, a fact and a dataset which sources count. Where nobody decided ([trust.md](trust.md)), the usual ones do: a shop before a table brought in beside it, and the one left out is named in the figure.
3. **How far it is read.** `Told\SaysHowFarItIsRead` answers from which day to which each source was read: as its readings say it (`ReadAsTheRunsSay`), or by what arrived where it is brought in another way. A first reading that never came to its end covers nothing, and before a hole nothing is added up with what came after. A span nobody read is `before_coverage` and never nought; one read in part is estimated and says from when to when it is known.
4. **One sale once.** `Told\CountsASaleOnce` leaves an order out that another source of the same company tells of too (`OneSaleIsLinked`). Only a tie between the two makes them one: the same number, article or e-mail in two shops or two companies never does.
5. **Of which article, of which customer.** `Told\JoinsToThings` leads a line to the article of the books its tie names (`ThingsOfTheBooks`), so `product` and `customer` are the same numbers in the old figures and the new. What nobody tied stands under none. What a source itself calls it is `listing`.
6. **In one currency.** Each amount is turned over at the rate of its own day, out of the account of its own company. Where there is none the figure is `missing_exchange_rate`, and nothing is added up without it.

Why there is none: `no_source_tells_it` (nobody is connected who tells this) and `no_accounts_connected` (a figure of the books for a company that is not in Odoo). Accounting, tax and compliance are never inferred from what sources tell.

## Words that are not each other

| Word | Figure | Out of |
|---|---|---|
| Ordered | `store_sales`, `store_sales_net` | what shops and marketplaces say was sold, cancelled and tried orders left out |
| Recognised | `invoiced_revenue`, `ledger_revenue` | the books, as before |
| Captured | `captured` | what a payment provider took |
| Claimed | `attributed_revenue`, `platform_roas` | what an advertising platform says of itself, in the first window it names. Never a sale |
| Settled | `settled`, `payouts_coming`, `payouts_held` | what a payer says it paid out |
| Received | `received`, `received_from_payouts` | what the bank booked |

One order of 300 that was invoiced, paid and claimed is 300 in each of them and in no sum: `WhatWasSoldIsCountedOnceTest`. A share names both of its sides and is not there where one of them is not known.

## What is worked out of figures

`Intelligence\Economics` reads nothing and stores nothing: figures go in, a figure with its parts comes out. What is estimated in one part is estimated in the whole, and a cost nobody told is named and leaves no result.

| Engine | Answers |
|---|---|
| `Contribution` | what is left of a sale after what it cost, and which costs are not known |
| `UnitEconomics` | the return at which advertising earns nothing, the most an order may cost, how long a customer takes to pay back |
| `Attribution` | what platforms claim beside what was sold, and by how much they claim the same orders. No sale is given to anybody |
| `Allocation` | a shared cost divided by an approved measure, to the last digit. Without one it stays unallocated |
| `Landed` | what goods cost once they are here |
| `Settlement` | what should have come, what a payer says came and what the bank shows, with the difference of each step |

## The dictionary

`Enterprise\Metrics\Dictionary` holds every figure with its name, meaning, formula, basis, permissions and version in both languages. A version is made of the formula, so another formula is another version. A piece that has figures of its own beside the registry implements `TellsItsFigures` and tags it `enterprise.figures`.

The view `data.figures` is its page. Its addresses are `/enterprise/views/figures` and `/enterprise/views/figures/{figure}`: the second answers with currency, days, tax basis, who speaks and in which version, how far it is read, the amounts before they were turned over with the rate, day and account of each, and `origin.facts`, the address of the records it counts. A figure a reader may not read is not in it, and by its name it is not found.
