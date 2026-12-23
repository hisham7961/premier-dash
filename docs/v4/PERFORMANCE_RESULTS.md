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
is. `Work` is how long the processors were busy with a request, the least of those counted: in PHP, in a
program it starts and in the process of the database that answers it. A statement the database divides among
several processes is counted in part, and so is the browser that prints a PDF. Where others use the machine a
request takes much longer and works hardly longer, so the two releases are compared by the work. All three
are in milliseconds. No average is taken over several cases anywhere, because that is how one slow page
disappears.

## 1. What was measured

<!-- measured: run -->
| | |
|---|---|
| Measured on | 2026-12-23 |
| This release at | `697750dc`, `ca4666b3` |
| The machine | 4 processors, 16 GB of memory, PostgreSQL 16.16 with 128MB of shared buffers, PHP 8.3.6 |
| How busy it was | 18 to 25 processes at a time wanted a processor. Others used the machine, and every request took longer than it would have alone |
| What the database held | 2 Odoo accounts, 4 companies in Odoo, 15,000 invoices, 75,000 invoice lines, 12,000 orders, 79,100 ledger lines, 32 legal entities, 560 duties, 372 papers, 1,494 entries in the registers, 273 pieces of evidence |
| Requests for each case | 5 for the legal centre, 5 for the business pages, 5 for the release before, 3 for the pages with nothing kept, 5 for each pass beside the evaluation |
<!-- /measured -->

One request goes before the counted ones. What some business pages keep for a few minutes therefore comes
from there, and the dashboards show it most: they answer in some milliseconds here. What the reader waits
for who comes when it has run out stands in section 4 in a table of its own. The legal centre keeps no
answer from one request to the next, so its figures are what every reader waits for.

## 2. Over their budget, each by name

<!-- measured: over -->
**The legal centre: 5 of 38 cases.**

| Case | Budget, ms | p50 | p95 | Times its budget | Work |
|---|---:|---:|---:|---:|---:|
| legal: morning summary | 2,000 | 4,103 | 4,802 | 2.4 | 2,597 |
| legal: control tower | 2,000 | 4,050 | 4,234 | 2.1 | 2,609 |
| legal: package of evidence | 10,000 | 14,964 | 15,904 | 1.6 | 2,734 |
| legal: products to see to first | 1,500 | 2,130 | 2,217 | 1.5 | 1,246 |
| legal: calendar | 1,000 | 1,229 | 1,309 | 1.3 | 767 |

For 2 of these the work alone takes longer than the budget, so a machine nobody else uses would not bring them inside it: legal: control tower, legal: morning summary.

**The business pages: 19 of 91 cases.**

| Case | Budget, ms | p50 | p95 | Times its budget | Work |
|---|---:|---:|---:|---:|---:|
| customers (by balance) | 500 | 1,527 | 2,212 | 4.4 | 707 |
| customers (page 40) | 500 | 1,437 | 1,816 | 3.6 | 612 |
| cash flow (180 days) | 1,500 | 2,648 | 4,557 | 3.0 | 1,438 |
| customers (page 1) | 500 | 1,327 | 1,469 | 2.9 | 594 |
| cash flow (30 days) | 1,500 | 3,651 | 4,264 | 2.8 | 1,428 |
| panel: product ranking | 1,000 | 2,106 | 2,755 | 2.8 | 998 |
| abc: revenue by product | 1,000 | 1,952 | 2,482 | 2.5 | 801 |
| abc: margin by product | 1,000 | 2,198 | 2,459 | 2.5 | 1,066 |
| dashboard builder (render) | 1,500 | 2,806 | 3,119 | 2.1 | 1,125 |
| cash flow (90 days) | 1,500 | 2,668 | 2,934 | 2.0 | 1,376 |
| report: sales by product | 1,500 | 2,389 | 2,467 | 1.6 | 1,066 |
| customer segments | 1,000 | 1,315 | 1,447 | 1.4 | 512 |
| query: revenue by product | 1,000 | 1,178 | 1,422 | 1.4 | 624 |
| customer search: "marina" | 500 | 580 | 697 | 1.4 | 259 |
| query: all history by month | 1,000 | 1,120 | 1,327 | 1.3 | 463 |
| panel: customer ranking | 1,000 | 1,094 | 1,123 | 1.1 | 376 |
| global search: "SKU-000" | 500 | 470 | 541 | 1.1 | 250 |
| query: YoY by month | 1,000 | 836 | 1,050 | 1.1 | 396 |
| customer search: "crescent hosp" | 500 | 503 | 517 | 1.0 | 217 |

For 4 of these the work alone takes longer than the budget, so a machine nobody else uses would not bring them inside it: customers (page 1), customers (page 40), customers (by balance), abc: margin by product.
<!-- /measured -->

