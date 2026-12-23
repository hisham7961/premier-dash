# Performance results

How fast this release answers. The legal centre is held against a budget of its own for each case. The
business pages are held against the budgets they have had since V2, and against the release before (V3, at
`d61d8c7`) on the same data and the same machine, so that a page this release made slower is seen by name.

**This is the full run**: the size V3 was measured at, 300,000 invoices with 1.5 million lines and 1.58
million ledger lines in two Odoo accounts, with 28 companies of the legal centre beside them, on a machine
that did nothing else. In short:

- **No page that was inside its budget in the release before is over it now.** Four that were over it are
  inside.
- Seven requests found no end in the release before at this size: the dashboard for a month, for a year, for
  all time, for both accounts and for every company, finance, and the financial summary. All seven answer
  now.
- 28 of the 91 business cases are over their budget. The release before is over it in the same 28.
- 10 of the 38 cases of the legal centre are over theirs: those that stand over every company at once, add
  up a year of the books, or write whole registers into a file.
- While every company is worked out again, 2 of 17 pages have a slowest request that is a quarter slower.
  Neither leaves its budget because of it.

A twentieth of that trade leaves 2 cases of the legal centre and 3 business pages over their budget
(section 8). Which of the two is nearer to a business, only its own data says, and section 9 has the way.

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
| This release at | `40431ae2` |
| The machine | 4 processors, 16 GB of memory, PostgreSQL 16.16 with 128MB of shared buffers, PHP 8.3.6 |
| How busy it was | 1 to 2 processes at a time wanted a processor |
| What the database held | 2 Odoo accounts, 4 companies in Odoo, 300,000 invoices, 1,500,000 invoice lines, 240,000 orders, 1,582,096 ledger lines, 32 legal entities, 2,400 duties, 3,040 papers, 24,160 entries in the registers, 4,480 pieces of evidence |
| Requests for each case | 15 for the legal centre, 15 for the business pages, 15 for the release before, 3 for the pages with nothing kept, 15 for each pass beside the evaluation |
<!-- /measured -->

One request goes before the counted ones. What some business pages keep for a few minutes therefore comes
from there, and the dashboards show it most: they answer in some milliseconds here. What the reader waits
for who comes when it has run out stands in section 4 in a table of its own. The legal centre keeps no
answer from one request to the next, so its figures are what every reader waits for.

## 2. Over their budget, each by name

<!-- measured: over -->
**The legal centre: 10 of 38 cases.**

| Case | Budget, ms | p50 | p95 | Times its budget | Work |
|---|---:|---:|---:|---:|---:|
| legal: calendar | 1,000 | 4,470 | 4,685 | 4.7 | 4,369 |
| legal: control tower | 2,000 | 7,872 | 8,293 | 4.1 | 7,254 |
| legal: morning summary | 2,000 | 7,607 | 7,863 | 3.9 | 7,015 |
| legal: what waits for a decision | 1,000 | 3,399 | 3,528 | 3.5 | 3,264 |
| legal: products to see to first | 1,500 | 4,928 | 5,022 | 3.3 | 4,822 |
| legal: registers as a file (xlsx) | 5,000 | 13,758 | 14,185 | 2.8 | 13,273 |
| legal: package of evidence | 10,000 | 25,484 | 26,308 | 2.6 | 17,901 |
| legal: registers as a file (csv) | 5,000 | 11,420 | 11,900 | 2.4 | 11,068 |
| legal: tax and books side by side (first account) | 1,500 | 2,447 | 2,542 | 1.7 | 2,285 |
| legal: tax and books side by side (second account) | 1,500 | 2,415 | 2,536 | 1.7 | 2,282 |

For 10 of these the work alone takes longer than the budget, so a machine nobody else uses would not bring them inside it: legal: control tower, legal: morning summary, legal: calendar, legal: what waits for a decision, legal: products to see to first, legal: tax and books side by side (first account), legal: tax and books side by side (second account), legal: registers as a file (csv), legal: registers as a file (xlsx), legal: package of evidence.

**The business pages: 28 of 91 cases.**

