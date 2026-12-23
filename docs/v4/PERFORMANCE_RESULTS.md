# Performance results

How fast this release answers. The legal centre is held against a budget of its own for each case. The
business pages are held against the budgets they have had since V2, and against `main` on the same data and
the same machine, so that a page this release made slower is seen by name.

**This is the small run.** Its dataset holds a twentieth of the trade V3 was measured at. It finds the page
that asks too much and shows what this release changed. It does not show how fast the platform is on a
business of the published size: that run is one command (section 9), takes some hours on a machine nobody
else uses, and has not been made. Until it is, V3's results at the full size stand as they are (section 8).

Every table below was written by [`tools/bench/publish.py`](../../tools/bench/publish.py) from what
[`tools/bench/all.sh`](../../tools/bench/all.sh) measured. The method is in
[`tools/bench/README.md`](../../tools/bench/README.md). All records are invented, the law among them.
Nothing was measured on the owner's data, in containers or against an Odoo.

`p50` is the request in the middle, `p95` the slowest seen, and a case is over its budget when the slowest
is. `Work` is how long the processors were busy with the middle request, in PHP and in the database. Where
others use the machine a request takes longer and works no longer, so the two releases are compared by it.
All three are in milliseconds. No average is taken over several cases anywhere, because that is how one
slow page disappears.

## 1. What was measured

<!-- measured: run -->
| | |
|---|---|
| Measured on | 2026-12-23 |
| This release at | 271a7490 with changes that were not committed, `c9a6baf3` |
| The machine | 4 processors, 16 GB of memory, PostgreSQL 16.16 with 128MB of shared buffers, PHP 8.3.6 |
| What the database held | 2 Odoo accounts, 4 companies in Odoo, 15,000 invoices, 75,000 invoice lines, 12,000 orders, 79,100 ledger lines, 28 legal entities, 709 duties, 372 papers, 1,494 entries in the registers, 273 pieces of evidence |
| Requests for each case | 5 for the legal centre, 5 for the business pages, 5 for the release before, 5 for each pass beside the evaluation |
<!-- /measured -->

One request goes before the counted ones. What the business pages keep for some minutes therefore comes
from there, and the dashboards show it most: they answer in some milliseconds here, and the first of a
quarter of an hour takes as long as the queries behind it do. The legal centre keeps no answer from one
request to the next, so its figures are what every reader waits for.

## 2. Over their budget, each by name

<!-- measured: over -->
**The legal centre: 2 of 33 cases.**

| Case | Budget, ms | p50 | p95 | Times its budget |
|---|---:|---:|---:|---:|
| legal: control tower | 2,000 | 3,728 | 5,386 | 2.7 |
| legal: morning summary | 2,000 | 3,608 | 3,878 | 1.9 |

**The business pages: 8 of 91 cases.**

| Case | Budget, ms | p50 | p95 | Times its budget |
|---|---:|---:|---:|---:|
| customers (page 1) | 500 | 586 | 924 | 1.8 |
| cash flow (30 days) | 1,500 | 1,783 | 2,278 | 1.5 |
| cash flow (90 days) | 1,500 | 2,021 | 2,186 | 1.5 |
| panel: product ranking | 1,000 | 1,190 | 1,412 | 1.4 |
| customers (by balance) | 500 | 655 | 677 | 1.4 |
| cash flow (180 days) | 1,500 | 1,845 | 1,940 | 1.3 |
| customers (page 40) | 500 | 568 | 644 | 1.3 |
| abc: revenue by product | 1,000 | 752 | 1,274 | 1.3 |
<!-- /measured -->

What each of them does, so that nobody has to guess:

- **Control tower and morning summary.** They stand over every company at once and work out its duties,
  taxes, limits, papers and money for the moment they are asked, one company after another. That is some
  forty statements for each company, none of them slow, and as much time again to put the answer together.
  They grow with the number of companies and not with the trade. To be inside the budget with this many
  companies, what was worked out for a company has to be kept and thrown away when one of its records
  changes. That has not been built. It is no small change: a figure that is kept too long is a wrong one.
- **Cash flow, three periods.** Since this release the taxes, fees and penalties of the legal centre stand
  in it with their days. They are worked out for each company and period in the same way. The query over
  receivables and payables below it is the one V3 named.
