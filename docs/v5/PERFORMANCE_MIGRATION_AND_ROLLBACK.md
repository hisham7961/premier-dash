# The strategic center: speed, the way to it, and the way back

| Part | Answers |
|---|---|
| 1 | How quick the pages are beside a running research, against the figures before |
| 2 | What the way from the release before does to a database in use |
| 3 | The three ways back, and what each one loses |
| 4 | What was rehearsed, and what could not be |
| 5 | How to rehearse it yourself, with your own data |

What to do on the day, step by step, is in [UPGRADE.md](UPGRADE.md) and [../UPGRADE.md](../UPGRADE.md).

## 1. Speed

How it was taken is in [`tools/bench/README.md`](../../tools/bench/README.md), and one command takes all of it again:
`tools/bench/center.sh premier_bench_all pd_demo`. The figures before are those of
[`PERFORMANCE_RESULTS.md`](../pre-v5-review/PERFORMANCE_RESULTS.md), taken on `d43778c3` over the same records.

| | |
|---|---|
| Measured on | 25 December 2026 |
| The machine | 4 processors, 16 GB of memory, PostgreSQL 16 with 128 MB of shared buffers, PHP 8.3. Other work ran on it the whole time: how much stands above each table |
| Six years of trading and the legal center | 300,000 invoices, 1,582,096 ledger lines, two accounts in Odoo, 32 companies, 2,400 duties |
| A year of the center in eight of them | 3.2 million records, 2.4 GB: 704 competitors with 231,360 prices and 74,112 changes, 220,448 versions of public pages, 435,072 pieces of evidence, 288 markets, 3,040 opportunities, 128 plans with 640 objectives, 288 decisions, 8,928 incidents, 7,392 briefs |
| The research beside it | The lane with its two workers at their low priority, without a rest between two pages, over a server of our own with invented shops |

**What it says**

- **The research does not hold up a page.** No page of the center is over its budget only while the lane reads. Of the 129 business and legal questions two are: the movement of subscriptions (1,385 ms alone,
  1,630 beside it, of 1,500) and the morning summary (1,974 and 2,575, of 2,000), in minutes in which other work wanted two to five times the processors there are.
- **The business and legal pages cost what they cost before.** For 118 of the 129 the processors do at most a sixth more for an answer than before, and nine of the others
  take under 70 ms of work. 111 ask the database as often as before, give or take two. The general search looks through the center as well: 627 ms of work instead of 489, and in quieter minutes it answered in 380 to 900 ms.
- **65 of the 73 pages of the center keep their budget for the first reader after a change, and all 73 for the next one.** A list has 700 ms, one record 1,000, and what asks every register at once 2,000.

**What keeps an answer right that is told a second time**

| Kept | Goes with | Held by |
|---|---|---|
| A figure of a company over some days, for the tower, the plans, the objectives and the companies side by side | One record of its account, one rate, one setting, how far the books were read, another right of the reader, the day. Ten minutes at most. Unattended work asks the books each time | `CompanyFiguresTest::a_figure_asked_again_is_told_without_the_books_until_one_record_a_right_or_an_answer_of_the_account_is_another`, `PortfolioTest::the_same_days_are_told_again_without_the_books_and_anew_once_one_of_them_is_another` |
| The limits of the law a company passed and the tax it owes, for each plan, market, opportunity and analysis | Everything the legal control tower rests on, the reader, the day | `LawForTheCenterTest::what_a_company_passed_and_owes_is_worked_out_once_for_each_reader_until_a_record_behind_it_is_another` |

What a list asks does not grow with it: `EachThingIsAskedOnceTest`.

**Over their budget now, each by name**

| Page | Budget, ms | First reader | What it waits for |
|---|---:|---:|---|
| Companies side by side | 2,000 | 4,816 | Five figures over two spans of days in eight companies, out of 1.5 million ledger lines. The next reader waits 494 |
| Where to go next | 700 | 1,372 | The tax of a year, period by period, out of the invoices |
| Opportunity, plan, analysis, market, a way into a market | 1,000 | 1,013 to 1,356 | The same. It is worked out once: whoever opens the next of these pages waits 127 to 407 |
| Objectives | 700 | 1,143 | The gross profit of seven spans of days. The next reader waits 181 |
| What every page asks beside its own | 1,000 | 1,186 | The number on "waiting for you", counted over 3,400 open questions in 32 companies. It is counted each time, so that it is never an older one |

Of the business and legal questions 34 are over their budget. Thirty were before, for the reasons in section 5 of the page before, and nothing was done to them here. The other four:

