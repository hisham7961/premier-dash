# ds1 — strategy: brands, rivals, presence and what we know (28 pages)

29 December, second hand (the first was cut off; no note of theirs came along).

## Where it stood when taken up
- All 28 lines in `docs/design/coverage/done/strategy.ds1.json` (rethought, seen), none judged. Last work commit of the first hand: 2f692fd6.
- Proofs made before today: `away/found/strategy-{1d96d4dc,1fc8e4d0,ec81dad0}` are the latest (branch at 0559b39b6); faults.md there is short, whole.md still names much without a reason (see "Whole" below).

## Looked at again (after-design pictures, ar/en, dark/light, wide/narrow) and what is to be mended
1. Latin commas in Arabic lines: limits form of the budget (`lib/strategy/spend.js`), channel record, aria of a rival's price.
2. Words of others quoted in Latin inside an Arabic line: the marks stood on the wrong sides once the line turned over (RowList quote, `rivals.seen.quoted`, `look … from`, EvidenceList).
3. Accountability: the panel "nothing waits" and the panel "nobody rated" took the room of panels; noughts of carried-out not said; the counting rule stood in the foot of the lead.
4. Reputation: two panels that say nothing beside the lead.
5. `look/SeenLanes`: name and what is said of it ran into one another (watchlist, coverage).
6. Brands: a brand nothing is sold under was the widest tile.
7. Research: former searches, name at one edge and count at the other.
8. Find: a panel that says the public pages said nothing.

## Done
(see git log; kept current below)

Committed in the tree (wt/ds1), after the joining with the design branch:

- `13d1ef51` RowList (shared, lists): the marks round a quotation stand inside the isolate of the quoted words, each script with its own pair.
- `c96df47d` EvidenceList, SaidRecord (shared, strategy), MatchRows, ReadPage, words `look.*.from`, `rivals.*.quoted`: quoted words keep their direction and the edge of their column.
- `b2282159` Commas: the limits of the budget form and the name of a rival's change are joined with `formatFacts` (Arabic comma in Arabic).
- `befc8d8f` Accountability: "N of M / approved decisions carried out" (agrees at every number), the states no decision is in as one sentence, the counting rule inside the block; "nothing waits" is a line; marks nobody gave are a line that names the marks.
- `27e45e65` Reputation: without a page that waits and without a recurring complaint the months have the whole width and each is a line beside them.
- `a0b31d38` BrandField: a brand nothing is sold under is a line under the field. FindPage: for and against under the answer, the rest one row, "public pages said nothing" a line. SeenLanes: name on its own line. ResearchPage: what a search brought leads its row. RunFlow: larger beads, centred.

Not mended, to be said in the report: rival record head and half-empty signal; sources ("what each way does" as seven near-equal cards, lists with acts at the far edge); coverage lead small in a tall piece; assets table with dashes; comparisons list; half-empty signal blocks on brands, assets, presenceSite, budget; lists joined by the server with Latin commas (`lang/ar/strategy_rivals.php`, PHP, not mine to touch).

The wholeness sheet: the known file held reasons for 16 of the 28 pages; reasons for accountability are written (7). Most lines of the other pages (tables that became drawings, noughts that left) still stand without a reason: see the report.

Proof handed over: RUN 52524053262 (12 pages).

Proof RUN 52524053262 (12 pages, 62 minutes; found/strategy-c53f578f and strategy-798d9104): no fault that breaks; one new fault, the figure at the foot of a month on the reputation page (white on orchid, 2.28 to 1). Mended in `9db9dd30`: the months stand on violet as on the other pages that draw months. Same commit: reasons for accountability (8) and reputation (3) in the known file, the paper of the centre for find and reputation, a space between name and sentence on the find page.

Proof RUN 52536106576 (reputation, find, accountability) handed over after that.

