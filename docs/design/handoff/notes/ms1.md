# ms1: what we know, the rivals and looking outside (the app)

**Stands:** RivalsScreen, RivalScreen, RivalItemScreen (`rivals/rivals_screen.dart`, `rivals/rival_screens.dart`), CompareScreen of the rivals (`rivals/compare_screen.dart`), RivalChangesScreen, EffectScreen, RivalAnswerScreen (`rivals/ahead_screens.dart`). What they draw is in `rivals/rivals_drawn.dart` and `rivals/rivals_changed.dart`.

**Stands as well:** CompareScreen of several companies (`group/compare_screen.dart`; `compare_lead.dart`, `compare_regions.dart`, `compare_ahead.dart`, `compare_reports.dart`).

**Stands as well:** BrandsScreen, BrandScreen, OfferScreen (`know/registers_screens.dart`, what they draw in `know/brands_drawn.dart`).

**Stands as well:** AssetsScreen, AssetScreen (`know/registers_screens.dart`, drawn in `know/assets_drawn.dart`), SiteScreen of the sources and ReadPageScreen (`fetch/site_screens.dart`, drawn in `fetch/site_drawn.dart`).

**Stands as well:** KnowPage, KnowledgeScreen with its three parts, FactScreen, VersionScreen of the profile (`know/knowledge_screen.dart`, `know/fact_screen.dart`, `know/profile_parts.dart`, drawn in `know/known_drawn.dart`).

**Stands as well:** SourcesScreen of the strategy (`fetch/sources_screens.dart`), ExclusionsScreen (`look/finds_screens.dart`); drawn by `WebWays` and `Barred` in `parts/charts.dart`.

**Stands as well:** FindsScreen, FindScreen (`look/finds_screens.dart`, drawn in `look/finds_drawn.dart`; `FitField` and `VerdictMark` in `parts/charts.dart`).

**Stands as well:** ResearchScreen, ResearchRunScreen (`look/research_screens.dart`).

**Settled for what was found**
- What was said to a find is a `Verdict` (`saidTo`): a full teal ball yes, a sky ring waits, hatched no. Everywhere the same.
- The lead of the finds holds all that came so far (`_found`), whatever the list under it is narrowed to; a strength that is chosen lights its balls. The best that waits stands on lime there (`BestThatWaits`) and leads to its page.
- A place found several times is one row that opens (`FoundPlaces`); what speaks against all of a group is said once over it.
- `ScoreCard` can lead a page: `rank`, `grip`, `about`, `measure`, `foot`. Its inks come from the ground it stands on.
- What `CenterList` narrows by outside itself stands between the lead and the list (`kit.Choice` in a `Wrap`), so that an empty list keeps the way back.

**Settled for research**
- `RunPiles` (a pile of finds for each search) leads ResearchScreen, `WayOfRun` with `Beads` (searches, pages, finds) leads ResearchRunScreen; what both draw is in `look/research_drawn.dart`. The runs of the lead come from the first answer of the list, which is asked for once.
- A plan takes the place of the lead while it stands: the exact words on black, the beginning on lime, where each word is from once for all searches. The pictures cannot send, so the plan was looked at with an answer put into `_plan` by hand and taken out again.
- `stateNews(context, of, state, usual:)` in `look_words.dart` is the mark of a state for a row (`stateChips` for the pages of before). `figureText` of a row runs from left to right: words with a figure ("1 من 40") go into `figure: Text(...)`.
- A sentence with a count and a fixed word ("1 finds") stands in `WayOfRun` as on the web.

**Stands as well:** CoverageScreen, WatchlistsScreen, WatchlistScreen (`look/watch_screens.dart`, drawn in `look/watched_drawn.dart`; `Stood`, `StoodMark`, `SeenLane` in `parts/charts.dart`).

**Settled for what is followed**
- How a thing stands is a `Stood` with one mark everywhere: full teal on time, amber clock late, coral cross out of reach, amber bars held, hatched never seen, blue plus suggested, bare ring at rest. `worstFirst` is the order.
- `WatchedRow` with `days` has its lane (last visit, calm until the next was due, amber since); without them it rests and has none. `StandLines` counts and narrows on CoverageScreen, `StoodMarks` stand for a list.
- What nobody can open is asked again on CoverageScreen as well ("Look now", the address, right and conditions of WatchedScreen): the owner is to be told of it. Coral for whoever may only read.
- `ChangeRow` is a change: its step (`stepOf`) in sight, what it rests on and the way to the thing under it. `ChangeTile` of `look_words.dart` is left for WatchedScreen alone and goes with it.