| Question | Budget, ms | Before | Now | Work before | Work now |
|---|---:|---:|---:|---:|---:|
| General search for "SKU-000", which looks through the center as well | 500 | 372 | 643 | 323 | 443 |
| A company from every side, first account | 1,000 | 711 | 1,044 | 649 | 722 |
| A company from every side, second account | 1,000 | 789 | 1,041 | 713 | 700 |
| Tax for a year, second account | 1,500 | 1,127 | 1,518 | 1,002 | 995 |

The last three cost what they did; they waited for a processor. The two lines of the general search were taken once more after the others, when it had been made to put a day into words once and not for every brief.

<details>
<summary>Every page of the center</summary>

<!-- measured: center -->
74 asked, 3 requests each. Over the budget alone: 8. Over it only beside the lane: 0. The lane read 636 pages in 133 seconds and found 4,762 changes; 0 rounds broke. Load before, beside, after: 2.7, 4.6, 4.9.

| Page | Budget, ms | First reader after a change | Next reader | Beside the lane | Statements | Slowest answer |
|---|---:|---:|---:|---:|---:|---|
| portfolioCompare | 2,000 | 4,816 | 494 | 5,426 | 1365 | `group/performance?entities=1,2&companies[]=1` |
| expansion | 700 | 1,372 | 416 | 1,399 | 426 | `market-comparison?companies[]=1` |
| objectives | 700 | 1,143 | 181 | 1,069 | 154 | `objectives?companies[]=1` |
| opportunity | 1,000 | 1,356 | 407 | 1,285 | 337 | `opportunities/{opportunity}?companies[]=1` |
| plan | 1,000 | 1,221 | 323 | 1,180 | 346 | `plans/{plan}?companies[]=1` |
| analysis | 1,000 | 1,345 | 298 | 1,175 | 313 | `analyses/{analysis}?companies[]=1` |
| (what every page asks) | 1,000 | 1,186 | 1,085 | 1,088 | 190 | `/auth/me` |
| entry | 1,000 | 1,031 | 139 | 1,061 | 270 | `market-entries/{entry}?companies[]=1` |
| market | 1,000 | 1,013 | 127 | 977 | 357 | `markets/{market}?companies[]=1` |
| decisions | 700 | 638 | 599 | 592 | 373 | `inbox?whose=all&companies[]=1` |
| health | 2,000 | 1,500 | 287 | 1,572 | 423 | `strategic-health?companies[]=1` |
| portfolio | 2,000 | 1,399 | 1,387 | 1,322 | 787 | `group/overview?entities=1,2&companies[]=1` |
| tower | 2,000 | 810 | 602 | 789 | 263 | `office/tower?days=30&companies[]=1` |
| budget | 700 | 257 | 285 | 269 | 123 | `budget?companies[]=1` |
| briefing | 2,000 | 634 | 654 | 629 | 189 | `office/today?companies[]=1` |
| office | 2,000 | 564 | 634 | 625 | 278 | `office/meetings/{meeting}?companies[]=1` |
| portfolioCapital | 2,000 | 542 | 542 | 581 | 74 | `group/capital?entities=1,2&companies[]=1` |
| research | 700 | 237 | 191 | 202 | 110 | `research?companies[]=1` |
| opportunities | 700 | 192 | 149 | 202 | 61 | `opportunities/board?companies[]=1` |
| plans | 700 | 151 | 150 | 193 | 181 | `plans?companies[]=1` |
| analyses | 700 | 151 | 150 | 193 | 225 | `plans?companies[]=1` |
| sources | 700 | 177 | 162 | 170 | 58 | `center/sources?companies[]=1` |
| knowledge | 1,000 | 277 | 225 | 226 | 66 | `profile?companies[]=1` |
| partners | 700 | 134 | 131 | 134 | 163 | `partners?companies[]=1` |
| papers | 700 | 94 | 80 | 116 | 76 | `opportunities/papers?companies[]=1` |
| brand | 1,000 | 113 | 101 | 132 | 66 | `brands/{brand}?companies[]=1` |
| rivals | 700 | 118 | 121 | 91 | 80 | `rivals?companies[]=1` |
| portfolioRecords | 700 | 88 | 76 | 83 | 88 | `group/records?entities=1,2&companies[]=1` |
| capitalOptions | 700 | 86 | 81 | 81 | 28 | `capital-options?companies[]=1` |
| warRoom | 700 | 99 | 95 | 76 | 234 | `board-material?companies[]=1` |
| rival | 1,000 | 68 | 78 | 101 | 81 | `rivals/{party}?companies[]=1` |
| watchlists | 700 | 63 | 63 | 69 | 117 | `finds?per_page=100&sort=name&direction=asc&companies[]=1` |
| accountability | 700 | 55 | 45 | 59 | 52 | `accountability?companies[]=1` |
| presence | 700 | 52 | 45 | 59 | 68 | `presence?companies[]=1` |
| forecasts | 700 | 42 | 39 | 57 | 28 | `guard/forecasts?companies[]=1` |
| rivalsChanges | 700 | 63 | 52 | 55 | 29 | `rival-changes?companies[]=1` |
| initiatives | 700 | 47 | 41 | 55 | 53 | `initiatives?companies[]=1` |
| reputation | 700 | 56 | 55 | 55 | 34 | `presence/mentions?companies[]=1` |
| boardSession | 1,000 | 99 | 95 | 76 | 248 | `board-material?companies[]=1` |
| decision | 1,000 | 99 | 95 | 76 | 251 | `board-material?companies[]=1` |
| channels | 700 | 56 | 48 | 53 | 30 | `presence/channels?companies[]=1` |
| rivalsCompare | 700 | 40 | 42 | 52 | 36 | `rival-comparisons?price=list&companies[]=1` |
| presenceSite | 1,000 | 55 | 51 | 73 | 96 | `presence/sites/{place}?companies[]=1` |
| guard | 700 | 32 | 30 | 51 | 36 | `guard?companies[]=1` |
| watchlist | 1,000 | 63 | 63 | 69 | 95 | `finds?per_page=100&sort=name&direction=asc&companies[]=1` |
| watched | 1,000 | 63 | 63 | 69 | 93 | `finds?per_page=100&sort=name&direction=asc&companies[]=1` |
| paper | 1,000 | 105 | 86 | 68 | 203 | `opportunities/papers/choices?companies[]=1` |
| coverage | 1,000 | 44 | 40 | 64 | 28 | `coverage?companies[]=1` |
| incidents | 700 | 38 | 40 | 44 | 29 | `guard/incidents?companies[]=1` |
| finds | 700 | 36 | 33 | 42 | 28 | `finds?companies[]=1` |
| portfolioRecord | 1,000 | 59 | 51 | 60 | 129 | `group/records/{record}/versions?entities=1,2&companies[]=1` |
| markets | 700 | 62 | 46 | 42 | 75 | `markets?companies[]=1` |
| brandScore | 1,000 | 70 | 61 | 59 | 77 | `presence/score?days=90&companies[]=1` |
| officer | 1,000 | 55 | 56 | 58 | 148 | `officer?companies[]=1` |
| gaps | 700 | 36 | 31 | 39 | 62 | `market-gaps?companies[]=1` |
| assets | 700 | 27 | 25 | 36 | 53 | `assets?companies[]=1` |
| remedies | 700 | 34 | 26 | 35 | 31 | `guard/remedies?companies[]=1` |
| presenceAdvice | 700 | 44 | 36 | 35 | 29 | `presence/advice?companies[]=1` |
| request | 1,000 | 38 | 34 | 47 | 41 | `requests/{approval}?companies[]=1` |
| brands | 700 | 34 | 27 | 32 | 56 | `brands?companies[]=1` |
| exclusions | 700 | 32 | 28 | 32 | 31 | `exclusions?companies[]=1` |
| incident | 1,000 | 78 | 64 | 45 | 196 | `guard/incidents/{incident}/people?companies[]=1` |
| guardian | 1,000 | 70 | 66 | 41 | 113 | `guard/guardians/{guardian}/people?companies[]=1` |
| find | 1,000 | 34 | 23 | 41 | 35 | `finds/{find}?companies[]=1` |
| run | 1,000 | 42 | 35 | 39 | 31 | `research/runs/{run}?companies[]=1` |
| briefings | 700 | 28 | 24 | 26 | 53 | `office/briefs?companies[]=1` |
| partner | 1,000 | 35 | 31 | 34 | 100 | `partners/{party}?companies[]=1` |
| onboarding | 1,000 | 31 | 24 | 32 | 110 | `facts?state=confirmed&section=identity&companies[]=1` |
| brief | 1,000 | 49 | 39 | 30 | 38 | `office/briefs/{brief}?companies[]=1` |
| capitalOption | 1,000 | 28 | 23 | 28 | 30 | `capital-options/{option}?companies[]=1` |
| readPage | 1,000 | 28 | 23 | 27 | 21 | `center/sources/pages/{page}?companies[]=1` |
| site | 1,000 | 26 | 21 | 22 | 19 | `center/sources/sites/{host}?companies[]=1` |
| settings | 1,000 | 27 | 23 | 21 | 40 | `center/switch?companies[]=1` |
| workspace | 2,000 | 39 | 34 | 40 | 65 | `/ai/conversations?about=strategy_company:1&companies[]=1` |
<!-- end -->

