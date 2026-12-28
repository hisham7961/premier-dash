# What was run, what it measured, and what it found

The evidence behind every claim of V7: which suites were run and how their figures were counted, how speed was measured, what was found and mended on the way, and what is still not proven. Which test holds which half of a sentence stands in [TEST_FAMILIES.md](TEST_FAMILIES.md); which test holds which requirement in [REQUIREMENT_COMPLETION_MATRIX.md](REQUIREMENT_COMPLETION_MATRIX.md).

## 1. Invented evidence and real evidence are not the same thing

Everything below rests on **invented records**. That word is used here as the specification uses it, and the four kinds are kept apart on every row of the requirement matrix:

| Kind | What it would mean | How much of V7 has it |
|---|---|---|
| `fixture` | tried on records this repository holds, answers of a provider among them | 438 of 454 rows |
| `sandbox` | tried against the trial system of a provider | none |
| `live` | tried against an account of the owner, with their word | none |
| `independent` | read and tried again by somebody who did not build it | none set by this tool |

No account at any provider was opened, no key was asked for and no interface of a provider was called. Every connector was tried on answers written in the shape its own documentation gives, and says so: `Connect\Registry\Connectors` works out what is proven of a connector from the evidence that stands in `connect_evidence`, and nobody types it. A connector that was only read about, and not built, is in `backend/resources/connect/catalogue.php` with the reason.

Each piece was read by somebody who did not build it, and what they found was mended. Then the whole was gone through once more by seven readers who had built none of it: [INDEPENDENT_REVIEW.md](INDEPENDENT_REVIEW.md) says what they found and what holds now. Neither is the `independent` flag of a row, which only `matrix.py --read` sets and which nothing here claims.

Every name, number, address and key in the code, the fixtures and the tests is invented, and the hosts of invented systems end in `.example` or `.invalid`. `NoLiveOdooHostTest` holds that no file of this repository names a real tenant or the owner's own business.

## 2. What was run, and how it was counted

Over the joined tree on 28 December 2026:

| Suite | How it was counted | How many |
|---|---|---:|
| The server | `php vendor/bin/phpunit --list-tests \| grep -c '^ - '` | 19,146 cases |
| The server, of V7 alone | `find tests -path '*Enterprise*' -name '*Test.php' \| wc -l` | 233 files |
| The web | `find resources/js -name '*.test.mjs' \| wc -l`, and `test(` counted in them | 271 files, 2,871 cases |
| The phone | `find test -name '*_test.dart' \| wc -l`, and `test(` and `testWidgets(` counted in them | 232 files, 3,565 cases |
| What the matrix rests on | `python3 tools/v7/matrix.py --all` | 454 rows; every file and test on record is still there |
| The requirements | `python3 tools/v7/matrix.py --count` | 454 rows: 436 TESTED, 8 PARTIAL, 10 EXTERNAL_BLOCKED |

A count of cases is not a count of tests passed. **Whether they pass is said by the pipeline, not by this page**: eight jobs of `.github/workflows/ci.yml` run over every push to the branch, because a pull request stands open for it, and a ninth, the way to the release before and back in containers, is asked for by itself. Part 4 below says what those runs found. A figure here that was counted by `grep` is a count of what is written, which a data provider can multiply; a figure counted by `--list-tests` is what the runner will actually run.

The documents themselves are run as tests: `DocumentsOfV7Test` reads twelve pages of this release and every page of `docs/v7/data`, and fails where one names a class, a method, a file, a setting, a command or an address that is not there. `RunbookCommandTest` holds the commands [RUNBOOKS.md](RUNBOOKS.md) tells an operator to type to the commands this application registers. `SecurityTestMatrixTest` holds [the matrix of what was asked to be tried](../v4/SECURITY_TEST_MATRIX.md) to the tests it names.

## 3. How speed was measured, and what is not measured

What is held by a test, and therefore measured at every run:

- A page of the center answers within two seconds over ten sources and a million rows (`TenSourcesAndAMillionRowsTest::the_pages_answer_within_two_seconds`).
- A file of 200,000 lines is taken in within a minute and in little memory (`ALargeFileTest::two_hundred_thousand_lines_come_in_within_a_minute_and_little_memory`). It took 71 seconds when it was first measured, then 65, and 45 at the last measurement; the budget of 60 was not raised for it.
- The pages of the older centers ask at most 90 questions of the database, whatever is in view. The page of the cash forecast asked 121 once and asks 89 now.
- The wait a provider asks for is longer than every timeout of a worker and of a piece of work (`QueueTimeoutTest::retry_after_exceeds_every_supervisor_timeout_and_every_job_timeout`).

What was measured by hand stands in [PERFORMANCE_AND_MIGRATION.md](PERFORMANCE_AND_MIGRATION.md), part 4: the upgrade from V6 and from V5 and back, on PostgreSQL 16, each record compared by a checksum over every column it had and by the number of records of every table, and 2,517 answers of 839 addresses asked as three different people before and after.

