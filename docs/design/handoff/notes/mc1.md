# mc1: the app, the closing of the books and their audit (14 screens)

**Stands** (1 January 2027): ClosingScreen (`closing_screen.dart`, `closing_shelf.dart`, the drawing `MonthShelf` in `kit/draw/books.dart`).

**Stands as well** (eighth part): ClosingPeriodScreen with its five parts: `ClosingFigures` (checks as a `CheckSkyline`, balances on one scale whose movement opens, the bank over the books), `ClosingPapers`, `ClosingSignatures` (who does what names only the parts not done), `ClosingPast`, and what others were asked for in `closing_work.dart`. Seen: figures in both languages, grounds and at 360 with 1.5; steps, signing, history and documents in Arabic light, history in English dark and at 360 with 1.5; figures and steps on a tablet. Kept as they were: `SignatureRow`, `RecordTrail`. Not seen, only held by tests: a list of documents, a package that was made, more than one version, more than two answers given, tax lines.

**Stands as well** (second part): ClosingPeopleScreen (`closing_people_screen.dart`, the drawings `Signers` and `PartsHeld` in `kit/draw/people.dart`), ClosingFindingScreen, OwnFindingScreen and ClosingCleanChecksScreen (`closing_finding_screen.dart`, their shared parts `FoundLead`, `FoundRecords`, `HowChecked`, `CountInWords` in `closing_found.dart`).

**Stands as well** (third part): AuditScreen, its first view (`audit_screen.dart`, `FoundChecks` and `AuditOutcomes` in `audit_pieces.dart`, the drawing `CheckSkyline` in `kit/draw/checks.dart`) and the same view of a company with books of its own (`OwnChecks` in `own_books.dart`). Its other two views are as they were and belong to the pages behind them: `AuditYears` (`audit_year_screen.dart`), `AuditComparisons` and `DutyYears`. Seen: books on Odoo in both languages and grounds, 360 with 1.5, a tablet; own books with nothing booked; the two sheets. Not seen, only held by tests: a run under way, never looked at, several companies, own books in which something was found.

**Stands as well** (fourth part): AuditPage, which is the finding about one past period (`audit_period_finding.dart`, the only page opened straight on that frame beside the year), with its sheet `CorrectionSheet`, and `RequestList` anew for the finding page as well (`grip`, `rank`). Seen: both languages and grounds, 360 with 1.5, a tablet, the sheet; by an answer given by hand a request in hand, sales without a rate, nothing on record, two versions of a rule, withheld amounts, a reader who may not ask. Not seen: a finished task with its paper, the finding page with the new `RequestList`.

**Stands as well** (fifth part): AuditYearScreen with the view of the years before (`AuditYears`, its drawing `CheckYears` in `kit/draw/checks.dart`, its sheet `_LookBackSheet`) and AuditCheckScreen (`_CheckLead`, `_ToDo`). Seen: both languages and grounds, 360 with 1.5, a tablet, the sheet, a year nothing is held for, another period with months (answer by hand). Not seen, only held by tests: nobody has looked back yet, a look back under way, a record that is gone (`AuditNotHere`), the findings of one year on the page of a check, more than one page of findings.

**Stands as well** (sixth part): AuditComparisonScreen with the view of past periods (`AuditComparisons`, `_StartSheet`) and AuditDutiesScreen with `DutyYears`; the drawings `PastPeriods` and `CellStacks` in `kit/draw/periods.dart`, `DutyCells` over them. `AuditLead`, `AuditList`, `AuditRows`, `AuditRowTile`, `ReasonRow` and the `Counted` of the audit are gone. Seen: both languages and grounds, 360 with 1.5, a tablet, the sheet, a rule opened, the finding behind it. Not seen, only held by tests: nobody has compared yet, a comparison under way, amounts withheld, a tax of several companies, a year its rules asked nothing in.

**Stands as well** (seventh part): AuditFindingScreen with `_ExplainSheet` (`audit_finding_screen.dart`: `_Apart` says what leads, `_Lead`, `_Said`, `_HowFound`). `AuditFact`, `AuditNote(s)`, `SeverityChip` and `severityTone` of the audit are gone. Seen: both languages and grounds, 360 with 1.5, a tablet, both sheets, twelve kinds of finding, one explained, one gone, one with a request in hand. Not seen, only held by tests: an explanation that stands no more, names and values kept from a reader, a reader who may do nothing.