</details>

<details>
<summary>Every business question, against the figures before</summary>

<!-- measured: business -->
91 asked, 3 requests each. Over the budget alone: 28. Over it only beside the lane: 1. The lane read 1,532 pages in 575 seconds and found 11,284 changes; 0 rounds broke. Load before, beside, after: 4.9–3.4, 3.4–9.3, 10–14.8.

| Case | Budget, ms | Before V5 | Alone, twice | Beside the lane | Work before | now | Statements before | now |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| panel: product ranking | 1,000 | 5,613 | 5,308 and 7,606 | 7,113 | 5,245 | 5,052 | 20 | 21 |
| abc: margin by product | 1,000 | 3,075 | 3,359 and 3,897 | 6,051 | 2,927 | 2,952 | 19 | 20 |
| customers (by balance) | 500 | 2,510 | 2,384 and 3,235 | 2,931 | 2,420 | 2,353 | 19 | 21 |
| report: sales by product | 1,500 | 6,943 | 5,661 and 6,286 | 8,194 | 6,406 | 5,106 | 23 | 23 |
| dashboard builder (render) | 1,500 | 5,354 | 5,521 and 8,433 | 7,629 | 4,949 | 5,197 | 44 | 45 |
| query: all history by month | 1,000 | 3,620 | 3,496 and 6,964 | 4,682 | 3,073 | 3,224 | 20 | 21 |
| query: revenue by product | 1,000 | 5,762 | 5,005 and 6,705 | 4,670 | 5,414 | 4,467 | 21 | 19 |
| abc: revenue by product | 1,000 | 3,056 | 3,319 and 4,582 | 4,212 | 2,903 | 2,915 | 17 | 18 |
| query: revenue by customer | 1,000 | 2,622 | 2,264 and 3,751 | 4,177 | 2,306 | 2,222 | 19 | 18 |
| customer segments | 1,000 | 3,287 | 3,619 and 4,454 | 4,167 | 3,177 | 3,350 | 17 | 18 |
| customers (page 1) | 500 | 1,463 | 1,179 and 1,512 | 1,981 | 1,377 | 1,149 | 20 | 21 |
| panel: customer ranking | 1,000 | 2,764 | 2,811 and 4,415 | 3,485 | 2,493 | 2,418 | 19 | 20 |
| abc: revenue by customer | 1,000 | 1,898 | 2,142 and 3,066 | 3,306 | 1,824 | 1,933 | 17 | 16 |
| customers (page 40) | 500 | 1,531 | 1,216 and 1,711 | 1,543 | 1,464 | 1,171 | 19 | 19 |
| scope: every company (query) | 1,000 | 1,840 | 1,836 and 2,452 | 2,858 | 1,566 | 1,588 | 17 | 16 |
| statistics (catalogue) | 1,000 | 1,970 | 1,849 and 4,011 | 2,830 | 1,783 | 1,765 | 27 | 28 |
| customer search: "marina" | 500 | 1,178 | 979 and 1,445 | 1,376 | 1,108 | 911 | 21 | 20 |
| query: YoY by month | 1,000 | 2,045 | 1,999 and 2,310 | 2,682 | 1,832 | 1,833 | 23 | 24 |
| customer search: "crescent hosp" | 500 | 838 | 882 and 910 | 1,294 | 778 | 798 | 20 | 20 |
| report: sales by customer p20 | 1,500 | 3,255 | 3,460 and 3,475 | 3,429 | 3,052 | 2,745 | 21 | 22 |
| global search: "marina" | 500 | 543 | 964 and 1,154 | 1,124 | 489 | 627 | 77 | 219 |
| report: sales by customer | 1,500 | 3,206 | 3,489 and 3,535 | 3,267 | 3,027 | 2,876 | 21 | 22 |
| panel: revenue over time | 1,000 | 1,554 | 1,413 and 2,204 | 2,143 | 1,421 | 1,275 | 19 | 19 |
| query: margin by brand | 1,000 | 2,117 | 2,013 and 2,455 | 2,059 | 1,862 | 1,733 | 18 | 18 |
| query: revenue by month | 1,000 | 1,576 | 1,445 and 1,893 | 1,985 | 1,410 | 1,339 | 20 | 19 |
| forecast (revenue) | 1,000 | 1,149 | 1,192 and 2,103 | 1,845 | 1,016 | 992 | 15 | 15 |
| report: tax summary | 1,500 | 1,517 | 1,256 and 1,979 | 2,588 | 1,237 | 1,173 | 21 | 20 |
| global search: "SKU-000" | 500 | 372 | 643 and 723 | 817 | 323 | 443 | 82 | 225 |
| report: receivables ageing | 1,500 | 1,878 | 1,444 and 2,582 | 2,310 | 1,489 | 1,370 | 15 | 14 |
| subscriptions: renewals | 1,000 | 1,069 | 971 and 1,161 | 1,512 | 1,007 | 948 | 20 | 19 |
| report: sales over time | 1,500 | 1,932 | 2,080 and 3,056 | 2,079 | 1,810 | 1,808 | 21 | 21 |
| report: tax by rate | 1,500 | 1,502 | 1,277 and 1,803 | 1,872 | 1,214 | 1,211 | 20 | 20 |
| customer profile | 1,000 | 811 | 773 and 1,206 | 1,239 | 662 | 664 | 44 | 44 |
| subscriptions: movement | 1,500 | 1,549 | 1,344 and 1,385 | 1,630 | 1,548 | 1,303 | 21 | 22 |
| query: product × month | 1,000 | 1,146 | 844 and 1,544 | 1,028 | 972 | 821 | 17 | 16 |
| customer payment behaviour | 1,000 | 657 | 710 and 1,105 | 951 | 616 | 597 | 13 | 13 |
| reorder | 1,500 | 864 | 761 and 855 | 1,414 | 790 | 747 | 47 | 50 |
| suppliers | 700 | 455 | 363 and 710 | 574 | 383 | 346 | 19 | 17 |
| subscriptions: series | 1,500 | 916 | 621 and 745 | 1,200 | 714 | 592 | 19 | 19 |
| reorder (actionable only) | 1,500 | 906 | 784 and 873 | 1,117 | 856 | 691 | 47 | 50 |
| what-if (one lever) | 1,500 | 900 | 841 and 863 | 1,087 | 862 | 805 | 42 | 41 |
| reorder (by supplier) | 1,500 | 957 | 749 and 874 | 1,076 | 865 | 710 | 47 | 50 |
| what-if (three levers) | 1,500 | 947 | 819 and 824 | 1,060 | 879 | 770 | 41 | 41 |
| stock by item | 700 | 299 | 263 and 445 | 379 | 287 | 259 | 14 | 14 |
| subscriptions: cohorts | 1,500 | 588 | 506 and 548 | 784 | 526 | 471 | 21 | 20 |
| panel: collection trend | 1,000 | 312 | 331 and 467 | 371 | 298 | 288 | 18 | 18 |
| ledger: entry lines p40 | 1,500 | 428 | 323 and 510 | 485 | 342 | 288 | 14 | 14 |
| invoices (overdue) | 700 | 124 | 135 and 179 | 218 | 111 | 124 | 11 | 11 |
| payments | 700 | 144 | 134 and 205 | 217 | 127 | 125 | 12 | 12 |
| ledger: entry lines | 1,500 | 301 | 297 and 353 | 443 | 282 | 280 | 14 | 14 |
| scope: every company (ledger) | 1,500 | 393 | 272 and 411 | 431 | 308 | 269 | 14 | 14 |
| panel: outstanding position | 1,000 | 233 | 189 and 312 | 262 | 180 | 177 | 13 | 13 |
| invoices | 700 | 117 | 121 and 155 | 160 | 107 | 111 | 11 | 11 |
| stock balances | 700 | 115 | 88 and 129 | 145 | 87.7 | 82 | 12 | 12 |
| purchase orders | 700 | 73.6 | 74 and 81 | 140 | 56.2 | 66 | 11 | 11 |
| orders | 700 | 99.7 | 86 and 118 | 119 | 81.5 | 78 | 12 | 11 |
| purchase orders (p40) | 700 | 80.9 | 72 and 95 | 112 | 61.2 | 65 | 11 | 11 |
| orders (page 100) | 700 | 103 | 101 and 121 | 111 | 82.9 | 88 | 11 | 11 |
| report: inventory balances | 1,500 | 132 | 147 and 152 | 194 | 119 | 135 | 14 | 14 |
| invoice drilldown | 700 | 73.2 | 69 and 115 | 86 | 64.2 | 57 | 26 | 26 |
| cash flow (180 days) | 1,500 | 5,606 | 99 and 137 | 183 | 5,320 | 82 | 266 | 45 |
| product profile | 1,000 | 138 | 128 and 130 | 114 | 122 | 116 | 67 | 67 |
| ai: capabilities | 500 | 16.2 | 21 and 26 | 49 | 12.5 | 24 | 10 | 10 |
| cash flow (90 days) | 1,500 | 5,916 | 88 and 95 | 131 | 5,127 | 83 | 266 | 45 |
| report: invoices | 1,500 | 116 | 89 and 148 | 124 | 104 | 77 | 13 | 13 |
| cash flow (30 days) | 1,500 | 5,976 | 109 and 122 | 115 | 5,428 | 86 | 262 | 45 |
| subscriptions: coverage | 500 | 16.0 | 12 and 13 | 38 | 11.5 | 10 | 16 | 16 |
| supplier profile | 1,000 | 86.6 | 79 and 103 | 74 | 69.6 | 63 | 39 | 39 |
| cash flow assumptions | 700 | 19.4 | 24 and 24 | 42 | 15.6 | 20 | 13 | 15 |
| ai: status | 500 | 13.6 | 14 and 28 | 24 | 11.8 | 13 | 14 | 14 |
| dashboard builder (list) | 500 | 12.9 | 11 and 16 | 19 | 10.2 | 12 | 13 | 13 |
| scope: other connection | 500 | 13.1 | 13 and 15 | 18 | 11.5 | 14 | 11 | 11 |
| products | 700 | 30.3 | 23 and 29 | 24 | 26.0 | 22 | 16 | 16 |
| insights | 1,000 | 17.5 | 13 and 20 | 35 | 14.1 | 12 | 15 | 15 |
| customer search: no match | 500 | 15.0 | 14 and 16 | 16 | 13.0 | 14 | 11 | 11 |
| sales (year) | 500 | 14.3 | 8.9 and 13 | 16 | 12.6 | 10 | 11 | 11 |
| scope: both connections | 500 | 10.8 | 12 and 14 | 16 | 9.8 | 13 | 11 | 11 |
| what-if levers | 500 | 11.7 | 7.7 and 8.0 | 16 | 9.1 | 7.5 | 9 | 9 |
| scope: one company | 500 | 15.4 | 17 and 19 | 15 | 12.8 | 14 | 11 | 11 |
| dashboard (year) | 500 | 12.0 | 12 and 23 | 15 | 11.1 | 11 | 11 | 11 |
| dashboard builder (catalogue) | 500 | 9.7 | 9.5 and 11 | 14 | 7.2 | 8.9 | 9 | 9 |
| inventory | 500 | 14.0 | 9.2 and 12 | 14 | 12.6 | 9.6 | 11 | 11 |
| order drilldown | 700 | 22.0 | 24 and 37 | 20 | 18.8 | 19 | 18 | 18 |
| dashboard (month) | 500 | 13.4 | 14 and 31 | 13 | 11.7 | 12 | 11 | 11 |
| scope: every company | 500 | 18.8 | 10 and 15 | 11 | 13.4 | 12 | 11 | 11 |
| purchase order drilldown | 700 | 22.2 | 21 and 22 | 16 | 18.9 | 19 | 18 | 18 |
| finance (year) | 500 | 15.6 | 10 and 12 | 11 | 12.8 | 11 | 11 | 11 |
| dashboard (all) | 500 | 16.3 | 11 and 11 | 9.6 | 12.5 | 9.7 | 11 | 11 |
| data quality | 2,000 | 28.7 | 30 and 30 | 29 | 24.1 | 28 | 22 | 22 |
| reorder decisions | 700 | 12.4 | 8.7 and 11 | 9.3 | 11.3 | 7.9 | 10 | 10 |
| report: financial summary | 1,500 | 20.1 | 16 and 19 | 15 | 15.1 | 17 | 11 | 11 |
<!-- end -->

