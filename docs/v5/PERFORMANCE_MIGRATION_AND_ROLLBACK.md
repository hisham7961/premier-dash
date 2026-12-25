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
| Measured on | 25 December 2026, commit `cc6fa299` |
| The machine | 4 processors, 16 GB of memory, PostgreSQL 16 with 128 MB of shared buffers, PHP 8.3. Nothing else ran on it: its load stands above each table |
| Six years of trading and the legal center | 300,000 invoices, 1,582,096 ledger lines, two accounts in Odoo, 32 companies, 2,400 duties |
| A year of the center in eight of them | 3.2 million records, 2.4 GB: 704 competitors with 231,360 prices and 74,112 changes, 220,448 versions of public pages, 435,072 pieces of evidence, 288 markets, 3,040 opportunities, 128 plans with 640 objectives, 288 decisions, 8,928 incidents, 7,392 briefs |
| The research beside it | The lane with its two workers at their low priority, without a rest between two pages, over a server of our own with invented shops |

**What it says**

- **The research does not hold up a page.** No page of the center and none of the 129 business and legal questions is over its budget only while the lane reads.
- **The business and legal pages cost what they cost before.** 120 of the 129 are the same question twice: the processors took 99.4 seconds for all of them before, and take 99.7 now. In the other nine
  the figure now is the next reader's: the cash flow, the products to see to first, and tax and books side by side are kept until a record behind them is another, and a large file is written by a worker.
  What the first reader waits for there stands in the page before.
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
| Companies side by side | 2,000 | 4,968 | Five figures over two spans of days in eight companies, out of 1.5 million ledger lines. The next reader waits 479 |
| Where to go next | 700 | 1,408 | The tax of a year, period by period, out of the invoices |
| Opportunity, plan, analysis, market, a way into a market | 1,000 | 1,122 to 1,391 | The same. It is worked out once: whoever opens the next of these pages waits 126 to 399 |
| Objectives | 700 | 1,066 | The gross profit of seven spans of days. The next reader waits 198 |
| What the platform asks when it is opened | 1,000 | 1,098 | The number on "waiting for you", counted over 3,400 open questions in 32 companies. It is asked once and not with every page, and counted each time, so that it is never an older one |

Of the business and legal questions 34 are over their budget. 33 were before, for the reasons in section 5 of the page before, and nothing was done to them here.

The other one is the general search, which looks through the center as well: "SKU-000" takes 715 ms of 500 and took 372 before, and "marina" takes 874 and took 543. That is with the center on in
eight companies, of which a search looks through five. Asked by itself over the same records, "SKU-000" took 308 ms with the center off, 440 with it on in one company, 505 in three and 566 in eight.
No single statement of the center takes more than a few milliseconds: it is about 140 short ones, 28 to a company. They were looked at once more and left as they are.

<details>
<summary>Every page of the center</summary>

<!-- measured: center -->
74 asked, 3 requests each. Over the budget alone: 9. Over it only beside the lane: 0. The lane read 728 pages in 156 seconds and found 4,976 changes; 0 rounds broke. Load before, beside, after: 1.1, 3.1, 1.1.

