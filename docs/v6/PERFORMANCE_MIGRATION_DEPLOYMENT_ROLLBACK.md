# The workforce center: speed, the way to it, and the way back

What this release (V6) asks of the machine, how an installation of V5 (`d52fdb57`) or V4 (`fb44e9e6`) comes to it, and how it goes back.
Every command for Docker and for a host stands in [../UPGRADE.md](../UPGRADE.md); running the center day by day is in [OPERATORS_GUIDE.md](OPERATORS_GUIDE.md).

| Part | |
|---|---|
| 1 | Speed |
| 2 | From the release before to this one |
| 3 | The ways back |
| 4 | A backup, and what a restore leaves |
| 5 | Time and locks |
| 6 | What was rehearsed, and what could not be |
| 7 | How to rehearse it yourself, with your own data |

## 1. Speed

How it was taken is in [`tools/bench/README.md`](../../tools/bench/README.md), and one command takes all of it again:
`tools/bench/workforce.sh premier_bench_all pd_world_v6`.

| | |
|---|---|
| Measured on | 26 December 2026, over commit `f4834828`. Data quality, and the office with three pieces beside one with 300, were taken again after the repair told below |
| The machine | One of 4 processors and 16 GB, PostgreSQL 16, PHP 8.3, with nothing else to do: its load stands above each table |
| The business and the law | Six years of trading: 300,000 invoices of two accounts in Odoo, 32 companies, 2,400 duties, and a year of the strategic center in eight of the companies |
| The workforce | What `workforce-records.php` lays down: offices with 10, 30, 60 and 300 employees and one of a group, with the work, the events, the checks, the memory and the costs of a year |
| Beside it | The lane `workforce` as production gives it: three processes, 512 MB each, at a low priority |

**With the center off nothing asks for it.** A question about the business, the law or the strategic center asks the database what the release before (`d52fdb57`) asked, and nothing of the center. The one thing more
is whether the center is on: one setting, read by the first request in ten minutes and kept for the others. This is counted and not timed, so it does not depend on the machine, and
`OffCostsNothingTest` holds it. With the center on and nobody at work an answer that shows tasks, requests or notices asks up to 24 things more, of about a tenth of a millisecond each, and the same few for one office and for five. In the table the first pair is asked over the same records without a workforce, the second over the same records
with one: offices bring people, and a list of people asks more where there are more.

<!-- measured: asked -->
| Questions | Asked | Statements, release before | Center never turned on | More | With a workforce: center turned off | Center on, nobody at work | More |
|---|---:|---:|---:|---:|---:|---:|---:|
| Business | 91 | 2,193 | 2,181 | -12 | 2,191 | 2,235 | +44 |
| Legal | 38 | 3,404 | 3,401 | -3 | 3,403 | 3,516 | +113 |
| Strategic center, by address | 117 | 7,195 | 7,063 | -132 | 7,837 | 7,979 | +142 |

- 24 more with the center on: `legal: what waits for a decision`, `/api/v1/auth/me`.
- 22 more with the center on: `legal: control tower`, `legal: morning summary`.
- 10 more with the center on: `/api/v1/strategy/companies/{entity}/requests/{approval}?companies[]=1`, `/api/v1/strategy/companies/{entity}/office/meetings/{meeting}?companies[]=1`, `/api/v1/strategy/companies/{entity}/office/tower?days=30&companies[]=1`.
- 9 more with the center on: `legal: calendar`, `/api/v1/strategy/companies/{entity}/market-entries/{entry}?companies[]=1`, `/api/v1/strategy/companies/{entity}/opportunities/{opportunity}?companies[]=1`, `/api/v1/strategy/companies/{entity}/inbox?whose=all&companies[]=1`.
- 8 more with the center on: `/api/v1/strategy/companies/{entity}/office/today?companies[]=1`.
- 7 more with the center on: `global search: "SKU-000"`, `legal: tasks`, `legal: search`, `legal: one duty and its evidence`, `/api/v1/strategy/companies/{entity}/board-sessions/{session}?companies[]=1`, `/api/v1/strategy/companies/{entity}/decisions/{decision}?companies[]=1`.
- 6 more with the center on: `global search: "marina"`.
- 5 more with the center on: `cash flow (30 days)`, `cash flow (90 days)`, `cash flow (180 days)`, `cash flow assumptions`, `legal: products to see to first`, `legal: tax and books side by side (first account)` and 8 others.
- 4 more with the center on: `reorder`, `reorder (by supplier)`, `reorder (actionable only)`, `/api/v1/strategy/companies/{entity}/officer?companies[]=1`.
<!-- end -->

**The business beside employees at work.** Each question is asked three times over: with the lane at rest, with it at full, and at rest again. What takes longer only in the middle is what the work costs; what takes
longer both times is the question's own. The release before was measured on the same records.

<!-- measured: business -->
91 asked, 2 requests each. Over the budget alone: 27. Over it only beside the employees: 8 (query: product × month, report: tax summary, report: tax by rate, forecast (revenue), subscriptions: movement, subscriptions: renewals, data quality, customer profile). Beside them the middle one takes 1.19 times as long. 3 workers finished 270 pieces of work in 524 seconds. More is asked of the database beside them: data quality (1368). Load before, beside, after: 0.4 to 1.5, 1.5 to 5.5, 5.1 to 1.3.

