# The review before V5 and what came of it

One round, ordered in `docs/v5/OWNER_DIRECTIVE.md` §4, §5 and §19. It is not repeated: a finding that is settled here is opened again only on new evidence.
This repository is public and an earlier release may be running somewhere: the page says how much was found, where, and what holds now. The probes, the ways to reproduce and the reasons are in the
lead's private hand-in and in the owner's report.

## 1. The baseline: what V4 claims, and the evidence that was looked at

| Claim of the final report of V4 | Evidence | Holds |
|---|---|---|
| Merged into `main`, pipeline green | commit `fb44e9e6`, run 51444775724, every job of a push green | yes |
| 935 requirements, 929 implemented, 6 waiting for somebody outside | `docs/v4/REQUIREMENT_COMPLETION_MATRIX.md`: 250 verified, 677 tested, 2 implemented, 6 blocked | yes |
| 12,752 tests of the server passed | the eight parts of that run: 12,754 cases, 2 skipped, none failed | yes |
| 1,695 tests of the web client | same run | yes |
| 2,775 tests of the phone | same run: 2,776, one was added after the report was written | yes |
| The upgrade from the release before works in containers, and each way back | run 51401605341 of 23 December on `40431ae2`; the job runs on demand, not on each push | yes, as of that commit |
| No production deployment | nothing in the repository or its pipeline deploys | yes |