What each of them does, so that nobody has to guess. First the legal centre:

- **Control tower and morning summary.** They stand over every company at once and work out its duties,
  taxes, limits, papers and money for the moment they are asked, one company after another. That is some
  fifty statements for each of the 28 companies, none of them slow here, and as much time again to put the
  answer together. To be inside the budget with this many companies, what was worked out for a company has to
  be kept and thrown away when one of its records changes. That has not been built. It is no small change: a
  figure that is kept too long is a wrong one.
- **Package of evidence.** The browser that prints the 104 pages of its paper needs three quarters of the
  time. Its work is counted in part: by hand it was 6 to 7 seconds, of which 1.4 stand in the table.
- **Products to see to first.** Every product of both accounts is ranked by a year of its sales before the
  first page of the list can be shown.
- **Calendar.** It gathers what falls into the months shown from every kind of record that has a day, for
  every company.

The business pages, and each of these is over its budget in `main` too, on the same data, but for the two
named last:

- **Customers and the search among them, six cases with the segments.** The balance of every customer is
  worked out before one page can be sorted by it. V3 said the same (its §7.3).
- **Everything by product, all history by month, this year beside the last and the panels of the dashboard
  builder, eight cases.** Money is converted at the rate of each document's own day before it is added up. V3
  said the same (its §7.1 and §7.2).
- **Cash flow, three periods.** The query over receivables and payables is the one V3 named. Since this
  release the taxes, fees and penalties of the legal centre stand in it with their days, worked out for each
  company and period: 392 statements where there were 41.
- **The global search for part of an article number.** It looks through every kind of record of the legal
  centre as well, 83 statements where there were 19. Its work is half its budget, so a machine nobody else
  uses should bring it inside.
- **Ranking of customers.** It was as near its budget in `main` (959 of 1,000 ms) and works as long as it did
  there. What moved it over is the other work on the machine.

None of these was taken out of the list, given a larger budget or measured on less than the others.

## 3. The legal centre

<!-- measured: legal -->
| Case | Budget, ms | p50 | p95 | Work | Statements |
|---|---:|---:|---:|---:|---:|
| control tower | 2,000 | 4,050 | 4,234 **over** | 2,609 | 1,553 |
| morning summary | 2,000 | 4,103 | 4,802 **over** | 2,597 | 1,403 |
| standing of every company | 1,000 | 137 | 176 | 98.4 | 124 |
| duties | 700 | 88.4 | 113 | 48.2 | 14 |
| duties (page 11) | 700 | 73.6 | 97.4 | 47.3 | 13 |
| which duties apply | 1,000 | 233 | 255 | 120 | 60 |
| calendar | 1,000 | 1,229 | 1,309 **over** | 767 | 344 |
| what waits for a decision | 1,000 | 845 | 849 | 514 | 209 |
| tasks | 700 | 37.6 | 48.9 | 24.6 | 14 |
| letters | 700 | 103 | 116 | 62.2 | 27 |
| returns | 700 | 65.7 | 94.1 | 54.6 | 92 |
| companies side by side | 1,500 | 89.6 | 95.9 | 65.9 | 58 |
| products and their markets | 700 | 55.1 | 80.0 | 37.2 | 37 |
| products with a file | 700 | 98.3 | 109 | 60.4 | 53 |
| products to see to first | 1,500 | 2,130 | 2,217 **over** | 1,246 | 133 |
| search | 500 | 217 | 230 | 105 | 81 |
| papers | 700 | 102 | 118 | 58.0 | 37 |
| papers with a word | 700 | 111 | 120 | 58.3 | 35 |
| law, rules and papers on a question | 500 | 59.0 | 76.3 | 25.9 | 27 |
| evidence across companies | 1,500 | 176 | 212 | 106 | 29 |
| tax for a year (first account) | 1,500 | 280 | 313 | 169 | 64 |
| tax and books side by side (first account) | 1,500 | 755 | 834 | 465 | 195 |
| trade by country (first account) | 1,500 | 122 | 124 | 83.8 | 29 |
| what the audit of the books found (first account) | 700 | 30.2 | 32.8 | 23.7 | 21 |
| a company from every side (first account) | 1,000 | 209 | 230 | 163 | 103 |
| a company through time (first account) | 700 | 18.4 | 21.9 | 13.6 | 19 |
| tax for a year (second account) | 1,500 | 260 | 268 | 190 | 64 |
| tax and books side by side (second account) | 1,500 | 592 | 658 | 459 | 196 |
| trade by country (second account) | 1,500 | 159 | 172 | 122 | 35 |
| what the audit of the books found (second account) | 700 | 27.8 | 35.8 | 23.2 | 21 |
| a company from every side (second account) | 1,000 | 226 | 250 | 180 | 103 |
| a company through time (second account) | 700 | 21.3 | 27.2 | 14.6 | 19 |
| one duty and its evidence | 1,000 | 52.2 | 62.3 | 35.4 | 45 |
| one paper and its history | 1,000 | 32.9 | 41.1 | 22.3 | 28 |
| an old answer worked out again | 1,000 | 15.9 | 17.7 | 10.0 | 12 |
| registers as a file (csv) | 5,000 | 1,220 | 1,277 | 739 | 114 |
| registers as a file (xlsx) | 5,000 | 1,928 | 2,018 | 934 | 115 |
| package of evidence | 10,000 | 14,964 | 15,904 **over** | 2,734 | 109 |
<!-- /measured -->