- **Customers, three cases.** The balance of every customer is worked out before one page can be sorted by
  it. V3 said the same (its §7.3).
- **Product ranking and revenue by product.** Money is converted at the rate of each document's own day
  before it is added up, over every product. V3 said the same (its §7.1).

None of these was taken out of the list, given a larger budget or measured on less than the others.

## 3. The legal centre

<!-- measured: legal -->
| Case | Budget, ms | p50 | p95 | Statements |
|---|---:|---:|---:|---:|
| control tower | 2,000 | 3,728 | 5,386 **over** | 2,751 |
| morning summary | 2,000 | 3,608 | 3,878 **over** | 2,373 |
| standing of every company | 1,000 | 136 | 149 | 148 |
| duties | 700 | 59.7 | 79.2 | 14 |
| duties (page 14) | 700 | 68.5 | 69.9 | 13 |
| which duties apply | 1,000 | 14.7 | 15.1 | 7 |
| calendar | 1,000 | 840 | 939 | 297 |
| what waits for a decision | 1,000 | 389 | 516 | 258 |
| tasks | 700 | 26.6 | 30.9 | 24 |
| letters | 700 | 79.3 | 82.0 | 52 |
| returns | 700 | 23.5 | 25.6 | 26 |
| companies side by side | 1,500 | 211 | 219 | 281 |
| search | 500 | 43.1 | 45.9 | 36 |
| papers | 700 | 88.2 | 92.5 | 60 |
| papers with a word | 700 | 104 | 107 | 57 |
| law, rules and papers on a question | 500 | 27.3 | 28.2 | 21 |
| evidence across companies | 1,500 | 174 | 188 | 28 |
| tax for a year (first account) | 1,500 | 364 | 436 | 72 |
| tax and books side by side (first account) | 1,500 | 860 | 1,279 | 312 |
| trade by country (first account) | 1,500 | 1,034 | 1,154 | 260 |
| a company from every side (first account) | 1,000 | 214 | 245 | 112 |
| a company through time (first account) | 700 | 20.5 | 25.9 | 19 |
| tax for a year (second account) | 1,500 | 264 | 290 | 72 |
| tax and books side by side (second account) | 1,500 | 796 | 1,163 | 312 |
| trade by country (second account) | 1,500 | 1,037 | 1,080 | 261 |
| a company from every side (second account) | 1,000 | 156 | 181 | 112 |
| a company through time (second account) | 700 | 18.6 | 21.8 | 19 |
| one duty and its evidence | 1,000 | 37.2 | 38.9 | 54 |
| one paper and its history | 1,000 | 35.3 | 40.6 | 30 |
| an old answer worked out again | 1,000 | 13.4 | 16.6 | 12 |
| registers as a file (csv) | 5,000 | 781 | 889 | 114 |
| registers as a file (xlsx) | 5,000 | 925 | 968 | 115 |
| package of evidence | 10,000 | 6,126 | 6,549 | 105 |
<!-- /measured -->

## 4. The business pages, beside `main` on the same data