Four things that are not the same, and are kept apart on every page: *built* (code that does it), *tested* (a case that fails without it, passed in the pipeline), *seen in the real world* (a real Odoo account, a real provider of
models, a real authority, a real phone), and *ready for production* (the owner's own steps, §5). Nothing of the third kind was done in this round, and nothing here claims it.

## 2. How the round was done

Eight specialists, each on what V4's own review had not covered and what V5 stands on: Odoo and data, finance, law and tax, security and isolation, AI, architecture and jobs, speed, both clients. A finding counted only with a
probe that fails on the code of V4. Two readers who had found nothing themselves then ran every probe again, looked for the decision or document that might make it intended, and weighed it.

73 findings were handed in. 65 were confirmed, 7 narrowed, 1 refuted.

| Area | critical | major | minor |
|---|---:|---:|---:|
| Finance and planning | 7 | 4 | 1 |
| Odoo, quantities and stock | 5 | 6 | 1 |
| Law and tax | 2 | 1 | 3 |
| Security and isolation | 2 | 2 | 3 |
| AI | 1 | 8 | |
| Architecture and jobs | 1 | 5 | 2 |
| Speed | 1 | 5 | 6 |
| Web and phone | 1 | 3 | 2 |
| Together | 20 | 34 | 18 |

*Critical* means: a wrong figure shown as a right one, something of one company or person seen by another, a decision that counts without its authority, or something sent out that must stay. It says nothing about how often it happens; several need an unusual but possible situation.

## 3. What holds now

Each line is held by at least one test that failed on the code of V4. The files named are where to look first, under `backend/tests/Feature/` unless another place is named.

**Finance and planning** (`Budgeting/BudgetYearTest`, `Analytics/TargetProgressTest`, `Intelligence/CashFlowCertaintyTest`, `Intelligence/WhatIfBreakEvenTest`, `Intelligence/SubscriptionPeriodsTest`, `Reporting/ResultWithoutCostOfSalesTest`)
- The year and the run rate of a budget come from every budget of its subject in that year, whichever month is looked at.
- Targets on different figures are never added together, and a company without a target counts towards nobody's.
- Net profit is income less every expense, also where no cost of what was sold is posted; then only the gross profit is withheld.
- Depreciation is no payment and is not forecast as one. A balance that rests on an assumption is an estimate and says so.
- What is worked out from an estimate is an estimate in the page, the report, the file, the alert, the insight and the assistant.
- A period of subscriptions opens with what the one before closed with; an amount that no rate converts is named in its own currency and its total says that it is incomplete.

**Odoo, quantities and stock** (`Intelligence/OneUnitPerProductTest`, `Analytics/StockThatIsLeftTest`, `Sync/LinesFollowTheirDocumentTest`, `Admin/CategoryRuleNamesItsAccountTest`, `Api/PurchasesOfOneSupplierTest`)
- A quantity is spoken of in the unit of its product, with the factors of the source. Where two units do not convert, none is given and the reason is.
- What an order is advised to cost is reckoned in the unit that is bought, after the supplier's discount.
- A product that is sold out is low on stock, for companies whose stock was read. An expiring lot counts what is still on the shelf.
- Lines of a purchase follow the day, the company and the currency of their order. Headings and notes are no lines of goods.
- A brand given by hand reaches what was sold and bought at once, and a rule about a category names the Odoo account it is about.
- Quantities and amounts of invoices and sales (P1) are what they were: their tests stand unchanged.

**Law and tax** (`Legal/PackComparisonTest`, `Legal/CostOfSeveralMarketsTest`, `Legal/DaysOfTheCompanyTest`, `Legal/SalesUnderARegistrationAbroadTest`)
- Two versions of a rule are compared by what they decide, case by case, and a case that now expects the opposite is listed.
- A cost of several markets is not given where only one of them has a stated cost. A crossed limit is dated, and the year of an entity starts and ends on its own calendar, in its own time zone.
- A figure taken off a register is on the trail like one put on it.

**Security and isolation** (`Access/NobodyHandsOnACompanyTheyDoNotHoldTest`, `Access/TrailReadersTest`, `Approvals/AYesCountsWhileItCouldBeGivenTest`, `Unit/Support/PublicAddressTest`, `Platform/OutgoingConnectionTest`)
- Nobody but an owner opens a company they do not hold, to themselves, to a colleague or to a new account. What lies outside is counted and not named, and an unknown number is answered in the same words.
- An entry on the trail about the figures of a company is read by whoever holds that company.
- A yes counts only while the person who gave it could still give it, asked at the moment it is used.
- Lines of the ledger open by kind and by company (`Finance/SensitiveJournalsTest`), over every door that reads them: list, statement, file, delivery, group, audit, comparison with Odoo. What is left out is counted and named, and a statement that would have a hole in it is not given.
- One class says which addresses are not public, in every way of writing them. The address that was judged is the address that is spoken to, a name is looked up once for each step, and an answer is cut off at its ceiling while it arrives.

**AI** (`Ai/FindingsCallNobodyByNameTest`, `Ai/NamesAreWithheldInEveryTurnTest`, `Ai/WhatAQuestionMaySpendTest`)
- While names are withheld, no finding, result of a tool or earlier turn hands a name to a model; a tool nobody has listened to yet fails the test.
- A limit on spending holds for all turns of one question together, a failed call that was paid for counts, and an answer has a longest length.
- An amount in an answer is confirmed only by a measurement in its own currency.
- The day a rule starts is taken from its passage or left empty.

**Architecture and jobs** (`Approvals/ApprovalsAtTheSameMomentTest`, `Legal/FilingAtTheSameMomentTest`, `Legal/WorkAtTheSameMomentTest`, `Reporting/ReportsThatWereMissedTest`, `Platform/WorkTurnsTest`)
- A return, a period, a task and a request are changed only on the row as it is at that moment, under one order of locks. The same request twice at once is one request.
- A turn that was missed is made up for once, within a bound, and says which day it was due. A report that was cut off is made once more and then stands as failed.

**Web and phone** (`backend/resources/js/pages/companySwitch.test.mjs`, `mobile/test/company_switch_test.dart` and the tests of the loaders beside them)
- After another company is chosen, nothing of the first is left on any page, and a late answer is dropped. Both sweeps take their pages from the router, so a new page falls under them.
- A refusal takes the figures away that may no longer be read. A server that does not answer does not sign anybody out. A form that holds something asks before it goes.

**Navigation by right** (`Access/PageAccessTest`, `Architecture/PageRegistryTest`, `backend/resources/js/ownRights.test.mjs`, `mobile/test/reader_pages_test.dart`)
- One table on the server says which pages a person may open, as a whole or in part, and in which companies. The web and the phone draw their menus from it and name no permission themselves. The lock stays where it was: every address asks for itself.
- Each signed-in answer carries a mark of the rights it was given under. Where the mark has moved, the answer is dropped, the menus are drawn anew and the question is asked once more; a write is never sent twice.
- An address that leads to a closed page says what it needs and who can give it. A page of which a part is closed names the part.

**Speed**: `PERFORMANCE_RESULTS.md`.

What reads differently for the owner because of this: `WHAT_READS_DIFFERENTLY.md` beside this page and, in plain Arabic, the final report.

## 4. Readers after the join

When the parts were joined, readers who had built none of them took the joined tree, each one part, once: did what was found stop happening on the way a person or a job really takes; does the decision hold where its words are strictest; what broke where two parts meet. What they reproduced they repaired with a test.

| Part | Reproduced and repaired | What holds since |
|---|---|---|
| Figures | 4 major, 2 minor | A total over several companies says when one of them invoiced goods and posted no cost of them (`Finance/OneFigureInBothEnginesTest`). A group report without a chart of its own keeps an expense of a kind not known on a line of its own (`Consolidation/ConsolidationStatedTest`). The day a limit was passed, and the forecast of it, say how complete the own books behind them are (`Legal/FiguresOutOfOwnEntriesTest`). One reason for one gap in every place that shows it |
| Work, private Odoo, AI, upgrade | 3 major, 2 minor | Two yeses at the same moment count one sale once (`Legal/OwnBooksAtTheSameMomentTest`). A report made late is of the days it was due for (`Reporting/ReportsThatWereMissedTest`). The upgrade says which role gets which permission by itself (`Platform/UpgradeTest`). A refusal has its sentence in every place that shows it. The upgrade from V4 was rehearsed forward, back and forward again: 68,185 records in 337 of 341 tables the same after each step, but for two duties that are worked out again |
| Rights: access, advisers, journals, menus | 5 major, 2 minor, 1 while they were joined | The turnover of books kept here that contain a closed account is closed with that account, wherever a limit, a forecast or a scenario rests on it, and so is their closing package (`Legal/ClosedAccountsStayClosedTest`). Profit and loss names no interest of a loan to whoever may not see loans, and a line nobody has named opens only to whoever holds every kind (`Finance/SensitiveJournalsTest`). An answer of the assistant that was kept closes with every right that opened part of it, also with one held for a single company (`Ai/NothingKeptOutlivesAccessTest`). The page of an adviser notices what was given and taken back (`Access/PageAccessTest`) |

Left as it is: a risk given to an adviser names the number of its duty where that duty was not given, and the duty itself answers that there is none. Whoever names the accounts of the books sees the names of all of them, without an amount, because nobody can name what they do not see.

Read there and tried at the gate: an entry that is booked in the same instant as its month is signed. The signature holds the books it signs and looks at them once more before it counts, so nothing is signed for unseen, and an entry that comes after it finds its days closed (`Legal/ClosingOwnBooksTest`). Going back to V4 takes away what was given and narrowed since: `docs/UPGRADE.md` section 6 says what, and what to close first.

What the parts had left to one another was closed after that: quantities of two Odoo accounts are added only where both name the same reference unit (`Intelligence/UnitsOfTwoAccountsTest`); an approved kind of an expense is taken back the way it was given, and a group report that was finished before keeps its entries (`Finance/AccountKindsTest`, `Consolidation/ConsolidationStatedTest`); batches that Odoo ties to no company are listed for whoever has or had them (`Legal/ProductBatchViewTest`); records of the books that wait are one line of work for a company (`Legal/WhoDoesWhatInTheBooksTest`); a server that reaches the internet only through a proxy names it once for everything that leaves it (`Platform/OutgoingConnectionTest`).

After that every page that had changed was looked at as the people see it who use it: owner, administrator, a member with few rights and an adviser, on the web and on the phone. What broke there is repaired: the books of a company answered with an error as soon as two files lay in them (`Legal/OwnBooksTest`), and somebody engaged from a later day broke the list of who may open a company (`entityAccessPage.test.mjs`, `legal_entity_access_test.dart`). An adviser finds a link only where it leads to a record they were given (`Access/RecordsAnEngagementOpensTest`); the server had refused the others already. The entries of the ledger are as fast again as before the permissions over journals, with the same lines open and closed for each of eleven readers (`Finance/AccountsThatCarryTaxTest`).

Figures of several companies chosen together stay added on the pages of sales and finance, also over two Odoo accounts: the owner asked for one company, for several or for all, under a permission of its own. What was missing is said now where companies are chosen: what they sold to each other is still in it, and two companies that look like one business kept in two accounts are named (`Consolidation/ConsolidationFiguresTest`). Books, taxes and legal figures of two accounts are added in a report of the group and nowhere else.