| Case | Budget, ms | Release before | Alone, twice | Beside the employees | Questions |
|---|---:|---:|---:|---:|---:|
| panel: product ranking | 1,000 | 5,135 | 5,423 and 5,443 | 6,358 | 21 |
| query: revenue by product | 1,000 | 4,313 | 4,085 and 4,217 | 5,256 | 21 |
| customers (by balance) | 500 | 1,866 | 2,096 and 2,210 | 2,452 | 19 |
| report: sales by product | 1,500 | 5,321 | 5,400 and 5,426 | 6,341 | 23 |
| query: all history by month | 1,000 | 2,772 | 2,774 and 2,912 | 4,080 | 21 |
| dashboard builder (render) | 1,500 | 4,683 | 4,669 and 4,902 | 6,057 | 45 |
| abc: margin by product | 1,000 | 2,523 | 2,780 and 2,802 | 3,557 | 20 |
| customer segments | 1,000 | 2,935 | 2,804 and 2,865 | 3,498 | 16 |
| customers (page 40) | 500 | 1,134 | 1,298 and 1,366 | 1,687 | 19 |
| panel: customer ranking | 1,000 | 2,411 | 2,450 and 2,652 | 3,281 | 18 |
| abc: revenue by product | 1,000 | 2,689 | 2,807 and 2,807 | 3,138 | 18 |
| customers (page 1) | 500 | 1,094 | 1,274 and 1,404 | 1,565 | 21 |
| statistics (catalogue) | 1,000 | 1,632 | 1,751 and 1,827 | 2,872 | 26 |
| query: revenue by customer | 1,000 | 2,440 | 2,127 and 2,248 | 2,837 | 18 |
| customer search: "marina" | 500 | 813 | 975 and 1,152 | 1,408 | 20 |
| report: sales by customer p20 | 1,500 | 2,837 | 2,849 and 2,971 | 3,758 | 22 |
| data quality | 2,000 | 36 | 28 and 35 | 4,873 | 22 |
| abc: revenue by customer | 1,000 | 1,846 | 1,998 and 2,126 | 2,378 | 16 |
| customer search: "crescent hosp" | 500 | 669 | 828 and 1,022 | 1,166 | 20 |
| query: margin by brand | 1,000 | 1,800 | 1,489 and 1,501 | 2,259 | 18 |
| query: YoY by month | 1,000 | 1,867 | 1,715 and 1,799 | 2,203 | 22 |
| report: sales by customer | 1,500 | 2,596 | 2,593 and 2,997 | 3,276 | 20 |
| scope: every company (query) | 1,000 | 1,457 | 1,469 and 1,512 | 1,961 | 16 |
| panel: revenue over time | 1,000 | 1,333 | 1,414 and 1,639 | 1,821 | 21 |
| query: revenue by month | 1,000 | 1,756 | 1,348 and 1,422 | 1,805 | 19 |
| global search: "marina" | 500 | 709 | 739 and 986 | 771 | 220 |
| report: receivables ageing | 1,500 | 1,483 | 1,475 and 1,524 | 2,210 | 14 |
| report: sales over time | 1,500 | 1,695 | 1,656 and 1,723 | 2,126 | 21 |
| report: tax by rate | 1,500 | 1,300 | 1,219 and 1,394 | 1,937 | 20 |
| report: tax summary | 1,500 | 1,274 | 1,212 and 1,337 | 1,773 | 20 |
| forecast (revenue) | 1,000 | 832 | 872 and 886 | 1,181 | 15 |
| subscriptions: movement | 1,500 | 1,185 | 1,260 and 1,312 | 1,731 | 22 |
| customer profile | 1,000 | 782 | 758 and 769 | 1,151 | 44 |
| query: product × month | 1,000 | 992 | 822 and 842 | 1,046 | 16 |
| global search: "SKU-000" | 500 | 558 | 684 and 722 | 513 | 226 |
| subscriptions: renewals | 1,000 | 863 | 888 and 917 | 1,015 | 19 |
| customer payment behaviour | 1,000 | 634 | 598 and 638 | 833 | 15 |
| what-if (three levers) | 1,500 | 879 | 845 and 926 | 1,100 | 41 |
| reorder | 1,500 | 715 | 787 and 869 | 1,009 | 55 |
| what-if (one lever) | 1,500 | 870 | 862 and 933 | 923 | 41 |
| reorder (by supplier) | 1,500 | 699 | 741 and 810 | 917 | 55 |
| reorder (actionable only) | 1,500 | 730 | 699 and 803 | 812 | 55 |
| suppliers | 700 | 354 | 325 and 377 | 364 | 17 |
| subscriptions: series | 1,500 | 602 | 597 and 638 | 716 | 19 |
| panel: collection trend | 1,000 | 319 | 309 and 317 | 401 | 18 |
| stock by item | 700 | 251 | 280 and 322 | 260 | 14 |
| subscriptions: cohorts | 1,500 | 423 | 438 and 439 | 484 | 21 |
| ledger: entry lines p40 | 1,500 | 327 | 308 and 333 | 466 | 14 |
| scope: every company (ledger) | 1,500 | 277 | 267 and 285 | 398 | 14 |
| ledger: entry lines | 1,500 | 276 | 302 and 321 | 384 | 14 |
| stock balances | 700 | 95 | 142 and 150 | 176 | 12 |
| invoices | 700 | 96 | 118 and 135 | 170 | 11 |
| payments | 700 | 130 | 150 and 160 | 170 | 12 |
| orders (page 100) | 700 | 79 | 94 and 104 | 139 | 11 |
| panel: outstanding position | 1,000 | 185 | 174 and 183 | 193 | 13 |
| orders | 700 | 76 | 98 and 103 | 135 | 11 |
| invoices (overdue) | 700 | 106 | 121 and 143 | 124 | 11 |
| invoice drilldown | 700 | 74 | 80 and 81 | 85 | 26 |
| cash flow (180 days) | 1,500 | 131 | 164 and 181 | 170 | 50 |
| cash flow (30 days) | 1,500 | 114 | 158 and 182 | 151 | 50 |
| cash flow (90 days) | 1,500 | 116 | 150 and 188 | 132 | 50 |
| product profile | 1,000 | 144 | 128 and 164 | 85 | 67 |
| purchase orders | 700 | 68 | 52 and 70 | 59 | 11 |
| purchase orders (p40) | 700 | 75 | 55 and 80 | 58 | 11 |
| report: inventory balances | 1,500 | 115 | 102 and 143 | 123 | 14 |
| cash flow assumptions | 700 | 31 | 27 and 33 | 44 | 20 |
| ai: capabilities | 500 | 30 | 27 and 36 | 31 | 16 |
| supplier profile | 1,000 | 98 | 76 and 98 | 57 | 39 |
| report: invoices | 1,500 | 87 | 87 and 96 | 78 | 13 |
| ai: status | 500 | 26 | 42 and 44 | 25 | 38 |
| insights | 1,000 | 20 | 20 and 22 | 40 | 15 |
| reorder decisions | 700 | 13 | 11 and 17 | 24 | 10 |
| scope: both connections | 500 | 13 | 18 and 22 | 17 | 11 |
| scope: other connection | 500 | 14 | 14 and 21 | 16 | 12 |
| subscriptions: coverage | 500 | 19 | 22 and 24 | 13 | 16 |
| products | 700 | 23 | 32 and 40 | 18 | 16 |
| dashboard (month) | 500 | 19 | 14 and 17 | 13 | 11 |
| customer search: no match | 500 | 16 | 18 and 21 | 13 | 11 |
| scope: one company | 500 | 17 | 13 and 15 | 12 | 11 |
| dashboard builder (list) | 500 | 20 | 12 and 17 | 12 | 13 |
| scope: every company | 500 | 20 | 14 and 21 | 11 | 11 |
| finance (year) | 500 | 14 | 19 and 21 | 11 | 11 |
| dashboard (year) | 500 | 16 | 11 and 17 | 11 | 12 |
| sales (year) | 500 | 10 | 11 and 20 | 11 | 11 |
| inventory | 500 | 24 | 11 and 17 | 11 | 11 |
| purchase order drilldown | 700 | 25 | 24 and 25 | 15 | 18 |
| order drilldown | 700 | 31 | 27 and 30 | 14 | 18 |
| dashboard builder (catalogue) | 500 | 17 | 11 and 16 | 9.8 | 9 |
| dashboard (all) | 500 | 13 | 12 and 14 | 9.5 | 11 |
| what-if levers | 500 | 11 | 13 and 14 | 9.4 | 9 |
| report: financial summary | 1,500 | 23 | 20 and 24 | 13 | 11 |
<!-- end -->

**What this measuring found, and what was done.** Three answers are kept until something happens to a company, and learnt that from the last entry on its audit trail: data quality, the legal control tower and the
strategic control tower. An employee at work leaves several entries a minute there, so each of the three was worked out again for every reader: data quality took 4,873 ms beside employees at work, and 28 to 35 without them.
They now pass over what says that no record changed ([`LastOnTheTrail`](../../backend/app/Domain/Access/LastOnTheTrail.php)): the work of an employee, a file that was made, an advice of a safeguard, a question to a model.
What an employee does change, such as a draft, still counts at once. Taken again, ten times over, beside three workers: 19 ms in the middle and 24 at the most, and 22 questions to the database each time.

