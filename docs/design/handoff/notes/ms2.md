# ms2: markets and presence (the app)

**Stands:** MarketsScreen (`markets/markets_screens.dart`, drawn in `markets/markets_drawn.dart`).

**Settled for the markets**
- What is known of a market is a run of `Beads(size: 14)` (`parts/charts.dart`): a full sky dot for a thing written down, an amber ring for a gap. Past 18 marks one dot stands for several in every lane, and the key says so.
- `aboutMarket` says of a market what is not usual (no "country"), its region and what the profile leaves out; `knownOf` says how much is known in words. Follow and Set aside are `followMarket` and `setMarketAside`, the same wherever they stand.
- `MarketListsPage` (the frame of the markets, the comparison, the gaps and the partners) has two columns from 780 and says a failure of the choices once for the page. Its pages lead with `CenterList(leads:)`, `leading(...)` and `Sides.led`. ExpansionScreen, GapsScreen and PartnersScreen still draw in it as before.

**Stands as well:** MarketScreen with its frame MarketRecordPage (`markets/markets_screens.dart`, drawn in `markets/market_drawn.dart`).

**Settled for one market**
- Three numbers or more lead (`numbersLead`), the one two sources disagree on first, then the size of the market (`firstMeasure`); with fewer, what has to hold leads and the numbers grip into it. `MarketNext` is the step: follow, know better, or take up again; lime only where this reader has a step and the market was not set aside.
- The years of the first number are asked for with the record (`years` in the answer of `load`), so that nothing moves; where that answer fails its own place asks again.
- What lies in the foot of a lead beside the grip goes through `AboveGrip(grip, child: …)` (`foot:` of `ToHold` and `NumbersRead`); a sentence outside it is cut.

**Stands as well:** ExpansionScreen (`markets/expansion_screens.dart`, drawn in `markets/expansion_drawn.dart`).

**Settled for the comparison and the papers**
- `PartFields` (`parts/charts.dart`): what a score counts, unrolled; a part keeps its place and its hue (`hueOfPart`) in every row and in the rose of `ScoreCard`. `CashDip`: the money of a plan from nought to its lowest, a stroke at what is left.
- `EntryRows` (`entry_parts.dart`) holds papers under each other in one piece, on one scale for each currency (`reachOf`), and says once in its foot what all of them lack; the page of a market has it too (`isWithin`).
- `FrontOne` is lime where the reader may write a number down (`mayJudge`) and leads to the market; the act itself stays there.
- `knownOf` says of a suggestion that no gap was found as well (asked by the lead); the test holds it for Qatar again.

**Stands as well:** EntryScreen (`expansion_screens.dart`, drawn in `entry_drawn.dart`) and GapsScreen (`gaps_screens.dart`, drawn in `gaps_drawn.dart`).

**Settled for a paper and for the gaps**
- A paper leads with its lowest cash (`EntryLead`); `EntryStep` is lime only where this reader can make it ready or give out an open point. `EntryHolds` lays the sentences "Not settled yet" beside the open points of the plan by their order, only where there is one for each; else the points keep their act under "What it takes".
- `PlanLanes`: the lines of a plan on one scale for each currency. `ProjectCash(isWithin:)`, `ProjectFigures(title:, about:)`, `Balance(atRest:)` and `ForecastChart(atRest:)` are new.
- A gap has one mark everywhere: amber ring suggested, full teal confirmed, petrol set aside (`GapLanes`). `GapsOfKind` says once what all gaps of a kind share. `FirstGap` leads to the page of the gap and judges nothing there.

**Stands as well:** GapScreen (`gaps_screens.dart`, drawn in `gaps_drawn.dart`).

**Settled for one gap**
- `GapLead` holds the name, both sides at one size (`GapSide`) and `PlaceOverDays` (`parts/charts.dart`): the mark of the gap (`markOfGap`) stretched over the days it was seen, hatched to today where nobody has seen it for more than a day. `GapWord` is the answer, lime only while the gap waits and this reader may judge.
- What a gap rests on stands in "About this gap" where nothing is kept, so that no sentence lies on the bare ground.

**Stands as well:** PartnersScreen and PartnerScreen (`partners_screens.dart`, drawn in `partners_drawn.dart`).

