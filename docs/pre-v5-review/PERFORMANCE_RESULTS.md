# How fast the stabilized platform answers

Section 17 of the owner's directive names nine slow answers and asks for their speed before and after, "using comparable benchmark fixtures", without a figure becoming older, wrong or somebody else's. This page is that comparison: V4, as it was merged (`fb44e9e6`), against the stabilized commit, on the same machine, one after the other, about the same records. The records are those V4 was measured on. None was left out.

How it is done again: `BEFORE=fb44e9e6 bash tools/bench/against.sh premier_bench_all` ([method](../../tools/bench/README.md)). V4 is asked about the database as V4 keeps it. A copy is then brought to the new tables by the new migrations, as an upgrade does, and asked the same.

`p50` is the request in the middle, `p95` the slowest seen, and a case is over its budget when the slowest is. `Work` is how long the processors were busy with a request. All in milliseconds. All records are invented; nothing was measured on the owner's data or against an Odoo.

<!-- measured: run -->
| | |
|---|---|
| Measured on | 2026-12-24 |
| This release at | `d43778c3` |
| The release before | `fb44e9e6`, asked about the same records in its own tables |
| The machine | 4 processors, 16 GB of memory, PostgreSQL 16.16 with 128MB of shared buffers, PHP 8.3.6 |
| How busy it was | 1 to 2 processes at a time wanted a processor |
| What the database held | 2 Odoo accounts, 4 companies in Odoo, 300,000 invoices, 1,500,000 invoice lines, 240,000 orders, 1,582,096 ledger lines, 32 legal entities, 2,400 duties, 3,040 papers, 24,160 entries in the registers, 4,480 pieces of evidence |
| Requests for each case | 5 for the legal centre, 5 for the business pages, 5 for the release before, 3 for the pages with nothing kept |
<!-- /measured -->

## 1. What the owner named

| What | V4, ms | Now, ms | Budget, ms | What was done |
|---|---:|---:|---|---|
| Legal control tower | 9,632 | 2,964 | 2,000 **over** | Taxes and readiness of a company are kept as long as nothing they rest on has changed. Statements from 2,206 to 877 |
| Morning briefing | 8,842 | 1,706 | 2,000 inside | It works out no year of books and nothing it does not show |
| Calendar | 4,584 | 1,758 | 1,000 **over** | Only bare rows are read; days, words and people for what is shown |
| Product prioritization | 5,134 | 2,735 | 1,500 **over** | The order by what sold in a year is kept until a record changes |
| Large evidence bundles: package | 26,918 | 169 until the reader is told; a worker writes it in 30,889 | 10,000 inside | A worker writes it, the reader goes on |
| Large evidence bundles: registers, csv | 13,083 | 278 until the reader is told; a worker writes it in 8,418 | 5,000 inside | A worker writes it, the reader goes on |
| Large evidence bundles: registers, xlsx | 16,037 | 244 until the reader is told; a worker writes it in 10,887 | 5,000 inside | A worker writes it, the reader goes on |
| Cash flow, 30 days | 6,708 | 5,976 | 1,500 **over** | Open items, whose books they are and which tax they carry are read once |
| Cash flow, 90 days | 6,522 | 5,916 | 1,500 **over** | the same |
| Cash flow, 180 days | 6,648 | 5,606 | 1,500 **over** | the same |
| Annual sales aggregation, for the first reader after a change | 24,232 | 8,080 | 500 **over** | Added up in the database by currency and day, with the rate of the business day |
| Attention dashboard, for the first reader after a change | 36,985 | 20,016 | 1,000 **over** | Findings of the mirror are worked out beforehand; revenue and margin come of one reading |
| Data Quality Center, for the first reader after a change | 17,527 | 5,560 | 2,000 **over** | The checks that read whole tables run after a reading that changed something |

Both columns are `p50`. For the last three the figures are those of section 8, what the first reader waits for after a change. Whoever comes after them does not wait: sales of a year, what needs attention and the Data Quality Center answer from what is kept in 14, 18 and 29 ms.

The figures of this release are those of the last pass, on the commit named above. An hour earlier the same code had answered the control tower in 2,495 ms, the calendar in 1,430 and what waits for a decision in 924: the machine itself is up to a fifth faster or slower from one hour to the next. The slower pass is the one shown.

## 2. What moved

<!-- measured: moved -->
129 cases were measured on both. The middle one takes 1.21 times as long as it did, and 1.14 times the work.