**The strategic center and the pages of the workforce center, the same way**

<!-- measured: center -->
74 asked, 2 requests each. Over the budget alone: 10. Over it only beside the employees: 0. Beside them the middle one takes 1.01 times as long. 3 workers finished 60 pieces of work in 120 seconds. No question asks the database more beside them. Load before, beside, after: 1, 5.6, 1.7.

| Page | Budget, ms | Release before | Alone, twice | Beside the employees | Questions |
|---|---:|---:|---:|---:|---:|
| portfolioCompare | 2,000 | 5,833 | 5,541 and 6,041 | 6,131 | 1335 |
| expansion | 700 | 1,691 | 1,314 and 1,585 | 2,059 | 433 |
| objectives | 700 | 1,437 | 1,035 and 1,145 | 1,252 | 155 |
| entry | 1,000 | 1,533 | 1,272 and 1,367 | 1,725 | 279 |
| opportunity | 1,000 | 1,764 | 1,452 and 1,579 | 1,715 | 453 |
| market | 1,000 | 1,440 | 1,202 and 1,216 | 1,648 | 363 |
| plan | 1,000 | 1,571 | 1,406 and 1,560 | 1,510 | 352 |
| analysis | 1,000 | 1,837 | 1,397 and 1,461 | 1,488 | 319 |
| (what opening the platform asks) | 1,000 | 1,142 | 1,355 and 1,393 | 1,453 | 212 |
| decisions | 700 | 600 | 728 and 772 | 788 | 504 |
| health | 2,000 | 1,788 | 1,700 and 2,032 | 2,096 | 429 |
| warRoom | 700 | 274 | 480 and 728 | 650 | 355 |
| watchlists | 700 | 75 | 462 and 583 | 608 | 221 |
| portfolio | 2,000 | 1,529 | 1,568 and 1,642 | 1,399 | 685 |
| opportunities | 700 | 155 | 486 and 628 | 463 | 166 |
| boardSession | 1,000 | 274 | 480 and 728 | 650 | 377 |
| decision | 1,000 | 274 | 480 and 728 | 650 | 381 |
| watchlist | 1,000 | 75 | 486 and 551 | 579 | 200 |
| incident | 1,000 | 78 | 576 and 576 | 544 | 302 |
| tower | 2,000 | 954 | 987 and 1,049 | 1,013 | 273 |
| watched | 1,000 | 75 | 518 and 560 | 494 | 200 |
| guardian | 1,000 | 111 | 506 and 633 | 477 | 218 |
| paper | 1,000 | 99 | 486 and 628 | 463 | 308 |
| sources | 700 | 277 | 199 and 241 | 321 | 61 |
| budget | 700 | 498 | 252 and 281 | 299 | 137 |
| research | 700 | 247 | 199 and 254 | 280 | 113 |
| office | 2,000 | 585 | 761 and 768 | 727 | 328 |
| partners | 700 | 158 | 191 and 238 | 243 | 163 |
| portfolioCapital | 2,000 | 882 | 571 and 581 | 690 | 74 |
| briefing | 2,000 | 544 | 794 and 912 | 663 | 199 |
| knowledge | 1,000 | 398 | 214 and 321 | 321 | 66 |
| plans | 700 | 198 | 222 and 316 | 195 | 181 |
| analyses | 700 | 198 | 222 and 316 | 195 | 225 |
| rivals | 700 | 107 | 120 and 144 | 177 | 80 |
| papers | 700 | 96 | 124 and 146 | 123 | 77 |
| capitalOptions | 700 | 162 | 102 and 114 | 103 | 28 |
| guard | 700 | 43 | 50 and 59 | 93 | 36 |
| rivalsCompare | 700 | 90 | 75 and 86 | 92 | 40 |
| rival | 1,000 | 132 | 113 and 117 | 126 | 81 |
| portfolioRecords | 700 | 58 | 97 and 98 | 84 | 87 |
| rivalsChanges | 700 | 71 | 66 and 93 | 81 | 28 |
| brand | 1,000 | 125 | 125 and 134 | 113 | 66 |
| reputation | 700 | 72 | 86 and 101 | 74 | 34 |
| briefings | 700 | 46 | 44 and 52 | 70 | 54 |
| request | 1,000 | 63 | 82 and 83 | 92 | 53 |
| initiatives | 700 | 54 | 79 and 85 | 64 | 53 |
| officer | 1,000 | 55 | 100 and 103 | 84 | 161 |
| coverage | 1,000 | 58 | 53 and 60 | 83 | 28 |
| markets | 700 | 51 | 78 and 84 | 58 | 75 |
| gaps | 700 | 46 | 68 and 78 | 57 | 62 |
| brands | 700 | 53 | 33 and 49 | 55 | 56 |
| finds | 700 | 37 | 40 and 47 | 53 | 28 |
| incidents | 700 | 31 | 54 and 65 | 53 | 29 |
| assets | 700 | 24 | 36 and 44 | 53 | 54 |
| portfolioRecord | 1,000 | 84 | 75 and 103 | 73 | 127 |
| presenceAdvice | 700 | 55 | 53 and 73 | 50 | 29 |
| forecasts | 700 | 59 | 55 and 80 | 50 | 28 |
| presence | 700 | 48 | 65 and 69 | 46 | 69 |
| accountability | 700 | 56 | 84 and 103 | 46 | 52 |
| exclusions | 700 | 27 | 41 and 49 | 45 | 31 |
| remedies | 700 | 24 | 43 and 58 | 40 | 31 |
| channels | 700 | 41 | 51 and 62 | 38 | 30 |
| run | 1,000 | 64 | 74 and 79 | 53 | 31 |
| readPage | 1,000 | 20 | 33 and 45 | 52 | 21 |
| presenceSite | 1,000 | 66 | 62 and 73 | 49 | 93 |
| partner | 1,000 | 47 | 70 and 78 | 48 | 99 |
| find | 1,000 | 35 | 51 and 69 | 45 | 35 |
| brief | 1,000 | 151 | 62 and 75 | 44 | 38 |
| brandScore | 1,000 | 55 | 65 and 69 | 44 | 76 |
| onboarding | 1,000 | 41 | 44 and 45 | 44 | 109 |
| site | 1,000 | 21 | 50 and 51 | 43 | 19 |
| workspace | 2,000 | 125 | 82 and 86 | 57 | 82 |
| capitalOption | 1,000 | 54 | 39 and 41 | 24 | 31 |
| settings | 1,000 | 26 | 26 and 37 | 23 | 38 |
<!-- end -->

<!-- measured: workforce -->
80 asked, 2 requests each. Over the budget alone: 5. Over it only beside the employees: 0. Beside them the middle one takes 1.11 times as long. 3 workers finished 81 pieces of work in 142 seconds. No question asks the database more beside them. Load before, beside, after: 1.1, 5.9, 1.4.

