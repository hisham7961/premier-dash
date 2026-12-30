# dl4: products, borders and the advisers

**Stands:** `products`, `product`, `product-file`, `product-parties`, `product-reports`, `product-report`, `product-recalls`, `product-recall`, `cross-border`, `crossing-document`, `crossing-class`, `expansion`, `expansionStudy`. Everything else of the piece is in the shape of before.

**How it was thought.** What ended and what ends soon leads as `legal/products/EndsAlong`: a paper is its row, its bar along the days and
its link at once (coral before today, amber after). What is open against a product stands on coral, the products with a file among all of
them as dots on teal. Where nothing ends, the dots lead (first day: `XDB=pd_first`). The list names only the markets a product has a file in;
the markets looked at stand once under it by name.

**For the next pages.**
- `EndsAlong` takes `{ key, name, under, days, on, to }` and is made for `product` (`files[].next_expiry`, the name is the market) and
  `product-file` (`expiry`), so that a paper that runs out looks the same on all three.
- `product`: `SellsWhere` (a place a line, bar teal under a file in force, coral without) leads; `WaitsBeside` puts the most pressing beside it
  (no file: lime; open cases: coral; `EndsAlong`; stock: amber); what holds nothing is a line each in one quiet piece. A record of this
  piece shows the way back and no `ProductTabs`; code and category go into `whose`, the general sentence into `purpose`.
- `ProductMarketsCard` (on `/products/:id`) still draws `SoldWithoutAFile` and a table of its own; `<SellsWhere :product>` would take the place
  of both, and `SoldWithoutAFile` could then go. The page belongs to another piece, so it was left.
- `product-file`: `FileStanding` is the whole first window: the answer in a word, under it `MarketAsks` (a stretch for each thing asked: coral missing,
  hatched coral not on file, hatched orchid for a person, teal met). More than three missing things take a piece of their own under the lead.
  What stands against the answer (an import limit, a sale without a file) is a plate of its hue right under the word. `FileBeside`: a person's
  decision on lime, `EndsAlong` with the renewal asked for in its slot `act`, sales and stock on amber.
- `NotYetRecorded` (`parts: { key, name, says, acts }`) is the quiet piece of what holds nothing yet; `product` and `product-file` share it.
- `CaseWork` is a `Tile` with a line for each task now; the pages of a recall and a report take it as it is (`wide` in a `TileGrid`).
- `ProductTabs` has a slot for what narrows the list, in the same row.
- `product-parties`: certificates in force lead over `EndsAlong`; sites with none in force on lime; `SitesWhere` on sky.
- A window names what it was opened for (`about`, `note`) in every act of the file and of the makers.
- Look at it: `/legal/products?entity=1`, `/legal/products/39` (two markets), `/10` (sold in three without a file), `/files/1`.
- `allNote` in the words stays: the phone uses it.

**Recalls and reports of harm.**
- `CaseList` is the frame of both registers (row of the pages with open/all, states, pages of the list) and draws no table; the rows are its slot
  `{ rows, meta, isOpen, setSort }`. `RecallWays` is a register that is its own drawing, `HarmDays` stands over a table.
- `useCaseFollows(record, prepare)` holds duties, letters and the duty whose day comes first; `CaseNext` shows it on lime (else the next step, else how
  it ended), `CaseFollows` the rows, `lacks()` the lines for `NotYetRecorded`.
- `product-recall` also reads `GET /legal/products/:id/batches`, an address the page of a product reads already: what is on hand of its batches. What went
  out and what came back of a batch is held nowhere, and the page says so in the server's words. The invented world has no duty about a case.

**Supplies over a border.**
- `BorderGate` leads the list: a parcel for each document of the period at the border of the entity's country, hatched on the line where nobody settled its
  direction; a heap narrows the rows. `NextToDescribe` holds the first one nobody described on lime and opens the form from the list. `KindsDescribed` holds what
  has no paper. Without books and kinds the page is one state (`/legal/cross-border?entity=4`).
- `CrossingPage` serves both records. `SupplyWays` is all that is on record (full: a person, outline: the books, broken: unknown), `SupplyNext` the one
  step it waits for (describe, fill, check, ask the rules), the others stand quiet in the head. No tabs on a record. `AnswerBlock` takes `unnamed`
  where the piece is called after its question; answers and up to three duties share one row.
