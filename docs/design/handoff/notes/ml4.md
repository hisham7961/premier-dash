# ml4: products, borders and the advisers (the app)

**Stands (31 December):** ProductsScreen (`products_screen.dart`), ProductMarketsScreen (`product_markets_screen.dart`, its black piece `SellsWhere` in `product_places.dart`), ProductFileScreen (`product_file_screen.dart`; its lead, what is missing, what a person decides and what is met in `product_file_lead.dart`; what is on file, part by part, in `product_file_parts.dart`).

ProductMakersScreen (`product_makers_screen.dart`), ProductReportsScreen and ProductRecallsScreen (`product_cases_screen.dart`), ProductReportScreen, ProductRecallScreen (a file each; the sheets that begin one in `product_case_sheets.dart`).

**Shared by a report and a recall** (`product_case_lead.dart`): `CaseWay` (the steps with the day each was reached; names without room under their mark give way to those reached), `CaseNext` (the authority whose day comes first, or the next step, on lime for who may; how it ended, on teal). The act stands there, so `RecordPage(next:)` is not given.

**A list that leads:** `FindList(lead:)` in `market_pieces.dart` draws the answer out of the rows the list opened with, keeps it while the rows are narrowed, and puts search and segments into the head of the rows. For CrossBorderScreen as well.

**Not seen in reports and recalls:** a case with a duty that has a day, one that is over, a reader without rights (tests hold the last); a site without a certificate (its test).

**Shared by the pages of the products**, in `product_pieces.dart`: `PapersAlong` (papers on one line of days, each opening its record; `grip` and `foot` for the foot of a black piece), `BesideAnswers` (small answers beside the one that leads), `CountedWays` (counts on a block, each the way to its list), `newsOfSignal`. `DayOf(onOpen:)` of the kit makes a line of `DaysAround` a button.

**Settled**
- What ended leads, then what is open on coral; coral bars are sales without a file in force, teal with one.
- A record carries its name on its black piece. Code and category keep a line each (a test reads them so).
- What is usual in a list has no word: a product without a file only names where it is sold, and `legal.products.unnamed` says once what that means.
- An open case stands on coral and not again in the fold of what happened, which keeps the closed ones (`openCases`, `isOpenCase` in `models/legal_products.dart`).
- Words of the web that the app lacks are copied under the same key into both tables of `strings.dart`.

**Settled with the file (31 December):** `RecordPage(hasSides: true)` only makes the room: its regions are laid in `Sides([... Aside(...)])` by the page. A part with nothing in it yet is one line with what begins it (`_NoneYet` in `product_case_parts.dart`), `CaseWork` and `CaseFollows` are rows of the kit now and wait for the look on the pages of a report and a recall. A value stands once on a page (`legal_products_test.dart` counts the class and the holder). What each folded part holds is said by names (`liesIn`).

**Not reached in the file:** the button of the first missing thing touches the edge of a window of 844; the reader without rights and `sold here without a file` (coral in the lead) are held by the tests and were not looked at.

**Look at it:** `drawn.sh ml4 OUT.jpg '/legal/products?entity=1,/legal/products/39,/legal/products/10' ar-light-390,en-dark-390 HEIGHT=1500`. TAP presses one after another, so one language at a time.

**Not seen:** the first day and a reader without rights on both pages; large letters (SCALE=1.5 changed nothing in the drawing); the file opened from a country's own line; `/legal/products` with nothing that ends (only its test).