| Page | Budget, ms | Release before | Alone, twice | Beside the employees | Questions |
|---|---:|---:|---:|---:|---:|
| (what changed since a number) | 150 | – | 504 and 506 | 486 | 68 |
| performance | 2,000 | – | 2,525 and 2,672 | 2,808 | 45 |
| quality.item | 1,000 | – | 1,016 and 1,257 | 1,361 | 128 |
| performance.advice | 700 | – | 680 and 707 | 849 | 97 |
| (what opening the platform asks) | 1,000 | – | 1,478 and 1,535 | 1,207 | 223 |
| work | 700 | – | 627 and 769 | 841 | 118 |
| studio.templates | 700 | – | 775 and 849 | 810 | 256 |
| studio | 1,000 | – | 775 and 849 | 810 | 394 |
| (general search, center on) | 700 | – | 580 and 613 | 530 | 445 |
| approvals.one | 1,000 | – | 530 and 627 | 689 | 89 |
| (recall, with its rights) | 700 | – | 432 and 470 | 415 | 302 |
| (what changed, of an hour ago) | 1,000 | – | 457 and 483 | 533 | 67 |
| results | 700 | – | 249 and 272 | 367 | 42 |
| academy | 2,000 | – | 827 and 835 | 989 | 57 |
| (the office as it opens) | 1,000 | – | 564 and 571 | 481 | 133 |
| (all my offices beside each other) | 2,000 | – | 572 and 645 | 790 | 103 |
| studio.template | 1,000 | – | 310 and 412 | 374 | 302 |
| trail | 700 | – | 193 and 215 | 246 | 31 |
| day | 2,000 | – | 501 and 549 | 666 | 66 |
| employees | 700 | – | 157 and 201 | 230 | 63 |
| lessons | 700 | – | 187 and 189 | 223 | 63 |
| skill | 1,000 | – | 189 and 201 | 307 | 92 |
| schedules | 700 | – | 186 and 191 | 206 | 76 |
| (asked again while work goes on) | 150 | – | 58 and 60 | 43 | 97 |
| approvals | 700 | – | 161 and 184 | 201 | 96 |
| skills | 700 | – | 190 and 239 | 200 | 71 |
| workforce | 2,000 | – | 526 and 545 | 558 | 148 |
| (figures of cost and of the queue) | 1,000 | – | 195 and 214 | 271 | 179 |
| (search of the center) | 700 | – | 140 and 164 | 189 | 79 |
| studio.preview | 1,000 | – | 277 and 338 | 253 | 95 |
| studio.version | 1,000 | – | 277 and 338 | 253 | 254 |
| people | 700 | – | 115 and 157 | 166 | 39 |
| (files) | 1,000 | – | 256 and 306 | 224 | 181 |
| studio.new | 1,000 | – | 211 and 236 | 211 | 93 |
| messages.one | 1,000 | – | 151 and 207 | 205 | 37 |
| performance.item | 1,000 | – | 145 and 156 | 202 | 64 |
| costs.load | 700 | – | 117 and 129 | 137 | 39 |
| tower.count | 700 | – | 107 and 161 | 136 | 36 |
| quality.reviews | 700 | – | 150 and 159 | 134 | 31 |
| tower | 2,000 | – | 245 and 266 | 370 | 67 |
| memory | 700 | – | 109 and 113 | 123 | 42 |
| rooms.arrange | 1,000 | – | 162 and 200 | 170 | 129 |
| rooms | 1,000 | – | 162 and 200 | 170 | 71 |
| work.item | 1,000 | – | 85 and 126 | 155 | 247 |
| quality | 2,000 | – | 208 and 246 | 303 | 40 |
| employee.look | 1,000 | – | 88 and 140 | 128 | 76 |
| employee | 1,000 | – | 88 and 140 | 128 | 153 |
| rooms.versions | 1,000 | – | 98 and 116 | 124 | 27 |
| health | 2,000 | – | 183 and 193 | 246 | 70 |
| emergency | 2,000 | – | 202 and 226 | 224 | 117 |
| lesson | 1,000 | – | 98 and 141 | 107 | 62 |
| feedback | 700 | – | 60 and 62 | 73 | 64 |
| costs | 2,000 | – | 226 and 296 | 199 | 96 |
| projects | 700 | – | 77 and 92 | 64 | 41 |
| governance | 2,000 | – | 137 and 166 | 183 | 53 |
| costs.lines | 700 | – | 77 and 77 | 59 | 34 |
| results.item | 1,000 | – | 53 and 101 | 85 | 97 |
| person | 1,000 | – | 80 and 102 | 82 | 81 |
| projects.item | 1,000 | – | 88 and 137 | 79 | 165 |
| costs.budgets | 700 | – | 51 and 74 | 51 | 43 |
| meetings | 700 | – | 48 and 53 | 49 | 54 |
| ask | 700 | – | 34 and 42 | 49 | 30 |
| memoryItem | 1,000 | – | 61 and 100 | 68 | 47 |
| schedules.item | 1,000 | – | 81 and 106 | 64 | 39 |
| materials | 700 | – | 48 and 85 | 43 | 58 |
| publicKnowledge | 700 | – | 24 and 29 | 43 | 17 |
| academyEmployee | 1,000 | – | 85 and 111 | 52 | 74 |
| messages | 700 | – | 50 and 51 | 36 | 30 |
| meetings.one | 1,000 | – | 74 and 95 | 51 | 84 |
| models | 2,000 | – | 54 and 58 | 98 | 30 |
| assistant | 1,000 | – | 77 and 83 | 49 | 41 |
| exercises | 700 | – | 45 and 63 | 33 | 58 |
| studio.compare | 1,000 | – | 76 and 83 | 46 | 97 |
| skillReviews | 700 | – | 44 and 46 | 31 | 18 |
| look | 1,000 | – | 46 and 50 | 43 | 25 |
| trial | 1,000 | – | 47 and 75 | 41 | 31 |
| preferences | 700 | – | 31 and 33 | 27 | 21 |
| mine | 2,000 | – | 61 and 75 | 75 | 38 |
| quality.rules | 700 | – | 33 and 43 | 24 | 30 |
| material | 1,000 | – | 41 and 55 | 24 | 32 |
<!-- end -->

**How the lane gets on.** Work is given and carried out by the code of production, with skills that ask no model, and apart from that with *prepared answers*: a server on the same machine
that answers after some seconds, as a model does. No provider was asked, so it says how long the platform takes and never how long a model does.

<!-- measured: queue -->
| | Pieces done in a minute | Given to begun, middle | slowest twentieth | Begun to done, middle | slowest twentieth |
|---|---:|---:|---:|---:|---:|
| One piece at a time, nothing else waits | – | 1.3 s | 2.5 s | 4.2 s | 7.1 s |
| One worker, a queue that does not end | 14 | 88 s | 138 s | 4.1 s | 6.1 s |
| All 3 workers, the same | 41 | 79 s | 131 s | 3.7 s | 7.2 s |
| One worker, with a prepared answer of 4 s | 7.0 | 87 s | 144 s | 8.0 s | 11 s |
| All 3 workers, with a prepared answer of 4 s | 20 | 87 s | 140 s | 8.9 s | 11 s |
| An office with 3 pieces beside one with 300 | – | 5.3 s | 9.1 s | 4.4 s | 8.5 s |
| The office with 300, those that were begun | 14 | 108 s | 157 s | 5.4 s | 8.7 s |