**Stands as well:** WatchedScreen (`look/watch_screens.dart`, drawn in `look/watched_one.dart`; `SeenSteps` in `parts/charts.dart`).

**Settled for one followed thing**
- `CourseOf` takes the steps out of the history: only what is of the same matter, product, currency and place, and only where the page still says it. Where nothing moved, `SeenLane` stands under the value. A change whose step the lead draws has none in its row (`ChangeRow(tellsStep: false)`).
- `WhenWeLook` is lime only where something is wrong or suggested and this reader has a step here; otherwise it has the hue of the standing, amber where the list rests, and then it leads to the list.
- One product is one line with its price at the end; what stood before is said only where it was another.
- The best that waits on FindsScreen has one act, "Look at it and answer", and leads to the find; Confirm and Refuse stand on FindScreen alone (settled by the lead).

**Settled for the ways to the web and what is left out**
- The ways are one drawing (`WebWays`): those that cost nothing first, the ready ones run together into the pages and sites. The finger chooses one, the line over it opens its row below (`ReadsUnder` in `parts/reads_under.dart`, the same for the profile).
- What stops the web is said in this order: the server reads nothing, reading is on hold, a way is not ready. Lime only where this reader can act on it here, coral otherwise.
- A site has a `Door` like our places: ajar read, crossed where the last visit failed, half where it is paused or excluded.
- What the profile leaves out stands apart from what somebody left out with a reason; where nobody did, it leads.

**Settled for what is known of the company**
- A statement is a `Stone` in the hue of who says so (`wordOf`, `hueOfWord` in `parts/charts.dart`): teal the records, violet the company, sky seen outside, grey hatched concluded, amber hatched disputed or not known. An outline until somebody confirmed it.
- The parts of a profile and of a version are `Piles`; the finger names one, and the line under them leads to its words (`_Reads`).
- Where sources disagree each matter is a piece, the first on lime. What waits for a yes is the first on lime, as in the registers.
- Whether a statement is used in public searches stays in sight on its page (a test holds it).

**Settled for our places, the sites and their pages**
- A place is a `Door`: ajar where the last visit read it, crossed where nobody comes in. The first nobody can open is asked on lime with "Read it now", coral for whoever may only read.
- A visit is a stone: full where the page was read, coral where it failed, low and grey where nothing was asked (`cameOf`). What is changed only on the web stands on amber and says so; lime is for a step that can be taken here.
- What a page says stands large (price and stock, or its title) over `PageCourse`; the words of what is large lie behind a press, and stay in sight where something is doubted or translated.
- Everything painted stands in `parts/charts.dart`: a test holds it.

**Settled for what we know**
- Our role has one hue everywhere (`hueOfRole`), and what no document proves is an outline or a ring, never filled.
- What was only found is asked on lime by `FirstAsked` (`IsItSo` with both answers), gripping into the lead (`leading`); the list keeps its boxes for several at once. On its own record it leaves out the name.
- Facts, evidence and history of a record are `RestOfRecord`: three folds with their counts. A role nothing proves stands open under them, with what was said of it.
- `_Register(onFirst:)` hands the page the first answer of its list, and the lead is drawn from it: the list is asked for once.

**Settled for the pages about several companies**
- What companies in different currencies share is the measure: the profit of each hundred stands in `Vessel`s side by side, and no length holds two currencies. The company that is pressed is `_company` of the page and stands open in every part under it (`FoldRow` with a key that holds whether it is the chosen one).
- `GroupBody(saysWho: false)` with `InViewLine(desk)` under the piece that leads, in place of the box "In this view". The overview, the capital and the records (piece ms2) still have the box.
- A country has one hue at every company (`hueOfPart` by the order of first naming). Those a part has nothing of stand together with their reason once (`rowsWithout`).
- `FoldRow(isBeneathKept: false)`: the bar and the figure give way to what opens, where that says the same at length.