## 4. The business pages, beside `main` on the same data

<!-- measured: business -->
| Case | Budget, ms | p50 before | now | p95 before | now | Work before | now | Statements before | now |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| dashboard (month) | 500 | 20.9 | 12.4 | 27.4 | 13.1 | 8.2 | 6.9 | 9 | 8 |
| dashboard (year) | 500 | 26.2 | 13.1 | 28.4 | 22.8 | 11.6 | 7.7 | 9 | 8 |
| dashboard (all) | 500 | 15.1 | 6.8 | 22.9 | 18.2 | 8.6 | 6.7 | 9 | 8 |
| sales (year) | 500 | 16.3 | 13.6 | 39.4 | 19.5 | 8.4 | 7.7 | 9 | 8 |
| finance (year) | 500 | 22.5 | 12.1 | 40.8 | 14.5 | 8.2 | 7.4 | 9 | 8 |
| inventory | 500 | 26.9 | 21.3 | 30.7 | 29.8 | 11.5 | 8.1 | 9 | 8 |
| query: revenue by month | 1,000 | 746 | 626 | 1,013 **over** | 693 | 235 | 248 | 16 | 18 |
| query: revenue by customer | 1,000 | 724 | 726 | 1,020 **over** | 831 | 302 | 320 | 15 | 16 |
| query: revenue by product | 1,000 | 1,988 | 1,178 | 2,417 **over** | 1,422 **over** | 697 | 624 | 15 | 16 |
| query: margin by brand | 1,000 | 1,159 | 691 | 1,177 **over** | 760 | 364 | 335 | 15 | 17 |
| query: product × month | 1,000 | 358 | 188 | 382 | 209 | 123 | 114 | 12 | 13 |
| query: YoY by month | 1,000 | 1,036 | 836 | 1,618 **over** | 1,050 **over** | 413 | 396 | 19 | 20 |
| query: all history by month | 1,000 | 963 | 1,120 | 1,025 **over** | 1,327 **over** | 460 | 463 | 16 | 17 |
| report: sales over time | 1,500 | 684 | 495 | 1,119 | 659 | 260 | 268 | 18 | 18 |
| report: sales by customer | 1,500 | 1,679 | 820 | 1,904 **over** | 894 | 623 | 424 | 17 | 16 |
| report: sales by customer p20 | 1,500 | 1,187 | 983 | 1,735 **over** | 1,067 | 449 | 419 | 17 | 16 |
| report: sales by product | 1,500 | 3,152 | 2,389 | 4,051 **over** | 2,467 **over** | 1,164 | 1,066 | 17 | 17 |
| report: invoices | 1,500 | 44.3 | 56.9 | 58.9 | 80.1 | 23.3 | 20.6 | 11 | 9 |
| report: receivables ageing | 1,500 | 171 | 296 | 184 | 310 | 89.5 | 142 | 11 | 9 |
| report: financial summary | 1,500 | 18.8 | 26.1 | 22.0 | 33.2 | 9.6 | 10.2 | 9 | 8 |
| report: tax summary | 1,500 | 759 | 485 | 950 | 631 | 284 | 257 | 17 | 16 |
| report: tax by rate | 1,500 | 573 | 571 | 864 | 924 | 217 | 259 | 17 | 16 |
| report: inventory balances | 1,500 | 74.7 | 79.6 | 92.3 | 89.5 | 28.8 | 28.1 | 12 | 10 |
| customers (page 1) | 500 | 1,705 | 1,327 | 1,901 **over** | 1,469 **over** | 631 | 594 | 17 | 18 |
| customers (page 40) | 500 | 2,351 | 1,437 | 2,576 **over** | 1,816 **over** | 651 | 612 | 17 | 19 |
| customers (by balance) | 500 | 1,921 | 1,527 | 2,743 **over** | 2,212 **over** | 713 | 707 | 17 | 19 |
| customer search: "marina" | 500 | 638 | 580 | 969 **over** | 697 **over** | 294 | 259 | 18 | 19 |
| customer search: "crescent hosp" | 500 | 783 | 503 | 872 **over** | 517 **over** | 361 | 217 | 18 | 18 |
| customer search: no match | 500 | 19.0 | 22.4 | 23.3 | 33.4 | 12.3 | 9.8 | 8 | 9 |
| global search: "marina" | 500 | 110 | 241 | 119 | 319 | 63.9 | 118 | 19 | 77 |
| global search: "SKU-000" | 500 | 116 | 470 | 146 | 541 **over** | 58.3 | 250 | 19 | 83 |
| orders | 700 | 52.7 | 61.2 | 55.3 | 70.4 | 27.1 | 19.8 | 8 | 9 |
| orders (page 100) | 700 | 60.2 | 58.2 | 78.6 | 65.7 | 30.3 | 23.1 | 8 | 9 |
| invoices | 700 | 60.9 | 69.8 | 73.6 | 95.5 | 37.0 | 26.4 | 8 | 9 |
| invoices (overdue) | 700 | 87.0 | 63.9 | 102 | 74.7 | 41.8 | 28.8 | 8 | 9 |
| payments | 700 | 105 | 76.0 | 117 | 79.9 | 42.5 | 29.2 | 9 | 10 |
| products | 700 | 49.1 | 44.4 | 56.5 | 46.7 | 27.9 | 19.2 | 13 | 14 |
| stock balances | 700 | 62.2 | 79.3 | 96.3 | 94.5 | 37.6 | 26.3 | 9 | 10 |
| stock by item | 700 | 91.1 | 98.4 | 175 | 118 | 58.0 | 39.2 | 11 | 12 |
| statistics (catalogue) | 1,000 | 604 | 421 | 879 | 554 | 210 | 164 | 21 | 23 |
| panel: revenue over time | 1,000 | 585 | 644 | 727 | 730 | 238 | 246 | 16 | 17 |
| panel: customer ranking | 1,000 | 701 | 1,094 | 959 | 1,123 **over** | 381 | 376 | 15 | 16 |
| panel: product ranking | 1,000 | 2,575 | 2,106 | 3,162 **over** | 2,755 **over** | 1,064 | 998 | 15 | 17 |
| panel: outstanding position | 1,000 | 355 | 221 | 393 | 247 | 150 | 110 | 10 | 11 |
| panel: collection trend | 1,000 | 211 | 205 | 260 | 232 | 95.3 | 92.9 | 15 | 16 |
| insights | 1,000 | 27.8 | 23.1 | 37.4 | 37.3 | 15.9 | 12.3 | 11 | 12 |
| forecast (revenue) | 1,000 | 744 | 507 | 901 | 531 | 246 | 231 | 12 | 13 |
| abc: revenue by product | 1,000 | 3,043 | 1,952 | 3,523 **over** | 2,482 **over** | 1,208 | 801 | 13 | 15 |
| abc: revenue by customer | 1,000 | 1,264 | 809 | 1,391 **over** | 909 | 334 | 343 | 13 | 14 |
| abc: margin by product | 1,000 | 2,186 | 2,198 | 2,500 **over** | 2,459 **over** | 799 | 1,066 | 15 | 17 |
| reorder | 1,500 | 246 | 296 | 331 | 360 | 116 | 121 | 24 | 30 |
| reorder (by supplier) | 1,500 | 378 | 258 | 427 | 295 | 114 | 121 | 24 | 30 |
| reorder (actionable only) | 1,500 | 321 | 282 | 380 | 344 | 98.7 | 95.9 | 24 | 30 |
| reorder decisions | 700 | 21.7 | 26.2 | 33.2 | 34.5 | 10.7 | 12.1 | 7 | 8 |
| cash flow (30 days) | 1,500 | 7,013 | 3,651 | 8,359 **over** | 4,264 **over** | 2,042 | 1,428 | 41 | 385 |
| cash flow (90 days) | 1,500 | 5,314 | 2,668 | 6,138 **over** | 2,934 **over** | 2,097 | 1,376 | 41 | 392 |
| cash flow (180 days) | 1,500 | 4,251 | 2,648 | 6,146 **over** | 4,557 **over** | 1,703 | 1,438 | 41 | 392 |
| cash flow assumptions | 700 | 18.2 | 26.3 | 19.6 | 30.8 | 6.6 | 12.5 | 7 | 12 |
| what-if (one lever) | 1,500 | 1,117 | 161 | 1,163 | 288 | 461 | 128 | 25 | 33 |
| what-if (three levers) | 1,500 | 1,041 | 344 | 1,463 | 428 | 462 | 137 | 25 | 33 |
| what-if levers | 500 | 24.2 | 15.3 | 28.3 | 19.8 | 9.3 | 8.3 | 6 | 7 |
| subscriptions: movement | 1,500 | 1,541 | 250 | 2,032 **over** | 337 | 573 | 96.3 | 17 | 17 |
| subscriptions: series | 1,500 | 1,030 | 245 | 1,321 | 264 | 366 | 61.9 | 16 | 16 |
| subscriptions: cohorts | 1,500 | 155 | 123 | 183 | 181 | 66.6 | 39.6 | 17 | 18 |
| subscriptions: renewals | 1,000 | 3,440 | 281 | 3,509 **over** | 289 | 989 | 137 | 24 | 24 |
| subscriptions: coverage | 500 | 24.1 | 22.6 | 28.2 | 23.7 | 9.6 | 10.8 | 13 | 14 |
| ledger: entry lines | 1,500 | 311 | 81.4 | 313 | 83.8 | 85.6 | 36.2 | 10 | 11 |
| ledger: entry lines p40 | 1,500 | 236 | 74.5 | 277 | 81.7 | 89.7 | 37.4 | 10 | 11 |
| data quality | 2,000 | 32.1 | 21.8 | 36.4 | 25.3 | 13.6 | 12.4 | 9 | 12 |
| dashboard builder (catalogue) | 500 | 13.1 | 16.8 | 25.9 | 17.2 | 6.0 | 6.7 | 6 | 7 |
| dashboard builder (list) | 500 | 23.4 | 21.4 | 32.6 | 28.2 | 8.9 | 9.3 | 11 | 12 |
| ai: capabilities | 500 | 24.3 | 21.4 | 27.9 | 28.7 | 7.8 | 10.3 | 7 | 8 |
| ai: status | 500 | 22.9 | 16.7 | 39.4 | 19.9 | 9.9 | 9.2 | 11 | 12 |
| purchase orders | 700 | 34.9 | 26.6 | 40.8 | 49.2 | 13.8 | 13.9 | 8 | 9 |
| purchase orders (p40) | 700 | 33.5 | 28.0 | 38.9 | 29.9 | 14.0 | 13.9 | 8 | 9 |
| suppliers | 700 | 626 | 363 | 708 **over** | 412 | 226 | 146 | 15 | 15 |
| customer segments | 1,000 | 1,696 | 1,315 | 2,133 **over** | 1,447 **over** | 576 | 512 | 13 | 15 |
| customer payment behaviour | 1,000 | 226 | 205 | 314 | 216 | 86.5 | 82.2 | 9 | 10 |
| customer profile | 1,000 | 638 | 287 | 838 | 356 | 274 | 120 | 37 | 37 |
| invoice drilldown | 700 | 65.8 | 62.7 | 71.6 | 90.9 | 23.1 | 27.8 | 24 | 25 |
| order drilldown | 700 | 32.4 | 41.7 | 45.3 | 55.9 | 12.7 | 16.7 | 16 | 17 |
| product profile | 1,000 | 77.9 | 106 | 91.0 | 157 | 45.1 | 47.1 | 42 | 43 |
| supplier profile | 1,000 | 467 | 176 | 665 | 208 | 199 | 60.0 | 37 | 38 |
| purchase order drilldown | 700 | 23.9 | 31.7 | 31.5 | 38.7 | 12.9 | 15.7 | 16 | 17 |
| dashboard builder (render) | 1,500 | 3,460 | 2,806 | 3,814 **over** | 3,119 **over** | 1,138 | 1,125 | 40 | 42 |
| scope: one company | 500 | 32.9 | 23.8 | 35.0 | 29.0 | 10.9 | 8.5 | 9 | 8 |
| scope: other connection | 500 | 23.2 | 31.4 | 23.6 | 68.5 | 10.1 | 11.5 | 9 | 8 |
| scope: both connections | 500 | 22.8 | 22.7 | 34.5 | 26.2 | 8.6 | 8.8 | 9 | 8 |
| scope: every company | 500 | 19.8 | 23.0 | 26.4 | 28.1 | 8.7 | 8.1 | 9 | 8 |
| scope: every company (query) | 1,000 | 595 | 580 | 711 | 625 | 254 | 258 | 13 | 14 |
| scope: every company (ledger) | 1,500 | 166 | 96.3 | 189 | 105 | 81.1 | 37.3 | 10 | 11 |
<!-- /measured -->