- Look at it: `/legal/cross-border/documents/1025?entity=1` (settled), `/1102` (nobody described it), `/1029` (an end is missing), `/classes/6` (no paper).

**Expansion.** `StudyPlaces` draws the list (a place keeps its column over all studies up to six places, then they wrap), `PlaceWanted` the place most
studies wait for. On a study `PlacesBoard` leads: a press on an answer calls `show(subject)` of `ComparisonTable`, a press on a gap opens `FindingForm` with place and
subject. `FirstToFind` is the first remark the server gives. Costs have no scale: their conditions differ. Look at `/legal/expansion/2?entity=1`, `/1` (an older version),
`/4` as `reader`. `StudyForm` keeps its fields in one run; folding the optional ones wants a folded part in `ActForm`.

**Next: the advisers** (`advisors`, `advisor`, `engagements`, `engagement`, `pack`) and the portal. Not read yet.

**Handed over:** RUN 52749495524 holds `expansion`, `expansionStudy`, its words are not read. RUN 52747019326 holds `cross-border`, `crossing-class`, `crossing-document` (52746567722 holds the same with a way that did not load: not to be read). RUN 52742405369 holds
`product-recalls`, `product-recall`, `product-reports` and `product-report`: fetched as `legal-639df078`, its words are not worked through. Look first at the fields
gone from the form of a report (batch, who was harmed, name, contact), at the letter to an authority and the correction that were not sent any more. Those of
52737398057 (`product-file`, `product-parties`, `product`), 52733210950 (`product`) and 52731719640 (`products`) are worked through; the reasons stand in
`coverage/known/legal.dl4.json`.

## The advisers and one law (part 7 of 9)

Stand: advisors, engagements, engagement, advisor, pack. Look at `/legal/advisors`, `/legal/advisors/engagements?entity=1` (and 2, 3, 4), `/legal/advisors/1/engagements/27`, `/legal/advisors/2/engagements/30` (cannot sign yet), `/legal/advisors/17` (confirmed), 16, 19, 20, 21 (each lacks another step), `/legal/rules/packs/64` (a version in hand, one case wrong), 9 (one replaced another), 147 (invented), 48 (nothing written).

Settled:
- What holds between two days is a row of `advisors/HoldsAlong`: whole, hatched, outline, one stem for today. `group` heads rows of another kind, `hue` tells them apart, `isOpen` marks the one the page has open. The versions of a law use it through `law/VersionsAlong`.
- Whether something is open to somebody is `marks/HeldMark`: whole, hatched, ring. The matrix `MayBeGiven` and `EngagementScope` share it.
- A record that waits says the one step that is missing on lime beside its lead; for whoever may not take it, the same piece is graphite and says whose it is (`law/NextStep`).
- Every dialog that takes something back or away names it in `about` and `note`.
- AssignedRows, EngagementScope, RequestRows, ReviewRows, NotesPart and ActivityList have no ground of their own any more: they lie on a Tile. The portal pages still show some of them on bare ground; whoever makes the portal gives them a Tile.

Not worked through: the words of 52749495524 (expansionStudy: the advice under Kuwait and Dubai, two rows of what the rules cover, the cost and its amount in the form of what was found) and 52747019326 (crossing-class, crossing-document). Those of 52742405369 are answered: one line was lost (nobody wrote what happened) and is back.

## The portal (part 8 of 9)

Stand: portal, portal.room, portal.papers, portal.requests, portal.reports. Look as `adviser` (`--as=adviser`) and as `lawyer` (`?entity=2` cannot sign, `=1` ended, `=3` not begun).

- `PortalFrame`: the choice of the engagement, or the name of the one house, stands in the bar; `form` is the shape while it comes; an engagement that does not stand shows its days (`HoldsAlong`).
- `portal/WantsAnswer` (lime) and `HouseLead` (ink, `BetweenUs own`) are the start; `AskedAnswered` a question facing its answer; `PaperSheets` papers as sheets.
- `raising()` takes a locale that may be a ref where a template calls it. `AssignedRows` has `says-usual`.
- Seen only as a click that was still loading: a paper of a room while it is read. A report drawn up by an adviser (`report:` pages) is in no invented engagement: it was looked at with a row added to `adviser_assignments` and taken out again.