| Case | Budget, ms | p50 | p95 | Times its budget | Work |
|---|---:|---:|---:|---:|---:|
| customers (by balance) | 500 | 3,561 | 3,649 | 7.3 | 3,264 |
| panel: product ranking | 1,000 | 4,895 | 5,038 | 5.0 | 4,749 |
| customers (page 40) | 500 | 2,241 | 2,259 | 4.5 | 2,218 |
| customers (page 1) | 500 | 2,172 | 2,232 | 4.5 | 2,129 |
| cash flow (180 days) | 1,500 | 5,974 | 6,394 | 4.3 | 5,764 |
| cash flow (90 days) | 1,500 | 5,960 | 6,107 | 4.1 | 5,658 |
| cash flow (30 days) | 1,500 | 5,490 | 5,618 | 3.7 | 5,240 |
| report: sales by product | 1,500 | 5,297 | 5,378 | 3.6 | 5,150 |
| query: revenue by product | 1,000 | 3,402 | 3,504 | 3.5 | 3,277 |
| customer segments | 1,000 | 2,909 | 2,990 | 3.0 | 2,852 |
| query: all history by month | 1,000 | 2,930 | 2,979 | 3.0 | 2,860 |
| abc: margin by product | 1,000 | 2,779 | 2,938 | 2.9 | 2,650 |
| abc: revenue by product | 1,000 | 2,764 | 2,929 | 2.9 | 2,714 |
| dashboard builder (render) | 1,500 | 4,096 | 4,160 | 2.8 | 3,827 |
| panel: customer ranking | 1,000 | 2,217 | 2,307 | 2.3 | 2,065 |
| customer search: "crescent hosp" | 500 | 1,073 | 1,098 | 2.2 | 1,029 |
| query: revenue by customer | 1,000 | 2,004 | 2,131 | 2.1 | 1,895 |
| query: margin by brand | 1,000 | 1,998 | 2,091 | 2.1 | 1,920 |
| customer search: "marina" | 500 | 988 | 1,034 | 2.1 | 962 |
| report: sales by customer | 1,500 | 2,745 | 2,968 | 2.0 | 2,571 |
| report: sales by customer p20 | 1,500 | 2,624 | 2,737 | 1.8 | 2,450 |
| abc: revenue by customer | 1,000 | 1,604 | 1,714 | 1.7 | 1,514 |
| query: YoY by month | 1,000 | 1,342 | 1,404 | 1.4 | 1,274 |
| statistics (catalogue) | 1,000 | 1,312 | 1,340 | 1.3 | 1,240 |
| scope: every company (query) | 1,000 | 1,255 | 1,290 | 1.3 | 1,226 |
| query: revenue by month | 1,000 | 1,209 | 1,251 | 1.3 | 1,087 |
| panel: revenue over time | 1,000 | 1,142 | 1,234 | 1.2 | 1,054 |
| report: sales over time | 1,500 | 1,548 | 1,604 | 1.1 | 1,476 |

For 27 of these the work alone takes longer than the budget, so a machine nobody else uses would not bring them inside it: query: revenue by month, query: revenue by customer, query: revenue by product, query: margin by brand, query: YoY by month, query: all history by month, report: sales by customer, report: sales by customer p20, report: sales by product, customers (page 1), customers (page 40), customers (by balance), customer search: "marina", customer search: "crescent hosp", statistics (catalogue), panel: revenue over time, panel: customer ranking, panel: product ranking, abc: revenue by product, abc: revenue by customer, abc: margin by product, cash flow (30 days), cash flow (90 days), cash flow (180 days), customer segments, dashboard builder (render), scope: every company (query).
<!-- /measured -->

What each of them does, so that nobody has to guess. First the legal centre. No single statement is slow in
the first three: most of the time goes into putting the answer together.

- **Control tower and morning summary.** They stand over all 28 companies at once and work out the duties,
  taxes, limits, papers and money of each for the moment they are asked, some eighty statements for a
  company. A third of the time goes into what waits for a decision, a quarter into the taxes and a fifth
  into whether the books are ready for an audit. To be inside the budget with this many companies, what was
  worked out for a company has to be kept and thrown away when one of its records changes. That has not been
  built. It is no small change: a figure that is kept too long is a wrong one.
- **What waits for a decision.** Of each request it shows, the gate is asked on its own whether this reader
  may see its record and who may decide it.
- **Calendar.** It reads every entry of the registers with a day up to the end of what is shown, once for the
  days in view and once for those that were missed before. One company has 21,500 entries here.
- **Products to see to first.** Every product of both accounts is ranked by a year of its sales before the
  first page of the list can be shown.
- **Tax and books side by side.** A year of the company's invoices and of its ledger is added up and one is
  held against the other.
- **Registers as a file.** 22,360 entries, half a millisecond for each as CSV and a little more as a
  workbook. Some 8,000 entries fit into the budget.