### The pages that keep their answer, with nothing kept

These keep their answer for some minutes. This is what the reader waits for who comes when it has run out:
three requests, and before each everything kept is thrown away. No budget was ever set for that.

<!-- measured: kept -->
| Case | p50 before | now | p95 before | now | Work before | now | Statements before | now |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| dashboard (month) | 4,164 | 881 | 4,371 | 891 | 1,961 | 400 | 61 | 94 |
| dashboard (year) | 5,980 | 2,574 | 6,013 | 2,658 | 2,950 | 1,033 | 61 | 94 |
| dashboard (all) | 10,120 | 6,031 | 10,385 | 6,273 | 5,138 | 2,414 | 61 | 94 |
| sales (year) | 7,567 | 7,188 | 7,762 | 7,794 | 3,805 | 2,997 | 39 | 61 |
| finance (year) | 6,247 | 2,602 | 6,500 | 2,809 | 2,527 | 1,089 | 46 | 69 |
| inventory | 1,110 | 545 | 1,141 | 568 | 388 | 189 | 31 | 45 |
| report: financial summary | 6,809 | 2,109 | 7,210 | 2,688 | 2,494 | 947 | 46 | 69 |
| insights | 15,604 | 11,504 | 18,137 | 11,725 | 6,626 | 5,974 | 241 | 1,379 |
| data quality | 3,493 | 3,922 | 3,729 | 4,857 | 1,315 | 1,952 | 126 | 920 |
<!-- /measured -->