- An event is with somebody who looks 4,187 ms after it happened (middle; slowest twentieth 15,645 ms, of 304 events). The page asks again 5 seconds after each answer, and an answer takes 523 ms.
- A stop of everything while employees read the books: said in 172 ms, and 1,101 ms after it was pressed nothing works any more (2 were at work).
- A stop of everything while they wait for a prepared answer: said in 178 ms, and 2,938 ms after it was pressed nothing works any more (3 were at work).
- A prepared answer put the result of 14 pieces into words with one worker and of 41 with all of them.
- Load at the end of each: one worker 1.4, all workers 4.8, prepared, all workers 1.8.
<!-- end -->

**The office in a browser**, by how many work in it. The browser of this machine has no graphics card and paints with the processor, so its pictures a second are the least any device does and say nothing about a real one.
What does not depend on the card is what is loaded, what is drawn and how much of it, and that nothing is drawn while nobody looks.

<!-- measured: picture -->
A window of 1440x900. The processor painted: the columns marked with * are those of a machine without a graphics card. A real card and a real telephone were not measured.

| People, floors | Quality | Fetched for the first picture / the whole one, MB | First picture / whole one, s * | Pictures a second, at work / walking * | Draws a picture | Triangles | Memory of the page, MB | Textures / shapes held |
|---|---|---:|---:|---:|---:|---:|---:|---:|
| 10 on 1 | middle | 4.2 / 7.0 | 6.5 / 6.5 | 1.8 / 1.8 | 37 | 83,709 | 26 | 58 / 35 |
| 30 on 2 | middle | 4.9 / 7.7 | 6.9 / 6.9 | 1.8 / 1.6 | 50 | 150,467 | 30 | 85 / 49 |
| 60 on 3 | low | 4.9 / 4.9 | 6.3 / 6.3 | 2.0 / 2.0 | 52 | 102,415 | 27 | 66 / 50 |
| 60 on 3 | middle | 4.9 / 7.7 | 7.1 / 7.1 | 1.4 / 1.4 | 52 | 161,499 | 33 | 68 / 50 |
| 60 on 3 | high | 4.9 / 7.7 | 9.8 / 9.8 | 1.0 / 1.0 | 135 | 688,718 | 34 | 70 / 50 |
| 150 on 7 | middle | 4.9 / 7.7 | 6.5 / 6.5 | 1.8 / 1.8 | 51 | 163,000 | 42 | 76 / 50 |
| 300 on 12 | low | 4.9 / 4.9 | 6.5 / 6.5 | 2.0 / 2.0 | 52 | 102,986 | 47 | 65 / 51 |
| 300 on 12 | middle | 4.9 / 7.7 | 6.5 / 6.5 | 1.8 / 1.8 | 52 | 164,321 | 53 | 67 / 51 |
| 300 on 12 | high | 4.9 / 7.7 | 10.5 / 10.5 | 1.0 / 1.2 | 135 | 531,049 | 53 | 69 / 51 |

- Hidden: 0 pictures in 5 seconds, and 0 requests. Nothing moves and nothing changed: 0 pictures. Looked at again: 8.
- The graphics card is lost: the page is told, 0 pictures are drawn without it, and the same office stands again 5,223 ms after it came back.

| With 300 people | Laid out and painted, ms * | One of ten changes painted, ms * | Elements |
|---|---:|---:|---:|
| The light plan, one floor | 25 | 16 | 739 |
| The light plan, the whole house | 123 | 28 | 8,319 |
| The management view | 19 | 17 | 480 |
<!-- end -->

**What keeps an answer right that is told a second time**

| Kept | Goes with | Held by |
|---|---|---|
| Whether the center is on, and since when | The moment somebody turns it on or off; ten minutes at the most | `OffAndOnAgainTest::turned_off_with_work_in_it_nothing_moves_and_on_again_everything_goes_on`, `OffCostsNothingTest` |
| The cash flow, tax beside the books, the products to see to first, a company's figures and the law about it, as in the release before | Everything it went with before. The work of an office and its requests are not among it: no such answer tells of them, and they change many times a minute while employees work | `OffCostsNothingTest::what_is_kept_about_the_books_is_not_worked_out_again_because_an_employee_works`, `KeptPartsTest`, `KeptCashFlowTest` |
| Data quality, the legal control tower and the strategic control tower, as in the release before | Everything it went with before, but for the entries of the trail that leave every record as it was | `LastOnTheTrailTest`, `KeptAnswersStandTest`, `KeptPartsTest`, `EverySkillInEveryOfficeTest::in_an_office_with_a_month_of_records_each_skill_answers_or_says_what_nobody_recorded` |
| Which offices are open to the reader, and what the employees in them are called | The request. Nothing of it is kept for the next one, so a right taken away counts at once | `OffCostsNothingTest::with_the_center_on_a_page_asks_no_more_the_more_offices_and_employees_there_are` |

**Over their budget, each by name.** The budgets are our own: a list has 700 ms, one record 1,000, what asks every register at once 2,000, the office as it opens 1,000, what changed in it 150.

| Where | Over it | Why, and what it means |
|---|---|---|
| The business, with nobody at work | 27 of 91: rankings, reports and searches over all products or all customers of six years | Each was over it in the release before, on the same records, and takes no longer now |
| The business, only beside employees at work | 7 of 91, by 1 to 29 percent: product by month, both tax reports, the forecast of revenue, movement and renewals of subscriptions, one customer | They lie close under it alone, and share four processors with three workers. None asks the database more |
| The strategic center | 10 of 74, with nobody at work and beside employees alike | Nine of them were over it in the release before. The list of decisions took 600 ms then and 728 now: it names who may decide, a list of people asks about each of them, and the offices brought 52 people to the 23 there were |
| The workforce center, on an installation with 307 employees | What changed since a number: 434 to 506 ms, and 200 to 300 with up to 67 employees | What the reader may see of 307 employees is worked out anew each time. The page asks five seconds after each answer, so nobody waits for it |
| | Performance: 2,310 to 2,672 ms, and advice on it 680 to 799 | 736,000 rows are read and 3 MB are sent: every figure of every employee |
| | A review of a result: 1,016 to 1,257 ms where many results speak of the same figures, 186 where few do | It is set beside the last 50 that do |
| | The board of tasks 627 to 830 ms, the templates of the Studio 775 to 954 | Each line says what this reader may do with it |
| | What opening the platform asks (`/auth/me`): 1,276 to 1,535 ms | 1,142 in the release before. It grows with how many requests wait for one person: 0.4 s with 400, 0.2 to 0.3 with 40, measured with 3,720 |

**What was not measured here, and why**

- **A real phone, a real graphics card, a real screen.** There is none here. The weight, the triangles and the draws are the engine's own; the pictures a second on a device are for whoever holds one:
  the page chooses a lower quality by itself where they are too few.