- **Package of evidence.** It writes 40,000 rows into its files, and a browser prints its paper. What the
  browser works is counted in part.

The business pages, and each of these is over its budget in the release before too, on the same data:

- **Customers, the search among them and the segments, six cases.** The balance of every customer is worked
  out before one page can be sorted by it. V3 said the same (its §7.3).
- **Sales added up by product, customer, brand or month, nineteen cases** with the panels, the ABC lists, the
  statistics and the question over every company. Money is converted at the rate of each document's own day
  before it is added up. V3 said the same (its §7.1 and §7.2).
- **Cash flow, three periods.** The query over receivables and payables is the one V3 named. Since this
  release the taxes, fees and penalties of the legal centre stand in it with their days, worked out for each
  company and period: 357 statements where there were 41, and 5 to 11 percent more work.

None of these was taken out of the list, given a larger budget or measured on less than the others.

## 3. The legal centre

<!-- measured: legal -->
| Case | Budget, ms | p50 | p95 | Work | Statements |
|---|---:|---:|---:|---:|---:|
| control tower | 2,000 | 7,872 | 8,293 **over** | 7,254 | 2,207 |
| morning summary | 2,000 | 7,607 | 7,863 **over** | 7,015 | 2,056 |
| standing of every company | 1,000 | 108 | 115 | 97.1 | 124 |
| duties | 700 | 50.0 | 53.8 | 46.9 | 13 |
| duties (page 48) | 700 | 57.8 | 62.8 | 54.2 | 13 |
| which duties apply | 1,000 | 171 | 181 | 155 | 59 |
| calendar | 1,000 | 4,470 | 4,685 **over** | 4,369 | 350 |
| what waits for a decision | 1,000 | 3,399 | 3,528 **over** | 3,264 | 873 |
| tasks | 700 | 49.4 | 54.6 | 41.1 | 16 |
| letters | 700 | 85.7 | 100 | 80.6 | 27 |
| returns | 700 | 60.8 | 67.1 | 56.8 | 94 |
| companies side by side | 1,500 | 72.4 | 91.7 | 65.0 | 58 |
| products and their markets | 700 | 49.0 | 64.8 | 42.6 | 37 |
| products with a file | 700 | 92.6 | 107 | 83.0 | 52 |
| products to see to first | 1,500 | 4,928 | 5,022 **over** | 4,822 | 143 |
| search | 500 | 154 | 173 | 144 | 82 |
| papers | 700 | 67.6 | 70.7 | 61.7 | 33 |
| papers with a word | 700 | 108 | 116 | 103 | 33 |
| law, rules and papers on a question | 500 | 31.8 | 33.6 | 29.3 | 27 |
| evidence across companies | 1,500 | 643 | 653 | 610 | 30 |
| tax for a year (first account) | 1,500 | 801 | 820 | 718 | 70 |
| tax and books side by side (first account) | 1,500 | 2,447 | 2,542 **over** | 2,285 | 200 |
| trade by country (first account) | 1,500 | 546 | 574 | 526 | 32 |
| what the audit of the books found (first account) | 700 | 23.8 | 25.6 | 22.1 | 21 |
| a company from every side (first account) | 1,000 | 592 | 612 | 552 | 113 |
| a company through time (first account) | 700 | 14.2 | 15.8 | 12.9 | 19 |
| tax for a year (second account) | 1,500 | 921 | 944 | 856 | 70 |
| tax and books side by side (second account) | 1,500 | 2,415 | 2,536 **over** | 2,282 | 200 |
| trade by country (second account) | 1,500 | 629 | 638 | 599 | 38 |
| what the audit of the books found (second account) | 700 | 24.5 | 26.4 | 23.0 | 21 |
| a company from every side (second account) | 1,000 | 593 | 643 | 551 | 113 |
| a company through time (second account) | 700 | 14.3 | 16.1 | 12.8 | 19 |
| one duty and its evidence | 1,000 | 51.6 | 54.5 | 47.2 | 67 |
| one paper and its history | 1,000 | 24.2 | 27.4 | 20.3 | 28 |
| an old answer worked out again | 1,000 | 9.6 | 10.5 | 8.7 | 12 |
| registers as a file (csv) | 5,000 | 11,420 | 11,900 **over** | 11,068 | 201 |
| registers as a file (xlsx) | 5,000 | 13,758 | 14,185 **over** | 13,273 | 201 |
| package of evidence | 10,000 | 25,484 | 26,308 **over** | 17,901 | 263 |
<!-- /measured -->