**Settled**
- A price of theirs beside ours is `PairLane`: our price is the line in the middle, cheaper than ours coral and before it, dearer teal and behind it, paler where nobody checked that the two are the same. `pairsOf` takes the pairs out of a comparison, the farthest under ours first; all of a page stand on one scale (`widestOf`).
- A change of a price is `PriceMoved` (null where no price moved); a sentence of the server as the name of a row is `sentenceRow`, in both languages.
- What waits for a yes in a list of matches is the first on lime (`MatchTile(isAsked: true)`).
- A record has no tabs: `FoldRow`s with how much lies in each, and `?tab=` opens the one it names.
- What a page asks besides its record goes through `AskedBeside` (`parts/asked_beside.dart`): its place is kept while it comes, says so with "again" where it failed, and is not there where it is closed.
- Two answers that wait to be settled are said on the closed line of "Who they are to us".

**Handed over:** the words of 52973775811, 52969433156 and 52975833770 are worked through; the reasons are in `docs/design/coverage/known/strategy.ms1.json`. 52985620181 runs, nobody has read its words yet: AssetsScreen, AssetScreen, SiteScreen of the sources, ReadPageScreen, KnowPage, KnowledgeScreen, FactScreen, VersionScreen of the profile. 52996545664 runs, nobody has read its words: SourcesScreen, ExclusionsScreen, FindsScreen, FindScreen, ResearchScreen, ResearchRunScreen, CoverageScreen, WatchlistsScreen, WatchlistScreen. Expect of the last three: the sentence under the name of the page, chips of a list, last success/next visit as facts, the tabs of Coverage, `ChangeTile` rows whose days are under a press.

**Not yet:** the words of the proofs that ran (52985620181, 52996545664, and the one of WatchedScreen) are to be worked through; no reasons are written for the pages in them. Expect of WatchedScreen: last seen as a fact (now in When we look), the box of changes where there are none (one line under the value), now and before that are the same, the facts of How it is followed and the searches under a press. The sheet of the reason (`askWhy`) does not name under its title what is refused; `FactsCard` and `ChangeHistory` stand as they were. The rows of what was seen (`_Sightings`) and of our answers (`_AnswerList`) are still `RowTile`; `EffectFigures` still swipes its cases (`CompareCards`).

**To look at:** `/strategy/watched/4` (a step), `/1` (suggested), `/6` (closed), `/7` (a search), `/8` (rests), `/9` (its list is paused), `/strategy/research`, `/strategy/research/runs/3`, `/strategy/sources`, `/strategy/exclusions` (also `AS=onlooker`), `/strategy/knowledge`, `?tab=waiting`, `?tab=waiting&state=conflicts`, `?tab=version`, `?fact=33` (waits), `?fact=1` (holds), `?version=2`; `/strategy/portfolio/compare?entities=1%2C2%2C3%2C4` (a comma ends a page for `drawn.sh`; `&span=own&from=2026-12-01&to=2027-01-31` is refused), `/strategy/competitors`, `/strategy/competitors/2`, `/strategy/competitors/1?tab=items&item=5` (a match nobody checked), `/strategy/comparisons?offer=offer:1`, `/strategy/changes?change=16`, `/strategy/changes?view=answers&response=2`.

**Judged on 31 December** (rivals, brands, places, one site, one page, several companies): the words stand in the register. Mended on the way: `LinkLine` in place of `AtStart` (gone), a price that never moved has no columns (`PriceLine`), what a price of theirs is drawn in is sky, the days of an answer are a `TimeLine`, `VisitsByDay` keeps the days between, the comparison is led to from `PricesBesideOurs` alone where it stands.
**Went back:** RivalChangesScreen for its second and third part (`OutlookList` says "to watch" in every row, `_AnswerList` is `RowTile`s of five lines; neither has a lead), EffectScreen for "What it may come to" (`EffectFigures`: label and value, and says the 33.5% of the piece above it again). Without words: CarriedLead, UnprovenRoles, CountryMarks, RoleLead, PriceLead, FactsCard, ChangeHistory, IsItSo, Chosen, EnteredOnTheWeb, AskedBeside, StageBar, ChangeList, OutlookList, the sheet `phone.case`.