Part 1 of the same document holds what every page of the center takes over 1,049,865 orders, asked first and asked again, what the long works take, what is left when a provider, the clock, Redis, the database or a worker is taken away in the middle, and the pages of V1 to V6 before this release and after it. In short: a page that was asked for before answers in 53 to 63 milliseconds in the middle. Of the 170 addresses sixteen are over their aim for whoever asks first, and the ten worst, all of selling and advertising, take 8 to 92 seconds over that many orders. Nothing was lost or taken in twice in any of the breaks. No page of V1 to V6 became more than a fifth slower.

**Every page was opened in a browser**, and every screen of the app walked through, over invented companies: part 6 says how many, and what came of it.

**Not measured:** a phone in a hand, the network of an office, and the machine it will run on. The database's compiler of queries was off, as it was for the tables of V4 to V6 and as `config/database.php` asks for with every connection.

## 4. Where the faults were found, and what holds now

Each line is something that was found while V7 was being built, with how grave it was, where it was found and what holds today. Every one of them is mended, and every one has a test that was red before the mending. None of them let anything of one company reach another, and none changed anything at a provider.

| How grave | What was found | Found by | What holds now |
|---|---|---|---|
| Grave | A question that changes an order at a provider could be taken for one that reads, and be sent by one person alone | the reading of `builder` | Nothing is asked by POST before a second person has said yes to that very question |
| Serious | With the center off, 95 figures that only connected sources can tell were still offered in the explorer, in budgets, on dashboards and to the assistant. Nothing was shown wrongly: each asked for a source that was not there | the second full pipeline | A figure is offered only where somebody can answer it, held by `OffCostsNothingTest` |
| Serious | The page of the center broke for a company nobody had turned on yet | the second full pipeline | It says that it is not open |
| Serious | The page of a case about goods counted in pieces would have broken | the third full pipeline | It counts them |
| Serious | A statement was written down for a moment outside the folder that is cleared | the second full pipeline | It is written where the folder is cleared |
| Serious | A file of 200,000 lines took 71 seconds of the 60 it may, and later 65 | the third and fourth full pipelines | It takes 45, and the budget was not raised |
| Serious | The page of the cash forecast asked 121 questions of the database of the 90 it may | the pipeline over `treasury` | What moved in any module is asked in one statement, and the page asks 89 |
| Moderate | A credit at a bank was counted as money that may be used, and an account two sources tell of was counted twice | the reading of `treasury` | Credit is never free money, and such an account counts once |
| Moderate | An account said it was well while part of what was chosen of it could not be read | the reading of `center`, `tech` and `reports` | An account is well only while all of it may be read |
| Moderate | A report whose rows do not say which day they are of was taken in | the reading of `reports` | It is refused with its reason |
| Moderate | What was found by a guardian and by somebody else about one saving could have been counted twice | the reading of `ops` and `keep` | One improvement for one cause, whoever saw it, and only what somebody else verified counts |
| Minor | Lists told in no order of their own, two amounts of small money, the words of a refusal, and a view that asked for how far its sources were read once for each of them | the first pipelines over waves A to D | Each is told in an order of its own, small money keeps its places, and coverage is asked in one go |
| Minor | Twelve guards did not know a new piece yet; a document of V6 named a file by its old place; a word of the contract for our own systems had no figure; the invented world wrote a column that is gone | the fourth and fifth full pipelines | Each was told of its piece |
| Minor | Two tests of V5 and V6 looked for a short figure in an answer and the number of a record spelled it | the pipeline over `treasury` and `life` | They look for a number of its own, as does the judging of an employee's work |
| Minor | The same rights of a person were told in another order on two calls | the first full pipeline, after V6 went into `main` | They are told in one order. Nothing leaked and no right differed |
| Grave | What was left of the sales was worked out in marketing in another way than in commerce: cancelled orders and the tax on what was given back made it smaller | the last review, by the reader of marketing and commerce | It is one definition on both pages, held by a sale worked out by hand |
| Grave | A trial of a price that changed nothing did not come to what had been, where some of the pieces had come back | the last review, by the same reader | Nothing changed comes to what was |
| Serious | One payment for several orders was a cost of only one of them, and a refund a payer tells as a record of its own was taken off no order | the last review, by the reader of accounts | Each order bears its part and the parts come to the whole. Where nobody can divide it, it is not known |
| Serious | A request for a decision told of a case, a loss or an improvement to a reader who may not open that record | the last review, by the reader of security | It tells and offers nothing of it, at every address where requests are read or answered |
| Minor | A name of a class of the strategic center in one controller led that center to the way out of the house | the pipeline over the mends of the last review | The words are told by a resource of their own, and `NothingOfTheCenterLeavesTest` walks every class again |
| Serious | A question about what lies in stock took 19 seconds right after a large reading, because the last count was looked for again beside every row | the same pipeline | The last counts are worked out once for the whole question, and the test asks while the database does not know yet how much came in |
| Serious | Going over a month of 100,000 orders again took 466 seconds in one of its machines: one step looked at every pair that was found, for the few that a person had decided | the same pipeline | The step begins at what people decided, and `ManyAtOnceTest` holds the second round to the same two minutes as the first |
| Serious | The month of 100,000 orders still took 149 seconds in one of its machines, and what is asked of an amount and a day could depend on which days were gone over | the next pipeline | What a payout lists and what an order was paid are laid out once and counted; the same results come in both rounds, row for row. `WhatArrivedIsCountedOnceTest` holds the question over any days |
| Minor | Two skills of the employees learned more and kept the number of their version | the same pipeline | Each has its second version, held by its digest |