## 4. The business pages, beside the release before on the same data

<!-- measured: business -->
| Case | Budget, ms | p50 before | now | p95 before | now | Work before | now | Statements before | now |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| dashboard (month) | 500 | no answer | 6.7 | no answer | 9.8 |  | 6.0 |  | 8 |
| dashboard (year) | 500 | no answer | 7.2 | no answer | 8.8 |  | 6.3 |  | 8 |
| dashboard (all) | 500 | no answer | 6.6 | no answer | 9.6 |  | 5.6 |  | 8 |
| sales (year) | 500 | 7.2 | 7.2 | 10.5 | 9.8 | 6.7 | 6.1 | 9 | 8 |
| finance (year) | 500 | no answer | 6.4 | no answer | 9.4 |  | 5.7 |  | 8 |
| inventory | 500 | 9.7 | 7.1 | 13.0 | 9.4 | 7.4 | 5.6 | 9 | 8 |
| query: revenue by month | 1,000 | 1,213 | 1,209 | 1,227 **over** | 1,251 **over** | 1,120 | 1,087 | 16 | 17 |
| query: revenue by customer | 1,000 | 1,990 | 2,004 | 2,075 **over** | 2,131 **over** | 1,910 | 1,895 | 15 | 17 |
| query: revenue by product | 1,000 | 3,296 | 3,402 | 3,392 **over** | 3,504 **over** | 3,216 | 3,277 | 15 | 17 |
| query: margin by brand | 1,000 | 1,995 | 1,998 | 2,026 **over** | 2,091 **over** | 1,892 | 1,920 | 15 | 16 |
| query: product × month | 1,000 | 769 | 800 | 812 | 826 | 755 | 776 | 13 | 14 |
| query: YoY by month | 1,000 | 1,297 | 1,342 | 1,372 **over** | 1,404 **over** | 1,197 | 1,274 | 19 | 21 |
| query: all history by month | 1,000 | 2,890 | 2,930 | 2,990 **over** | 2,979 **over** | 2,818 | 2,860 | 16 | 18 |
| report: sales over time | 1,500 | 1,489 | 1,548 | 1,515 **over** | 1,604 **over** | 1,409 | 1,476 | 18 | 17 |
| report: sales by customer | 1,500 | 2,705 | 2,745 | 2,792 **over** | 2,968 **over** | 2,542 | 2,571 | 17 | 17 |
| report: sales by customer p20 | 1,500 | 2,625 | 2,624 | 2,690 **over** | 2,737 **over** | 2,504 | 2,450 | 17 | 17 |
| report: sales by product | 1,500 | 5,306 | 5,297 | 5,382 **over** | 5,378 **over** | 5,149 | 5,150 | 17 | 18 |
| report: invoices | 1,500 | 73.7 | 73.0 | 76.7 | 77.2 | 66.5 | 66.5 | 11 | 9 |
| report: receivables ageing | 1,500 | 1,288 | 1,267 | 1,309 | 1,290 | 1,272 | 1,225 | 12 | 10 |
| report: financial summary | 1,500 | no answer | 8.6 | no answer | 10.8 |  | 7.7 |  | 8 |
| report: tax summary | 1,500 | 560 | 1,114 | 586 | 1,134 | 521 | 1,067 | 17 | 16 |
| report: tax by rate | 1,500 | 654 | 1,158 | 751 | 1,205 | 614 | 1,109 | 17 | 17 |
| report: inventory balances | 1,500 | 94.8 | 99.2 | 105 | 109 | 87.6 | 90.8 | 12 | 10 |
| customers (page 1) | 500 | 2,272 | 2,172 | 2,333 **over** | 2,232 **over** | 2,230 | 2,129 | 17 | 19 |
| customers (page 40) | 500 | 2,235 | 2,241 | 2,352 **over** | 2,259 **over** | 2,185 | 2,218 | 17 | 19 |
| customers (by balance) | 500 | 3,576 | 3,561 | 3,633 **over** | 3,649 **over** | 3,496 | 3,264 | 17 | 19 |
| customer search: "marina" | 500 | 1,081 | 988 | 1,116 **over** | 1,034 **over** | 1,050 | 962 | 18 | 19 |
| customer search: "crescent hosp" | 500 | 1,136 | 1,073 | 1,156 **over** | 1,098 **over** | 1,104 | 1,029 | 18 | 19 |
| customer search: no match | 500 | 9.2 | 9.3 | 10.4 | 10.3 | 8.2 | 7.8 | 8 | 9 |
| global search: "marina" | 500 | 238 | 391 | 243 | 411 | 229 | 370 | 19 | 74 |
| global search: "SKU-000" | 500 | 35.1 | 224 | 37.1 | 232 | 32.0 | 209 | 19 | 80 |
| orders | 700 | 68.2 | 63.4 | 70.0 | 65.7 | 60.8 | 57.4 | 8 | 9 |
| orders (page 100) | 700 | 71.0 | 67.4 | 75.2 | 69.4 | 63.5 | 59.2 | 8 | 9 |
| invoices | 700 | 86.9 | 87.1 | 90.9 | 88.7 | 78.4 | 80.1 | 8 | 9 |
| invoices (overdue) | 700 | 97.5 | 98.9 | 100 | 103 | 89.8 | 89.7 | 8 | 9 |
| payments | 700 | 118 | 115 | 123 | 119 | 108 | 105 | 9 | 10 |
| products | 700 | 15.2 | 17.0 | 16.2 | 19.0 | 13.5 | 15.2 | 13 | 14 |
| stock balances | 700 | 78.9 | 78.1 | 83.3 | 84.5 | 71.2 | 70.7 | 9 | 10 |
| stock by item | 700 | 245 | 228 | 267 | 244 | 237 | 213 | 11 | 12 |
| statistics (catalogue) | 1,000 | 1,405 | 1,312 | 1,424 **over** | 1,340 **over** | 1,328 | 1,240 | 21 | 23 |
| panel: revenue over time | 1,000 | 1,196 | 1,142 | 1,219 **over** | 1,234 **over** | 1,138 | 1,054 | 16 | 17 |
| panel: customer ranking | 1,000 | 2,288 | 2,217 | 2,382 **over** | 2,307 **over** | 2,194 | 2,065 | 15 | 17 |
| panel: product ranking | 1,000 | 5,076 | 4,895 | 5,295 **over** | 5,038 **over** | 4,962 | 4,749 | 15 | 18 |
| panel: outstanding position | 1,000 | 190 | 182 | 197 | 195 | 184 | 180 | 10 | 11 |
| panel: collection trend | 1,000 | 297 | 290 | 308 | 310 | 288 | 281 | 15 | 16 |
| insights | 1,000 | 9.8 | 9.7 | 13.5 | 12.8 | 8.7 | 8.9 | 11 | 12 |
| forecast (revenue) | 1,000 | 981 | 881 | 1,026 **over** | 918 | 940 | 849 | 12 | 13 |
| abc: revenue by product | 1,000 | 2,933 | 2,764 | 3,007 **over** | 2,929 **over** | 2,861 | 2,714 | 13 | 15 |
| abc: revenue by customer | 1,000 | 1,729 | 1,604 | 1,752 **over** | 1,714 **over** | 1,654 | 1,514 | 13 | 15 |
| abc: margin by product | 1,000 | 2,968 | 2,779 | 3,027 **over** | 2,938 **over** | 2,866 | 2,650 | 15 | 17 |
| reorder | 1,500 | 554 | 537 | 570 | 550 | 546 | 518 | 25 | 31 |
| reorder (by supplier) | 1,500 | 547 | 533 | 564 | 556 | 525 | 499 | 25 | 31 |
| reorder (actionable only) | 1,500 | 512 | 484 | 530 | 510 | 498 | 464 | 25 | 30 |
| reorder decisions | 700 | 6.9 | 7.1 | 8.5 | 7.4 | 6.5 | 6.5 | 7 | 8 |
| cash flow (30 days) | 1,500 | 5,186 | 5,490 | 5,295 **over** | 5,618 **over** | 5,014 | 5,240 | 41 | 357 |
| cash flow (90 days) | 1,500 | 5,353 | 5,960 | 5,469 **over** | 6,107 **over** | 5,135 | 5,658 | 41 | 361 |
| cash flow (180 days) | 1,500 | 5,310 | 5,974 | 5,486 **over** | 6,394 **over** | 5,184 | 5,764 | 41 | 361 |
| cash flow assumptions | 700 | 7.4 | 10.5 | 9.4 | 12.7 | 6.3 | 9.7 | 7 | 11 |
| what-if (one lever) | 1,500 | 832 | 505 | 858 | 530 | 822 | 492 | 25 | 33 |
| what-if (three levers) | 1,500 | 859 | 492 | 953 | 527 | 813 | 484 | 25 | 34 |
| what-if levers | 500 | 7.4 | 7.1 | 10.0 | 7.7 | 6.4 | 6.6 | 6 | 7 |
| subscriptions: movement | 1,500 | 1,560 | 1,186 | 1,679 **over** | 1,237 | 1,514 | 1,144 | 17 | 18 |
| subscriptions: series | 1,500 | 872 | 588 | 920 | 613 | 869 | 581 | 16 | 17 |
| subscriptions: cohorts | 1,500 | 461 | 464 | 492 | 496 | 446 | 449 | 17 | 18 |
| subscriptions: renewals | 1,000 | 1,727 | 961 | 1,796 **over** | 992 | 1,667 | 933 | 24 | 25 |
| subscriptions: coverage | 500 | 9.8 | 11.2 | 12.9 | 13.8 | 8.9 | 9.0 | 13 | 14 |
| ledger: entry lines | 1,500 | 1,301 | 394 | 1,320 | 401 | 1,276 | 386 | 11 | 12 |
| ledger: entry lines p40 | 1,500 | 1,316 | 400 | 1,369 | 404 | 1,288 | 386 | 11 | 11 |
| data quality | 2,000 | 8.2 | 12.9 | 9.2 | 17.3 | 7.6 | 11.9 | 9 | 16 |
| dashboard builder (catalogue) | 500 | 5.9 | 6.5 | 6.7 | 7.1 | 5.4 | 6.0 | 6 | 7 |
| dashboard builder (list) | 500 | 8.6 | 8.9 | 9.7 | 10.9 | 7.9 | 8.2 | 11 | 11 |
| ai: capabilities | 500 | 7.3 | 10.1 | 7.7 | 11.9 | 6.7 | 9.3 | 7 | 8 |
| ai: status | 500 | 9.2 | 9.8 | 9.9 | 10.8 | 7.9 | 9.1 | 11 | 12 |
| purchase orders | 700 | 48.7 | 47.3 | 51.5 | 49.4 | 43.4 | 43.1 | 8 | 9 |
| purchase orders (p40) | 700 | 51.1 | 49.8 | 54.3 | 52.8 | 45.6 | 45.9 | 8 | 9 |
| suppliers | 700 | 373 | 342 | 450 | 350 | 361 | 336 | 14 | 15 |
| customer segments | 1,000 | 3,040 | 2,909 | 3,144 **over** | 2,990 **over** | 3,024 | 2,852 | 13 | 15 |
| customer payment behaviour | 1,000 | 592 | 535 | 622 | 552 | 573 | 511 | 10 | 11 |
| customer profile | 1,000 | 913 | 616 | 1,004 **over** | 673 | 812 | 564 | 42 | 42 |
| invoice drilldown | 700 | 54.0 | 47.0 | 60.4 | 57.0 | 45.7 | 40.4 | 24 | 24 |
| order drilldown | 700 | 14.7 | 12.0 | 17.1 | 13.6 | 12.5 | 10.7 | 16 | 16 |
| product profile | 1,000 | 89.7 | 66.5 | 107 | 70.8 | 72.1 | 61.2 | 51 | 50 |
| supplier profile | 1,000 | 206 | 52.7 | 287 | 55.5 | 186 | 45.8 | 37 | 37 |
| purchase order drilldown | 700 | 13.7 | 11.9 | 16.5 | 13.1 | 11.9 | 10.6 | 16 | 16 |
| dashboard builder (render) | 1,500 | 4,416 | 4,096 | 4,548 **over** | 4,160 **over** | 4,169 | 3,827 | 40 | 43 |
| scope: one company | 500 | 9.6 | 8.6 | 13.7 | 12.9 | 8.4 | 7.5 | 9 | 8 |
| scope: other connection | 500 | 9.5 | 8.5 | 16.4 | 12.9 | 8.3 | 7.5 | 9 | 8 |
| scope: both connections | 500 | no answer | 8.3 | no answer | 12.9 |  | 7.2 |  | 8 |
| scope: every company | 500 | no answer | 8.7 | no answer | 12.4 |  | 8.0 |  | 8 |
| scope: every company (query) | 1,000 | 1,300 | 1,255 | 1,350 **over** | 1,290 **over** | 1,271 | 1,226 | 13 | 14 |
| scope: every company (ledger) | 1,500 | 1,280 | 381 | 1,318 | 394 | 1,249 | 374 | 11 | 11 |
<!-- /measured -->