**Settled for the partners**
- `WayThreads` (`parts/charts.dart`): the roles from the maker to the buyer as stops, a thread for each country, a bead for whoever could take the stop, an open ring where nobody does. Teal confirmed, a ring suggested, amber also a competitor (`markOfPartner`). Those put aside hang nowhere and stand in a piece of their own below.
- `FirstPartner` leads to the page of the partner and decides nothing there. `PartnerNext` is the step: the word on a suggestion, else the next open point (the same sheet as its row), else why it was put aside.
- A point is answered by pressing its row. The figure `n of 100` goes into `EntryRow(figureText:)` without `named(…)`, or Arabic turns it round.
- For the reasons: "Not known" of a point nobody looked into gave way to its ring (named in the lead); "Takes a paper …" is said once over the five it holds for; "Too little known" and "Known: 30%" stand once over their group; the papers are folded; what nobody wrote down is one line "Not known: …"; the sentence under the name of the page is in the lead.
- `/strategy/partners/23` has answers, a contact and a risk, `/24` waits for a word, `/26` was put aside, `/2` is a competitor too.

`/strategy/gaps?gap=43` waits with everything known, `/67` is confirmed, `/69` was set aside with a reason, `/1` was seen until yesterday and has nothing kept.

`/strategy/markets/3` is Oman (most is known), `/1` has one number, `/4` is only suggested, `/22` was set aside. Years are seen with `SHOT_GIVE=markets/3/series=tools/screens/fixtures/strategy/markets-one-series.json` (whole path).

**Stands as well:** PresenceScreen (`presence/site_screens.dart`, drawn in `presence/presence_drawn.dart`) and `FindingList` (`presence/finding_pieces.dart`), which SiteScreen shows too.

**Settled for the presence**
- `VisitLights` says how often a site answered and not when: the address of the home knows no days. `SitesFound` holds four sites; those after them say how they answered in "Our sites".
- `MendFirst(reader, answer:, site:)` is the gravest open finding; it leads to the page of the finding and decides nothing. Lime only with `mayJudge`. It reads `presence/findings` with `state=open` as the web's page does, together with the page (`gravest` in the answer of `load`), and takes `site:` for SiteScreen.
- The list of findings has severity once at the head of each kind; the days stand there too where all rows of the kind share them. A figure in the Arabic name of a row goes through `isolateFiguresInProse`.
- Not looked at yet: the page with no site and no channel, one with channels alone, more than four sites, a failed answer of the findings, a reader without `mayJudge`, English in the light.

**Stands as well:** SiteScreen (`presence/site_screens.dart`, drawn in `presence/site_drawn.dart`).

**Settled for one site**
- `SiteLead` holds the share of answered visits over `VisitDays` (a stone for each visit on its day, the finger reads one); `MendFirst(site:)` grips into it and comes with the record (`gravest`). Three parts are pressed under the pair: findings, pages (with `SiteSpeed` at their head), competitors. `?tab=answers` opens on the lead, for it is the lead now; `?tab=pages|beside` scrolls to its part. `SiteKnown` is the last piece, for it is asked once in a while.
- `SiteBeside`: ours is the bar, each competitor a stroke on it and a line by name; what nobody is known for is one sentence (`phone.ofNobody`). `/strategy/presence/1` answers always, `/5` never did and has four failures, and was never read through.
- Not looked at: a site never visited (the state in words leads), a failed answer of the findings, no confirmed competitor, a reader who may not judge (an `AS=onlooker` at the draw alone still drew the lime: readers are given where `phone.sh` starts), a measure with unlike values on the drawing (the invented world knows one measure only; the test holds its words).

**For the reasons of SiteScreen** (no walk was read yet): the tab "How it answers" became the lead and "What is known of it"; the tabs are called Findings, Pages and Competitors; the sentence under the name of the site is in the sheet of all pages; "Opened" as the usual state is not said, any other is, with its reason; "Time" gave way to the figure at the end of the row; the address of a page and all it lacks open under it, and what most lack is said once at the foot; a page without a title goes by its path; "Not known" of ten measures became one sentence; the facts of the measuring are behind "How it was measured"; "Visits" opens to what was counted and the days one by one; the switch between the cards of the competitors is gone, all of them stand under each measure.

RUN 53056694017 holds the nine pages of the markets and the partners; the lead read it, the open lines are in `/tmp/premier-v4/tmp/shots/ms2/first.txt`. **Next:** ChannelsScreen, ChannelScreen, BrandScoreScreen, ReputationScreen.