## The portal, its questions, notes and log (part 9 of 9)

Stand: portal.review, portal.reviews, portal.notes, portal.log. With them every page of the piece stands. Look as `adviser` at `/legal/portal/reviews?entity=1`, `/legal/portal/reviews/4?entity=1` (to answer), `5` (a signature that cannot be given), `1` (amber), `2` (teal), `3` (taken back), `/legal/portal/notes?entity=1`, `/legal/portal/log?entity=1`; as `lawyer` with `?entity=2` for the empty ones.

- `portal/Facing` is the frame of a thing asked and what came back; `AskedAnswered` (requests) and `AnswersGiven` (questions) stand in it. `portal/verdicts.js` holds the hue of a verdict and the lines that stand behind it.
- `portal/AskedDays`: a square a day from the asking to the day it is wanted by. It writes with the ink of a block and needs no hue on one.
- `advisors/NoteForm` and `advisors/NoteTalk` were one part; `NotesPart` of an engagement holds both. Orchid is the adviser, sky the business, on every page of the two.
- The log is sorted by day and side from the lines of the page that is open; the adviser is known in it by name, for the log gives no number of a person.
- `StandingLead`, `HoldingBar` and `RatesTable` were used by nothing and are gone.
- `tools/shift.mjs` opens every page as the owner: for the portal its token has to be the adviser's.

## The proofs read (after part 9)

- RUN 52774051535 (portal.review, reviews, notes, log), 52763604379 (the rest of the portal), 52757962976 (the advisers and `pack`), 52749495524 (expansion) and 52747019326 (borders) are worked through: every line has its reason in `coverage/known/legal.dl4.json`, each window that was said to be gone was opened by hand and is whole.
- Mended on the way: days of the log share a press as wide as a finger; a press on the board of a study leads to that very answer and lights it; the names of places have a ground of their own colour; two ways over each other in `HoldsAlong` stand apart; no ruled lines in the lists of the piece; `Story within` lays no ground inside a piece; `PageComing words` draws lines and no columns where the lead is words (the whole portal).
- `renamed` in a file of reasons holds for every page: what one page calls otherwise is a reason of that page. `reason.mjs … renamed` writes into the wrong list where the file holds `"renamed": []` on one line, so that key is gone from ours.
- `product-report`: the line of what nobody wrote down holds all five again; run 52742405369 is older than that, so `still.mjs` goes on naming it until the page is proven anew.
- RUN 52784064883 holds the four pages of the portal with the log, and expansion, expansionStudy, advisors, engagement, engagements as they were mended.

## Judged: products, borders, expansion

The thirteen pages and what is seen only in them have their judge. Mended with it: `FindingRows` gives the name the whole width where no row has a sentence;
`PlaceWanted` draws its place hatched as the lead does; `SitesWhere` measures the countries; `rows` of `LeadArea` keep a window with one or two cases low;
the act that records a party stands over the parties and no longer in the head; a house where nothing ends and nothing is open has one piece (`isStill` of
`products`); `SeeToFirst` holds its room while it comes. A fact that joins a name and a day takes `sentence`, or it runs the wrong way in Arabic.

## Judged: advisers, packs and the portal

The fourteen pages and their parts have their judge. Mended with it: an engagement that waits for approval comes first on a phone; `BetweenUs` and `HoldsAlong` keep
names and months clear of today (`brief`: a short column of names); `Facing` and `AskedAnswered` take `leads` (the reply is a whole block) and `named` (the piece
already says the state, so the days left lead); `NotesPart` sets field and talk beside each other across the page; `PackChanges` stands in columns; `NextStep`
speaks larger where it has room. "Waiting for the business" is not said again on portal.requests in a piece of that name.
`LinkOnce` was looked at with an invented answer, and a PDF inside a room only as far as the sentence of a browser that shows none.

## Mended after the judging: the bar, and what moves while a page opens

- `tools/shift.mjs` and `fills.mjs` open a page served by `dev.sh` without its style sheet: its policy refuses the sheet of the source server (`main` then stands at x = 8). They need
  `bypassCSP: true` in `newContext`, as `snap.mjs` has. What was told of the bar by them was half true: the explanation line at the foot never shows before the page does, the rest was so and is mended.