</details>

<details>
<summary>Every legal question, against the figures before</summary>

<!-- measured: legal -->
38 asked, 3 requests each. Over the budget alone: 6. Over it only beside the lane: 1. The lane read 124 pages in 122 seconds and found 582 changes; 0 rounds broke. Load before, beside, after: 14.8–13.2, 13.2–20.1, 20.3–13.7.

| Case | Budget, ms | Before V5 | Alone, twice | Beside the lane | Work before | now | Statements before | now |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| legal: calendar | 1,000 | 1,758 | 1,492 and 1,948 | 2,710 | 1,575 | 1,406 | 293 | 305 |
| legal: control tower | 2,000 | 2,964 | 2,973 and 4,244 | 5,145 | 2,747 | 2,378 | 877 | 890 |
| legal: what waits for a decision | 1,000 | 1,165 | 1,422 and 1,688 | 1,796 | 1,072 | 1,010 | 91 | 105 |
| legal: tax for a year (second account) | 1,500 | 1,127 | 1,518 and 1,630 | 2,638 | 1,002 | 995 | 71 | 71 |
| legal: a company from every side (second account) | 1,000 | 789 | 1,041 and 1,383 | 1,559 | 713 | 700 | 116 | 115 |
| legal: a company from every side (first account) | 1,000 | 711 | 1,044 and 1,240 | 1,443 | 649 | 722 | 115 | 117 |
| legal: tax for a year (first account) | 1,500 | 978 | 1,233 and 1,617 | 1,966 | 912 | 944 | 72 | 71 |
| legal: morning summary | 2,000 | 1,706 | 1,514 and 1,974 | 2,575 | 1,590 | 1,415 | 365 | 372 |
| legal: evidence across companies | 1,500 | 818 | 940 and 998 | 1,438 | 758 | 747 | 32 | 34 |
| legal: trade by country (second account) | 1,500 | 754 | 957 and 1,113 | 1,418 | 718 | 689 | 40 | 42 |
| legal: trade by country (first account) | 1,500 | 656 | 670 and 1,099 | 1,250 | 610 | 708 | 34 | 34 |
| legal: search | 500 | 228 | 214 and 229 | 273 | 192 | 167 | 83 | 84 |
| legal: which duties apply | 1,000 | 236 | 174 and 182 | 325 | 224 | 168 | 61 | 63 |
| legal: papers with a word | 700 | 141 | 130 and 174 | 209 | 131 | 118 | 35 | 35 |
| legal: standing of every company | 1,000 | 171 | 108 and 139 | 284 | 145 | 108 | 126 | 126 |
| legal: duties | 700 | 69.4 | 53 and 59 | 178 | 61.1 | 51 | 15 | 15 |
| legal: letters | 700 | 128 | 162 and 172 | 147 | 115 | 90 | 29 | 29 |
| legal: duties (page 48) | 700 | 80.3 | 58 and 60 | 136 | 75.3 | 57 | 15 | 15 |
| legal: law, rules and papers on a question | 500 | 52.9 | 52 and 55 | 90 | 44.4 | 50 | 29 | 29 |
| legal: papers | 700 | 95.3 | 73 and 111 | 116 | 83.6 | 69 | 35 | 35 |
| legal: returns | 700 | 104 | 66 and 73 | 99 | 80.0 | 62 | 97 | 96 |
| legal: one duty and its evidence | 1,000 | 97.0 | 75 and 88 | 136 | 75.8 | 65 | 69 | 71 |
| legal: products with a file | 700 | 131 | 105 and 180 | 89 | 114 | 83 | 55 | 55 |
| legal: what the audit of the books found (first account) | 700 | 30.1 | 27 and 42 | 78 | 27.2 | 40 | 23 | 23 |
| legal: tasks | 700 | 66.1 | 47 and 78 | 76 | 55.1 | 47 | 18 | 19 |
| legal: registers as a file (csv) | 5,000 | 8,418 | 278 and 361 | 512 | 7,134 | 234 | 204 | 94 |
| legal: one paper and its history | 1,000 | 44.0 | 33 and 74 | 101 | 36.8 | 37 | 30 | 30 |
| legal: products and their markets | 700 | 74.8 | 49 and 79 | 69 | 66.5 | 52 | 40 | 40 |
| legal: registers as a file (xlsx) | 5,000 | 10,887 | 230 and 387 | 452 | 10,461 | 228 | 204 | 94 |
| legal: a company through time (first account) | 700 | 23.1 | 19 and 25 | 59 | 19.5 | 18 | 21 | 21 |
| legal: tax and books side by side (first account) | 1,500 | 2,842 | 55 and 93 | 113 | 2,526 | 53 | 150 | 33 |
| legal: tax and books side by side (second account) | 1,500 | 2,978 | 59 and 102 | 109 | 2,716 | 59 | 150 | 33 |
| legal: products to see to first | 1,500 | 2,735 | 89 and 118 | 100 | 2,586 | 89 | 155 | 38 |
| legal: what the audit of the books found (second account) | 700 | 41.2 | 31 and 72 | 46 | 34.2 | 29 | 23 | 23 |
| legal: companies side by side | 1,500 | 104 | 72 and 122 | 97 | 89.5 | 80 | 60 | 60 |
| legal: a company through time (second account) | 700 | 29.1 | 19 and 24 | 41 | 25.2 | 18 | 21 | 21 |
| legal: package of evidence | 10,000 | 30,889 | 153 and 235 | 336 | 18,026 | 132 | 269 | 60 |
| legal: an old answer worked out again | 1,000 | 16.9 | 15 and 30 | 30 | 14.1 | 17 | 14 | 14 |
<!-- end -->