**Judged on 31 December** (what we know, the ways to the web, what is left out, finds, research, what is followed; 14 screens with their parts): the words stand in the register. Mended: the note of a version is in its row again (`EntryRow(under:)` is drawn only where there is a figure; words of a row go into `about`), `breakableSite` in `widgets/primitives.dart` lets the name of a site break after a hyphen or a dot, a line of a statement goes on small (`amidLine`) and has no year of its own (`dayInList`). The test of "Look now" on CoverageScreen presses it, and holds it back for a reader and for a list that rests.
**Not judged:** PlannedWords, SentWords, SectionStatements, KnownFor (nobody of the judges saw them open). **Reasons still to be written** for KnowledgeScreen, FactScreen and VersionScreen (52985620181, `still.mjs strategy '^(KnowledgeScreen|FactScreen|strategy/know/VersionScreen)$' --phone`): the counts of a part ("5 بيانات." is "5"), the first matter that waits has a button instead of a row, "أقسام ما زالت فارغة" only where parts are empty (`profile_parts.dart`); of FactScreen the tour opened another statement (a proposed one), so the fields of "Correct" and "Allow it in public searches" are in the source and not in the pictures.

**Mended after the judge** (RivalChangesScreen, EffectScreen, and parts of the kit): `rivals/rivals_ahead.dart` holds `AheadLead` (what is expected first, else how many of which kind), `WatchFirst` (the first to watch, on lime with its act; without the right it stays a row) and `AnswerDue` (the answer looked at next). A forecast that leads was not seen in a picture: the invented world has only kinds to watch. `EffectFigures(isBeneathPrices:)` leaves out what `_NowBesideOurs` says; the figures of a case are seen with `SHOT_GIVE="/rival-changes/16/effect=$PWD/tools/screens/fixtures/strategy/rival-changes-one-effect.json"`, the sheet with `TAP='Work out another case'`.
**The kit:** `Gripping` lays its two pieces beside each other from 680 points of room on and gives both `null` for their corner (`isBeside: false` where the lower one holds a third); so every page that grips has two columns on a tablet. `WordLink` begins at the edge of the text over it (`Act.isAtEdge`): nobody shifts it by hand any more. `ScopeLine` puts what is chosen first. `EntryRow(under:)` without a figure stands under the name.
**Expect in the proof:** the kind in a row of what may follow is the head of its panel; its meaning is said once; of an answer who chose it and why stand on the first piece and on its own page; "Our offer", "Beside theirs now" and the basis stand on the piece of the two prices of EffectScreen; "Assumption" is said once over the cases; figures no case has are named with their reason alone; the names of the lists ("Changes", "What may follow") only on the page of one competitor.

**Two columns (31 December, evening):** `StrategyPage(hasSides: true)` gives a page the room of two columns, `Sides.led([lead, …rest])` lays its first piece at the reading side and all others beside it (a phone keeps the order; without a rest the lead has the whole width). Every page of this piece has it but CompareScreen (rivals) and CompareScreen of several companies; `KnowPage` has it by itself. `Gripping` inside a column grips again, so the lime piece is no longer half empty. ms0 and ms2: wrap what `regions` returns, or what a record returns, in `Sides.led` and set the flag. Seen at 1024 (both languages) and 780.
**Sentences on the bare ground:** what is changed on the web alone stands at the foot of `RestOfRecord(foot:)` and in the notes of a register (`_Register(notes:)`, under "What is counted"); `FactsCard` is gone, `ChangeHistory` is rows. `RowTile(isAtEdge: true)` begins at the edge of the piece it lies in.
**Expect in the proof:** "entered and changed on the web" and "no password is kept" under the press "What is counted" on BrandsScreen and AssetsScreen; the second title of the history of a record.
**Still to do:** the reasons of KnowledgeScreen, FactScreen, VersionScreen, CoverageScreen, WatchlistsScreen, WatchlistScreen, ResearchScreen, ResearchRunScreen, WatchedScreen (the list: `still.mjs strategy '^(…)$' --phone`); PlannedWords, SentWords, KnownFor, SectionStatements looked at opened, in both languages; in the list that waits each row says "from the company's own records …" again.
**Seen in both languages, for the judge:** a price that moved (`/strategy/competitors/2?tab=items&item=1` and `&item=2`), the sheet of another case (`/strategy/changes?change=16`, `TAP='Work out another case'`, with the `SHOT_GIVE` above).
**Handed over:** 53007448213, 25 pages in two columns; it stands over 52985620181, 52996545664 and 53005304489, whose pages are in it again.