- What a page puts into the bar stands between its name and what is the same on every page (search, assistant, notices, person): these do not move any more. The line under the name stands at its foot from the first moment.
- `LegalPage` shows the choices of the bar while the list of the companies is on its way (`EntityPicker coming`), and `CenterFrame` holds the place while it looks for the company an address names. On a phone nothing moves down a row.
- What is left of 0.026 at 390 on a record with a long name comes from its second line over "demo data"; a house of its own has no such line.
- `PaperSheets fills`: no taller than 340, and one or two of them carry their name as a title page does. The house of a portal page stands on a phone in the row of the pages.
- `portal.reviews`, `portal.review`, `portal.notes`, `portal.log` at 390 were seen failed, forbidden and offline; every press of the log was tried with a finger.
- The key in the hint of two rules that are one duty stays: the server takes only that shape, and the hint says which.

## Looked at once more: files, parties, reports, recalls, borders, expansion, advisers, start of the portal

- On a phone what can be done on a page stands at the end of the row of what it is asked for, where that holds one choice at most and both have room (`composables/useRoomInRow`); else it stays where the
  page has it. `/legal/products/reports?entity=1` and `/legal/advisors` begin 52px higher; two choices (`engagements`) stay as they were. `rights.mjs` reads at 1440 alone and needs no `#row-acts` yet.
- `expansionStudy`: how the question changed lies flat under what the rules cover, from left to right in both languages; on a phone it hangs as before.
- Looked at and left as they are: the colours told of `crossing-document` (`marks.mjs` names none), the five things nobody wrote down on a report, the facts that join a name and a day (all are sentences).

## Closed: the proofs worked through, the head of a record on a phone

- Every proof up to 52814389350 is worked through: each line has its reason in `coverage/known/legal.dl4.json`, and each window named as gone was opened by hand and is whole.
- `PaperSheets fills` is as high as its piece, up to 340, and never lower than what it holds: three papers of a room lay under the next piece at 390 and 834. A page whose piece is as high as its papers sets `block-size: auto`.
- `LegalTrail` (every record of the law, strategy, workforce, enterprise, groups): on a phone whose record it is goes on in a second line beside the way back; `PageHeader` lets a few words
  of a record share that row. A record begins 27 to 54px higher. The field and the house of a portal page stand in one line, as on an engagement (`whose` of `PortalFrame`).
- `CaseNext` writes the second state small in English ("Being assessed or closed").
- `portal.review` was seen signed, vouched for, moved, answered outside and sent (answers put in by hand), `portal.reviews`, `notes`, `log`, `requests` empty and coming at 390.
- RUN 52826882616 holds portal.room, portal.review, product, product-report, product-recall, engagement, advisor and pack as they stand now; its words are not read.
- Left as they are: `before you open a document` stands over the days of a room on a phone, for it is read first; the menu "Your engagement" of an adviser leads to the other pages he may read.

## Judged once more

- Every line of the piece that was asked for again has a judge who saw it as it stands. RUN 52826882616 is worked through: each line looked at by hand, none lost, no fault. RUN 52832684967 holds portal.reports, portal.log, product-recalls, crossing-document, crossing-class and engagement as they were mended; its words are not read.
- `LoggedDays`: a page of the log that holds one day lays its lines along the day. `PortalReportsPage`: a report shows the days it may be read on (`AskedDays` in the slot `days` of `PaperSheets`).
- `useRoomInRow` measures up to the next whole pixel, so a company beside an act keeps its last letters. A document of a border says its house in the bar alone.
- `EngagementPage` gives field and house to `whose`: its acts stand in the bar, and on a phone the row of its own is gone. `RowList` and `WorkOn`: an act without a ground begins where the words over it begin.
- `part:legal/LegalTrail` has the words of its maker beside its judge. What it still lacks (`whole`, `works`) comes from proofs of the pages it stands on in other pieces.

## Judged for the last time

- RUN 52832684967 is read: nothing gone without a reason, no fault. Every reason written since the last judging was held against the pages; the windows of a report, a recall and a document were opened again and are whole.
- `LegalTrail`: on a phone whose record it is takes no more than its words where it stands in a row of its own (a product opened from the calendar, an employee opened from the results).
- `still.mjs` names one line of `product-report` from a run that is older than its mending; the line stands on the page.