- Inside its budget before and over it now: query: product × month (790 ms, then 1,315); report: tax by rate (1,232 ms, then 1,588).
- Over its budget before and inside it now: legal: morning summary (9,399 ms, then 1,768).
- Over a third more work, and over 50 ms of it: legal: which duties apply (149 ms, then 224); legal: search (142 ms, then 192); query: revenue by product (3,620 ms, then 5,414); reorder (by supplier) (598 ms, then 865); reorder (actionable only) (617 ms, then 856); what-if (one lever) (541 ms, then 862); what-if (three levers) (556 ms, then 879); product profile (71.7 ms, then 122).
- Over a quarter less work, and over 50 ms of it: legal: control tower (8,460 ms, then 2,747); legal: morning summary (8,365 ms, then 1,590); legal: calendar (4,586 ms, then 1,575); legal: what waits for a decision (3,385 ms, then 1,072); legal: products to see to first (4,972 ms, then 2,586); legal: registers as a file (csv) (12,399 ms, then 7,134); legal: registers as a file (xlsx) (15,954 ms, then 10,461); customers (page 1) (2,301 ms, then 1,377); customers (page 40) (2,303 ms, then 1,464); customers (by balance) (3,692 ms, then 2,420); customer search: "crescent hosp" (1,150 ms, then 778); ledger: entry lines (406 ms, then 282).
<!-- /measured -->

### What looked slower, asked in turns

Because the hour counts, what looked slower was asked again of both releases in turns, within the same minutes: three rounds of three requests, the middle of the three. This is the fairer comparison.

| Case | V4, p50 | Now, p50 | V4, work | Now, work | Now against V4, work |
|---|---:|---:|---:|---:|---:|
| what-if (three levers) | 633 | 949 | 608 | 938 | 1.54 |
| what-if (one lever) | 597 | 923 | 578 | 890 | 1.54 |
| product profile | 102 | 142 | 89.5 | 125 | 1.39 |
| reorder | 759 | 910 | 689 | 880 | 1.28 |
| customer profile | 856 | 968 | 771 | 866 | 1.12 |
| statistics (catalogue) | 1,734 | 1,907 | 1,635 | 1,782 | 1.09 |
| query: revenue by product | 4,138 | 4,596 | 3,991 | 4,348 | 1.09 |
| query: revenue by month | 1,560 | 1,601 | 1,430 | 1,522 | 1.06 |
| report: receivables ageing | 1,579 | 1,638 | 1,439 | 1,495 | 1.04 |
| legal: search | 242 | 245 | 216 | 224 | 1.04 |
| forecast (revenue) | 1,255 | 1,360 | 1,137 | 1,161 | 1.02 |
| legal: which duties apply | 230 | 229 | 201 | 205 | 1.02 |
| report: tax by rate | 1,445 | 1,528 | 1,334 | 1,359 | 1.02 |
| query: product × month | 996 | 888 | 846 | 859 | 1.02 |
| query: revenue by customer | 2,291 | 2,747 | 2,229 | 2,251 | 1.01 |
| global search: "marina" | 522 | 536 | 496 | 501 | 1.01 |
| legal: tax and books side by side (second account) | 3,073 | 3,104 | 2,895 | 2,911 | 1.01 |
| report: tax summary | 1,410 | 1,564 | 1,228 | 1,231 | 1.00 |
| legal: tax and books side by side (first account) | 3,322 | 2,997 | 3,054 | 2,838 | 0.93 |

The first four do more than V4 did: what if, a product's page and what to order again bring every quantity to one unit, with the units and discounts of the supplier and the lots that expire. All of them are inside their time. The next three name the unit of each quantity and keep the units of two Odoo accounts apart, for about a tenth more. Everything else is as fast as it was. Tax by rate and product by month stand above as newly over their time; asked in turns they take what they took in V4.

What to order again had taken three times as long as in V4 when it was first measured here, because each product went through every rule about low stock. That was not the price of being exact. It was corrected, and the tables show it after the correction.

## 3. Long files

A register of more than 3,000 lines and the package of evidence are written by a worker. Whoever asks is told at once, goes on working, and finds the file among the exports.

<!-- measured: later -->
| File | Until it was there, before | Until its reader is told, now: p50 | p95 | Budget, ms | Work of the worker, now |
|---|---:|---:|---:|---:|---:|
| registers as a file (csv) | 13,083 | 278 | 292 | 5,000 | 7,134 |
| registers as a file (xlsx) | 16,037 | 244 | 266 | 5,000 | 10,461 |
| package of evidence | 26,918 | 169 | 194 | 10,000 | 18,026 |
<!-- /measured -->

## 4. Why nothing became staler or wrong

Every part was compared field by field, before and after, on the same records. What reads differently does so because it is more exact now, and each such place is named in [WHAT_READS_DIFFERENTLY.md](WHAT_READS_DIFFERENTLY.md).