Still open in whole.md after these: brands (the tour's other way through the two tabs: "it is on …offer=23 now"), budget, find, watchlist, coverage, research, run, rival: lines of tables that became drawings and of noughts that left, without reasons. Pages outside these runs were not proven again and their reasons are as the earlier engineer left them (16 of 28 pages had any).

## Laid down in the middle (29 December, 14:00 UTC)

Two changes were open in the tree when the work was laid down and were taken back, not committed, because neither was seen in a
picture yet and one wanted a word that is not in the dictionaries:

- `look/FindPage.vue`: the rose of the fit was to carry a note when a part of the score has no value. It asked for
  `strategy.parts.score.note`, which does not stand in `i18n/strategy/parts.{ar,en}.js`: write the word in both languages first
  (and run `php artisan premier:locale-manifest`).
- `presence/ReputationPage.vue`: the months' posts were to show their scale and not the figure on each foot
  (`:axis="false"` became `:feet="false"` on `marks/Posts`). Look at the picture before taking it again.

## Third hand (29 December, part 1 of 2: rivals, rival, rivalsCompare, rivalsChanges, sources, coverage, assets, presence, brandScore, reputation)

Both things laid down in the middle are settled: the rose says `strategy.parts.score.note` (the word was there all along), and the months of
the reputation are balls (`presence/MentionMonths`), one for each page, amber where there is something to ask; from nine in a month on they are
`Posts` with a scale, because a scale of nought to one wrote "1, 0, 0".

- Rivals: four columns; the changes hang on a thread of days with a bar as long as the price moved; the pairs are lines; a rival is told in one line.
- Sources: a road of `WebRoads` is pressed and opens its way under the lead (`WaysToTheWeb :chosen`); the one that is not ready is open first.
- Coverage: the columns are the one filter; `SeenLanes` takes `now` for the first day and today over the lanes; what rests is names.
- Assets: `AssetBoard` is a door for each place; the table is gone, `AssetList` is a field of names by family.
- `ScoreRose` (also on the find): parts unknown for one reason stand together; slot `before`. `RowsByKind`: `lanes` and `pairs` for rows of few words.
- `useWatchedWords.lane` says again on which day a thing changed (it had been lost on the watchlist).

Proof 52625026097: the reasons for exclusions, channels, brand, presenceAdvice, watchlist, finds, research, knowledge, rivals and brands are in the
known file. The parts c64dbfcd (budget, gaps, reputation, run), f8a7affe (assets, brand, find, watchlists, rival) and 259d7e2e (coverage, presence,
watched, rivalsChanges, presenceSite) came last: about 160, 190 and 250 lines of them have no reason yet. Those of the ten pages of this hand are
replaced by proof RUN 52636972454 and are to be read there; those of budget, gaps, find, watchlists, watched and presenceSite want whoever takes
these pages next. In brands stands also that the tour did not press "confirm" and "change" of a product.

Faults of that proof that stand: "{words}" in the hint of a list with an open search (it is what the server wants, and reads like a hole);
"Medium" in Arabic on the gaps and "راقب عن قرب" in English on the answers to rivals (both kept so by the server); the name of the centre's
page in `frame/PagesRow` cut on a phone (shared). The word "us" of the field of rivals has a ground of its own now.

## Fourth hand (30 December, part 2 of 2: brands, brand, budget, find, finds, watchlist, watchlists, watched, research, run, knowledge, readPage, exclusions, gaps, accountability, channels, presenceSite, presenceAdvice)

- Brands: the field is the register; goods lie in shelves by category and a shelf is ticked whole (`know/TickShelves`, also in the knowledge). A brand: each country once, with proof, since when and its acts (`BrandLands`).
- Knowledge: pressing a part of the drawing reads its statements under it (`KnownParts` v-model, `SectionStatements :chosen`).
- Budget: every limit in one block (`UseScales slim`), the day and one run folded (`LimitsClose`), budgets beside sources.
- Finds: each place once with its fit, and every time it was found beside it (`look/FoundPlaces`).
- Watchlists: the signal names every kind of waiting. A list: rules beside the lanes, the one change folded. A followed thing: its value large over the lane since the last visit (`SeenLanes bare`).
- Research and one search: words that left are underlined by where each is from (`look/OriginWords`, `OriginKey` once over them, `SentWords`); searches stand by what was looked for (`RunsByKind`); sites read by what came of the visit (`ReadPlaces`).
- Accountability: a disc for each decision up to twelve (`CarriedOut`); a lesson large in its own words (`LessonRows`).
- A site: its pages by kind, three to a row, the time as a bar (`SitePages`). Advice: two beside each other.
- Looked at and left as they stand: find, gaps, channels, exclusions, readPage.
- `ScoreRose` says what each part adds, and how much is known also where there is no score.

Proof RUN 52636972454 (ten pages of the third hand) is worked through; its reasons stand in the known file. Proofs not read yet: RUN 52646936644 (the 18 pages above) and RUN 52648727519 (rival, rivalsCompare, rivalsChanges, assets, coverage, brandScore, after `ScoreRose`).

## Judged (30 December, judge-ds1: rivals, rival, rivalsCompare, rivalsChanges, presence, presenceSite, presenceAdvice, brandScore, channels, reputation, brands, brand, assets, gaps)

- The fourteen pass and have their words. Their dialogs, filters and tabs that stand on the phone as well are not closed here: they wait for the phone pieces.
- Built anew while judging, so somebody else looks once more: the record of a change and of an outlook (`EffectRecord`, `ResponseChoices`) and of an answer (`ResponseRecord`), all on `SaidRecord`.
- `BesideLanes` names once whom nothing is known of and says in one line what is the same for all. `LawCard` stands in two columns where it has 760 pixels. `ChannelPosts` has no column nobody fills.
- Shared: `figureText` keeps the size in a name ("Serum 30 ml") and an address whole; `UiField` runs its hint through it; placeholders in `UiInput`, `SearchBox` and `PickSeveral` have room for the dots under the line.
- The phone's own `isolateFigures` (Dart) does not know the size in a name nor an address yet.

Proofs RUN 52646936644 and RUN 52648727519 have come (parts strategy-a5a41189 and strategy-c67498a1). On brand, brands and rivalsChanges what they call gone was opened by hand and stands; the rest is replaced by the proof of this hand.

## Judged (30 December, judge-ds1, second half: knowledge, sources, readPage, watchlists, watchlist, watched, research, run, finds, find, coverage, exclusions, budget, accountability)

- The fourteen pass and have their words, and 89 parts, dialogs, filters and tabs of them in `done/shared.ds1.json`. Those lines still want the builder's words (`mine.mjs ds1 --words`, then `line.mjs shared ds1 --same`).
- Changed so much while judging that somebody else looks once more: `readPage` (facts lead, `fetch/SaidOnPage`, not judged by its maker), `research` (register of searches folded, open when narrowed), `run`, `exclusions`.
- A company with nothing yet: watchlists, finds and research show no filter, no register and no words sent; the profile says what falls short once, on the mark that opens it.
- `EveryCompany`: ceilings first, the free limits folded, open while everything rests. A budget that is decided on stands before the note. `MovedField`: each price at the end of its own bar.
- `strategy.spend` still says "for the 1 days left" in the basis of a figure (written by the server), and the phone says "1 day" with its plural in the budget.
- Of the proof strategy-a5a41189 the reasons for budget and knowledge are written; the lists of statements were read beside the release before and hold the same (35 waiting; 50 and 29 of all). What it still names is replaced by the proof of this hand.

## The closing hand (30 December)

- What was sent back is settled: the sentence of a change or an outlook leads and reads from the side of its language (`sentenceIn` in `components/figureText.js`);
  the course of an outlook stands under it (`rivals/EffectRecord`); a single outcome is told large (`board/CameOf`); what speaks against all finds of a group is said
  at its head (`look/FindsPage`); the lime tile of a site and of the advice carries the name of the matter (`presence/WorstFinding`, `presence/AdviceList`).
- Every dialog, tab, filter and part of the centre that this piece holds has its words in `done/shared.ds1.json`; the changed ones wait for a judge.
- The hint for a public list says in words how the place of the words is marked in the address of an open search. The marks round Arabic words are those of the house (`app.css`).
- Reasons for what the proofs name are in `known/strategy.ds1.json`.

## Judged again (30 December, judge-ds1)

- Every line of the piece has its judgement. A window names under its title what it asks about: `useDialog().ask({ about })`, and `DecisionBar` takes `about` for all its acts.
- What the invented world does not lead to was looked at with an invented answer of the server (a calibration, a better model, a twin of a find, a table that waits, a third version, a paper, earlier answers, competitors on a network of ours).
- `ChannelRecord`: "Look now" stands on the lit piece; `LookNow` takes `main`. `ImportRecord`: the tabs carry their numbers, the columns are folded where none is missing. A share is written without a trailing nought (`FigureText`, `decimals`).
- `known/strategy.ds1.json`: a thing that is there fewer times is named to a reason by its name alone (`^"…"$`), and the reason for the form of a product no longer covers the record behind it, which has its own.