**For the reasons of PresenceScreen** (no walk was read yet): the sentence under the name of the page is in the sheet of all pages; "Answered", "Open findings", "Last read through" and "Certificate until" as labels gave way to the lights with "100%, of 4 visits", "7 open findings, high" and one line each in "Our sites"; the severity chip of a finding became the head of its kind; the subtitle of the list is behind "What is counted"; "Last look" stands once over the channels where it is the same for all.

**For the reasons of MarketScreen** (no walk was read yet): "Number to show" gave way to pressing a number; "There is no number to show yet" is not said where no years came; "Write something down" stands on the piece of the next step, or under the numbers while a market waits for its answer; the facts of an offer and "Look into the warehouse" open under its row; "Why it is on the list" and the facts of the market are in "About this market"; "Markets within it" is a fold; what is open for several offers stands once under them.

**How to look:** `xserve.sh ms2 PORT`, `phone.sh ms2 PORT`. The first day: `XDB=pd_second` with `SHOT_TOKENS=/tmp/premier-v4/tmp/design/tokens-first.json` at the start of `phone.sh` (in `pd_first` the page does not open). Words: `lib/l10n/strategy/markets.dart` is kept by hand; the keys of the web are taken from `resources/js/i18n/strategy/markets.{en,ar}.js`, those of the phone alone begin with `phone.`.

**For the reasons of MarketsScreen** (no walk was read yet): the headings "No region on record" and "Segments and online markets" gave way to the standing of the market, and the region stands under its name; "Country" is said only on the suggestion that leads; "Entries: n, Gaps: n" became "n entries, n gaps", and a nought of gaps is not said; the sentence under the name of the page is in the sheet of all pages (`purposes.dart`).

**For the reasons of ExpansionScreen**: `both.sh` was walked on 31 December and nothing was lost; three reasons are in `known/strategy.ms2.json`. The sentence under the name of the page is in the sheet of all pages; "Too little known" and "Known: 0%" of a market nothing is known of gave way to the line "Nothing that counts is known yet of:", which opens; "All markets" stands at the foot; the note on the order is behind "How the order is made"; the cards of the numbers became rows by measure, and "Not known" of a cell became "Not known: …" under its measure.

**For the reasons of EntryScreen** (no walk was read yet): the heading "Money month by month" with "Cash that has come together, as planned" and its sentence gave way to the lead (lowest cash and month, left at the end); open points and "Give out as a task" stand in the step, folded past four; "What it takes" joins points that stand alike for the same reason; activity, offers, note and the versions are in "About this paper", the versions folded. `/strategy/expansion/1` has a law not known in full, `/2` ten open points, `/3` was set aside, `?version=1` is an earlier one.

**For the reasons of GapsScreen**: the sentence under the name is in the lead; "n results" became "n gaps"; what is asked for and what speaks against it stand once under the kind where all gaps of it say the same.

**For the reasons of GapScreen**: "Decided by" and "Reason" gave way to the name with its day and the quoted reason under the state of the gap; "Found through" stands in the foot of the lead; the days have no year in the lead and are whole under "Seen".

**The walks of `both.sh` on 31 December, 23:20** (the reasons are in `known/strategy.ms2.json`; `what` there is the line without "gone word:"): GapScreen lost nothing; GapsScreen and EntryScreen have their reasons. MarketScreen was walked on two different markets, so its list says nothing yet (Bahrain holds its number and its paper, seen on `/strategy/markets/1`). MarketsScreen has its list still to be worked through: the numbers of what is known and of gaps under new words, "Country", the headings of the regions, and the fields of the filters, all of which stand behind the sign before the pills.

**Stands as well:** ChannelsScreen and ChannelScreen (`presence/channel_screens.dart`, drawn in `presence/channels_drawn.dart`).

**Settled for the channels**
- `WeekRun` is lit for as many weeks as had a post and does not say which. `ChannelShut` is a channel nothing could be read of, on both pages; `LastPost` holds Look now. Both are lime only with `mayManage`.
- The parts of a channel are Posts (with reactions), Competitors, Our statistics (with comments and the tables). `?tab=rhythm` opens on the lead, `?tab=voices` on Our statistics. Posts are asked for when the page opens, as the web does.
- `OursAmongTheirs` (`presence/site_drawn.dart`) is the line of a measure with competitors. `/strategy/channels?channel=3` speaks, `=4` is not there and has statistics and comments.