| What was done | What keeps it right | Held by |
|---|---|---|
| Each Odoo account has a number of its own that moves when one of its records really changed. Reading the same records again leaves it | An answer is kept under that number, with the companies, the rights, the currency and the day. One account leaves the answers of the other alone | `Sync/WhatRaisesTheFiguresTest`, `Architecture/CachedAnswersNameTheirReaderTest` |
| Taxes and readiness of a company are kept for the control tower, ten minutes at most | The key holds the version of every row of the tables they rest on, so whatever is written, by whomever, has them worked out anew. The page says when that was | `Legal/KeptPartsTest`, which fails for a table nobody named |
| The heavy checks of the mirror are worked out after a reading that changed something, and kept | The page says as of when, says when something changed since, and offers to check again. The permission of each check is asked of whoever reads | `Quality/KeptFindingsTest` |
| The order of the products by what sold in a year is kept | It goes with the first record that changes, and after a quarter of an hour | `Architecture/CachedAnswersNameTheirReaderTest` |
| Whether an account of the chart carries a tax stands on the account | It is written in the same moment as the tax. Where nobody has looked yet the lines are closed, not open | `Finance/AccountsThatCarryTaxTest`, `Finance/SensitiveJournalsTest` |
| Calendar, morning summary and the list of what waits read bare rows, and names and people only for what is shown | Nothing is kept. The answers are the same to the letter | the tests of V4 for the three pages |
| Long files are written by a worker | Whoever asked is judged again when it is written and when it is fetched | `Legal/Modules/FilesThatWaitTest` |

## 5. Over their budget now, each by name

<!-- measured: over -->
**The legal centre: 9 of 38 cases.**

| Case | Budget, ms | p50 | p95 | Times its budget | Work |
|---|---:|---:|---:|---:|---:|
| legal: package of evidence | 10,000 | 30,889 | 32,035 | 3.2 | 18,026 |
| legal: registers as a file (xlsx) | 5,000 | 10,887 | 11,738 | 2.3 | 10,461 |
| legal: tax and books side by side (second account) | 1,500 | 2,978 | 3,115 | 2.1 | 2,716 |
| legal: products to see to first | 1,500 | 2,735 | 2,988 | 2.0 | 2,586 |
| legal: tax and books side by side (first account) | 1,500 | 2,842 | 2,893 | 1.9 | 2,526 |
| legal: calendar | 1,000 | 1,758 | 1,830 | 1.8 | 1,575 |
| legal: registers as a file (csv) | 5,000 | 8,418 | 8,927 | 1.8 | 7,134 |
| legal: control tower | 2,000 | 2,964 | 3,089 | 1.5 | 2,747 |
| legal: what waits for a decision | 1,000 | 1,165 | 1,210 | 1.2 | 1,072 |

For 9 of these the work alone takes longer than the budget, so a machine nobody else uses would not bring them inside it: legal: control tower, legal: calendar, legal: what waits for a decision, legal: products to see to first, legal: tax and books side by side (first account), legal: tax and books side by side (second account), legal: registers as a file (csv), legal: registers as a file (xlsx), legal: package of evidence.

**The business pages: 36 of 91 cases.**

| Case | Budget, ms | p50 | p95 | Times its budget | Work |
|---|---:|---:|---:|---:|---:|
| panel: product ranking | 1,000 | 5,613 | 6,136 | 6.1 | 5,245 |
| query: revenue by product | 1,000 | 5,762 | 5,839 | 5.8 | 5,414 |
| customers (by balance) | 500 | 2,510 | 2,628 | 5.3 | 2,420 |
| report: sales by product | 1,500 | 6,943 | 7,474 | 5.0 | 6,406 |
| cash flow (30 days) | 1,500 | 5,976 | 6,470 | 4.3 | 5,428 |
| query: all history by month | 1,000 | 3,620 | 4,175 | 4.2 | 3,073 |
| dashboard builder (render) | 1,500 | 5,354 | 6,249 | 4.2 | 4,949 |
| cash flow (90 days) | 1,500 | 5,916 | 6,087 | 4.1 | 5,127 |
| customer segments | 1,000 | 3,287 | 4,021 | 4.0 | 3,177 |
| cash flow (180 days) | 1,500 | 5,606 | 5,928 | 4.0 | 5,320 |
| abc: margin by product | 1,000 | 3,075 | 3,829 | 3.8 | 2,927 |
| abc: revenue by product | 1,000 | 3,056 | 3,691 | 3.7 | 2,903 |
| customers (page 40) | 500 | 1,531 | 1,640 | 3.3 | 1,464 |
| customers (page 1) | 500 | 1,463 | 1,590 | 3.2 | 1,377 |
| panel: customer ranking | 1,000 | 2,764 | 3,171 | 3.2 | 2,493 |
| query: revenue by customer | 1,000 | 2,622 | 2,720 | 2.7 | 2,306 |
| abc: revenue by customer | 1,000 | 1,898 | 2,499 | 2.5 | 1,824 |
| customer search: "marina" | 500 | 1,178 | 1,212 | 2.4 | 1,108 |
| report: sales by customer | 1,500 | 3,206 | 3,576 | 2.4 | 3,027 |
| query: margin by brand | 1,000 | 2,117 | 2,256 | 2.3 | 1,862 |
| report: sales by customer p20 | 1,500 | 3,255 | 3,310 | 2.2 | 3,052 |
| query: YoY by month | 1,000 | 2,045 | 2,187 | 2.2 | 1,832 |
| customer search: "crescent hosp" | 500 | 838 | 1,057 | 2.1 | 778 |
| statistics (catalogue) | 1,000 | 1,970 | 2,016 | 2.0 | 1,783 |
| scope: every company (query) | 1,000 | 1,840 | 1,877 | 1.9 | 1,566 |
| panel: revenue over time | 1,000 | 1,554 | 1,699 | 1.7 | 1,421 |
| query: revenue by month | 1,000 | 1,576 | 1,684 | 1.7 | 1,410 |
| subscriptions: renewals | 1,000 | 1,069 | 1,462 | 1.5 | 1,007 |
| report: sales over time | 1,500 | 1,932 | 2,167 | 1.4 | 1,810 |
| subscriptions: movement | 1,500 | 1,549 | 2,098 | 1.4 | 1,548 |
| report: receivables ageing | 1,500 | 1,878 | 1,981 | 1.3 | 1,489 |
| query: product × month | 1,000 | 1,146 | 1,315 | 1.3 | 972 |
| forecast (revenue) | 1,000 | 1,149 | 1,202 | 1.2 | 1,016 |
| global search: "marina" | 500 | 543 | 585 | 1.2 | 489 |
| report: tax summary | 1,500 | 1,517 | 1,724 | 1.1 | 1,237 |
| report: tax by rate | 1,500 | 1,502 | 1,588 | 1.1 | 1,214 |