The dashboards, finance and the financial summary do less than half the work they did in `main`, because
money that moved between two companies is found another way (section 7). Insights and data quality ask six and
seven times as many statements: since this release they look through the legal centre as well, once for each
of its companies. Insights do less work than before all the same. Data quality does half as much again, and
is the one page of these a reader waits longer for.

## 5. What moved against `main`

<!-- measured: moved -->
91 cases were measured on both. The middle one takes 0.81 times as long as it did, and 0.92 times the work.

- Inside its budget before and over it now: global search: "SKU-000" (146 ms, then 541); panel: customer ranking (959 ms, then 1,123).
- Over its budget before and inside it now: query: revenue by month (1,013 ms, then 693); query: revenue by customer (1,020 ms, then 831); query: margin by brand (1,177 ms, then 760); report: sales by customer (1,904 ms, then 894); report: sales by customer p20 (1,735 ms, then 1,067); abc: revenue by customer (1,391 ms, then 909); subscriptions: movement (2,032 ms, then 337); subscriptions: renewals (3,509 ms, then 289); suppliers (708 ms, then 412).
- Over a third more work, and over 50 ms of it: report: receivables ageing (89.5 ms, then 142); global search: "marina" (63.9 ms, then 118); global search: "SKU-000" (58.3 ms, then 250); abc: margin by product (799 ms, then 1,066).
- Over a quarter less work, and over 50 ms of it: report: sales by customer (623 ms, then 424); customer search: "crescent hosp" (361 ms, then 217); abc: revenue by product (1,208 ms, then 801); cash flow (30 days) (2,042 ms, then 1,428); cash flow (90 days) (2,097 ms, then 1,376); what-if (one lever) (461 ms, then 128); what-if (three levers) (462 ms, then 137); subscriptions: movement (573 ms, then 96.3); subscriptions: series (366 ms, then 61.9); subscriptions: renewals (989 ms, then 137); ledger: entry lines p40 (89.7 ms, then 37.4); suppliers (226 ms, then 146); customer profile (274 ms, then 120); supplier profile (199 ms, then 60.0).
<!-- /measured -->