**Mended after the judge** (second turn): ClosingPeriodScreen stands in two columns in a window (each part takes `beside`, what the page knows of the period, and lays its own `Sides`); `ClosingAdvice`, `ClosingExceptions` and the two lists of what the books hold are rows of the kit; the part that is now has the word. `askOver` is gone: it never asked over a signature, it was the sheet of a step (`_Step._tick`), which now names the step taken back. The `LeftOut` of `each_company.dart` was drawn by no page and is gone; the one in use is that of `audit_pieces.dart` (a check, "Books agree with the bank statement", under its last run). Shared: `FigureNote.said` names the figures a reason is about; `figureRun` keeps amount and currency together; `WayMarks` has a dot where it stands and a cut where it failed; `WordLink` begins at the edge in a stretched column.

**Judged** (1 January 2027): all fourteen screens and their parts, before the second turn.

**Mended by the judge.** The first period says what is filed from it where the lead names another filing; whose turn it is stands in words under signing; what nobody needs any more is not counted as answered; two people of one name stay two; the tax of a period says which of its figures a reason is about; who closes the books fills a tablet; a finding without records has no empty heading.

**Proofs.** 53081888055 is worked through: what was left had its reasons (`known/closing.mc1.json`). Open on ClosingPeriodScreen: the walk pressed "Ask a colleague" where it had pressed "Who takes it" before, so `POST /legal/tasks/2/assignment` was not sent; the sheet is there (`/legal/closing/2`, `TAP=` "Give it to somebody else") and no reason was written for it. Open on AuditScreen: the questions to `/analytics/query`.

**Third turn** (1 January 2027, 05:00 UTC). Seen with answers by hand (`SHOT_GIVE`; a missing figure is `{"state":"unavailable","value":null,"reason":"data_not_available","detail","detail_ar"}`): a balance and an opening balance that are missing, lines of the tax working paper, two packages (one overtaken, its file deleted), three approved versions with what the latest was signed on, checks and a comparison under way, amounts withheld. Seen in the house itself: documents, signing and figures in the corners that were missing, the table of the skyline, the sheet that takes back "Supplier bills and credit notes are entered" (`/legal/closing/2`, `TAP='legal.closing.work.done|إدخال فواتير المورّدين'`), a check with 25 of 411 findings and "Show more", the audit and a period as `AS=reader`. A test holds the finger on the skyline. Mended: why a figure of a bank account is missing names the account where others have it; what is being looked at now stands before the last run. The lists of what can no longer be said (`say-mc1.out`, and the corrected `say2-mc1-beside.out` and `say2-mc1-unread.out`) are worked through: everything in them is said, in these or other words, and the fields named as unread belong to files these pages took in and did not draw. `POST /analytics/query` has its reason on AuditScreen too (the ranking of the sales place behind it). AuditCheckScreen was opened by the walk of the latest words and is whole. What those words still name on AuditScreen after "Law of past periods" stands there (looked at): the walk did not read that view.

**To be seen, or to get a reason, when the proof answers**
- The line of a permission for a time (`CompanyGrantRow`) also stands on `person_permissions_screen.dart`, which was not looked at after it changed. "Counts now" is no longer said there: the lane shows it. That wants a reason on both pages.
- "(by role)" behind every name of who closes the books is said once under them.
- The rows of a finding's records keep everything; one record alone does not repeat its amount where the lead has the same.

**Settled**
- The next act of a period stands on lime in the piece that grips into the lead (`ClosingActs.next` and `.others`), no longer in a bar at the foot. Without one, that piece counts what holds the period (`holding_the_close`) by kind.
- Lime in the list only where the next step is this reader's (`_isTheirs`): the right for a signature that waits and not asked for by themselves, `may_open_for` and `may_open_own_books_of` for the work. The list of the server does not say it in so many words; whoever is not meant still gets to the period by the same piece, on a usual ground.
- A month of the shelf is as far as the shortest period that holds its 15th. Twelve months at most, up to the last that is over.
- What one person did on one day is said once over the rows.