For 31 of these the work alone takes longer than the budget, so a machine nobody else uses would not bring them inside it: query: revenue by month, query: revenue by customer, query: revenue by product, query: margin by brand, query: YoY by month, query: all history by month, report: sales over time, report: sales by customer, report: sales by customer p20, report: sales by product, customers (page 1), customers (page 40), customers (by balance), customer search: "marina", customer search: "crescent hosp", statistics (catalogue), panel: revenue over time, panel: customer ranking, panel: product ranking, forecast (revenue), abc: revenue by product, abc: revenue by customer, abc: margin by product, cash flow (30 days), cash flow (90 days), cash flow (180 days), subscriptions: movement, subscriptions: renewals, customer segments, dashboard builder (render), scope: every company (query).
<!-- /measured -->

**What stands behind these.** No page was slow for a reason that is still there and could be taken away in a day; those are gone. What is left is of four kinds.

- **One reading of a year, or of all years.** Revenue by product or customer, the rankings, the reports of sales, the segments, the panels of the dashboard builder and the lists of customers by what they bought add up every line of the days that were asked for, by day, currency and company, because each day has a rate of its own. On 300,000 invoices that is 0.5 to 2 seconds a statement on this machine, in V4 as now; no index and no larger memory shortens it. Sums kept for each day would. That is another way of storing figures, and section 17 rules out an open-ended redesign. The first pages of the business do not wait for it: they answer from what is kept until a record of the account changes, in 11 to 15 ms.
- **The cash flow.** It is worked out for every reader: all open items of the ledger, the tax falling due, payments and recurring costs. Its statements went from 357 to 262, its time by about a tenth. It is the one of the nine that gained least. Since the measurement a finished statement is kept, for ten minutes at most and only while nothing it rests on has changed, as the control tower does it; "products to see to first" and "tax and books side by side" are kept in the same way. On the same records, on a machine others were using at that hour, a statement asked for again came back in 0.11 to 0.14 s instead of 4.9 to 5.6, and the two pages in 0.07 to 0.13 s instead of 2.4 to 2.9; whole answers of four readers were compared field by field, 232,890 fields, and none differed. **Who asks first after a change still waits as the tables say**, about 5 s: sums kept per day were left out on purpose. The measurement before the release of V5 repeats these figures on a quiet machine.
- **Many small readings, none of them dear.** The control tower, the calendar, what waits for a decision and the products to see to first ask a little about each of 28 companies. Between a sixth and four fifths over their time is left there.
- **Files.** The registers and the package of evidence take a worker as long as they take. Nobody waits for them (section 3).

"Tax and books side by side" was not among the nine and was not worked on.

## 6. The legal centre