- **A real model.** No provider was asked. What an answer of one takes and costs is in the ledger of an installation, by model and by day.
- **A network.** The browser, the workers and the database are on one machine. What a line adds to what is loaded was not simulated.
- **A larger machine.** The lane was not measured with more than its three processes. How to give it more is in [OPERATORS_GUIDE.md](OPERATORS_GUIDE.md).

<details>
<summary>Every page of the workforce center</summary>

<!-- measured: pages -->
80 pages. Over their budget: 6 ((what opening the platform asks), studio.templates, performance.advice, work, performance, (what changed since a number)). Load of the machine: 1.1. Asked in offices with 17, 37, 40, 67, 307 employees, 38 of 129 addresses ask the database more in a larger one: `/api/v1/workforce/offices/{office}/studio?companies[]=1`, `POST /api/v1/workforce/offices/{office}/results/{result}/files`, `POST /api/v1/workforce/offices/{office}/costs/files`, `recall:What is known of receivables of the clinics`, `recall:ما نعرفه عن هامش الضمادات`, `/api/v1/workforce/offices/{office}/versions/{version}/builder?companies[]=1`, `/api/v1/workforce/offices/{office}/tasks/board?companies[]=1`, `/api/v1/workforce/offices/{office}/studio/templates/{template}?companies[]=1`, `/api/v1/workforce/offices/{office}/versions/{version}/preview?companies[]=1`, `/api/v1/workforce/offices/{office}/studio/roles?companies[]=1`, `/api/v1/workforce/offices/{office}/approvals/{approval}?companies[]=1`, `/api/v1/workforce/offices/{office}/now`, `/api/v1/workforce/offices/{office}/deployments/{deployment}?companies[]=1`, `/api/v1/workforce/offices/{office}/now?companies[]=1`, `/api/v1/workforce/offices/{office}/tower?companies[]=1`, `/api/v1/workforce/offices/{office}/quality/reviews/{review}?companies[]=1`, `/api/v1/workforce/offices/{office}/day?companies[]=1`, `/api/v1/workforce/offices/{office}/academy?companies[]=1`, `/api/v1/workforce/offices/{office}/employees?per_page=100&companies[]=1`, `/api/v1/workforce/offices/{office}/employees?companies[]=1`, `/api/v1/workforce/offices/{office}/knowledge/{knowledge}?companies[]=1`, `/api/v1/workforce/offices/{office}/governance?companies[]=1`, `/api/v1/workforce/offices/{office}/approvals?for=me&per_page=100&companies[]=1`, `/api/v1/workforce/offices/{office}/knowledge?companies[]=1`, `/api/v1/workforce/offices/{office}/approvals?companies[]=1`, `/api/v1/workforce/offices/{office}/layout`, `/api/v1/workforce/offices/{office}/emergency?companies[]=1`, `/api/v1/workforce/offices/{office}/layout?companies[]=1`, `/api/v1/workforce/offices/{office}/academy/materials?companies[]=1`, `/api/v1/workforce/offices/{office}/academy/materials/{material}?companies[]=1`, `/api/v1/workforce/offices/{office}/results?order=7&per_page=50&companies[]=1`, `/api/v1/workforce/offices/{office}/results?who=d3&per_page=5&companies[]=1`, `/api/v1/workforce/offices/{office}/results?who=d28&per_page=5&companies[]=1`, `/api/v1/workforce/offices/{office}/departments?companies[]=1`, `/api/v1/workforce/offices/{office}/messages?box=all&order=7&per_page=5&companies[]=1`, `/api/v1/workforce/offices/{office}/playbooks?companies[]=1`, `/api/v1/workforce/offices/{office}/orders?who=d3&stage=open&per_page=6&companies[]=1`, `/api/v1/workforce/offices/{office}/orders?who=d28&stage=open&per_page=6&companies[]=1`.