<!-- measured: business -->
| Case | Budget, ms | p50 before | p50 now | p95 before | p95 now | Statements before | now |
|---|---:|---:|---:|---:|---:|---:|---:|
| dashboard (month) | 500 | 6.1 | 9.4 | 7.7 | 12.3 | 7 | 8 |
| dashboard (year) | 500 | 6.0 | 14.6 | 7.8 | 20.7 | 7 | 8 |
| dashboard (all) | 500 | 10.7 | 10.0 | 13.0 | 13.0 | 7 | 8 |
| sales (year) | 500 | 9.7 | 8.6 | 17.6 | 12.5 | 7 | 8 |
| finance (year) | 500 | 6.4 | 11.9 | 8.3 | 17.3 | 7 | 8 |
| inventory | 500 | not measured | 12.4 | not measured | 14.0 |  | 8 |
| query: revenue by month | 1,000 | 248 | 295 | 341 | 329 | 13 | 14 |
| query: revenue by customer | 1,000 | 341 | 329 | 398 | 385 | 12 | 13 |
| query: revenue by product | 1,000 | 693 | 725 | 988 | 852 | 13 | 14 |
| query: margin by brand | 1,000 | 355 | 360 | 427 | 395 | 12 | 14 |
| query: product × month | 1,000 | 303 | 256 | 345 | 276 | 10 | 11 |
| query: YoY by month | 1,000 | 430 | 404 | 549 | 434 | 16 | 17 |
| query: all history by month | 1,000 | 586 | 479 | 639 | 594 | 14 | 14 |
| report: sales over time | 1,500 | 265 | 266 | 322 | 335 | 13 | 14 |
| report: sales by customer | 1,500 | 523 | 464 | 558 | 588 | 13 | 14 |
| report: sales by customer p20 | 1,500 | 667 | 463 | 735 | 529 | 13 | 15 |
| report: sales by product | 1,500 | 1,067 | 1,031 | 1,096 | 1,062 | 13 | 14 |
| report: invoices | 1,500 | 28.7 | 24.3 | 29.4 | 25.5 | 9 | 9 |
| report: receivables ageing | 1,500 | 130 | 96.3 | 136 | 109 | 9 | 9 |
| report: financial summary | 1,500 | 11.8 | 9.3 | 12.6 | 15.2 | 7 | 9 |
| report: tax summary | 1,500 | 217 | 341 | 239 | 361 | 12 | 13 |
| report: tax by rate | 1,500 | 203 | 206 | 226 | 305 | 12 | 13 |
| report: inventory balances | 1,500 | 24.8 | 34.4 | 31.3 | 50.3 | 10 | 10 |
| customers (page 1) | 500 | 632 | 586 | 655 **over** | 924 **over** | 14 | 16 |
| customers (page 40) | 500 | 608 | 568 | 858 **over** | 644 **over** | 14 | 15 |
| customers (by balance) | 500 | 747 | 655 | 831 **over** | 677 **over** | 14 | 15 |
| customer search: "marina" | 500 | 294 | 275 | 491 | 347 | 14 | 15 |
| customer search: "crescent hosp" | 500 | 258 | 274 | 384 | 433 | 14 | 15 |
| customer search: no match | 500 | 8.8 | 16.6 | 10.4 | 24.5 | 7 | 8 |
| global search: "marina" | 500 | 40.0 | 67.9 | 51.1 | 108 | 19 | 42 |
| global search: "SKU-000" | 500 | 37.2 | 93.7 | 38.0 | 94.9 | 19 | 42 |
| orders | 700 | 19.6 | 19.5 | 23.9 | 19.6 | 8 | 9 |
| orders (page 100) | 700 | 18.5 | 18.9 | 19.1 | 20.6 | 8 | 9 |
| invoices | 700 | 23.0 | 24.0 | 31.3 | 26.2 | 8 | 9 |
| invoices (overdue) | 700 | 28.4 | 25.5 | 37.1 | 29.4 | 8 | 9 |
| payments | 700 | 21.7 | 23.8 | 22.7 | 24.5 | 9 | 10 |
| products | 700 | 15.0 | 16.2 | 16.9 | 19.3 | 13 | 14 |
| stock balances | 700 | 20.6 | 21.1 | 23.1 | 21.5 | 9 | 10 |
| stock by item | 700 | 35.6 | 34.7 | 39.4 | 41.0 | 11 | 12 |
| statistics (catalogue) | 1,000 | 243 | 178 | 320 | 198 | 20 | 23 |
| panel: revenue over time | 1,000 | 337 | 280 | 465 | 356 | 13 | 14 |
| panel: customer ranking | 1,000 | 584 | 370 | 825 | 404 | 13 | 13 |
| panel: product ranking | 1,000 | 993 | 1,190 | 1,041 **over** | 1,412 **over** | 13 | 14 |
| panel: outstanding position | 1,000 | 107 | 106 | 144 | 113 | 8 | 9 |
| panel: collection trend | 1,000 | 81.8 | 174 | 119 | 196 | 13 | 14 |
| insights | 1,000 | 15.6 | 9.3 | 17.6 | 10.8 | 11 | 12 |
| forecast (revenue) | 1,000 | 205 | 214 | 249 | 245 | 9 | 10 |
| abc: revenue by product | 1,000 | 909 | 752 | 1,064 **over** | 1,274 **over** | 11 | 12 |
| abc: revenue by customer | 1,000 | 345 | 351 | 454 | 448 | 10 | 11 |
| abc: margin by product | 1,000 | 712 | 756 | 849 | 879 | 13 | 14 |
| reorder | 1,500 | 112 | 116 | 122 | 122 | 24 | 27 |
| reorder (by supplier) | 1,500 | 105 | 130 | 133 | 144 | 24 | 27 |
| reorder (actionable only) | 1,500 | 86.3 | 99.5 | 196 | 126 | 24 | 28 |
| reorder decisions | 700 | 6.5 | 7.9 | 7.4 | 10.3 | 7 | 8 |
| cash flow (30 days) | 1,500 | 932 | 1,783 | 1,328 | 2,278 **over** | 28 | 552 |
| cash flow (90 days) | 1,500 | 946 | 2,021 | 1,019 | 2,186 **over** | 28 | 559 |
| cash flow (180 days) | 1,500 | 1,090 | 1,845 | 1,184 | 1,940 **over** | 30 | 559 |
| cash flow assumptions | 700 | 6.5 | 13.5 | 7.5 | 16.8 | 7 | 12 |
| what-if (one lever) | 1,500 | 22.1 | 30.7 | 150 | 32.5 | 17 | 19 |
| what-if (three levers) | 1,500 | 22.4 | 30.0 | 26.8 | 90.1 | 16 | 20 |
| what-if levers | 500 | 6.1 | 9.4 | 6.3 | 10.1 | 6 | 7 |
| subscriptions: movement | 1,500 | 358 | 100 | 362 | 117 | 16 | 17 |
| subscriptions: series | 1,500 | 341 | 74.1 | 403 | 87.5 | 15 | 16 |
| subscriptions: cohorts | 1,500 | 41.6 | 53.9 | 41.8 | 64.3 | 17 | 18 |
| subscriptions: renewals | 1,000 | 989 | 150 | 1,128 **over** | 170 | 24 | 24 |
| subscriptions: coverage | 500 | 12.0 | 11.9 | 13.0 | 13.4 | 13 | 14 |
| ledger: entry lines | 1,500 | 87.5 | 40.0 | 99.9 | 43.7 | 10 | 11 |
| ledger: entry lines p40 | 1,500 | 90.9 | 46.0 | 115 | 51.8 | 10 | 11 |
| data quality | 2,000 | 12.6 | 15.0 | 15.8 | 17.0 | 9 | 11 |
| dashboard builder (catalogue) | 500 | 7.5 | 8.3 | 7.9 | 8.7 | 6 | 7 |
| dashboard builder (list) | 500 | 10.6 | 12.2 | 12.1 | 13.1 | 11 | 12 |
| ai: capabilities | 500 | 9.7 | 11.2 | 10.9 | 12.7 | 7 | 8 |
| ai: status | 500 | 10.2 | 11.2 | 13.8 | 11.5 | 11 | 12 |
| purchase orders | 700 | 19.4 | 15.1 | 26.2 | 17.4 | 8 | 9 |
| purchase orders (p40) | 700 | 17.7 | 15.5 | 18.7 | 17.0 | 8 | 9 |
| suppliers | 700 | 184 | 181 | 196 | 232 | 11 | 12 |
| customer segments | 1,000 | 533 | 500 | 648 | 513 | 10 | 11 |
| customer payment behaviour | 1,000 | 94.0 | 86.6 | 116 | 91.9 | 8 | 9 |
| customer profile | 1,000 | 76.9 | 98.2 | 101 | 130 | 25 | 26 |
| invoice drilldown | 700 | 20.6 | 30.6 | 25.6 | 32.1 | 24 | 25 |
| order drilldown | 700 | 13.1 | 17.8 | 19.5 | 25.0 | 16 | 17 |
| product profile | 1,000 | 38.8 | 57.8 | 47.6 | 59.7 | 42 | 43 |
| supplier profile | 1,000 | 24.0 | 40.3 | 32.2 | 52.3 | 22 | 23 |
| purchase order drilldown | 700 | 11.7 | 22.6 | 14.8 | 23.7 | 16 | 17 |
| dashboard builder (render) | 1,500 | 1,375 | 1,093 | 2,177 **over** | 1,231 | 38 | 39 |
| scope: one company | 500 | 11.4 | 9.7 | 15.7 | 12.9 | 7 | 8 |
| scope: other connection | 500 | 15.3 | 8.5 | 16.1 | 9.7 | 7 | 8 |
| scope: both connections | 500 | 17.7 | 8.7 | 21.5 | 9.9 | 7 | 8 |
| scope: every company | 500 | 17.5 | 10.5 | 28.9 | 15.5 | 7 | 8 |
| scope: every company (query) | 1,000 | 354 | 259 | 402 | 313 | 10 | 11 |
| scope: every company (ledger) | 1,500 | 86.9 | 41.0 | 93.5 | 42.3 | 10 | 11 |
<!-- /measured -->