| Page | Budget, ms | First reader after a change | Next reader | Beside the lane | Statements | Slowest answer |
|---|---:|---:|---:|---:|---:|---|
| portfolioCompare | 2,000 | 4,968 | 479 | 5,525 | 1366 | `group/performance?entities=1,2&companies[]=1` |
| expansion | 700 | 1,408 | 457 | 1,540 | 427 | `market-comparison?companies[]=1` |
| objectives | 700 | 1,066 | 198 | 1,241 | 155 | `objectives?companies[]=1` |
| opportunity | 1,000 | 1,391 | 399 | 1,569 | 337 | `opportunities/{opportunity}?companies[]=1` |
| analysis | 1,000 | 1,218 | 281 | 1,564 | 314 | `analyses/{analysis}?companies[]=1` |
| plan | 1,000 | 1,248 | 324 | 1,560 | 346 | `plans/{plan}?companies[]=1` |
| market | 1,000 | 1,122 | 126 | 1,349 | 357 | `markets/{market}?companies[]=1` |
| entry | 1,000 | 1,201 | 166 | 1,330 | 269 | `market-entries/{entry}?companies[]=1` |
| (what opening the platform asks) | 1,000 | 1,098 | 1,053 | 1,209 | 190 | `/auth/me` |
| decisions | 700 | 653 | 655 | 680 | 373 | `inbox?whose=all&companies[]=1` |
| health | 2,000 | 1,587 | 354 | 1,695 | 423 | `strategic-health?companies[]=1` |
| portfolio | 2,000 | 1,622 | 1,615 | 1,640 | 788 | `group/overview?entities=1,2&companies[]=1` |
| tower | 2,000 | 858 | 611 | 996 | 263 | `office/tower?days=30&companies[]=1` |
| budget | 700 | 295 | 275 | 289 | 123 | `budget?companies[]=1` |
| office | 2,000 | 635 | 716 | 749 | 277 | `office/meetings/{meeting}?companies[]=1` |
| portfolioCapital | 2,000 | 635 | 620 | 720 | 74 | `group/capital?entities=1,2&companies[]=1` |
| briefing | 2,000 | 705 | 736 | 704 | 189 | `office/today?companies[]=1` |
| research | 700 | 226 | 195 | 240 | 110 | `research?companies[]=1` |
| plans | 700 | 247 | 206 | 227 | 181 | `plans?companies[]=1` |
| analyses | 700 | 247 | 206 | 227 | 225 | `plans?companies[]=1` |
| knowledge | 1,000 | 213 | 206 | 290 | 66 | `profile?companies[]=1` |
| sources | 700 | 180 | 193 | 196 | 58 | `center/sources?companies[]=1` |
| partners | 700 | 135 | 126 | 157 | 163 | `partners?companies[]=1` |
| opportunities | 700 | 139 | 139 | 149 | 61 | `opportunities/board?companies[]=1` |
| rivals | 700 | 125 | 123 | 136 | 80 | `rivals?companies[]=1` |
| papers | 700 | 114 | 113 | 133 | 76 | `opportunities/papers?companies[]=1` |
| warRoom | 700 | 80 | 79 | 111 | 234 | `board-material?companies[]=1` |
| capitalOptions | 700 | 90 | 88 | 102 | 28 | `capital-options?companies[]=1` |
| brand | 1,000 | 126 | 108 | 146 | 66 | `brands/{brand}?companies[]=1` |
| portfolioRecords | 700 | 84 | 84 | 101 | 87 | `group/records?entities=1,2&companies[]=1` |
| rivalsCompare | 700 | 73 | 70 | 84 | 40 | `rival-comparisons?price=list&companies[]=1` |
| boardSession | 1,000 | 80 | 79 | 111 | 248 | `board-material?companies[]=1` |
| decision | 1,000 | 80 | 79 | 111 | 251 | `board-material?companies[]=1` |
| rival | 1,000 | 95 | 99 | 108 | 81 | `rivals/{party}?companies[]=1` |
| watchlists | 700 | 81 | 64 | 76 | 117 | `finds?per_page=100&sort=name&direction=asc&companies[]=1` |
| reputation | 700 | 45 | 46 | 72 | 34 | `presence/mentions?companies[]=1` |
| initiatives | 700 | 67 | 61 | 69 | 54 | `initiatives?companies[]=1` |
| presence | 700 | 63 | 56 | 68 | 69 | `presence?companies[]=1` |
| accountability | 700 | 61 | 58 | 68 | 52 | `accountability?companies[]=1` |
| paper | 1,000 | 76 | 76 | 95 | 203 | `opportunities/papers/choices?companies[]=1` |
| rivalsChanges | 700 | 58 | 55 | 66 | 28 | `rival-changes?companies[]=1` |
| channels | 700 | 49 | 49 | 61 | 30 | `presence/channels?companies[]=1` |
| forecasts | 700 | 45 | 38 | 60 | 28 | `guard/forecasts?companies[]=1` |
| markets | 700 | 49 | 44 | 57 | 75 | `markets?companies[]=1` |
| watchlist | 1,000 | 81 | 64 | 76 | 95 | `finds?per_page=100&sort=name&direction=asc&companies[]=1` |
| watched | 1,000 | 81 | 64 | 76 | 93 | `finds?per_page=100&sort=name&direction=asc&companies[]=1` |
| officer | 1,000 | 60 | 55 | 74 | 148 | `officer?companies[]=1` |
| presenceAdvice | 700 | 43 | 41 | 51 | 29 | `presence/advice?companies[]=1` |
| briefings | 700 | 44 | 45 | 51 | 54 | `office/briefs?companies[]=1` |
| guardian | 1,000 | 63 | 52 | 71 | 113 | `guard/guardians/{guardian}/people?companies[]=1` |
| portfolioRecord | 1,000 | 58 | 57 | 71 | 130 | `group/records/{record}?entities=1,2&companies[]=1` |
| incident | 1,000 | 63 | 53 | 71 | 196 | `guard/incidents/{incident}/people?companies[]=1` |
| brandScore | 1,000 | 63 | 56 | 69 | 78 | `presence?companies[]=1` |
| incidents | 700 | 41 | 33 | 48 | 29 | `guard/incidents?companies[]=1` |
| guard | 700 | 44 | 43 | 47 | 36 | `guard?companies[]=1` |
| presenceSite | 1,000 | 67 | 62 | 66 | 97 | `presence/sites/{place}?companies[]=1` |
| finds | 700 | 36 | 37 | 46 | 28 | `finds?companies[]=1` |
| coverage | 1,000 | 48 | 45 | 63 | 28 | `coverage?companies[]=1` |
| brief | 1,000 | 42 | 38 | 57 | 38 | `office/briefs/{brief}?companies[]=1` |
| gaps | 700 | 48 | 41 | 39 | 62 | `markets/choices?companies[]=1` |
| brands | 700 | 28 | 27 | 39 | 56 | `brands?companies[]=1` |
| remedies | 700 | 33 | 28 | 39 | 31 | `guard/remedies?companies[]=1` |
| assets | 700 | 28 | 23 | 35 | 54 | `assets?companies[]=1` |
| request | 1,000 | 41 | 32 | 50 | 41 | `requests/{approval}?companies[]=1` |
| partner | 1,000 | 48 | 37 | 47 | 99 | `markets/choices?companies[]=1` |
| exclusions | 700 | 38 | 30 | 31 | 31 | `exclusions?companies[]=1` |
| run | 1,000 | 34 | 27 | 44 | 31 | `research/runs/{run}?companies[]=1` |
| find | 1,000 | 37 | 31 | 37 | 35 | `finds/{find}?companies[]=1` |
| onboarding | 1,000 | 29 | 27 | 37 | 110 | `facts?state=confirmed&section=identity&companies[]=1` |
| capitalOption | 1,000 | 24 | 20 | 30 | 30 | `capital-options/{option}?companies[]=1` |
| site | 1,000 | 21 | 19 | 27 | 19 | `center/sources/sites/{host}?companies[]=1` |
| settings | 1,000 | 25 | 20 | 27 | 39 | `center/switch?companies[]=1` |
| workspace | 2,000 | 38 | 31 | 49 | 65 | `/ai/conversations?about=strategy_company:1&companies[]=1` |
| readPage | 1,000 | 17 | 14 | 21 | 21 | `center/sources/pages/{page}?companies[]=1` |
<!-- end -->