### The pages that keep their answer, with nothing kept

These keep their answer for some minutes. This is what the reader waits for who comes when it has run out:
three requests, and before each everything kept is thrown away. No budget was ever set for that.

<!-- measured: kept -->
| Case | p50 before | now | p95 before | now | Work before | now | Statements before | now |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| dashboard (month) | no answer | 1,394 | no answer | 1,405 |  | 1,368 |  | 94 |
| dashboard (year) | no answer | 3,404 | no answer | 3,423 |  | 3,308 |  | 94 |
| dashboard (all) | no answer | 6,080 | no answer | 6,117 |  | 5,934 |  | 94 |
| sales (year) | 28,083 | 19,815 | 28,157 | 20,814 | 27,617 | 19,239 | 39 | 61 |
| finance (year) | no answer | 5,151 | no answer | 5,171 |  | 5,044 |  | 69 |
| inventory | 760 | 555 | 782 | 557 | 757 | 539 | 31 | 44 |
| report: financial summary | no answer | 4,970 | no answer | 5,052 |  | 4,880 |  | 69 |
| insights | 146,240 | 32,226 | 146,437 | 34,477 | 144,999 | 29,530 | 235 | 585 |
| data quality | 11,511 | 16,147 | 11,656 | 16,269 | 10,642 | 15,047 | 126 | 1,250 |
<!-- /measured -->