**After the lead's six points (31 December, night):** drawn at 1024 and standing: the ten pages of point 1, AssetsScreen, WatchlistsScreen, CompareScreen of several companies (it has `hasSides` now); of other centres /legal/risks, /finance, /workforce/people and the stock (the law still has two sentences on the bare ground at /legal/risks; no page of the enterprise was drawn).
**The kit:** `ScopeLine` lays its picks into lines from `Sides.window` (780) on and is drawn sideways only on a phone. `EntryRow(under:)` draws no empty line. `HiddenByOpening` (every register that opens narrowed) stands on a `Tile`. The search for rows with `under:` and no figure found three that say something again they had lost: the purpose of an adviser (`advisers_screen.dart`), where a template belongs (`templates_screen.dart`), the day of a duty (`status_screen.dart`); none says a thing twice.
**Said once:** `usualOf` (`know_words.dart`) gives what more than half of several say. The statements that wait lie by their part of the profile, with what they rest on under its name (`FactList._byPart`); the statements of the profile are rows that open (`SectionStatements`), so `StatementTile` is used by its test alone.
**To look at:** a plan cannot be had in the pictures: put `fixtures/strategy/research-plan.json` (`data`) into `_plan` of `research_screens.dart` by hand, draw, take it out. `TAP='Words that were sent'` on /strategy/research, `TAP='What the profile is enough for'` and `TAP='Products and services|Sahbara Night Cream 50 ml'` on /strategy/knowledge.
**Expect in the proof:** "English and Kuwait" is "English, Kuwait"; "\"cosmetics\": Typed by a person." is a row of the word with its source under it; the hour of a search is the head over its rows; "Enough" once; "What it rests on" and "Change" of a statement under its row; the sentence and the act of ReadPageScreen at the foot of its facts; "Statements" of the list that waits have the part as head and no longer in the row.

**All pages of the piece looked at once more (31 December, late):** the rivals, the registers and their records, what is followed, the finds and the ways to the web, at 390 (both languages), most of them at 360 with 1.5 and at 1024.
**Changed:** BrandScreen: what proves the role (`_roles`) grips into the lead, amber while nothing proves any that is in force; one alone stands without its name, unless it is another than the lead says (brand 3: "Not said yet", and a distributor whose days are over). OfferScreen: `PaidFor` grips into `PriceLead`. BrandsScreen: `UnprovenRoles` says its sentence over the whole width. RivalScreen: the lists of the range and of the changes have no second name under the line they opened from.
**A day in a row** goes without the year that runs: `dayInRow` (`parts/words.dart`), `dayInRow` and `momentInRow` of `LookWords`, `inRow:` of `seenOf`, `seen`, `next`, `trouble`, `tried`; a lead keeps the year.
**Expect in the proof:** "Own label, everywhere" as a row of BrandScreen where the lead says both; the names "What they offer" and "Changes" once instead of twice on RivalScreen; days of rows without their year (none from 1 January on, for the invented days are of 2026).
**The first day of a house** (`first-day.sh ms1 PORT` makes the houses; `XDB=pd_second xserve.sh`, then `SHOT_TOKENS=…/tokens-first.json phone.sh ms1 PORT`): `CenterList(firstStep:)` makes of a register nothing was ever written in one black piece, its sentence large, what it will count, and the act; no filters over no rows. `isLed: true` leaves it out where another piece leads and says so. A page of another centre takes it by giving `firstStep` (null from it where it has no act). Never where a filter, the page or the opening leaves something out. Every register of this piece has it but the one on the page of a competitor.
**Settled at the end:** what the company does not know of itself (`GapsNote`) stands open over the competitors, a test holds it, and folded under the comparison; the notes of the comparison stand in its first piece; the empty parts of the profile are rows that carry their act.
**Reasons** are written for RivalChangesScreen, EffectScreen, ExclusionsScreen, CoverageScreen and CompareScreen of the rivals against what had come by 18:00. **Not read:** 53012391856, 53009829663 (not begun then) and 53007448213 (three parts on their way). KnowledgeScreen, VersionScreen and SourcesScreen name lines whose newer answers are in the first two.
**Whose it is:** `strategy/presence/SiteScreen` and `FindingList` belong to ms2 (its paper names the presence), `PickField` and `LinksBeside` to the law, `enterprise/links/MatchTile` to the connected companies.