**For the reasons of ChannelsScreen and ChannelScreen** (no walk was read): the sentence under the name is in the sheet of all pages; "Opened" as the usual state is not said; "Counted over" stands once where all agree; a post without words is named by its day; "(from your table)" stands in the fold and once at the foot; origin and problems of a table open under its row.

**Stands as well:** BrandScoreScreen (`presence/score_screen.dart`, drawn in `presence/score_drawn.dart`).

**Settled for the brand score**
- `ScoreLead`: the score beside the rose of its parts, a petal is read with the finger. Where nothing is known of any part the last score leads over the days of its line, and the finger puts a day in its place (`ScoreNow.isLedByDays`); the choice of 30, 90 and 365 days stands where the days are drawn.
- `HoldsItBack` is what stops visitors (lime only with `mayJudge`, leads to the presence), else the part that stands lowest (never lime, leads to where it was read). It decides nothing.
- `ScoreParts`: a known part has the hue of its petal, its figure, its basis, its weight and its places; unknown ones stand together under the reason they share, a hatched lane as long as each weighs. The days are asked for again with `beside:`, so the page stays while they come.
- A score with known parts: `SHOT_GIVE=/presence/score=FILE` with `tools/screens/fixtures/strategy/presence-score.json` at the start of `phone.sh`; the invented world itself has none now.
- Not looked at: no score and no day at all, one brand alone, a reader who may only read, a failed answer, the petal held by a finger in a picture.

**For the reasons of BrandScoreScreen** (no walk was read): "Value" and "Weight" as labels gave way to the figure of the part and "Weight 20%"; "Not known" of each part stands once over all of them; the sentence of the page is under "What it is made of"; "The last score worked out: …" became the figure with "The last score worked out, of 100, on …"; the days beyond four are behind "Show all".

**Stands as well:** ReputationScreen (`presence/reputation_screens.dart`, drawn in `presence/mentions_drawn.dart`).

**Settled for the reputation**
- `SpokenOfUs` leads: the months as balls (`FoundMonths`, one post past eight in a month), amber with something to ask, sky a page that only names us. The server counts there every page with something to ask, answered or not, so "Nothing waits to be looked into." leads where the whole list holds none that is open; of a narrowed list this is not said.
- `LookFirst` is the first open page with something to ask; it leads to its page and decides nothing. Lime, with its press, only with `mayJudge`. Name a page stands at the foot of the lead (`mayManage`).
- `CenterList(leadsOverNone: true)` is new: what leads is of all there is, so it stands over a list narrowed to nothing too. A page that does not ask for it is as before.
- `MentionsByStanding` groups by what there is to ask, then dealt with and set aside; the parts all rows of a piece share stand once at its head.
- Several that wait: `SHOT_GIVE=/presence/mentions=…/fixtures/strategy/presence-mentions.json` at the start of `phone.sh`. For another reader give `SHOT_TOKENS` a file in which `owner` is that reader.

**For the reasons of ReputationScreen**: the heading "Pages that name us" gave way to the lead and the count "n pages"; the sentence under the name of the page and the note on the months are behind "What is counted"; "Asks 8.400 KWD" became the figure at the end of the row over "Price there"; the day has no year while it is this one; the months are no fold, and a month is read with the finger.

**Judged on 1 January** (`judge-ms2`): all 16 pages and their parts stand but for two lines. Open: `ChannelBeside` was only seen without a competitor (a channel with confirmed competitors on its network has to be drawn once). The lines of the papers sheet, `PaperField`, the filters of the comparison and `NarrowedAnswer` want words from their maker.
- Not looked at by the judge: the first day of a house, a reader who may not judge, a failed answer.
- Proof 53067748831 (presence) was read: no faults, no clothes; what is open of ChannelScreen is another channel (3 instead of 4), as MarketScreen and PartnerScreen were walked on other records in 53056694017. Those three want `both.sh` or a walk on the same record before a reason is written.
- The server says "better than the middle" where all stand at 100%: `SiteState.php` maps `intval(...)` over texts with their keys, and the key becomes the base of the number. PHP is not touched here; the lead was told.