What of this is the release and what is the machine was asked once more, both releases in turn and three
times over. The ranking of customers, the margin by product and the receivables ageing do the same work in
both (1.03, 1.02 and 0.98 times). **The two global searches do more, and that is this release:** they look
through the legal centre as well. The cash flow asks for more too. On this set it does less work than in
`main` all the same, at V3's size a quarter more (section 8).

## 6. The business pages while every company is worked out again

<!-- measured: beside -->
28 evaluations of 28 legal entities came to their end while the pages were asked, 0 failed, by 2 workers at the priority production gives them. They were at work for 100% of that time.

| Case | Budget, ms | p50 alone | p50 beside | p95 alone | p95 beside | |
|---|---:|---:|---:|---:|---:|---|
| dashboard (year) | 500 | 19.3 | 42.1 | 30.1 | 61.3 |  |
| sales (year) | 500 | 18.4 | 35.3 | 21.3 | 61.8 |  |
| finance (year) | 500 | 25.3 | 43.1 | 34.8 | 52.1 |  |
| query: revenue by month | 1,000 | 589 | 822 | 751 | 1,312 | over its target only beside the evaluation |
| query: product × month | 1,000 | 306 | 452 | 336 | 499 | 48% slower |
| report: invoices | 1,500 | 78.7 | 72.1 | 83.1 | 80.5 |  |
| report: financial summary | 1,500 | 38.7 | 33.7 | 39.9 | 45.5 |  |
| customers (page 1) | 500 | 1,456 | 1,272 | 1,660 | 2,072 |  |
| global search: "marina" | 500 | 347 | 283 | 367 | 316 |  |
| orders (page 100) | 700 | 42.3 | 51.9 | 44.8 | 80.3 |  |
| invoices (overdue) | 700 | 60.5 | 84.8 | 72.0 | 118 |  |
| cash flow (30 days) | 1,500 | 3,208 | 4,187 | 4,360 | 4,420 |  |
| ledger: entry lines | 1,500 | 82.1 | 80.6 | 90.7 | 83.3 |  |
| ledger: entry lines p40 | 1,500 | 76.9 | 85.8 | 94.2 | 119 |  |
| scope: every company | 500 | 18.9 | 12.9 | 23.7 | 16.2 |  |
| scope: every company (query) | 1,000 | 620 | 659 | 828 | 688 | its two passes alone differ |
| scope: every company (ledger) | 1,500 | 88.3 | 75.1 | 95.6 | 77.2 |  |