</details>

<details>
<summary>Every business question, against the figures before</summary>

<!-- measured: business -->
91 asked, 3 requests each. Over the budget alone: 31. Over it only beside the lane: 0. The lane read 2,112 pages in 453 seconds and found 15,871 changes; 0 rounds broke. Load before, beside, after: 1.1–1.4, 1.4–3.7, 3.6–1.6.

| Case | Budget, ms | Before V5 | Alone, twice | Beside the lane | Work before | now | Statements before | now |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| panel: product ranking | 1,000 | 5,613 | 5,872 and 5,980 | 6,539 | 5,245 | 5,767 | 20 | 21 |
| query: revenue by product | 1,000 | 5,762 | 4,478 and 5,407 | 4,815 | 5,414 | 4,252 | 21 | 19 |
| customers (by balance) | 500 | 2,510 | 2,683 and 3,085 | 2,247 | 2,420 | 2,057 | 19 | 21 |
| report: sales by product | 1,500 | 6,943 | 5,837 and 5,922 | 6,381 | 6,406 | 5,647 | 23 | 23 |
| dashboard builder (render) | 1,500 | 5,354 | 5,411 and 5,953 | 6,256 | 4,949 | 5,389 | 44 | 45 |
| query: all history by month | 1,000 | 3,620 | 3,361 and 4,073 | 3,867 | 3,073 | 3,215 | 20 | 19 |
| customer segments | 1,000 | 3,287 | 3,141 and 3,511 | 3,776 | 3,177 | 3,141 | 17 | 16 |
| abc: revenue by product | 1,000 | 3,056 | 2,934 and 3,274 | 3,504 | 2,903 | 2,814 | 17 | 18 |
| abc: margin by product | 1,000 | 3,075 | 3,024 and 3,168 | 3,197 | 2,927 | 2,933 | 19 | 20 |
| panel: customer ranking | 1,000 | 2,764 | 2,717 and 3,219 | 2,882 | 2,493 | 2,627 | 19 | 20 |
| query: revenue by customer | 1,000 | 2,622 | 2,354 and 2,634 | 2,811 | 2,306 | 2,231 | 19 | 18 |
| customers (page 1) | 500 | 1,463 | 1,497 and 1,714 | 1,334 | 1,377 | 1,607 | 20 | 21 |
| customers (page 40) | 500 | 1,531 | 1,319 and 1,504 | 1,306 | 1,464 | 1,405 | 19 | 19 |
| statistics (catalogue) | 1,000 | 1,970 | 1,898 and 1,944 | 2,323 | 1,783 | 1,860 | 27 | 26 |
| abc: revenue by customer | 1,000 | 1,898 | 2,004 and 2,152 | 2,316 | 1,824 | 1,913 | 17 | 16 |
| customer search: "marina" | 500 | 1,178 | 985 and 1,140 | 1,151 | 1,108 | 962 | 21 | 20 |
| query: YoY by month | 1,000 | 2,045 | 1,938 and 2,173 | 2,204 | 1,832 | 1,810 | 23 | 24 |
| report: sales by customer | 1,500 | 3,206 | 2,944 and 3,442 | 3,110 | 3,027 | 2,849 | 21 | 22 |
| query: margin by brand | 1,000 | 2,117 | 1,651 and 1,754 | 2,034 | 1,862 | 1,552 | 18 | 18 |
| report: sales by customer p20 | 1,500 | 3,255 | 3,065 and 3,286 | 2,984 | 3,052 | 2,880 | 21 | 20 |
| scope: every company (query) | 1,000 | 1,840 | 1,492 and 1,525 | 1,873 | 1,566 | 1,435 | 17 | 16 |
| panel: revenue over time | 1,000 | 1,554 | 1,608 and 1,693 | 1,640 | 1,421 | 1,446 | 19 | 19 |
| customer search: "crescent hosp" | 500 | 838 | 865 and 897 | 817 | 778 | 740 | 20 | 20 |
| query: revenue by month | 1,000 | 1,576 | 1,553 and 1,781 | 1,608 | 1,410 | 1,477 | 20 | 19 |
| global search: "marina" | 500 | 543 | 874 and 902 | 793 | 489 | 745 | 77 | 219 |
| report: sales over time | 1,500 | 1,932 | 1,884 and 2,151 | 2,002 | 1,810 | 1,795 | 21 | 21 |
| global search: "SKU-000" | 500 | 372 | 715 and 748 | 637 | 323 | 655 | 82 | 225 |
| forecast (revenue) | 1,000 | 1,149 | 1,088 and 1,152 | 1,251 | 1,016 | 1,063 | 15 | 15 |
| report: receivables ageing | 1,500 | 1,878 | 1,837 and 2,013 | 1,727 | 1,489 | 1,565 | 15 | 14 |
| subscriptions: renewals | 1,000 | 1,069 | 1,073 and 1,229 | 1,145 | 1,007 | 1,064 | 20 | 21 |
| subscriptions: movement | 1,500 | 1,549 | 1,609 and 1,809 | 1,703 | 1,548 | 1,838 | 21 | 20 |
| query: product × month | 1,000 | 1,146 | 843 and 1,117 | 1,126 | 972 | 792 | 17 | 16 |
| report: tax by rate | 1,500 | 1,502 | 1,463 and 1,533 | 1,479 | 1,214 | 1,288 | 20 | 20 |
| customer profile | 1,000 | 811 | 816 and 890 | 957 | 662 | 835 | 44 | 46 |
| report: tax summary | 1,500 | 1,517 | 1,240 and 1,400 | 1,397 | 1,237 | 1,279 | 21 | 20 |
| customer payment behaviour | 1,000 | 657 | 721 and 739 | 817 | 616 | 706 | 13 | 13 |
| what-if (three levers) | 1,500 | 947 | 889 and 983 | 1,002 | 879 | 936 | 41 | 41 |
| subscriptions: series | 1,500 | 916 | 801 and 904 | 987 | 714 | 765 | 19 | 19 |
| what-if (one lever) | 1,500 | 900 | 937 and 948 | 925 | 862 | 896 | 42 | 41 |
| reorder | 1,500 | 864 | 888 and 999 | 924 | 790 | 857 | 47 | 50 |
| reorder (by supplier) | 1,500 | 957 | 863 and 964 | 891 | 865 | 908 | 47 | 50 |
| subscriptions: cohorts | 1,500 | 588 | 539 and 548 | 879 | 526 | 527 | 21 | 20 |
| reorder (actionable only) | 1,500 | 906 | 813 and 914 | 827 | 856 | 807 | 47 | 50 |
| suppliers | 700 | 455 | 372 and 429 | 375 | 383 | 345 | 19 | 17 |
| panel: collection trend | 1,000 | 312 | 360 and 407 | 418 | 298 | 315 | 18 | 18 |
| stock by item | 700 | 299 | 285 and 339 | 279 | 287 | 302 | 14 | 15 |
| ledger: entry lines p40 | 1,500 | 428 | 331 and 438 | 430 | 342 | 426 | 14 | 14 |
| scope: every company (ledger) | 1,500 | 393 | 313 and 398 | 395 | 308 | 276 | 14 | 14 |
| invoices (overdue) | 700 | 124 | 146 and 167 | 182 | 111 | 151 | 11 | 11 |
| payments | 700 | 144 | 182 and 184 | 177 | 127 | 169 | 12 | 12 |
| invoices | 700 | 117 | 142 and 143 | 140 | 107 | 124 | 11 | 11 |
| ledger: entry lines | 1,500 | 301 | 362 and 402 | 294 | 282 | 356 | 14 | 14 |
| panel: outstanding position | 1,000 | 233 | 195 and 200 | 188 | 180 | 184 | 13 | 13 |
| stock balances | 700 | 115 | 122 and 124 | 119 | 87.7 | 101 | 12 | 12 |
| orders (page 100) | 700 | 103 | 106 and 111 | 112 | 82.9 | 98 | 11 | 11 |
| orders | 700 | 99.7 | 102 and 111 | 106 | 81.5 | 91 | 12 | 11 |
| product profile | 1,000 | 138 | 105 and 120 | 127 | 122 | 107 | 67 | 67 |
| purchase orders | 700 | 73.6 | 75 and 83 | 80 | 56.2 | 59 | 11 | 11 |
| invoice drilldown | 700 | 73.2 | 67 and 75 | 74 | 64.2 | 59 | 26 | 26 |
| report: inventory balances | 1,500 | 132 | 156 and 158 | 150 | 119 | 114 | 14 | 14 |
| purchase orders (p40) | 700 | 80.9 | 76 and 79 | 67 | 61.2 | 62 | 11 | 11 |
| cash flow (180 days) | 1,500 | 5,606 | 121 and 125 | 126 | 5,320 | 103 | 266 | 45 |
| cash flow (90 days) | 1,500 | 5,916 | 116 and 126 | 119 | 5,127 | 105 | 266 | 45 |
| cash flow (30 days) | 1,500 | 5,976 | 118 and 126 | 112 | 5,428 | 105 | 262 | 45 |
| supplier profile | 1,000 | 86.6 | 68 and 77 | 66 | 69.6 | 65 | 39 | 39 |
| report: invoices | 1,500 | 116 | 111 and 117 | 93 | 104 | 99 | 13 | 13 |
| ai: capabilities | 500 | 16.2 | 22 and 24 | 19 | 12.5 | 19 | 10 | 10 |
| products | 700 | 30.3 | 25 and 29 | 26 | 26.0 | 23 | 16 | 16 |
| subscriptions: coverage | 500 | 16.0 | 16 and 18 | 18 | 11.5 | 16 | 16 | 16 |
| ai: status | 500 | 13.6 | 15 and 18 | 18 | 11.8 | 15 | 14 | 14 |
| scope: every company | 500 | 18.8 | 12 and 15 | 16 | 13.4 | 12 | 11 | 11 |
| scope: one company | 500 | 15.4 | 14 and 18 | 16 | 12.8 | 14 | 11 | 11 |
| dashboard builder (list) | 500 | 12.9 | 11 and 15 | 15 | 10.2 | 13 | 13 | 13 |
| cash flow assumptions | 700 | 19.4 | 20 and 21 | 21 | 15.6 | 19 | 13 | 15 |
| sales (year) | 500 | 14.3 | 10 and 12 | 15 | 12.6 | 9.5 | 11 | 11 |
| customer search: no match | 500 | 15.0 | 15 and 21 | 15 | 13.0 | 17 | 11 | 11 |
| purchase order drilldown | 700 | 22.2 | 20 and 21 | 21 | 18.9 | 17 | 18 | 18 |
| scope: both connections | 500 | 10.8 | 15 and 16 | 15 | 9.8 | 13 | 11 | 11 |
| order drilldown | 700 | 22.0 | 20 and 21 | 20 | 18.8 | 18 | 18 | 18 |
| finance (year) | 500 | 15.6 | 12 and 13 | 14 | 12.8 | 12 | 11 | 11 |
| dashboard (month) | 500 | 13.4 | 13 and 13 | 13 | 11.7 | 11 | 11 | 11 |
| what-if levers | 500 | 11.7 | 10 and 13 | 13 | 9.1 | 11 | 9 | 9 |
| dashboard (year) | 500 | 12.0 | 13 and 14 | 12 | 11.1 | 9.6 | 11 | 11 |
| dashboard (all) | 500 | 16.3 | 11 and 12 | 12 | 12.5 | 10 | 11 | 11 |
| dashboard builder (catalogue) | 500 | 9.7 | 8.0 and 9.4 | 12 | 7.2 | 7.5 | 9 | 9 |
| inventory | 500 | 14.0 | 13 and 15 | 11 | 12.6 | 13 | 11 | 11 |
| insights | 1,000 | 17.5 | 18 and 18 | 21 | 14.1 | 16 | 15 | 15 |
| scope: other connection | 500 | 13.1 | 14 and 17 | 11 | 11.5 | 11 | 11 | 11 |
| reorder decisions | 700 | 12.4 | 10 and 14 | 13 | 11.3 | 9.8 | 10 | 10 |
| data quality | 2,000 | 28.7 | 29 and 30 | 31 | 24.1 | 23 | 22 | 22 |
| report: financial summary | 1,500 | 20.1 | 15 and 25 | 20 | 15.1 | 14 | 11 | 11 |
<!-- end -->