<!-- measured: legal -->
| Case | Budget, ms | p50 before | now | p95 before | now | Work before | now | Statements before | now |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| control tower | 2,000 | 9,632 | 2,964 | 10,588 **over** | 3,089 **over** | 8,460 | 2,747 | 2,206 | 877 |
| morning summary | 2,000 | 8,842 | 1,706 | 9,399 **over** | 1,768 | 8,365 | 1,590 | 2,056 | 365 |
| standing of every company | 1,000 | 113 | 171 | 123 | 188 | 106 | 145 | 124 | 126 |
| duties | 700 | 51.6 | 69.4 | 57.3 | 78.5 | 50.1 | 61.1 | 13 | 15 |
| duties (page 48) | 700 | 60.9 | 80.3 | 66.4 | 106 | 57.3 | 75.3 | 13 | 15 |
| which duties apply | 1,000 | 166 | 236 | 170 | 244 | 149 | 224 | 59 | 61 |
| calendar | 1,000 | 4,584 | 1,758 | 4,677 **over** | 1,830 **over** | 4,586 | 1,575 | 350 | 293 |
| what waits for a decision | 1,000 | 3,585 | 1,165 | 3,774 **over** | 1,210 **over** | 3,385 | 1,072 | 873 | 91 |
| tasks | 700 | 42.6 | 66.1 | 45.2 | 67.8 | 39.7 | 55.1 | 16 | 18 |
| letters | 700 | 90.3 | 128 | 95.9 | 130 | 83.0 | 115 | 27 | 29 |
| returns | 700 | 66.2 | 104 | 71.2 | 112 | 57.0 | 80.0 | 94 | 97 |
| companies side by side | 1,500 | 92.6 | 104 | 94.1 | 113 | 82.0 | 89.5 | 58 | 60 |
| products and their markets | 700 | 55.4 | 74.8 | 61.7 | 76.1 | 47.7 | 66.5 | 37 | 40 |
| products with a file | 700 | 89.7 | 131 | 98.9 | 131 | 83.9 | 114 | 52 | 55 |
| products to see to first | 1,500 | 5,134 | 2,735 | 5,261 **over** | 2,988 **over** | 4,972 | 2,586 | 142 | 155 |
| search | 500 | 153 | 228 | 161 | 239 | 142 | 192 | 81 | 83 |
| papers | 700 | 69.8 | 95.3 | 71.2 | 106 | 66.8 | 83.6 | 33 | 35 |
| papers with a word | 700 | 109 | 141 | 112 | 151 | 105 | 131 | 33 | 35 |
| law, rules and papers on a question | 500 | 30.8 | 52.9 | 31.5 | 56.9 | 28.2 | 44.4 | 27 | 29 |
| evidence across companies | 1,500 | 669 | 818 | 676 | 835 | 657 | 758 | 31 | 32 |
| tax for a year (first account) | 1,500 | 884 | 978 | 892 | 1,165 | 823 | 912 | 70 | 72 |
| tax and books side by side (first account) | 1,500 | 2,558 | 2,842 | 2,584 **over** | 2,893 **over** | 2,427 | 2,526 | 200 | 150 |
| trade by country (first account) | 1,500 | 567 | 656 | 593 | 679 | 549 | 610 | 32 | 34 |
| what the audit of the books found (first account) | 700 | 27.2 | 30.1 | 28.2 | 31.6 | 24.6 | 27.2 | 21 | 23 |
| a company from every side (first account) | 1,000 | 615 | 711 | 668 | 772 | 583 | 649 | 113 | 115 |
| a company through time (first account) | 700 | 15.2 | 23.1 | 16.2 | 25.6 | 13.7 | 19.5 | 19 | 21 |
| tax for a year (second account) | 1,500 | 984 | 1,127 | 1,002 | 1,187 | 933 | 1,002 | 71 | 71 |
| tax and books side by side (second account) | 1,500 | 2,547 | 2,978 | 2,572 **over** | 3,115 **over** | 2,363 | 2,716 | 200 | 150 |
| trade by country (second account) | 1,500 | 640 | 754 | 685 | 852 | 617 | 718 | 38 | 40 |
| what the audit of the books found (second account) | 700 | 29.2 | 41.2 | 30.7 | 45.7 | 25.9 | 34.2 | 21 | 23 |
| a company from every side (second account) | 1,000 | 618 | 789 | 637 | 823 | 576 | 713 | 113 | 116 |
| a company through time (second account) | 700 | 16.3 | 29.1 | 18.9 | 31.9 | 15.2 | 25.2 | 19 | 21 |
| one duty and its evidence | 1,000 | 60.9 | 97.0 | 64.9 | 99.9 | 57.2 | 75.8 | 67 | 69 |
| one paper and its history | 1,000 | 26.1 | 44.0 | 30.7 | 46.9 | 23.8 | 36.8 | 28 | 30 |
| an old answer worked out again | 1,000 | 11.1 | 16.9 | 12.0 | 18.2 | 9.9 | 14.1 | 12 | 14 |
| registers as a file (csv) | 5,000 | 13,083 | 8,418 | 13,839 **over** | 8,927 **over** | 12,399 | 7,134 | 200 | 204 |
| registers as a file (xlsx) | 5,000 | 16,037 | 10,887 | 16,793 **over** | 11,738 **over** | 15,954 | 10,461 | 204 | 204 |
| package of evidence | 10,000 | 26,918 | 30,889 | 27,836 **over** | 32,035 **over** | 18,718 | 18,026 | 263 | 269 |
<!-- /measured -->

## 7. The business pages