**Mended on 1 January** (after `judge-ms2`)
- `ChannelBeside` is drawn anew: each measure has a lane for every channel by its name, ours in teal, topics as bands in one hue each; who was never read through is named once under them. To see it: give `/presence/channels/3` a file in which `beside_peers` holds somebody (`presence-channels-one.json` has one).
- What leads on in `MendFirst`, `ChannelShut` and `HoldsItBack` is on the signal only for a reader who may take the step; seen as `onlooker` over the 16 pages.
- `amountSaid(isWorkedOut: true)`: an amount converted at a rate takes the places of its currency, unless nothing would be left of it; one that was written down keeps its own. The web (`amountOf` in `lib/strategy/know.js`, used by `RawBeside.vue`) still writes all places.
- `leading(beneath:)` and `Gripping(beneath:)` put what follows under whichever of the two columns ends higher: ExpansionScreen and PartnersScreen.
- `WayThreads` keeps room for the longest word of a role at large letters. Every other number of a market names its source beside it.
- Seen: a failed answer on 14 addresses, the first day on the 8 lists (`pd_second`), a reader who may not judge on all 16. On the first day ExpansionScreen still shows the filter of its papers over none.
- The same records walked in both releases (`/strategy/markets/3`, `/strategy/partners/23`, `/strategy/channels?channel=4`): every kind of save is still sent. The open lines stand in `/tmp/premier-v4/tmp/shots/ms2/same-record.txt`, the way to walk so in `same.sh` beside it (`--like` with addresses). PartnerScreen has 2 lines left, both of the word and field "Documents". On ChannelScreen the days of the posts stand without the year, a post without words by its day. On MarketScreen the walk presses one of the other numbers only: what a number counts and its day come with the press on it. No reason was written yet.

**Mended on 1 January, the second time**
- What waits stands once. `LookFirst(called:)` and `FirstGap` say all that their row would say (kind, rating, price, last seen), and the row is not in the list again; the next ones with something to ask stand under "More with something to ask" (`phone.moreToAsk`). The count of the list is still of all.
- Where nobody may name a page the month that is read stands at the foot of the lead of the reputation (`FoundMonths(grip:)`); the names of the months keep one size, the month under the finger is as large as the reader wants it. A month of more than eight pages no longer runs over its floor by two points.
- On a tablet the line of the gaps stands under the lime (`leading(beneath:)`), and that of the reputation where nothing recurs.
- `PaperSheet` (`markets/market_desk.dart`): the box for a word is open over the papers, which stand by their kind; an address in a sentence keeps its order in Arabic.
- `CenterList(firstRank:)`: a register before its first record is a usual piece where another one leads. `NarrowedAnswer(holdsNothing:)` takes its filters away where nothing is there and nobody narrowed it. ExpansionScreen has no filter over nothing on the first day.
- For the reasons of GapsScreen and ReputationScreen: the first row is the lime piece; "Price there" of it is said as "Asks …".
- Seen: both pages full, with many, on a tablet, at 360 with large letters, as `onlooker`; ExpansionScreen and ReputationScreen on the first day (`pd_second`). `/strategy/partners/23`, pressed on "قادر على ما نحتاجه", opens the field of the paper.
- Not done: the reasons for the open lines of MarketsScreen, MarketScreen, ChannelScreen and EntryScreen.
- For the reasons of PartnerScreen: no form of the release before had a field "Documents"; it was the name of the register of the company's papers, which has no box to write in, and that name opens the fold now. What a number of a market counts and its day come with the press on it. On ChannelScreen satisfied and not satisfied stand as shares in one drawing, the larger first, where a sentence stood.

**The field of a search** (1 January): there is one in the app, `FindField` of the kit. `SearchField` of the law is gone; it stood in five places (the papers of the markets, the long choice of a form, the papers of the law, who is in the office, who sits where) and each has `FindField` now. `afterPause: true` tells the words once the reader stops for 400 ms, sends them or empties the field, for what asks the server; a list that is on the page is narrowed with every letter. What is written takes its own direction by itself, so no page gives one. `NarrowedAnswer` lost its box for words, which no page used.
- Seen: the papers in both languages and grounds and at 360 with large letters, the office and the desks; a choice of more than ten was not drawn.
- For the register: `phonepart:SearchField` has no class any more. `FindField` (judged in `dashboard.ma0.json`) says its words late where asked; `PaperSheet`, `PaperField`, `NarrowedAnswer`, the filters of the comparison and `ChannelBeside` still wait for whoever closes the lines.