</details>

<details>
<summary>Every legal question, against the figures before</summary>

<!-- measured: legal -->
38 asked, 3 requests each. Over the budget alone: 3. Over it only beside the lane: 0. The lane read 360 pages in 70 seconds and found 1,094 changes; 0 rounds broke. Load before, beside, after: 1.6–1.3, 2–2.9, 2.8–2.

| Case | Budget, ms | Before V5 | Alone, twice | Beside the lane | Work before | now | Statements before | now |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| legal: calendar | 1,000 | 1,758 | 1,756 and 1,965 | 1,636 | 1,575 | 1,671 | 293 | 305 |
| legal: control tower | 2,000 | 2,964 | 3,105 and 3,265 | 2,728 | 2,747 | 2,855 | 877 | 892 |
| legal: what waits for a decision | 1,000 | 1,165 | 1,103 and 1,267 | 1,090 | 1,072 | 1,055 | 91 | 105 |
| legal: a company from every side (first account) | 1,000 | 711 | 732 and 757 | 939 | 649 | 710 | 115 | 115 |
| legal: morning summary | 2,000 | 1,706 | 1,804 and 2,017 | 1,792 | 1,590 | 1,600 | 365 | 372 |
| legal: tax for a year (second account) | 1,500 | 1,127 | 1,110 and 1,138 | 1,344 | 1,002 | 1,054 | 71 | 71 |
| legal: a company from every side (second account) | 1,000 | 789 | 704 and 847 | 862 | 713 | 769 | 116 | 115 |
| legal: tax for a year (first account) | 1,500 | 978 | 965 and 994 | 1,136 | 912 | 894 | 72 | 71 |
| legal: evidence across companies | 1,500 | 818 | 780 and 809 | 832 | 758 | 782 | 32 | 32 |
| legal: trade by country (second account) | 1,500 | 754 | 763 and 796 | 800 | 718 | 734 | 40 | 42 |
| legal: trade by country (first account) | 1,500 | 656 | 697 and 697 | 663 | 610 | 672 | 34 | 36 |
| legal: search | 500 | 228 | 234 and 253 | 212 | 192 | 224 | 83 | 84 |
| legal: which duties apply | 1,000 | 236 | 213 and 264 | 200 | 224 | 197 | 61 | 63 |
| legal: papers with a word | 700 | 141 | 162 and 185 | 119 | 131 | 168 | 35 | 35 |
| legal: standing of every company | 1,000 | 171 | 146 and 194 | 167 | 145 | 134 | 126 | 126 |
| legal: products with a file | 700 | 131 | 128 and 136 | 111 | 114 | 117 | 55 | 55 |
| legal: papers | 700 | 95.3 | 110 and 112 | 98 | 83.6 | 104 | 35 | 35 |
| legal: letters | 700 | 128 | 113 and 120 | 96 | 115 | 103 | 29 | 29 |
| legal: duties | 700 | 69.4 | 64 and 77 | 85 | 61.1 | 54 | 15 | 15 |
| legal: duties (page 48) | 700 | 80.3 | 72 and 97 | 74 | 75.3 | 65 | 15 | 15 |
| legal: returns | 700 | 104 | 90 and 91 | 69 | 80.0 | 68 | 97 | 96 |
| legal: products and their markets | 700 | 74.8 | 68 and 73 | 57 | 66.5 | 63 | 40 | 40 |
| legal: one duty and its evidence | 1,000 | 97.0 | 84 and 86 | 80 | 75.8 | 79 | 69 | 71 |
| legal: law, rules and papers on a question | 500 | 52.9 | 52 and 54 | 39 | 44.4 | 47 | 29 | 29 |
| legal: tasks | 700 | 66.1 | 51 and 60 | 48 | 55.1 | 46 | 18 | 19 |
| legal: registers as a file (csv) | 5,000 | 8,418 | 299 and 310 | 322 | 7,134 | 276 | 204 | 94 |
| legal: what the audit of the books found (first account) | 700 | 30.1 | 40 and 44 | 42 | 27.2 | 40 | 23 | 23 |
| legal: companies side by side | 1,500 | 104 | 113 and 116 | 89 | 89.5 | 86 | 60 | 60 |
| legal: tax and books side by side (second account) | 1,500 | 2,978 | 88 and 95 | 88 | 2,716 | 85 | 150 | 33 |
| legal: products to see to first | 1,500 | 2,735 | 134 and 135 | 86 | 2,586 | 113 | 155 | 39 |
| legal: what the audit of the books found (second account) | 700 | 41.2 | 38 and 42 | 40 | 34.2 | 33 | 23 | 23 |
| legal: registers as a file (xlsx) | 5,000 | 10,887 | 283 and 286 | 280 | 10,461 | 268 | 204 | 94 |
| legal: tax and books side by side (first account) | 1,500 | 2,842 | 79 and 88 | 63 | 2,526 | 80 | 150 | 34 |
| legal: a company through time (second account) | 700 | 29.1 | 25 and 27 | 27 | 25.2 | 20 | 21 | 21 |
| legal: one paper and its history | 1,000 | 44.0 | 41 and 41 | 35 | 36.8 | 37 | 30 | 30 |
| legal: a company through time (first account) | 700 | 23.1 | 20 and 23 | 16 | 19.5 | 21 | 21 | 21 |
| legal: package of evidence | 10,000 | 30,889 | 166 and 172 | 173 | 18,026 | 158 | 269 | 60 |
| legal: an old answer worked out again | 1,000 | 16.9 | 17 and 19 | 17 | 14.1 | 16 | 14 | 14 |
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

Two tests hold the core of it in every build, over every migration and every table there is: `tests/Feature/Platform/EachStepThereAndBackTest.php` and `tests/Feature/Platform/WhatIsNeverRemovedTest.php`.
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