## 5. What moved against `main`

<!-- measured: moved -->
90 cases were measured on both. The middle one takes 1.02 times what it did.

- Inside its budget before and over it now: cash flow (30 days) (1,328 ms, then 2,278); cash flow (90 days) (1,019 ms, then 2,186); cash flow (180 days) (1,184 ms, then 1,940).
- Over its budget before and inside it now: subscriptions: renewals (1,128 ms, then 170); dashboard builder (render) (2,177 ms, then 1,231).
- More than a third slower, and by over 100 ms: report: tax summary (217 ms, then 341); cash flow (30 days) (932 ms, then 1,783); cash flow (90 days) (946 ms, then 2,021); cash flow (180 days) (1,090 ms, then 1,845).
- More than a quarter faster, and by over 100 ms: report: sales by customer p20 (667 ms, then 463); panel: customer ranking (584 ms, then 370); subscriptions: movement (358 ms, then 100); subscriptions: series (341 ms, then 74.1); subscriptions: renewals (989 ms, then 150).
<!-- /measured -->

The three cases of the cash flow are the only ones this release moved over their budget, and the reason
stands in section 2. A case near its budget changes sides with what else the machine does, in both
directions. Which of the others are such, the table of section 4 shows: what a page asks the database
has hardly changed in any of them.