| Page | Budget, ms | First reader | Next reader | Statements | One asked at most | Slowest answer |
|---|---:|---:|---:|---:|---:|---|
| (what changed since a number) | 150 | 434 | 446 | 68 | 4 | `…/events?after={after}&known={known}` |
| studio.templates | 700 | 954 | 940 | 257 | 10 | `…/studio` |
| (what opening the platform asks) | 1,000 | 1,276 | 1,232 | 222 | 28 | `/auth/me` |
| performance.advice | 700 | 799 | 879 | 97 | 3 | `…/quality/advice` |
| work | 700 | 830 | 822 | 122 | 6 | `…/tasks/board` |
| performance | 2,000 | 2,310 | 2,339 | 46 | 3 | `…/performance` |
| (general search, center on) | 700 | 692 | 617 | 445 | 8 | `/search?q=%D9%87%D8%A7%D9%85%D8%B4` |
| studio | 1,000 | 954 | 940 | 395 | 10 | `…/studio` |
| approvals.one | 1,000 | 652 | 659 | 89 | 11 | `…/approvals/{approval}` |
| (recall, with its rights) | 700 | 448 | 433 | 302 | 14 | `recall:ما نعرفه عن هامش الضمادات` |
| (the office as it opens) | 1,000 | 594 | 489 | 133 | 4 | `…/now` |
| results | 700 | 328 | 352 | 43 | 4 | `…/results` |
| academy | 2,000 | 878 | 844 | 56 | 4 | `…/academy` |
| (what changed, of an hour ago) | 1,000 | 414 | 429 | 67 | 4 | `…/events?after={before}&known={known}` |
| (asked again while work goes on) | 150 | 55 | 54 | 97 | 3 | `…/academy/trials/{trial}` |
| studio.template | 1,000 | 359 | 344 | 302 | 6 | `…/people/candidates` |
| schedules | 700 | 240 | 216 | 76 | 4 | `…/schedules` |
| employees | 700 | 228 | 208 | 63 | 5 | `…/employees` |
| approvals | 700 | 224 | 196 | 97 | 4 | `…/approvals` |
| (all my offices beside each other) | 2,000 | 634 | 601 | 103 | 5 | `…/mine/tower` |
| skills | 700 | 213 | 218 | 71 | 6 | `…/skills` |
| workforce | 2,000 | 578 | 508 | 148 | 4 | `…/now` |
| trail | 700 | 197 | 172 | 31 | 4 | `…/trail` |
| studio.version | 1,000 | 273 | 279 | 255 | 6 | `…/versions/{version}/builder` |
| lessons | 700 | 190 | 180 | 63 | 4 | `…/academy/lessons` |
| quality.reviews | 700 | 180 | 150 | 31 | 3 | `…/quality/reviews` |
| studio.new | 1,000 | 255 | 234 | 93 | 6 | `…/studio/roles` |
| day | 2,000 | 504 | 493 | 67 | 4 | `…/day` |
| skill | 1,000 | 234 | 223 | 92 | 6 | `…/skills/{skill}` |
| people | 700 | 159 | 135 | 39 | 3 | `…/people` |
| rooms.arrange | 1,000 | 226 | 110 | 130 | 3 | `…/layout` |
| rooms | 1,000 | 226 | 110 | 72 | 3 | `…/layout` |
| tower.count | 700 | 157 | 158 | 36 | 3 | `…/tower/{count}` |
| (files) | 1,000 | 225 | 224 | 180 | 7 | `…/POST costs/files` |
| studio.preview | 1,000 | 222 | 210 | 95 | 6 | `…/versions/{version}/preview` |
| messages.one | 1,000 | 208 | 195 | 37 | 3 | `…/messages/{message}` |
| (figures of cost and of the queue) | 1,000 | 200 | 194 | 177 | 7 | `…/costs` |
| (search of the center) | 700 | 140 | 130 | 79 | 4 | `…/search?q=%D8%A7%D9%84%D9%85%D9%88%D8%B1%D8%AF%D9%8A%D9%86` |
| quality.item | 1,000 | 186 | 186 | 69 | 4 | `…/quality/reviews/{review}` |
| costs.load | 700 | 130 | 124 | 38 | 3 | `…/costs/load` |
| performance.item | 1,000 | 169 | 165 | 64 | 3 | `…/performance/{deployment}` |
| memory | 700 | 117 | 115 | 41 | 3 | `…/knowledge` |
| lesson | 1,000 | 163 | 122 | 63 | 4 | `…/academy/lessons/{lesson}` |
| employee.look | 1,000 | 162 | 135 | 76 | 4 | `…/deployments/{deployment}` |
| employee | 1,000 | 162 | 135 | 153 | 4 | `…/deployments/{deployment}` |
| projects | 700 | 106 | 96 | 42 | 3 | `…/projects?state=open&` |
| tower | 2,000 | 279 | 300 | 66 | 5 | `…/tower` |
| projects.item | 1,000 | 142 | 119 | 167 | 4 | `…/projects/{project}` |
| rooms.versions | 1,000 | 132 | 130 | 27 | 3 | `…/layout/versions` |
| costs | 2,000 | 254 | 257 | 97 | 7 | `…/costs` |
| quality | 2,000 | 247 | 246 | 41 | 3 | `…/quality` |
| person | 1,000 | 122 | 104 | 81 | 3 | `…/colleagues/{user}` |
| feedback | 700 | 85 | 73 | 64 | 4 | `…/academy/feedback` |
| health | 2,000 | 226 | 203 | 70 | 6 | `…/health` |
| costs.lines | 700 | 77 | 65 | 34 | 3 | `…/costs/entries` |
| emergency | 2,000 | 218 | 220 | 111 | 4 | `…/emergency/targets` |
| work.item | 1,000 | 108 | 104 | 249 | 5 | `…/messages?box=all&order=7&per_page=5&` |
| meetings.one | 1,000 | 107 | 92 | 84 | 3 | `…/meetings/{meeting}` |
| exercises | 700 | 70 | 56 | 59 | 3 | `…/academy/exercises` |
| schedules.item | 1,000 | 99 | 93 | 39 | 4 | `…/schedules/{schedule}` |
| costs.budgets | 700 | 67 | 60 | 43 | 4 | `…/costs/budgets` |
| materials | 700 | 66 | 61 | 59 | 3 | `…/academy/materials` |
| messages | 700 | 63 | 48 | 30 | 3 | `…/messages?box=inbox&` |
| studio.compare | 1,000 | 90 | 72 | 96 | 4 | `…/versions/{version}/compare` |
| skillReviews | 700 | 60 | 44 | 18 | 2 | `…/center/skills/reviews` |
| governance | 2,000 | 167 | 164 | 54 | 4 | `…/governance` |
| assistant | 1,000 | 81 | 67 | 35 | 3 | `…/assistant` |
| memoryItem | 1,000 | 68 | 77 | 46 | 3 | `…/knowledge/{knowledge}` |
| results.item | 1,000 | 71 | 75 | 97 | 4 | `…/results/{result}` |
| academyEmployee | 1,000 | 74 | 74 | 74 | 3 | `…/academy/employees/{deployment}` |
| meetings | 700 | 49 | 47 | 55 | 3 | `…/meetings?state=coming&` |
| ask | 700 | 45 | 41 | 30 | 3 | `…/playbooks` |
| quality.rules | 700 | 43 | 38 | 30 | 3 | `…/quality/rules` |
| look | 1,000 | 57 | 44 | 25 | 3 | `…/mine/look` |
| trial | 1,000 | 52 | 48 | 31 | 3 | `…/academy/trials/{trial}` |
| publicKnowledge | 700 | 35 | 26 | 17 | 2 | `…/center/public-knowledge` |
| preferences | 700 | 32 | 26 | 21 | 2 | `…/mine/preferences` |
| material | 1,000 | 44 | 37 | 32 | 3 | `…/academy/materials/{material}` |
| mine | 2,000 | 86 | 74 | 38 | 4 | `…/mine/orders?most=20&` |
| models | 2,000 | 65 | 48 | 30 | 3 | `…/quality/models` |
<!-- end -->

</details>

## 2. From the release before to this one

- **Every migration only adds**, to a table there is or a new one. No table and no column of an older release is renamed or removed, and nothing is seeded again.
- **What stood there reads the same afterwards** in every column it had, but for what an upgrade works out again anyway: where a duty of the law stands.
- **Older tables that got something**: `tasks`, `approvals`, `ai_spend` and `ai_budgets`. What was in them says nothing in the new columns.
- **What an upgrade writes by itself**: the eighteen permissions of the center, given to nobody, and entries in the audit trail.
- **The center arrives empty and off**, for the installation and for every office. No employee is made, no command of the clock begins work, no model is asked and nothing is paid.
  The menu names the center to nobody but the owner, until somebody is given `workforce.view`. Whoever has that while it is off reads that it is off.
- It can be run again at any time. A run that was cut off goes on from the first migration that is missing.

With Docker nothing is started that was not there: the lane `workforce` is one more supervisor in the container `worker`, with 3 processes of up to 512 MB. On a host restart `premier-horizon`.

## 3. The ways back

First, for all three, with the code of this release: stop `nginx`, `worker` and `scheduler`.

| | A. The older release on this schema | B. The schema as well | C. The backup |
|---|---|---|---|
| When | Something does not work, and the records are to stay | The center is given up | The database itself is in doubt |
| Do | `premier:before-older-release --write` (`--to=v4` for V4), then the old images | `migrate:rollback --batch=<n> --force`, then the old images | `premier:after-restore --write`, `scripts/restore.sh` over the live database, then the old images |
| Lost | Nothing | Every record of the center, with its requests, notices, budgets, tasks and permissions | Everything since the backup |
| Not touched | Everything | Every record of the older release | |
| Coming forward again | `premier:upgrade`: nothing to migrate, and everything is there with its office, its companies and its state | `premier:upgrade`: the center is empty and off | `premier:upgrade` |

**Turning it off is less than going back.** Where only the center is in question, turn it off on its page of settings (`/workforce/settings`). Every record stays, nothing works by itself, and
nothing has to be migrated.

### What A sets aside

An older release shows whatever stands in the lists the releases share. So what it has no word for is taken out of them first, whole and with its number, into `set_aside_for_an_older_release`:

| What | How it comes back |
|---|---|
| Work on the task board, requests for approval with everything said about them, decisions of the guardrail about them | With the same number. What names it finds it again |
| Notices, their sending, and the rules for them | The same. None is sent a second time |
| Conversations with the assistant in an office, their files, reports and results as files. The files lie where they are | The same |
| The permissions of the center, and who has them | Given again only to an account that still is what it was: one that was closed, got another role or lost a company meanwhile gets nothing back, and `premier:upgrade` says how many |
| Jobs of the center in any queue | Queued again |