</details>

## 2. From the release before to this one

The release before is `fb44e9e6`, the one with the legal center.

- **Every migration only adds**, to a table there is or a new one. No table and no column of the older release is renamed or removed, and nothing is seeded again.
- **What stood there stays as it was.** After the upgrade every record of the older release reads the same in every column it had, but for what is worked out again anyway: where a
  duty stands, the newest determination between two places, an exception whose rule has ended.
- **What an upgrade writes by itself**: the new permissions, given to nobody (those on books kept by hand go to whoever did that work), one task for each adviser from outside
  whose records have to be assigned, and three entries in the audit trail.
- **The center arrives empty and off.** No company is entered in it, nothing about a company is guessed out of its books, and no request leaves for the web.
- **Two companies with the same name, the same brand and the same numbers stay two.** Each record of the center belongs to one company, and the public pages name none.
- It can be run again at any time. A run that was cut off goes on from the first migration that is missing.

## 3. The ways back

First, for all three, with the code of this release: stop `nginx`, `worker` and `scheduler`.

| | A. The older release on this schema | B. The schema as well | C. The backup |
|---|---|---|---|
| When | Something does not work, and the records are to stay | The center is given up | The database itself is in doubt |
| Do | `premier:before-older-release --write`, then the old images | `migrate:rollback --batch=<n> --force`, then the old images | `premier:after-restore --write`, `scripts/restore.sh` over the live database, then the old images |
| Lost | Nothing | Every record of the center and of the research, tasks and budgets that belong to them, and what the other migrations from `2027_05_02_090000` on brought: [../UPGRADE.md](../UPGRADE.md) §6 has it one by one | Everything since the backup |
| Not touched | Everything | Every record of the older release | |
| Coming forward again | `premier:upgrade`: nothing to migrate, and the tasks that were set aside are back with their numbers | `premier:upgrade`: the center is empty and off | `premier:upgrade` |