- Giving a part of the closing is on lime only where somebody can be given the approval of a company that has too few (`_mayBeGiven`); for a company not on Odoo it stands in "Given for a time".
- The outcome of a set of checks is a `CheckSkyline`: coral, amber, sky by how grave, teal found nothing, hatched could not be made. `columnsOf` makes its columns; an opened year can take the same with `standing: false`.
- What should not wait is coral, not lime: nothing is decided on that page.
- A finding of the checks: the amount over a dot for every record read, amber for those found; what is to be done grips into it. `closing_found.dart` is meant for the findings of the audit as well.
- Two amounts beside each other: `Bullet` twice on one scale, recorded whole, a rule's hatched (`isNotYet`), what lies between in amber (`gapTo`). Meant for the rows of a comparison too. `kindOfPeriodFinding` has the short words of what was found.
- What was asked for already takes the piece that grips into the lead; what is to be done follows, its button quiet.
- `HowLookedAt(days, lines, acts)` is the foot of a page of the audit: which days, when, that it is no audit opinion, and what is done with it. `FoundChecks` and `AuditOutcomes` take `besides`, one line under the name of a check (the year before).
- Years and months run from left to right, in a switch too. What every year says alike stands once under the rows (`years.inEach`).
- A page of one check: the count over the months of its records (only where all of them are in hand), what to do grips into it, coral where it should not wait; the state is a switch.

- `HowLookedAt(about:)` folds what is asked once a year (which law counts, that nothing is written). Reasons kept back from a reader are its lines.
- A duty's fill is one of `_kindOf` everywhere: coral nothing on record, pale coral recorded as not done, amber after its day, hatched not settled, teal on record, grey the rest. `CellName` is that fill before its word in a row.
- A rule of one duty says it in its own line; only one of several is a fold. What was found about it is a `WordLink` under it.
- The counts of the latest comparison are in the lead and not in its row; those of an only year are in the key of the drawing and not in its row.

- A finding's two amounts are drawn against each other only where the server states what lies between them (`_Apart`: compared whole, to the last place). Without that they are read as rows. The amount goes by the name the books have for it and is not said again.
- What a finding has come to grips into its lead: a request in hand, then an explanation that stands (sky, with the way to take it back), else what to do (lime while it is open and this reader may act).

**How to look:** `/legal/closing`, `/legal/closing/7` (an act waits), `/2` (held by eight things), `/1` (approved, and changed since), `?view=figures|documents|signing|history`. A name of a class is used once in the whole app: `BookShelf` is the skills' own.

**Not looked at yet:** the finger and the table of the shelf, several companies at once, the first day of a house (`pd_first`; the list with nothing in it was seen with an answer by hand), the sheets of the period after the move of its acts.

The findings: `/legal/closing/2?view=figures` with `TAP=` the name of a check ("Documents left in draft", "The other checks" for those that found nothing), `/7` for explained ones; `/legal/audit?entity=3` for a company's own books, with the answer of `/books/checks` for the whole of 2026 given by hand (`SHOT_GIVE`), since its days begin with today. Too few approvers in a company on Odoo, and permissions for a time, were seen with an answer by hand of `/closing/authority`.

A past period: `/legal/audit?entity=1` with `TAP='legal.audit.view.periods|legal.audit.law.opened|legal.audit.col.byRule'`; other kinds of finding with the answer of `/audit-runs/1` by hand (`SHOT_GIVE` where `phone.sh` starts; the file may be rewritten while it is up).

The years before: `/legal/audit?entity=1` with `TAP='legal.audit.view.years|2025'`; a check by its name from the first view; its other period with `SHOT_GIVE=/checks/ledger_revenue_agreement=FILE`.

Past periods: `TAP='legal.audit.view.periods|legal.audit.law.subject.sales_tax'` for a tax; for the duties `…|legal.audit.law.subject.duties|2026`. The comparison of the duties (number 3) was begun by hand in `pd_mc1` and is in no other house: `POST /legal/entities/1/audit-runs` with `{"subject":"duties","from":"2022-01-01","to":"2026-12-31"}` makes it. The walk of a proof reaches the page of a year only where it begins one itself.

One finding: `/legal/audit/findings/114?entity=1` (two balances), `/1843` (an entry), `/43` (a series of numbers), `/243` (explained), `/20` (gone), `/1845` (a request in hand, made by hand in `pd_mc1` and in no other house).