2 of 17 cases were slowed: query: revenue by month, query: product × month.
<!-- /measured -->

This is the question whether somebody looking at sales notices that the law of every company is being
worked out. The workers run at the priority that production gives them. A page counts as slowed where its
slowest request took over a quarter and over 50 ms more than in the slower of its two passes alone, or
where it met its budget alone and no longer does. Where the two passes alone differ by as much, the line
says so and compares nothing.

**What this table cannot say:** the workers had no free processor here, because others used all four. What
they took they took from the pages. On a machine that has one to spare the two named above may not be
slowed at all, and only the large run on a machine of its own answers that. Both had room: `product × month`
stayed at half its budget, and the revenue by month, inside its budget alone, went over it by a third.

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
| Who may decide, whose companies one may open and which credits stand, read once for a view: statements of the control tower | 2,107 | 1,553 | the small set |
| The same for what waits for a decision, and its work | 529, 1.1 s | 209, 0.5 s | the small set |
| Statements of a package of evidence | 2,400 | 120 | the small set |
| Statements of a page of 100 register entries | 125 | 26 | the small set |

The answers were compared before and after each of these and are the same. For what is read once for a page
that was done for every address there is: they differ in ages, in the number of a session and in the trail of
having been read, and in nothing else. The figures are those of the day of each change. What the others built
since asks for more, and what stands in section 3 is what counts.

## 8. V3 at its full size

V3 was measured on two Odoo accounts, four companies and 7.87 million rows. **29 of its 90 cases were over
their budget there**, and [`docs/v3/PERFORMANCE_RESULTS.md`](../v3/PERFORMANCE_RESULTS.md) §7 names each
with its reason. The small run above does not take that back. On a twentieth of the trade most of those
cases are inside their budget, and that is what less trade does, not this release.

A database of that size was made here: 300,000 invoices with 1.5 million lines, 1.58 million ledger lines
and 28 legal entities. It was asked while others used the same machine, with 18 to 33 processes at its four
processors and three requests a case. **That is a look and no measurement.** The times are those of a busy
machine and are left out. The work is compared, and it stands here because of what it showed.

**Nothing broke.** All 417 addresses the platform had on that day answered.

**The business pages, at `906a9d86`: the work alone of 30 of 91 cases is over the budget.** Twenty-five of
them are among the twenty-nine of V3:

| Case | Budget, ms | Work | Of V3's 29 |
|---|---:|---:|---|
| customers (by balance) | 500 | 3,805 | yes |
| panel: product ranking | 1,000 | 5,720 | yes |
| cash flow (90 days) | 1,500 | 7,567 | yes |
| cash flow (30 days) | 1,500 | 7,441 | yes |
| cash flow (180 days) | 1,500 | 7,336 | yes |
| customers (page 40) | 500 | 2,438 | yes |
| customers (page 1) | 500 | 2,409 | yes |
| query: revenue by product | 1,000 | 3,967 | yes |
| report: sales by product | 1,500 | 5,663 | yes |
| dashboard builder (render) | 1,500 | 5,431 | yes |
| query: all history by month | 1,000 | 3,546 | yes |
| abc: revenue by product | 1,000 | 3,438 | yes |
| customer segments | 1,000 | 3,224 | yes |
| abc: margin by product | 1,000 | 3,173 | yes |
| panel: customer ranking | 1,000 | 2,689 | yes |
| customer search: "crescent hosp" | 500 | 1,244 | no |
| customer search: "marina" | 500 | 1,229 | no |
| query: revenue by customer | 1,000 | 2,389 | yes |
| abc: revenue by customer | 1,000 | 2,240 | no |
| query: margin by brand | 1,000 | 2,165 | yes |
| report: sales by customer | 1,500 | 3,072 | yes |
| report: sales by customer p20 | 1,500 | 3,054 | yes |
| query: YoY by month | 1,000 | 1,983 | yes |
| scope: every company (query) | 1,000 | 1,801 | yes |
| panel: revenue over time | 1,000 | 1,587 | yes |
| query: revenue by month | 1,000 | 1,537 | yes |
| statistics (catalogue) | 1,000 | 1,456 | yes |
| report: sales over time | 1,500 | 1,848 | no |
| forecast (revenue) | 1,000 | 1,082 | no |
| subscriptions: renewals | 1,000 | 1,044 | yes |