**The closing hand** (1 January)
- The other numbers of a market carry the sign of a choice (`Signs.upDown`); the pressed one comes back into the window (`_choose` in `NumbersRead`), a number with Arabic words takes `FigureSize.head`, and one from an amount to another the whole line. The sentence on which numbers stand there is back under them.
- The papers to choose from are `_PaperChoice` with its `title:`, so that the register knows the sheet as `form.paper`; a day the sentence writes out in full is not said again in English either.
- The same records walked again (`/strategy/markets/3`, `/strategy/partners/23`, `/strategy/channels?channel=4`, `/strategy/presence`, `/strategy/presence/1`): every open line has its reason in `known/strategy.ms2.json`. 53071656606 and 53076072398 (first window) have been worked through: no faults, nothing gone without a reason on the pages of this piece but for the records that differ.
- Open for the judge: `form.paper`, `PaperField`, `filters.title@narrowed`, `NarrowedAnswer`, `ChannelBeside`.

**The second closing hand** (1 January)
- EntryScreen: where the plan names no month for its lowest cash and month nought holds that sum, the lead says "at the start" (`/strategy/expansion/1`: −17,102 at the start, the drawing begins at −16.5K in March). On a tablet the plan stands under the lead (`Sides` with `Aside`, no longer `Sides.led`). A paper that was decided has what stood in its way folded past three, without the red sign.
- Kit: a unit in Arabic stands to the left of its figure (`Digits`, `Measure.write`, `readsFromTheRight`); it was read unit first in the readout of the brand score over its days.
- Seen: EntryScreen `/1`, `/2`, `/3`, GapScreen `43`, `67`, `69`, GapsScreen, BrandScoreScreen (a petal held, one brand alone) and ReputationScreen (many, and nothing that waits), in both languages, at 360 with large letters, on a tablet. All their open lines have a reason; `hides.mjs` was read over the five and hides no loss.
- 53077936316 (MarketScreen, PartnerScreen, first window) has no faults and no clothes; its lines lay two different records beside each other (the Emirates and Kuwait, Dalmira and a supplier). `/strategy/markets/4`, the suggested one, was walked in both releases: both saves are sent, one sentence has its reason. 53079659570 holds EntryScreen, GapScreen, GapsScreen, BrandScoreScreen and ReputationScreen as they stand now.

**Judged again on 1 January** (`judge-ms2`)
- `ChannelBeside` was drawn with two competitors that were read and one that was not (the file of `/presence/channels/3` with more in `beside_peers`), `PaperField` empty and chosen, the papers, the filters of the comparison, a tablet of four records: they stand.
- A filter of more than fourteen choices (`CenterList`, the countries of the partners) opens with a field to find one by a word, what holds now first. `plainWords` of `kit/field.dart` is the one way a typed word is held against a list: without vowels, capitals and the forms of the alif; it took the place of two copies in the workforce.
- A chosen paper keeps an address in its sentence apart and does not say any more what to look for. A channel nobody can open that has posts out of a table says "Posts a week: not known" over them, and not that no post is known.
- 53079659570 (EntryScreen, GapScreen, GapsScreen, BrandScoreScreen, ReputationScreen) and 53080223216 (MarketScreen) were read: no faults, no clothes, nothing gone without a reason on the five; MarketScreen lays the Emirates beside Bahrain again, and both decisions of the Emirates are sent (walked on the same record before). KEPT: ChannelScreen, PartnersScreen, PartnerScreen.
- `workforce_office_test.dart`, "a press on somebody goes to their floor and to them", fails in the app that is up here, with and without the changes of this hand; it belongs to the office.

**Said in every state of these pages**
- `CenterList(stays:)` (`parts/listing.dart`): what a page offers beside its rows stands under an answer that did not come, and under a list narrowed to none. GapsScreen and ReputationScreen keep their entering act there, PartnersScreen its two ways to others (also where every partner is put aside).
- Markets set aside and those nothing speaks for have a panel each where they stand alone; that a region is not on record is said once in the lead where it holds for all markets, else on the row; a partner put aside without a score says that; the second source of a number with one year stands under the courses.
- A channel, or one of a competitor, that was read once and is shut now says why beside its days (`ChannelRuns`, `LastPost`, `ChannelBeside`). Reactions hidden for different reasons say each its own.
- What the presence rests on is said where the profile names no gap, too. Choosing markets to stand beside each other opens with all that were chosen, whatever the list is narrowed to.