<!-- measured: business -->
| Case | Budget, ms | p50 before | now | p95 before | now | Work before | now | Statements before | now |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| dashboard (month) | 500 | 9.0 | 13.4 | 11.3 | 18.8 | 7.0 | 11.7 | 8 | 11 |
| dashboard (year) | 500 | 8.7 | 12.0 | 9.8 | 14.7 | 7.2 | 11.1 | 8 | 11 |
| dashboard (all) | 500 | 8.5 | 16.3 | 11.3 | 21.8 | 6.9 | 12.5 | 8 | 11 |
| sales (year) | 500 | 7.7 | 14.3 | 8.9 | 19.5 | 6.9 | 12.6 | 8 | 11 |
| finance (year) | 500 | 10.9 | 15.6 | 13.2 | 19.5 | 8.4 | 12.8 | 8 | 11 |
| inventory | 500 | 8.9 | 14.0 | 12.6 | 16.4 | 7.8 | 12.6 | 8 | 11 |
| query: revenue by month | 1,000 | 1,302 | 1,576 | 1,347 **over** | 1,684 **over** | 1,258 | 1,410 | 17 | 20 |
| query: revenue by customer | 1,000 | 2,126 | 2,622 | 2,158 **over** | 2,720 **over** | 2,045 | 2,306 | 16 | 19 |
| query: revenue by product | 1,000 | 3,656 | 5,762 | 3,705 **over** | 5,839 **over** | 3,620 | 5,414 | 17 | 21 |
| query: margin by brand | 1,000 | 2,007 | 2,117 | 2,139 **over** | 2,256 **over** | 1,951 | 1,862 | 16 | 18 |
| query: product × month | 1,000 | 776 | 1,146 | 790 | 1,315 **over** | 748 | 972 | 14 | 17 |
| query: YoY by month | 1,000 | 1,718 | 2,045 | 1,754 **over** | 2,187 **over** | 1,654 | 1,832 | 20 | 23 |
| query: all history by month | 1,000 | 3,229 | 3,620 | 3,994 **over** | 4,175 **over** | 3,020 | 3,073 | 18 | 20 |
| report: sales over time | 1,500 | 1,886 | 1,932 | 2,011 **over** | 2,167 **over** | 1,748 | 1,810 | 18 | 21 |
| report: sales by customer | 1,500 | 3,206 | 3,206 | 3,366 **over** | 3,576 **over** | 3,022 | 3,027 | 17 | 21 |
| report: sales by customer p20 | 1,500 | 3,142 | 3,255 | 3,334 **over** | 3,310 **over** | 2,908 | 3,052 | 17 | 21 |
| report: sales by product | 1,500 | 6,326 | 6,943 | 6,414 **over** | 7,474 **over** | 5,601 | 6,406 | 17 | 23 |
| report: invoices | 1,500 | 80.6 | 116 | 86.5 | 122 | 71.1 | 104 | 9 | 13 |
| report: receivables ageing | 1,500 | 1,491 | 1,878 | 1,652 **over** | 1,981 **over** | 1,376 | 1,489 | 11 | 15 |
| report: financial summary | 1,500 | 12.1 | 20.1 | 14.5 | 23.1 | 10.4 | 15.1 | 8 | 11 |
| report: tax summary | 1,500 | 1,211 | 1,517 | 1,517 **over** | 1,724 **over** | 1,163 | 1,237 | 17 | 21 |
| report: tax by rate | 1,500 | 1,208 | 1,502 | 1,232 | 1,588 **over** | 1,164 | 1,214 | 16 | 20 |
| report: inventory balances | 1,500 | 120 | 132 | 133 | 177 | 114 | 119 | 10 | 14 |
| customers (page 1) | 500 | 2,537 | 1,463 | 3,059 **over** | 1,590 **over** | 2,301 | 1,377 | 19 | 20 |
| customers (page 40) | 500 | 2,349 | 1,531 | 2,819 **over** | 1,640 **over** | 2,303 | 1,464 | 19 | 19 |
| customers (by balance) | 500 | 3,724 | 2,510 | 3,750 **over** | 2,628 **over** | 3,692 | 2,420 | 19 | 19 |
| customer search: "marina" | 500 | 1,192 | 1,178 | 1,430 **over** | 1,212 **over** | 1,161 | 1,108 | 19 | 21 |
| customer search: "crescent hosp" | 500 | 1,198 | 838 | 1,264 **over** | 1,057 **over** | 1,150 | 778 | 19 | 20 |
| customer search: no match | 500 | 15.3 | 15.0 | 15.5 | 15.8 | 11.4 | 13.0 | 9 | 11 |
| global search: "marina" | 500 | 459 | 543 | 502 **over** | 585 **over** | 430 | 489 | 76 | 77 |
| global search: "SKU-000" | 500 | 329 | 372 | 339 | 389 | 286 | 323 | 80 | 82 |
| orders | 700 | 78.5 | 99.7 | 86.3 | 103 | 68.6 | 81.5 | 9 | 12 |
| orders (page 100) | 700 | 81.1 | 103 | 83.8 | 112 | 73.4 | 82.9 | 9 | 11 |
| invoices | 700 | 105 | 117 | 117 | 132 | 94.6 | 107 | 9 | 11 |
| invoices (overdue) | 700 | 110 | 124 | 114 | 143 | 101 | 111 | 9 | 11 |
| payments | 700 | 135 | 144 | 144 | 152 | 126 | 127 | 10 | 12 |
| products | 700 | 18.7 | 30.3 | 21.0 | 32.6 | 17.1 | 26.0 | 14 | 16 |
| stock balances | 700 | 95.5 | 115 | 103 | 151 | 81.4 | 87.7 | 10 | 12 |
| stock by item | 700 | 260 | 299 | 273 | 453 | 247 | 287 | 12 | 14 |
| statistics (catalogue) | 1,000 | 1,506 | 1,970 | 1,524 **over** | 2,016 **over** | 1,417 | 1,783 | 24 | 27 |
| panel: revenue over time | 1,000 | 1,408 | 1,554 | 1,550 **over** | 1,699 **over** | 1,317 | 1,421 | 17 | 19 |
| panel: customer ranking | 1,000 | 2,526 | 2,764 | 2,553 **over** | 3,171 **over** | 2,470 | 2,493 | 17 | 19 |
| panel: product ranking | 1,000 | 5,299 | 5,613 | 5,688 **over** | 6,136 **over** | 5,212 | 5,245 | 17 | 20 |
| panel: outstanding position | 1,000 | 180 | 233 | 181 | 256 | 177 | 180 | 11 | 13 |
| panel: collection trend | 1,000 | 288 | 312 | 307 | 318 | 281 | 298 | 16 | 18 |
| insights | 1,000 | 12.3 | 17.5 | 15.3 | 20.7 | 10.9 | 14.1 | 12 | 15 |
| forecast (revenue) | 1,000 | 970 | 1,149 | 1,042 **over** | 1,202 **over** | 951 | 1,016 | 13 | 15 |
| abc: revenue by product | 1,000 | 3,183 | 3,056 | 3,515 **over** | 3,691 **over** | 3,099 | 2,903 | 15 | 17 |
| abc: revenue by customer | 1,000 | 2,036 | 1,898 | 2,713 **over** | 2,499 **over** | 1,923 | 1,824 | 15 | 17 |
| abc: margin by product | 1,000 | 3,111 | 3,075 | 3,226 **over** | 3,829 **over** | 3,018 | 2,927 | 17 | 19 |
| reorder | 1,500 | 667 | 864 | 763 | 997 | 621 | 790 | 31 | 47 |
| reorder (by supplier) | 1,500 | 608 | 957 | 664 | 1,048 | 598 | 865 | 32 | 47 |
| reorder (actionable only) | 1,500 | 643 | 906 | 659 | 991 | 617 | 856 | 31 | 47 |
| reorder decisions | 700 | 9.8 | 12.4 | 11.1 | 14.2 | 8.7 | 11.3 | 8 | 10 |
| cash flow (30 days) | 1,500 | 6,708 | 5,976 | 7,109 **over** | 6,470 **over** | 6,179 | 5,428 | 357 | 262 |
| cash flow (90 days) | 1,500 | 6,522 | 5,916 | 7,048 **over** | 6,087 **over** | 6,205 | 5,127 | 361 | 266 |
| cash flow (180 days) | 1,500 | 6,648 | 5,606 | 7,412 **over** | 5,928 **over** | 6,308 | 5,320 | 361 | 266 |
| cash flow assumptions | 700 | 14.8 | 19.4 | 18.3 | 21.4 | 12.1 | 15.6 | 11 | 13 |
| what-if (one lever) | 1,500 | 596 | 900 | 650 | 919 | 541 | 862 | 34 | 42 |
| what-if (three levers) | 1,500 | 570 | 947 | 690 | 1,012 | 556 | 879 | 34 | 41 |
| what-if levers | 500 | 8.7 | 11.7 | 10.6 | 12.7 | 7.7 | 9.1 | 7 | 9 |
| subscriptions: movement | 1,500 | 1,281 | 1,549 | 1,599 **over** | 2,098 **over** | 1,288 | 1,548 | 18 | 21 |
| subscriptions: series | 1,500 | 655 | 916 | 682 | 963 | 625 | 714 | 17 | 19 |
| subscriptions: cohorts | 1,500 | 497 | 588 | 752 | 829 | 472 | 526 | 19 | 21 |
| subscriptions: renewals | 1,000 | 1,014 | 1,069 | 1,052 **over** | 1,462 **over** | 976 | 1,007 | 25 | 20 |
| subscriptions: coverage | 500 | 10.6 | 16.0 | 12.8 | 17.6 | 9.4 | 11.5 | 14 | 16 |
| ledger: entry lines | 1,500 | 414 | 301 | 456 | 362 | 406 | 282 | 11 | 14 |
| ledger: entry lines p40 | 1,500 | 425 | 428 | 471 | 481 | 413 | 342 | 11 | 14 |
| data quality | 2,000 | 16.7 | 28.7 | 19.4 | 34.1 | 15.3 | 24.1 | 16 | 22 |
| dashboard builder (catalogue) | 500 | 8.8 | 9.7 | 9.7 | 11.0 | 7.2 | 7.2 | 7 | 9 |
| dashboard builder (list) | 500 | 11.0 | 12.9 | 11.5 | 14.2 | 9.1 | 10.2 | 11 | 13 |
| ai: capabilities | 500 | 11.2 | 16.2 | 13.3 | 18.3 | 10.1 | 12.5 | 8 | 10 |
| ai: status | 500 | 9.5 | 13.6 | 10.4 | 15.8 | 8.8 | 11.8 | 12 | 14 |
| purchase orders | 700 | 49.7 | 73.6 | 54.3 | 83.6 | 46.2 | 56.2 | 9 | 11 |
| purchase orders (p40) | 700 | 58.2 | 80.9 | 59.7 | 82.1 | 49.6 | 61.2 | 9 | 11 |
| suppliers | 700 | 363 | 455 | 385 | 462 | 352 | 383 | 15 | 19 |
| customer segments | 1,000 | 3,145 | 3,287 | 3,391 **over** | 4,021 **over** | 3,075 | 3,177 | 15 | 17 |
| customer payment behaviour | 1,000 | 579 | 657 | 617 | 670 | 578 | 616 | 10 | 13 |
| customer profile | 1,000 | 673 | 811 | 684 | 864 | 623 | 662 | 42 | 44 |
| invoice drilldown | 700 | 49.6 | 73.2 | 50.4 | 78.7 | 43.3 | 64.2 | 24 | 26 |
| order drilldown | 700 | 14.2 | 22.0 | 15.1 | 23.7 | 12.8 | 18.8 | 16 | 18 |
| product profile | 1,000 | 81.0 | 138 | 85.5 | 140 | 71.7 | 122 | 50 | 67 |
| supplier profile | 1,000 | 60.0 | 86.6 | 61.1 | 93.1 | 53.2 | 69.6 | 38 | 39 |
| purchase order drilldown | 700 | 14.1 | 22.2 | 18.3 | 25.7 | 12.7 | 18.9 | 16 | 18 |
| dashboard builder (render) | 1,500 | 5,058 | 5,354 | 5,343 **over** | 6,249 **over** | 4,706 | 4,949 | 43 | 44 |
| scope: one company | 500 | 8.6 | 15.4 | 12.5 | 16.9 | 8.1 | 12.8 | 8 | 11 |
| scope: other connection | 500 | 11.9 | 13.1 | 17.5 | 17.7 | 9.9 | 11.5 | 8 | 11 |
| scope: both connections | 500 | 11.1 | 10.8 | 15.0 | 16.0 | 8.7 | 9.8 | 8 | 11 |
| scope: every company | 500 | 9.8 | 18.8 | 13.6 | 20.8 | 8.7 | 13.4 | 8 | 11 |
| scope: every company (query) | 1,000 | 1,529 | 1,840 | 1,564 **over** | 1,877 **over** | 1,502 | 1,566 | 15 | 17 |
| scope: every company (ledger) | 1,500 | 405 | 393 | 455 | 413 | 398 | 308 | 11 | 14 |
<!-- /measured -->