Of the four others of V3 the work is inside the budget: `query: product × month` 862 of 1,000,
`report: receivables ageing` 1,258 of 1,500, `customer profile` 691 of 1,000, `scope: every company (ledger)`
440 of 1,500. Whether a reader waits longer than that, only a quiet machine says: by the clock 43 of the 91
were over here.

**Is it this release or the machine?** The five new ones, the case V3 watched and seven others were asked of
both releases in turn, twice, this one at `697750dc`:

| Case | Budget, ms | Work in `main` | now | Statements in `main` | now |
|---|---:|---:|---:|---:|---:|
| customer search: "marina" | 500 | 1,320 | 1,291 | 18 | 21 |
| customer search: "crescent hosp" | 500 | 1,669 | 1,330 | 18 | 19 |
| abc: revenue by customer | 1,000 | 2,523 | 2,169 | 13 | 16 |
| report: sales over time | 1,500 | 2,226 | 2,023 | 18 | 19 |
| forecast (revenue) | 1,000 | 1,291 | 1,138 | 12 | 13 |
| query: product × month | 1,000 | 1,062 | 893 | 13 | 16 |
| query: revenue by product | 1,000 | 4,315 | 4,375 | 15 | 18 |
| customers (page 1) | 500 | 2,842 | 2,581 | 17 | 20 |
| customers (by balance) | 500 | 4,290 | 4,292 | 17 | 20 |
| panel: product ranking | 1,000 | 6,477 | 6,411 | 15 | 20 |
| customer segments | 1,000 | 3,802 | 3,706 | 13 | 16 |
| subscriptions: renewals | 1,000 | 1,939 | 1,088 | 24 | 25 |
| **cash flow (30 days)** | 1,500 | 6,656 | **8,329** | 41 | 416 |

- The five new ones work no longer than in `main`. V3 had them inside their budget on another machine.
- **The cash flow works a quarter longer than in `main`.** It is the one page of these that this release made
  slower, and the reason stands in section 2.
- `query: product × month` is the case V3 watched, at 1,021 ms against 1,000. It has not become slower. It is
  asked of one Odoo account: over both it has 23,348 groups, more than the 20,000 one answer holds, and both
  releases refuse that in a sentence.
- The dashboards and the insights over both accounts found no end in `main` at this size: a statement had run
  for thirteen minutes when it was ended by hand. Here the dashboard needed about nine seconds, once, and
  then answers from what it kept.

**The legal centre, at `ca4666b3`: 11 of the 35 cases asked are over their budget, five of them by the work
alone.**

| Case | Budget, ms | p50 | p95 | Work |
|---|---:|---:|---:|---:|
| control tower | 2,000 | 14,020 | 17,659 | 6,069 |
| morning summary | 2,000 | 11,455 | 12,240 | 5,529 |
| products to see to first | 1,500 | 7,314 | 7,383 | 4,352 |
| tax and books side by side (first account) | 1,500 | 4,823 | 5,080 | 2,751 |
| tax and books side by side (second account) | 1,500 | 4,990 | 5,483 | 2,693 |
| tax for a year (first account) | 1,500 | 1,864 | 1,868 | 906 |
| tax for a year (second account) | 1,500 | 2,122 | 2,172 | 853 |
| calendar | 1,000 | 1,269 | 1,320 | 746 |
| a company from every side (first account) | 1,000 | 1,387 | 1,494 | 569 |
| a company from every side (second account) | 1,000 | 1,064 | 1,083 | 534 |
| package of evidence | 10,000 | 14,151 | 14,619 | 2,734 |

The first five add up a year of invoices for every company that trades, and all but the third its ledger as
well. That is why they work two to six times as long as on the small set. Three cases (the products with a
file, and what the audit of the books found in either account) were not asked at this size: this database was
filled before the loader wrote them.

## 9. How to measure it again

```bash
bash tools/bench/all.sh                                   # small, a quarter of an hour, twice that on a busy machine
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