## 6. The business pages while every company is worked out again

<!-- measured: beside -->
72 evaluations of 24 legal entities came to their end while the pages were asked, 0 failed, by 2 workers at the priority production gives them. They were at work for 100% of that time.

| Case | Budget, ms | p50 alone | p50 beside | p95 alone | p95 beside | |
|---|---:|---:|---:|---:|---:|---|
| dashboard (year) | 500 | 11.0 | 10.9 | 13.2 | 11.8 |  |
| sales (year) | 500 | 11.2 | 9.8 | 11.8 | 12.0 |  |
| finance (year) | 500 | 13.0 | 7.6 | 14.8 | 7.8 |  |
| query: revenue by month | 1,000 | 303 | 378 | 316 | 393 |  |
| query: product × month | 1,000 | 360 | 329 | 405 | 378 |  |
| report: invoices | 1,500 | 30.5 | 17.0 | 31.2 | 17.8 |  |
| report: financial summary | 1,500 | 14.4 | 9.6 | 15.9 | 14.0 |  |
| customers (page 1) | 500 | 777 | 527 | 1,554 | 755 |  |
| global search: "marina" | 500 | 139 | 98.1 | 167 | 103 |  |
| orders (page 100) | 700 | 31.4 | 29.5 | 52.3 | 33.7 |  |
| invoices (overdue) | 700 | 41.3 | 35.3 | 43.1 | 41.6 |  |
| cash flow (30 days) | 1,500 | 2,132 | 1,915 | 3,165 | 2,149 |  |
| ledger: entry lines | 1,500 | 51.3 | 38.2 | 54.5 | 50.9 |  |
| ledger: entry lines p40 | 1,500 | 52.5 | 48.0 | 70.8 | 51.0 |  |
| scope: every company | 500 | 12.4 | 11.3 | 13.0 | 11.9 |  |
| scope: every company (query) | 1,000 | 326 | 339 | 372 | 404 |  |
| scope: every company (ledger) | 1,500 | 46.0 | 49.2 | 49.9 | 54.4 |  |

0 of 17 cases were slowed.
<!-- /measured -->