Beside these, the readings of the pieces by somebody who did not build them wrote down **212 findings whose number is recorded**, all mended: 43 over `base`, `facts`, `wire` and `ground`; 12 over `files`; 19 over `hub` and `ties`; 11 over `trust`; 21 over `shops` and `pay`; 12 over `builder`; 12 over `treasury`; 23 over `ops` and `keep`; 25 over `center`, `tech` and `reports`; 34 over `assure`, `terms` and `plan`. Several more pieces were read and mended without a number being written down, so 212 is a floor and not a total. The day each was read stands in [IMPLEMENTATION_TRACKER.md](IMPLEMENTATION_TRACKER.md).

The way from both older releases to this one and back is on record by the number of its run: 52353187180 of `ci.yml` went it in containers on 28 December 2026, over the last migration of this release, and `gh workflow run ci.yml -f only=upgrade` goes it again.

## 5. What is still a risk

- **Nothing has met a provider.** Every connector keeps the contract against invented answers and against a fixed set of hostile ones. What a provider really sends on a given day, how it pages, how it rate-limits and what it renames is the word of its documentation, read on the day named in `docs/v7/data/MANIFEST.md`. The first real account will find things.
- **Nobody from outside has tried to break in,** and no lawyer or accountant has read what the center says about duties.
- **Whoever asks first over very many orders waits.** The pages of selling and advertising read every order of the days they are asked for. For a business of a million orders that is 8 to 92 seconds once, after new orders were read, and the owner may have them worked out ahead of time ([OWNER_DECISIONS.md](OWNER_DECISIONS.md)). Speed on the machine it will run on is unmeasured (part 3).
- **Ten rows wait on somebody outside** (`EXTERNAL_BLOCKED`) and eight are `PARTIAL`; `matrix.py --count` says which, and each row says in its own words what is missing and from whom.
- **A model may read the words of a contract** only once the owner says so; until then `ProposesTerms` stands without anybody behind it. Where a model does propose, nothing it says counts without the passage it rests on and without a person.
- **No release of this is in use.** The center is off until somebody turns it on, for the installation and then company by company, and nothing of V7 is on any server.

## 6. Every page in a browser, and every screen of the app

A test does not see that a page reads badly: a word that stands for nothing, a list in the order of the machine, a button nobody answers. So every page was opened in a real browser and every screen of the app walked through, over two invented companies with rows in every register. What can be opened on a page was pressed, and what a page wrote, asked and failed at was kept and read ([`tools/screens/tour.mjs`](../../tools/screens/tour.mjs), [`tools/screens/tour-phone.mjs`](../../tools/screens/tour-phone.mjs)).

| | Opened | Of the center | Pressed |
|---|---|---|---:|
| Web | 639 openings of 441 pages: 615 in Arabic on a desktop, and eight each in English and in both languages on a narrow window | 60 openings of 52 pages | 7,308 |
| App | 659 openings of 401 screens | 34 screens | 1,397 |

What came of it was mended, and the pages say now:

- The words of a provider that nobody described yet stand in the list of readings, each with how often it was told.
- A reading somebody asked for by hand opens and names who asked.
- A kind of record its connector does not tell any more is still seen on the page of its account, and can be turned off.
- The choices of a budget are those for what was chosen before them.
- In the older pages: the explorer is ordered by what was pressed, lots are ordered by their last day, work of any center is handed on from the list of everybody's, an officer's days come in the numbers the server gives, and the list of guardrails offers nothing to look for that is on no decision.

`templateNames.test.mjs` came of it as well: no page may name in its template what its script does not give.

Once the mends of the last review were joined, the pages of the center were opened once more over the same two companies, this time in English on a desktop: 46 pages at 58 addresses, everything on them pressed. What came of it was mended as well, and holds now:

- The page of an account whose connector is gone opens with all it brought, and says that nobody describes its words any more.
- A sentence that names how many more there are says the number, two words with a mark between them keep the space, and a count agrees with what it counts, whatever it is.
- An estimate, and a reason for or against, write a day as a person reads it.
- Every score, and each part of one, has a name of its own in both languages.

Three tests came of that round. `places.test.mjs` holds that every place in a sentence is filled by whoever says it. `templateNames.test.mjs` now holds as well that a space between two words is one the compiler keeps. `HowTheCompanyDoesTest` holds the names of the scores.

What the walk does not show: a phone in a hand, a screen reader in use, and whether a page is good to look at. The last is the work of the redesign, which goes on by itself.