The dashboards, finance and the financial summary found no end in the release before at this size: a
statement was ended after two minutes, each time. They answer in 1.4 to 6.1 seconds now, because money that
moved between two companies is found another way (section 7).

**Three of these pages are slow for whoever comes when nothing is kept.** Sales of a year take 20 seconds
(28 before) and the insights 32 (146 before). Data quality takes 16 where it took 12, and it is the one page
of these a reader waits longer for: since this release it looks through the legal centre as well, once for
each of its companies, with ten times as many statements. The insights do the same and are faster all the
same.

## 5. What moved against the release before

<!-- measured: moved -->
84 cases were measured on both. The middle one takes 0.97 times as long as it did, and 0.96 times the work.

- No answer from the release before, because a statement of it found no end: dashboard (month); dashboard (year); dashboard (all); finance (year); report: financial summary; scope: both connections; scope: every company.
- Inside its budget before and over it now: none.
- Over its budget before and inside it now: forecast (revenue) (1,026 ms, then 918); subscriptions: movement (1,679 ms, then 1,237); subscriptions: renewals (1,796 ms, then 992); customer profile (1,004 ms, then 673).
- Over a third more work, and over 50 ms of it: report: tax summary (521 ms, then 1,067); report: tax by rate (614 ms, then 1,109); global search: "marina" (229 ms, then 370); global search: "SKU-000" (32.0 ms, then 209).
- Over a quarter less work, and over 50 ms of it: what-if (one lever) (822 ms, then 492); what-if (three levers) (813 ms, then 484); subscriptions: series (869 ms, then 581); subscriptions: renewals (1,667 ms, then 933); ledger: entry lines (1,276 ms, then 386); ledger: entry lines p40 (1,288 ms, then 386); customer profile (812 ms, then 564); supplier profile (186 ms, then 45.8); scope: every company (ledger) (1,249 ms, then 374).
<!-- /measured -->