- A duty, an action or a plan that an AI employee has goes to the person who answers for it. It stays there afterwards.
- The records of the center itself lie in tables no older release reads. They are not moved.
- The money that was spent stays in `ai_spend`, because it counts against the limits of the installation, and the older release goes on counting.
- **The audit trail stays whole**, and so do the errors of the platform. Both are never rewritten, so whoever may open the trail reads there what was done in the center.
- What an older release records meanwhile stays. The older release brings itself up when it starts, and brings none of this back.
- `premier:before-older-release` without `--write` says how much there is and changes nothing. With the workers running it refuses.

### What B removes

[../UPGRADE.md](../UPGRADE.md) §6 has it migration by migration. A piece of older work an employee had goes to the person who answers for it. Whoever wants the records later restores the backup.

## 4. A backup, and what a restore leaves

`scripts/backup.sh` takes the whole database and every stored file. A result, a paper brought to an office and a file of a conversation lie with the other stored files, so nothing of the center needs a step of
its own. The drill (`scripts/restore.sh` without a target) compares the count of every table and every file. Each record of the center names its office, and an office its companies, so the scope comes back with it.

After a restore over the live database `premier:after-restore --write` does this for the center, beside what [../RUNBOOK.md](../RUNBOOK.md) §4 names:

| What | What is done |
|---|---|
| A run that was under way | Its lease ends, and the next worker goes on behind its last finished step |
| A test of an employee that was under way | It ends as one that was not run. Ask for it again |
| A right lent to an employee for a time | It ends. The backup does not know whether it was taken back since |
| Jobs in the lane `workforce`, held places, kept answers | Thrown away. What is due is queued again within a minute |
| A schedule whose time went by | Nothing by this command. The next look makes it up where it still makes sense, and writes it down as missed where not |
| A meeting nobody ended, a review that waits, a notice | Nothing. They end or are told by themselves |
| A place of practice | Nothing. It leaves no record behind, whenever it is cut off |

**What only a person knows:** a stop, a pause, an employee who was let go or a right that was taken away after the backup was taken is not in it. The command says how many stops there are.
Look at `/workforce/emergency` before you start the workers, and stop there what was stopped.

## 5. Time and locks

On 26 December 2026, on a database of V5 with 1,000,136 tasks, 288,600 requests for approval, 2,000,000 lines of spending and 1.6 million lines of the ledger (4.6 GB), on one development machine:

| What | Time |
|---|---|
| The 40 migrations there were then | 19.2 seconds |
| Of these the longest: `2027_07_03_092000`, on the lines of spending | 12 seconds |
| `2027_07_01_093000`, on the tasks | 2 seconds |
| `2027_07_03_090000`, on the requests | 1 second |
| Each of the other 37 | under 0.7 seconds |
| Working out again where 2,572 duties of the law stand, at the end of an upgrade | 49 seconds |
| `premier:before-older-release --write` | 1.5 seconds, with nothing of the center in use |
| `migrate:rollback` over all 40 | 4.8 seconds |

Two came after this measuring. The 41st builds four indexes on tables of the center, which are empty at the first upgrade, and touches no older table. The 42nd builds one on the audit trail:
0.4 seconds over 2,152,536 entries of it.

Each migration is one transaction, and holds its table until it ends: nobody reads or writes `ai_spend`, `tasks` or `approvals` for as long as the line above says. No other older table is locked for reading.
The platform is stopped meanwhile in any case, by the order of [../UPGRADE.md](../UPGRADE.md) §2.

## 6. What was rehearsed, and what could not be

On 26 December 2026, on PostgreSQL 16, with invented records, by [`tools/upgrade/rehearse.sh`](../../tools/upgrade/rehearse.sh). The older release was set up from its own commit and wrote the first
records. "The same" means each record compared by a checksum over every column it had, and the number of records of every table.

| Rehearsal | From V5 (`d52fdb57`) | From V4 (`fb44e9e6`) |
|---|---|---|
| The starting point | 68,698 records in 474 of 476 tables, and the answers of 224 addresses | 68,392 records in 336 of 340 tables, 201 addresses |
| `premier:upgrade --dry-run` | Nothing changed | Nothing changed |
| `premier:upgrade`, twice | 42 migrations in 2.7 seconds, every record the same. The second run found nothing to do | 116 migrations in 5.4 seconds, the same |
| This release's own records, one for every table, for each new column of an older table and for each new word | 536 of 538 tables | 533 of 538 tables |
| A, then the older release, its own `premier:upgrade` and every address | 224 of 224 answer as before, and none says a word of the center but the trail and the errors | 201 of 201, the same |
| Forward out of A | Every record the same | The same |
| B with all those records in place, then the older release | Every record of the older release the same, the schema the older one but for the wording of one rule. 224 of 224 answer as before | The same, two wordings, 201 of 201 |
| Forward out of B | Every record the same | The same |

The tables without a record need what cannot be invented: a registration bound to one approved act by its content, a proposal that quotes a stored text word for word, and, for V4, three that hang on another empty one.

| With the center in use | What came of it |
|---|---|
| Four offices (three of companies, one of a group), 66 employees, 66 orders, plans, meetings, results, holds, loans and 25 schedules: 96,648 records in 541 tables | The starting point |
| A | 66 tasks, 67 requests, 198 notices and 750 records that belong to them or to the permissions set aside. V5 answers all of its 224 addresses, and shows nothing of the center |
| Forward out of A | Everything is there as it was, and nothing waits |
| B, and forward again | No error, nothing left that names the center, all addresses of V5 answer, and the center comes back empty and off |
| A backup and the drill | Restore verified: 542 tables and 56 stored files. 97,081 records, each the same; 4,291 of them in 62 tables of the center |

Tests hold the core of it in every build: `EachStepThereAndBackTest`, `ThereAndBackTest`, `WhatTheOlderReleaseIsNotShownTest`, `BackToTheReleaseBeforeTest`, `OffAndOnAgainTest`, `AfterRestoreTest` and `WhatIsNeverRemovedTest`.

**In containers** the pipeline went the same way from both releases with [`tools/upgrade/containers.sh`](../../tools/upgrade/containers.sh), after the last migration: run 51978791083 of `ci.yml`, every step as it should be.

**Could not be tried here:** your own data and your server, and people working meanwhile.

## 7. How to rehearse it yourself, with your own data

On a machine beside the one people work with, or on that one outside working hours. It makes a copy, works on the copy alone, sends nothing and asks no Odoo.

```bash
PREMIER_KEEP_RESTORE_CHECK=1 scripts/restore.sh <your backup>      # leaves <database>_restore_check
FROM=<database>_restore_check bash tools/upgrade/rehearse.sh       # from V4: the same with fb44e9e6 behind it
```

It needs the `APP_KEY` of that database in `backend/.env`, room for one more copy, and a database account that may create one. It ends with "Rehearsed from … and back", or with the first step that was
not as it should be. Afterwards drop the copy: it is every figure of every company.