**Judged once more (31 December, after the second mending):** RivalChangesScreen, EffectScreen, the sheet `phone.case` and the parts that had no judge, PlannedWords, SentWords, KnownFor and SectionStatements opened in both languages. Mended: the uses the profile is enough for are one line of names, "Add a statement" is a quiet button, versions, searches, changes and visited pages in a row go without the year that runs, a statement that ends with a stop does not get a second one ("Rests otherwise"), the test of the sources reads its day by `momentInList`.
**Back:** `StatementTile` is used by its own test alone; `WithTheRest` was not seen by the judge; in `known/strategy.ms1.json` three patterns take more than they explain: RivalsScreen `^"[\u0600-\u06FF() -]+"$` (any Arabic choice; name the countries), CompareScreen of the rivals and RivalsScreen `" is "` (any renamed press). The form of a statement on KnowledgeScreen has every field the proof names (they come with the part that is chosen, the later ones under "What can be added later"): the reason is still to be written.
**Not read:** 53014800369, 53012391856, 53009829663 had not begun at 18:14 UTC, 53007448213 was running. By the answers before them `still.mjs` names KnowledgeScreen 35, ResearchScreen 44, RivalScreen 23, SourcesScreen 22, VersionScreen 3, AssetScreen 2, one each on FactScreen, FindScreen, ResearchRunScreen, WatchedScreen, SiteScreen.

**The first day, judged in an empty house (31 December, 390 in both languages, 1024 light and dark):** a register before its first record has its one step on the lime (`ActBar(isStep: true)`), brands, products and addresses lead to the onboarding for whoever may write, a profile without a statement draws no piles, the watchlists say why nothing is listed as changed. `Sides` gives the whole width to what stands beside a lead that draws nothing (`_Beside`, for every page of the app in two columns). `StatementTile` is gone, its test asks the profile itself. `WithTheRest` on ExclusionsScreen stands on a piece of its own (seen with `SHOT_GIVE="/exclusions=FILE"` and a `meta.total` of 40). "To confirm" with nothing in it keeps its picks: that nothing waits is an answer there.
**Reasons:** those that took any renamed press or any Arabic choice name now what they explain. **Lines still open** (`still.mjs`, all 29 pages asked together, 19:00 UTC): KnowledgeScreen 40, ResearchScreen 34, RivalScreen 23, SourcesScreen 22, WatchlistScreen 15, AssetScreen 2, VersionScreen 2, one each on AssetsScreen, CoverageScreen, FactScreen, FindScreen, FindsScreen, ResearchRunScreen, WatchedScreen, SiteScreen, BrandsScreen.

**Mended a second time (31 December, 19:30 UTC):** a followed thing says in its row when it last changed (`WatchedRow`, everywhere it is drawn), and the watchlist says of what time it says that nothing changed ("the last 30 days"); the opened parts of a competitor no longer repeat the name of the line they opened from. **The kit:** `Sides.led` hands the key of a piece on to its place beside the lead, so a list is not begun again when a piece comes before it: that is why the finds were asked for twice on a tablet (a test in `kit_page_test` and one in `strategy_look_test`).
**Reasons** are written, each seen beside the release before, for RivalScreen, ResearchScreen, ResearchRunScreen, AssetScreen, AssetsScreen, CoverageScreen, SiteScreen and the six reasons of "Close a site" on SourcesScreen. The next words that were sent come by scrolling (page 2 seen with `DRAG`), not by a press.
**Not come to:** KnowledgeScreen (76 lines, 25 of them in sight: `N=300` before `still.mjs` prints them all), VersionScreen (21), SourcesScreen (the filters and the row of pages on a tablet), BrandsScreen ("Clear" on the tablet). `gone page` of FactScreen, WatchedScreen, WatchlistScreen, AssetScreen and VersionScreen waits for the new proof and gets no reason. `still.mjs` is asked for all pages of the piece together, or the row of the pages is named again.