**What asks for more, and why.** Of a tax that is booked in several parts the base is counted once since this
release. To know that, the two tax reports ask of every line whether it is the first of its parts, which is
twice the work and stays inside their budget. The two global searches look through the legal centre as well
and stay inside theirs. The cash flow stands in section 2.

## 6. The business pages while every company is worked out again

<!-- measured: beside -->
476 evaluations of 28 legal entities came to their end while the pages were asked, 0 failed, by 2 workers at the priority production gives them. They were at work for 100% of that time.

| Case | Budget, ms | p50 alone | p50 beside | p95 alone | p95 beside | |
|---|---:|---:|---:|---:|---:|---|
| dashboard (year) | 500 | 7.5 | 7.6 | 9.7 | 16.2 |  |
| sales (year) | 500 | 7.6 | 6.9 | 10.4 | 10.7 |  |
| finance (year) | 500 | 7.9 | 7.4 | 9.7 | 11.2 |  |
| query: revenue by month | 1,000 | 1,218 | 1,245 | 1,260 | 1,632 | 30% slower |
| query: product × month | 1,000 | 760 | 750 | 797 | 888 |  |
| report: invoices | 1,500 | 76.4 | 77.6 | 82.4 | 88.5 |  |
| report: financial summary | 1,500 | 9.4 | 9.0 | 10.8 | 10.3 |  |
| customers (page 1) | 500 | 2,177 | 2,272 | 2,237 | 2,440 |  |
| global search: "marina" | 500 | 404 | 424 | 431 | 482 |  |
| orders (page 100) | 700 | 72.1 | 84.0 | 75.1 | 100 |  |
| invoices (overdue) | 700 | 97.7 | 109 | 107 | 140 |  |
| cash flow (30 days) | 1,500 | 6,295 | 7,224 | 6,470 | 7,564 |  |
| ledger: entry lines | 1,500 | 402 | 390 | 415 | 408 |  |
| ledger: entry lines p40 | 1,500 | 395 | 394 | 423 | 505 |  |
| scope: every company | 500 | 7.6 | 6.9 | 9.7 | 8.9 |  |
| scope: every company (query) | 1,000 | 1,281 | 1,248 | 1,310 | 1,460 |  |
| scope: every company (ledger) | 1,500 | 384 | 386 | 395 | 497 | 26% slower |