**Why A has a step of its own.** The older release opens the record behind every piece of work it lists. Work about a plan or a decision of the center has none there, so it is set aside first, whole,
in `tasks_set_aside`. Questions for approval, notices, finished reports, messages of the assistant and dashboards with a part the older release does not know stay where they are: it shows or passes over them.

**Turning it off is less than going back.** Where only the center is in question, turn it off under Settings and permissions. Every record stays, nothing works by itself, and nothing has to be
migrated.

What B leaves behind: the fourteen permissions of the center and the seven on sensitive lines of the ledger, which the older release does not ask for. The schema is the older one otherwise.

After any of the three the older release looks at none of the lanes `strategy` and `research`. What waits in them is done when this release returns, or thrown away by `premier:after-restore --write`.

## 4. What was rehearsed

On 24 December 2026, on PostgreSQL 16.16, on one development machine, with invented records, by [`tools/upgrade/rehearse.sh`](../../tools/upgrade/rehearse.sh). The older release was set up from its own
commit and is the one that wrote the first records. "The same" means: each record compared by a checksum over every column it had, and the number of records of every table.

| Rehearsal | What came of it |
|---|---|
| `fb44e9e6` with every table but one filled: 79,732 records in 341 tables, and the answers of its 201 plain addresses | The starting point |
| `premier:upgrade --dry-run` | Nothing changed |
| `premier:upgrade`, twice | 62 migrations. Every record of the older release the same, apart from the four kinds section 2 names. The second run found nothing to do |
| This release's own tables filled: 475 of 476 tables hold records, and the older tables a record for each word this release writes there: 77 questions for approval, 11 kinds of work, 42 notices, 71 reports, 23 specialists, 20 parts of a dashboard | The starting point of the ways back |
| A: `premier:before-older-release --write`, then the older release on this schema | 11 pieces of work set aside. All 201 plain addresses of the older release answer as they did on its own schema. Its commands of the night end without an error |
| Forward out of A | The 11 are back, with their numbers. Every record the same |
| B: `migrate:rollback --batch=<n>` with all those records in place | Answered 0. Every record of the older release the same, the schema the older one but for the wording of one index that means the same, and all 201 addresses answer as before |
| Forward out of B | Answered 0. Every record the same |
| The whole way again from `fb44e9e6` with trading of six years and its legal center in use: 8,254,491 records | The same in every step, there and back and forward again |
| A backup with 112 of the 113 tables of the center filled, and the drill | Restore verified: 476 tables and 49 stored files |
| C: a backup of the older release over a database of this one, then `premier:upgrade` and `premier:after-restore --write` | None of the center's tables was left after the restore, every table had the count of the manifest, and the upgrade brought it back to this release |
| `premier:reencrypt` with a new key, and the old one taken away | Every sealed column opens under the new key, that of the search services among them |
| The nights of three years over a center in use | Only the words of old pages and the list of visits left. Every fact, piece of evidence and conclusion stayed |

Two tests hold the core of it in every build, over every migration and every table there is: `tests/Feature/Platform/ThereAndBackTest.php` and `tests/Feature/Platform/WhatIsNeverRemovedTest.php`.
The way in containers, with each of the three ways back, is run by the pipeline: [`tools/upgrade/containers.sh`](../../tools/upgrade/containers.sh).

**Could not be tried:** your own data and your server, people working meanwhile, and the browser of the research in its containers. Section 5 is for the first.

## 5. With your own data

On a machine beside the one people work with, or on that one outside working hours. It makes a copy, works on the copy alone, sends nothing and asks no Odoo.

```bash
PREMIER_KEEP_RESTORE_CHECK=1 scripts/restore.sh <your backup>      # leaves <database>_restore_check
FROM=<database>_restore_check bash tools/upgrade/rehearse.sh fb44e9e6
```

It needs the `APP_KEY` of that database in `backend/.env`, room for one more copy, and a database account that may create one. It ends with "Rehearsed from … and back", or with the first step that was
not as it should be. Afterwards drop the copy: it is every figure of every company.