## 8. With nothing kept

What the first reader waits for after a change, or once the minutes for which an answer is kept are over.

<!-- measured: kept -->
| Case | p50 before | now | p95 before | now | Work before | now | Statements before | now |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| legal: control tower | 9,620 | 9,902 | 10,142 | 10,003 | 9,027 | 8,827 | 2,217 | 1,458 |
| legal: morning summary | 8,448 | 1,844 | 10,254 | 1,877 | 8,099 | 1,778 | 2,067 | 374 |
| dashboard (month) | 1,465 | 1,951 | 1,564 | 1,959 | 1,408 | 1,797 | 94 | 101 |
| dashboard (year) | 3,884 | 4,558 | 4,152 | 4,846 | 3,757 | 4,320 | 94 | 101 |
| dashboard (all) | 7,136 | 8,314 | 7,584 | 8,465 | 6,866 | 7,739 | 94 | 101 |
| sales (year) | 24,232 | 8,080 | 25,389 | 8,137 | 22,368 | 7,876 | 61 | 70 |
| finance (year) | 5,611 | 7,096 | 5,757 | 7,275 | 5,505 | 6,877 | 69 | 82 |
| inventory | 673 | 1,008 | 754 | 1,112 | 571 | 969 | 45 | 58 |
| report: financial summary | 5,730 | 7,417 | 5,874 | 7,828 | 5,433 | 7,274 | 69 | 82 |
| insights | 36,985 | 20,016 | 39,134 | 20,412 | 32,711 | 18,759 | 585 | 435 |
| data quality | 17,527 | 5,560 | 17,561 | 5,635 | 16,336 | 4,779 | 1,250 | 1,475 |
<!-- /measured -->