2 of 17 cases were slowed: query: revenue by month, scope: every company (ledger).
<!-- /measured -->

This is the question whether somebody looking at sales notices that the law of every company is being
worked out. The workers run at the priority that production gives them. A page counts as slowed where its
slowest request took over a quarter and over 50 ms more than in the slower of its two passes alone, or
where it met its budget alone and no longer does. Where the two passes alone differ by as much, the line
says so and compares nothing.

**Both that are named are slowed in their slowest request only.** The one in the middle takes as long as it
does alone (1,218 and 1,245 ms, 384 and 386 ms). The ledger of every company stays at a third of its budget,
and the revenue by month is over its own without the evaluation too. The cash flow, over its budget either
way, takes a sixth longer in every request. That is less than what counts as slowed here, and it is said
because it is steady.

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

## 8. Beside what V3 measured, and on a twentieth of the trade

V3 was measured at this size as well, and [`docs/v3/PERFORMANCE_RESULTS.md`](../v3/PERFORMANCE_RESULTS.md) §7
names 29 of its 90 cases as over their budget. Here it is 28 of 91:

- **Twenty-four are among V3's twenty-nine.**
- **Four are not:** the two searches among the customers, the ABC list of customers and sales over time. V3 was
  measured on another machine. On this one the release before is over its budget in all four too, at 1,116,
  1,156, 1,752 and 1,515 ms.
- **Five of V3's are inside their budget now:** the customer profile (673 of 1,000 ms), revenue of products by
  month (826 of 1,000), the ageing of receivables (1,290 of 1,500), the ledger of every company (394 of
  1,500) and the renewals of subscriptions (992 of 1,000).

Every address of the platform that only reads was asked once at this size, 433 of them, and none broke.

**On a twentieth of the trade** the same was measured on the same day, at the same commit and on the same
machine, with five requests a case: 15,000 invoices with 75,000 lines, 79,100 ledger lines, and the same 28
companies with 360 duties and 1,689 entries in their registers.

| | Over the budget | Which |
|---|---:|---|
| The legal centre | 2 of 38 | control tower (2,762 of 2,000 ms) and morning summary (2,532 of 2,000) |
| The business pages | 3 of 91 | customers by balance (619 of 500 ms), page 1 (537) and page 40 (528). The release before is over it in all three |
| Slowed beside the evaluation | 0 of 17 | 56 evaluations of 28 companies, none failed |

The business case in the middle takes 1.00 times as long there as in the release before, and 0.97 times at the
full size.

## 9. How to measure it again

```bash
bash tools/bench/all.sh                                   # small, a quarter of an hour, twice that on a busy machine
BEFORE=d61d8c7 PUBLISH=1 bash tools/bench/all.sh large    # the size of V3, two and a half hours, writes the tables above
```

It needs PostgreSQL 15 or later with an account that may create databases, PHP with what the platform
needs, git, python3, and about 10 GB of disk for the large run. It makes its own databases and drops them. It
asks no Odoo, empties no cache and touches no other database. Leave the machine alone while it runs. It
ends with 1 where a case failed or came back with less than there is. A case over its budget does not make
it fail: it is named in section 2, and reading that is the work.

The last two steps of the run above, the pages beside the evaluation and the release before with nothing
kept, were started one by one with the commands of that script, since a task on that machine is ended after
two hours. What failed in it is the release before, in the cases section 5 names.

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

Tried with a backup of the release before with invented records. A page of something the business does not have is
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