**CrossBorderScreen and CrossingScreen stand (31 December, evening).** `border_gate.dart` holds `BorderGate` (a parcel a document, at the border of the company's country) and `SupplyWay` (one supply from end to end: full mark a person, ring the books, open mark nobody). `SupplyActs.describe` asks first what settles a direction and folds the rest (`mayWait`).
- `FindList` can do three things more: `choices(meta)` for segments the server found something of, `hasRows(meta)` where the lead says already why there is nothing, and `ListNarrowing.of(context).narrow({...})` for a part of the lead that narrows the rows and brings them into sight.
- The list asks once and not twice: the kinds come with the first page, laid into `meta['classes']`.
- What is gone by its name and meant: the button and sheet `Filters` (now the choice over the rows and the heaps), the panel `What is on record` (the two ways), a nought for each direction nothing took (named once). Their reasons are still to be written once the proof has answered.
- In a test the window is as high as the page, so a register reads its next page only once `tester.view.physicalSize` is made a phone and it is scrolled.
- Look: `/legal/cross-border?entity=1` (3 has no books), `/legal/cross-border/documents/1095`, `/1152` (an end is missing), `/1142` (nobody described it), `/legal/cross-border/classes/6`, each with `?entity=1`.
- Not seen: a suggestion of a model and earlier descriptions (tests hold the first), a reader without rights (test), a period with no document abroad, many parcels (a test draws 60).

**ExpansionScreen and ExpansionStudyScreen stand (31 December, night).** `expansion_places.dart` holds `PlacesAsked` (a line for each place, a block for each study; it narrows the list), `PlaceBlock` (whole reviewed, hatched not) and `PlacesOf` (the places of one study in its row). `expansion_board.dart` holds `PlacesBoard`: a column a place, how much is known of it, and the subjects that come to a yes or a no; under 92 points a column the fields go two on a line and each says whose it is.
- A study asks for the comparison and the advice together (`_ask`), so that the first remark can grip into the lead; where the advice alone fails, `WhatFollows` asks again by itself at its place. `led` names the place whose first remark leads, so it is not said twice.
- `answerIn` and `subjectsIn` in `expansion_words.dart` are for the subject's page as well.
- Meant to be gone by its name: the heading `What can be compared` (its sentence stands under the drawing), the paragraph over the list, `Record what was found about Kuwait` where Kuwait leads (`Record what was found` on lime, with the place filled in). Their reasons are to be written once the proof has answered.
- Not seen: the first day (`Blank`), a reader without rights (tests hold it), a study of five places or more, advice that fails beside a comparison that comes.
- Weak: the taxes of a study are still a long list of rates under the drawing; a group of one subject carries its name twice (`Risks`).

**ExpansionSubjectScreen stands (31 December, night).** `expansion_answers.dart` draws the answers by the shape of the subject (`SubjectAnswers`): `AnswerField` as wide as the share that may be owned, the expected turnover against the limit of an audit, costs on one scale only where the server compares them (otherwise the parts or the range of each, on no common scale), the days of the way out, risks as blocks, taxes as rates. `SilentPlaces` are hatched under them. The page lays the lead, the lime piece of the places nobody looked into, and one panel of what each answer rests on.
- `besideEach` and `hueOfAnswer` in `expansion_board.dart` serve the board and this page. `OutcomeChip` had no user left and is gone.
- The form of a finding folds the form of company, the assumptions and the official text (`mayWait`); what is on file of them stands open.
- Meant to be gone by its name: the labels `What was found`, `Who says so`, `Read on` as rows (now one line each under the statement); `Record what was found` is `Record what was found about Dubai` where several places are missing. Reasons are to be written once the proof has answered.
- Look: `/legal/expansion/2?entity=1`, English TAP='Formation cost' ('Foreign ownership', 'Risks', 'Dissolution', 'Taxes'); in Arabic the import page opens by its statement and not by its name, which stands in the advice as well. On a tablet TAP='فوق الحدّ'.
- Not seen: a reader without rights and costs withheld (tests hold both), limits by form of company, a share under 45 % at usual letters, a rate for a unit that is no percent.

**AdvisersScreen and AdviserScreen stand (31 December, late).** `holds_along.dart` holds `HoldsAlong` and `Hold` over `HoldLane` of `kit/draw/law.dart`, the lanes of the web's drawing of the same name: whole, hatched, an outline, one stem for today; `leads` gives the first its days large, `group` heads another kind, `beneath` holds its acts, `isHere` marks the open one, `isWhole` draws every day (for the versions of a law on PackScreen).
- What waits for us is lime, an engagement that waits for approval sky beside it; it is lime itself where nobody waits for an answer and this reader decides. The start of an engagement stands at the foot of the black piece, the floating button is gone.
- Everybody ever invited stands under the step the account is on (confirmed, not confirmed, invited, blocked), a dot for each. The word of a step is the head of its rows and no row repeats it.
- An adviser: `_missingIn` names the first missing step; that piece grips into the lead, on lime where this reader takes it. `LinkOnce` asks before it is lost by the cross and the way back as well.
- The form of an engagement asks the days before the parts and folds what stays closed and copies, unless this reader may not open them: then it says so openly. Meant to be gone by its name: `Invitation` as a panel (its state heads the lime piece), `Engaged now` as a list of rows, `Account in use` and `Not confirmed` in each row.
- Words of the web come into both tables with a few lines of script; `legal.adviser.between.*`, `left`, `askFirst`, `theyOwe`, `days`, `assign.unless|more|over`, `closedRequests`, `moreReviews`, `scopeWas` lie there already for EngagementScreen.
- Look: `/legal/advisors?entity=1` (3: one that has not begun), all companies by TAP='Cedarline Medical Supplies Trading Company W.L.L.|All companies I may open'; `/legal/advisors/17` (signs), 20 and 16 (not confirmed, another colleague's), 21 and 19 (the link). The harness sends nothing, so a link was looked at with an invented one.
- Not seen: the first day, an account that is blocked, the lime of a confirmation this reader may give and of a missing licence, more than 25 engagements over several companies (tests hold the confirmation).

**EngagementScreen stands (31 December, last).** The days left lead over `Exchange` (`kit/draw/exchange.dart`, for the portal's first page too: the band of the engagement, over it what one side asked, under it the other). `_first` answers the request whose day comes first where it is read (same sheet and address as on RequestScreen, which keeps it); then `_cannotSign` on amber, `_owed` on sky. `TermsPanel(isLed:)` and `AssignedPart` are of the kit now; `EngagementStanding` speaks to the adviser alone; `ForClosing` (`advice_screens.dart`) serves the request and the engagement.
- Meant to be gone by its name: the floating button (its acts stand in the lime piece and under `What they were asked`), `Field` and `Days` as rows, the menu of three dots on what was assigned (the row opens), the piece `End the engagement` (folded at the foot). Reasons are to be written once the proof has answered.
- Look: `/legal/advisors/1/engagements/27`, `/26` (ended early), `/legal/advisors/3/engagements/29` (not begun).
- Not seen: a touch on a mark of the drawing, a request whose day is behind (coral), the amber piece of a missing confirmation (its test), a reader without rights.
- Weak: on one ended early the reason and the purpose stand under each other and look alike.
- Port 8538 is of `ms0`: for the web beside the app take another one (8787 was free).

**ReviewScreen and RequestScreen stand (31 December, night), PackScreen stood already (`ml2`).** `asked_pieces.dart` holds `AskedPiece` (what was asked, on black: how far its day is, its words, the lane from asking to that day), `SaidPiece` (what was said: teal, amber where something has to be answered first, lime where whoever asked closes it), `askedAndSaid` (which of the two leads: the answer once it is there; beside each other from 780) and `AnswerInSight` (a few answers with what each means, in a form). Both sides of the door read the same pieces.
- `under` of these pieces is a builder: words styled with the context of the page are black on black in the light.
- Look, as the adviser (`AS=adviser` at the draw is enough): `/legal/portal/reviews/4` (to answer), `5` (cannot be signed), `1` (amber), `2` (teal), `3` (taken back), each with `?entity=1`; `/legal/portal/requests?entity=1` with `TAP='Customs papers for the two sales abroad'` (closes it), `'The signed stock count of the end of the month'` (waits). As the owner: `/legal/advisors/1/engagements/27` with the same TAP, `/28` of adviser 2 (`'The signed lease, with its annexes'`, late).
- PackScreen: the other versions stand beside the one that is read on a tablet; the verdict of a trial has a line of its own (its name broke letter by letter at 360 with large letters).
- Meant to be gone by its name: the button at the foot of both pages (it stands in the lime piece), `The question`, `Your remarks`' panel names, `Waits for you` as a chip, the menu that held the three verdicts (all three are in sight). Reasons are to be written once the proof has answered.
- Not seen: a question still open as the owner sees it (its row on the engagement was not reached by TAP; the piece `_waits` with `Take the question back`), the sheet of a signature with its black piece, a report with its file, a record that changed since (tests hold these but for the first).

**PortalScreen and PortalPartScreen stand (31 December, last).** `portal_pieces.dart` holds `WantsAnswer` (lime; black as the second), `HouseLead`, `ClosedHouse`, `AskedRow`, `WishRow`, `leftUntil`; `portal_lists.dart` one shape for each list (`questionsAsked`, `wishesAsked`, `NoteTalk`, `LoggedDays`, `LogByDay`); `between_us.dart` the drawing the engagement and the portal share (`isOwn`). Orchid is the adviser, sky the business. `askedAndSaid(isUnderFirst:)` says which pieces stay in the first column of a tablet.
- `AssignedToYou` takes the open pages: a page given by its name stands once, with what it was given for.
- Look: `drawn.sh ml4 OUT.jpg '/legal/portal?entity=1,/legal/portal/reviews?entity=1' ar-light-390 AS=adviser` (also `requests`, `notes`, `papers`, `log`).
- Meant to be gone by its name: the house's name over each list, `Waits for your answer` and `Waits for you` (now `Wanted from you first`), the floating button, the sentence about each list (it stands on the start), field and days in the terms. Reasons are to be written once the proof has answered.
- Not seen: an engagement that is over (`ClosedHouse`), the first day, nothing waiting, several engagements, the sheets; tests hold them.

**PortalRoomScreen and PortalReportsScreen stand (31 December, the last two).** `portal_room_screen.dart`: the days until it closes on black, the amber folder with what cannot be prevented, and the papers standing in it as sheets (`FiledPaper` of `kit/draw/paper.dart`), white by day and by night; `To read it, open this room on the web` is said once on the folder where it holds for all. `given_report.dart`: `GivenLead`, `TakeAlong`, `GivenLine` and `GivenLines` (its dots, and what more than half of the lines agree on); `ReportsPanel(isGiven: true)` uses them, the centre's own page of reports is as it was.
- The house's name is back on the five lists of PortalPartScreen for whoever has several engagements (a pill like the one on the start; a test for both). The two loosened tests in `legal_portal_test.dart` hold the whole order again.
- AssignedToYou: what was given for one purpose stands together under it (`inHeaps`); a report given by name stands among what was assigned and opens its own address. The ask sheet folds whom and which closing.
- Look: the invented world gives no adviser a report. A copy `pd_ml4r` of `pd_ml4` has four of them for engagement 27 and a room whose copies may be taken: `XDB=pd_ml4r xserve.sh ml4 8537`, then `/legal/portal/reports?entity=1&report=dates` (`registers`, `requirements`, `evidence`), `AS=adviser`. `AS=lawyer` has three engagements: `/legal/portal?entity=2`, the pill leads to the one that ended early and the one that has not begun.
- Seen now: ClosedHouse in both states, nothing waiting, several engagements, the foot of the start, the three sheets, notes and papers on a tablet.
- Meant to be gone by its name: the heading `Documents` in a room (heard, not seen), `Actions` over a given report (its files are on lime). Reasons wait for the proof.
- Not seen: a paper that cannot be opened now, a room without papers, a report with no line, a file a worker still writes, one report alone (tests hold the last).
- Weak: the three formats take two lines on the lime at 390; on a tablet notes and papers are one wide column.

**The proof 52989050331 (the pages of the products) was read, not worked through:** three reasons are in `known/legal.ml4.json`; the rest of `left.py phone-legal-6dd3c635` stands. To be tried on the page, since no line of the source settles it: the choice `Open` over the reports and the recalls (`product_cases_screen.dart:31` has it), `It has no class under this scheme` and the dates of a class with what they send (`product_class_acts.dart`), the market with 32 pieces of an unknown unit in ProductMarketsScreen. The rows of ProductsScreen that `are` another product now are the order of the rows. `faults.md` is empty; `clothes.md` names a rule between rows on four pages.
The proof 53004202477 had not answered.

**Judged (31 December, night, `judge-ml4`): the thirteen pages of the products, the borders and the expansion pass**, with twelve of their parts. Mended on the way: `Gripping(beneath:)` and `gripped(beneath:)` lay what follows under the lower piece where the two stand beside each other on a tablet (used by ProductsScreen and ProductMarketsScreen); `SoldRestsOn` lies at the foot of the black piece; files and products are counted apart; the steps of a case leave out the running year; the form of a report folds who it was; a case is named in the window that moves it; a letter not yet prepared says that nothing is sent from here.
- Still weak: on a tablet ExpansionStudyScreen leaves a hole under its lime piece (its first group could go into `beneath:`).
- Without words of a maker: Exchange, Stays, LogTile, CostBudget, StatusWord, AdviceRemark, workforce/people/TermsPanel. AdviceRemark is judged.
- Not judged: AdvisersScreen, AdviserScreen, EngagementScreen, PackScreen, ReviewScreen, RequestScreen and the four of the portal.