This is the question whether somebody looking at sales notices that the law of every company is being
worked out. The workers run at the priority that production gives them. A page counts as slowed where its
slowest request took over a quarter and over 50 ms more than in the slower of its two passes alone, or
where it met its budget alone and no longer does. Where the two passes alone differ by as much, the line
says so and compares nothing.

## 7. What was made faster on the way to these figures

| What | Before | Now | Measured on |
|---|---:|---:|---|
| Money moved between two companies, on the dashboard of two Odoo accounts | more than two minutes, no answer | 1.2 s | 1.6 million ledger lines |
| Which currencies the books are in, asked by every statement and tax | 0.2 to 6 s each time | 1 to 5 ms | the same |
| Exchange rates of a period, read for each kind of sale: 45 pages of taxes and trade, one after another | 192 s | 16 s | the small set |
| The control tower, by the same change | 24 s | 3 s | the small set |
| Law, books and rates of a company, read once for a page: statements of the control tower | 2,751 | 1,593 | the small set |
| The same for the morning summary | 2,373 | 1,325 | the small set |
| The same for the cash flow | 559 | 407 | the small set |
| Statements of a package of evidence | 2,400 | 120 | the small set |
| Statements of a page of 100 register entries | 125 | 26 | the small set |

The answers were compared before and after each of these and are the same. For the last change that was
done for all 290 addresses of the legal centre and 200 of the business pages: they differ in ages, in the
number of a session and in the trail of having been read, and in nothing else.

## 8. V3 at its full size

V3 was measured on two Odoo accounts, four companies and 7.87 million rows. **29 of its 90 cases were over
their budget there**, and [`docs/v3/PERFORMANCE_RESULTS.md`](../v3/PERFORMANCE_RESULTS.md) §7 names each
with its reason. The small run above does not take that back. On a twentieth of the trade most of those
cases are inside their budget, and that is what less trade does, not this release.

The case V3 left to be watched is `query: product × month`: 977.5 ms, then 1,021.0 ms, against a budget of
1,000. On the small set it is far inside. Whether this release moved it at the full size is not known.

A database of that size was made here and asked a few pages once each, while others used the same machine.
That is a look and no measurement, and it stands here because of what it showed:

@@LOOK@@

## 9. How to measure it again

```bash
bash tools/bench/all.sh                                   # small, about a quarter of an hour
BEFORE=d61d8c7 PUBLISH=1 bash tools/bench/all.sh large    # the size of V3, some hours, writes the tables above
```

It needs PostgreSQL 15 or later with an account that may create databases, PHP with what the platform
needs, git, python3, and about 10 GB of disk for the large run. It makes its own databases and drops them. It
asks no Odoo, empties no cache and touches no other database. Leave the machine alone while it runs. It
ends with 1 where a case failed or came back with less than there is. A case over its budget does not make
it fail: it is named in section 2, and reading that is the work.

On your own data, from a backup under a name with `bench` in it, and never on the database people work on:

```bash
BACKUP_IDENTITY=premier-backup.key bash scripts/restore.sh <archive> premier_bench_own
(                                               # what is set in these brackets ends with them
  source tools/upgrade/older-release.sh
  nothing_leaves "$(mktemp -d)"                 # no mail, no notice, no request to anybody, no job for the workers
  works_on "$PWD" premier_bench_own || exit 1   # a configuration that was cached would name another database
  (cd backend && DB_DATABASE=premier_bench_own php artisan premier:upgrade)
  php tools/bench/every-address.php --database=premier_bench_own
  php tools/bench/api.php --database=premier_bench_own --runs=15 --json=own.json
  php tools/bench/beside-evaluation.php --database=premier_bench_own
)
dropdb premier_bench_own
```

Tried with a backup of `main` with invented records. A page of something the business does not have is
named as empty, and the script then ends with 2. The scripts ask as the first owner who can sign in. The
token and the files they need for it they take back, and what the evaluation wrote goes with the copy.

## 10. What these figures do not say

- How long a page takes in a browser or on a phone. The time ends when the answer is ready on the server.
- How it is with many people at once. One request is asked at a time, here beside the workers and nothing
  else.
- How long a reading from Odoo takes, or an answer of the assistant. Neither was asked.
- Anything about supplier invoices, budgets, sales targets and the texts of the assistant: the invented
  trade has none.
- Anything about the law. The rules in the dataset are invented and marked so.
