# The strategic centre

Said before a page is built: what question it answers, what leads it, what moves, and why. The first part holds for
all 73 pages of the centre; the second goes page by page.

Its character (`SYSTEM.md`): **options side by side, ranges; wide tiles, few words.** A reader comes here to choose
between a few things, and is asked to believe something that nobody can know for certain. So two things are always in
view: what decides between the options, and how far the truth may lie from the likely case.

## How it looks here

### Two to five options

`CompareTable` draws them, and what it holds differs from what a table holds.

- **What tells them apart is the grid, and nothing else.** A line that says the same of every option leaves it and is
  said once under it. A line nobody knows anything of is named in one sentence and takes no row.
- **The figure is what the eye compares**: large, on one baseline across the options, the best of a line in full ink
  and the others a step quieter. Its day and how sure it is stand under it only where they differ.
- **The one that was chosen or is recommended** stands on its own ground from its name to its last line, with the
  word for it at its head. No colour, no mark on the others.
- **To leave things as they are** is an option like the others, and says one sentence instead of a dash on every line.
- **Before the grid** stands what decides: the cases of the options on one scale, where they are in one currency.
- **On a phone** each line is a small block with the options under one another, so that what is compared stays
  together. Nothing is scrolled sideways.

### A range

`CasesRange`, on `charts/Range`: from the worst case to the best, hatched, because none of it has happened, with a
mark where the likely case lies. Several stand on one scale under one another, and only what is in one currency shares
a scale. The three figures are in the table beneath, in full. A way that is half gone and half hoped for
(`plans/GoalWay`) is solid as far as it came, hatched as far as it is expected, with a tick where it should be today.
Work on its months (`plans/RoadmapBars`) is solid up to today and hatched beyond it. The solid part is in `--text-3`, which
carries on both grounds; amber and red are for what is held up and what is late.

### How sure we are

Nearly everything here is an estimate or was read somewhere, and a mark on every line says nothing any more.

- What most lines share (how it is known, its day, how sure) is **said once under them**: `useUsual` and `UsualLine`
  for statements, `useTellApart` for a table, `components/legal/RowList` for a list by itself.
- A line that stands **otherwise** says so in a word, in the quiet ink. A colour only where it must not be relied on.
- The reasons for a confidence, and what a figure rests on, are a press away: `NoteMark`, `EvidenceDialog`.
- What is not known is said as not known, in the place where it would stand. It is never a nought.

### What a reader meets again and again

| | Leads | Then | Where it is acted on |
|---|---|---|---|
| **A register** (`CenterRegister`) | how many, and those that want somebody, on the signal | the narrowings worth a press, each with its count; the rows | a row opens its record |
| **A matter** that waits | its name | one quiet line: from whom, since when, until when | in the reading beside the list (`layout/ListAndReading`), never on the row |
| **A finding** | what was found, as a sentence at reading size | its day and what it rests on, folded; how grave, where that is more than usual | follow-up beside it, quiet |
| **A case** | the likely figure, large | how far it may lie either way; what it takes for granted | |
| **A decision** | what was chosen, or why it is asked where nothing is chosen yet | how far along it is, who decides and until when beside it; then the options | under what leads |
| **A plan** | what it is for | its days, who looks after it and its money beside it; in a list, one piece of a bar for each key result | at the head |
| **What came of it** | the figure that came, large | what was expected and how far apart they are beside it, never as a proof | |
| **A voice** of the board | the option it speaks for, as the heading of all who do | what it answers for, why, how sure it is, on one line | |
| **A key result** | how it stands now, large | its way from the start to the target | on its line |

### The page

- Its name is in the command bar, and under it stands one line at most. The content starts at once.
- Panels are named in two or three words. A figure never stands in a heading: it leads the panel.
- No rule between rows of a kind. A hairline stands under a head and over a total.
- Two panels share a row where one is read against the other: what leads takes three of five parts, what it is read
  against takes two. Under 1100 pixels they follow one another in the same order.
- The signal is on one thing: what waits for this reader. The chosen one is on bone. Where a list offers the same act on
  every row, none of those is on the signal.
- A heading over nothing is left out, unless that there is nothing is what the reader came to learn.

## The parts, and what each is for

`components/strategy/README.md` holds what each takes. What changed for the whole centre:

| Part | Now |
|---|---|
| `CenterRegion` | A panel. What stands in it has no ground of its own. `framed` lets a table run to the edges, `plain` is for tiles beside each other |
| `CenterRegister` | A list of the centre, whole: count, exception, lenses, bar, rows, pages. It takes what `useStrategyList` gave |
| `CompareTable` | As above. `chosen` names the one on its own ground, `says` gives an option one sentence for all lines, `keep` holds a line even where all agree |
| `CasesRange` | The cases of several things on one scale |
| `useTellApart` | The columns of a table that tell its rows apart, and the sentence for those that do not |
| `useUsual`, `UsualLine` | The standing, day and confidence most statements share, once under them |
| `StatementList`, `EvidenceList`, `FactValue`, `StandingChip`, `FreshNote` | Words in quiet ink; a colour only for what must not be relied on |
| `ScoreCard` | The score large, its parts as bars in the order in which they pull it down, how it is reckoned folded |
| `TowerCard` | The question, its answer large, one line. `first` for the one that leads |
| `DecisionBar` | One act on bone, the others quiet; what will happen is said in the dialog, beside its button |
| `StepMatrix`, `ScatterPlot`, `StageBar` | Drawn with the strokes of `components/charts`: hatched for what is expected |

## Front rooms

| Page | Asks | Leads now | What moved where |
|---|---|---|---|
| `strategy.tower` | What is happening, and what comes next? | The matter that presses most; with several companies, the lanes of all of them | One company is read by its questions with its net sales beside them; what nothing is known of is one sentence at the end |
| `strategy.officer` | Is the adviser at work, and what does it want of me? | That it works, over its last days with a light for each piece of work | What asks first stands on lime with its two answers; a new mandate tells only what it changes; the table of days is folded; what it may do stands as three lists beside each other |
| `strategy.workspace` | What can I ask about this company? | The box and the first questions as tiles | Earlier conversations stand beside it |
| `strategy.briefing` | What came of yesterday, and what is critical now? | The figures of the last finished day over their course | What was critical and what waits stand beside it; the points follow, a line each |
| `strategy.briefings` | Which briefs are there, and which did nobody take on? | How many, and those not taken on | The choice of kind is a row of presses with counts; what was sent is a list whose ways are words |
| `strategy.brief` | What did this brief find? | Its gravest finding, or the figures of its days | How many points of each gravity is a field of dots that narrows them; what could not be said is a block at the end |
| `strategy.office` | What does the week come to, and what do I have to answer? | The answer to the open one of six questions | What waits stands on lime with its first matters, asking on under it, the reports at the end |
| `strategy.warRoom` | Which question is before the board? | How many are open | The state is a row of presses; a room nobody closed is on the signal |
| `strategy.boardSession` | What did the board come to, and how sure is it? | The option that leads, or that none can be, over the options on one scale | The voices stand by the option they speak for; then only the criteria that part the options, what turns the order, and the cases |
| `strategy.decisions` | What waits for me, and what is past its day? | How many wait of each gravity, as a field that narrows the list | The first past its day stands beside it; all three lists are lines along their days, and a matter opens in its own line |
| `strategy.decision` | What was chosen, why, and what is left to do? | The choice and why, with the way it has come | What it lacks and what can be done stand beside it; the options are drawn by money and risk before they are told; what nobody wrote is one short list |
| `strategy.request` | May this be done? | What the yes is about, by name on the black piece, the answer on the signal beside it | That nothing moved since stands beside the acts; what happened to it lies under the answer, the fingerprint is folded |
| `strategy.plans` | Which plan holds, and does one wait? | The plan in force with how its key results stand | What waits stands beside it; all plans lie along the same time |
| `strategy.plan` | Do we get where we wanted to be? | What it is for, with all its key results on one way | The version that waits stands beside it with what it does to the targets; the last look is led by what moved, the older ones are folded |
| `strategy.objectives` | Which objective is farthest behind? | The key result farthest from where it should be today | All of them run on one way; a line opens where it began, where it should be and where it is heading |
| `strategy.health` | How does the company stand as a whole, and out of what? | The score with a petal for each part | What each part counts for and adds stands beside it; its course lies next to it; how a part is worked out opens under its name |
| `strategy.settings` | Is the centre on, and for whom? | The word that says whether it is on, the companies counted beside it | The rights are folded under one line, those that can do harm under a heading of their own; the other settings are a row of ways |
| `strategy.onboarding` | What is still to be said about this company? | One question, large, with what was found for it, beside a ring with a petal for each question (`marks/KnownRing`) | What was found for the others waits on the signal and is opened from there; what it is needed for is chosen in the bar; the open questions stand by the part of the company they ask after; what is settled is folded |

### Brands, rivals, presence and what we know

| Page | Question | What leads now | What moved |
| --- | --- | --- | --- |
| `strategy.rivals` | Who takes customers from us, and what did they change this week? | How near each of them stands to us, on one drawing | The weightiest change stands on the signal with what the price was and is; those only named, of whom nothing was seen, left the table and are names under it |
| `strategy.rival` | Where do they stand to us, and what did they do last? | What their nearness is made of, a petal for each part | What they offer and what it costs is one list with the prices on one scale; the sides nothing was seen of are lines and no rows |
| `strategy.rivalsCompare` | Where are they cheaper than us, and by how much? | Our price as the line down the middle, and each of theirs as far from it as it lies | The grid of offers and competitors became rows under each offer; whom nothing like it is known of is one line at the end |
| `strategy.rivalsChanges` | What moved at them, when, and what does it mean for us? | The line of what moved over time, prices that fell under it and those that rose on it | The changes hang on a thread of their days, with a bar as long as the price moved; what may follow stands under its kind, whose meaning is said once |
| `strategy.presence` | What does somebody find who looks for us, and what is to be mended first? | Each site as the lights of our visits, lit where it answered, with its findings as marks under it | The most severe finding stands on the signal under the name of its site; score, advice and pages of others are one tile; how severe a finding is stands once at the head of its kind |
| `strategy.presenceSite` | Does this site answer, and what is wrong on it? | Every visit of ours on its day, lit where the site answered | What to mend first and how long a page takes stand beside it; the state of a page is said only where it is not the usual one, and what most pages lack once under them; competitors stand on one scale with ours heavy |
| `strategy.presenceAdvice` | What do we take up first? | All advice on one field, by what it weighs and what it takes | The first that waits stands on the signal, what somebody took up beside it; the priority stands once at the head of its own |
| `strategy.brandScore` | How do we stand on the web, and what holds it back? | The score itself, or the last one that could be worked out with its day, over its six parts as petals | Beside each part stand its weight, what it rests on and where it was read; parts unknown for one reason stand together with the reason once. What stops it is named in the head of the signal, the course beside it |
| `strategy.channels` | Do our channels speak, and can anybody hear them? | Each channel as a run of its last weeks, lit for those in which something was published | A channel nobody can open stands on the signal; inside a channel the seven days of the week lead with the last post beside them, and what there is nothing of is one line |
| `strategy.reputation` | Who speaks of us, and is there something to look into? | A ball for each page that names us on the month it was found, amber where there is something to ask, and how many those are | The page that waits stands on the signal in the words of its own title, and where none waits and no concern recurs each is a line beside the months. Possible issues, questions and facts stand side by side. From nine pages in a month on the months are posts with a scale |
| `strategy.brands` | What do we sell under each brand, and what are we to it? | The brands side by side, as wide as what is sold under each, with a mark for every product in the hue of our role | A role nobody has said, or that no document proves, stands on the signal; the countries we carry them in are one tile; that all are confirmed is one line under the table |
| `strategy.brand` | What are we to this brand, and what proves it? | The role with each country it holds for, full where a document proves it and hatched where none does | Naming the document stands on the signal; what is sold under it is a field of names, and evidence and history stand beside |
| `strategy.assets` | Where are we found, and can everybody open it? | A door for each site and account, lit where the last visit read it, crossed where nobody comes in, under how many were read | The places nobody can open stand on the signal; whose they are is counted beside it, and said in the list only where it is not what most of them are; the list goes by places, accounts and names, or by what is asked for |
| `strategy.knowledge` | What do we know of ourselves, and what waits for a word? | Each part of the profile as a run of blocks, one for a statement, in the hue of who says so | Where sources disagree stands on the signal; what the profile is enough for is one list of marks; the parts open where they stand, side by side |
| `strategy.sources` | How do we read the web, what does it cost, and does it work? | Seven roads to the web, whole where one is ready, broken off where something is missing, a trace where it is off; a press opens one in full | What is not ready stands on the signal with its reason and the act that looks again; whether anything is read at all beside it; the chosen way and the public lists stand side by side; the sites that went wrong or were closed come first |
| `strategy.readPage` | What did this page say, and since when? | Its versions on one line from the first reading | The state stands beside it, on the signal where the page is gone or something in it is doubted; each thing it speaks of is a piece of its own |
| `strategy.watchlists` | What moved outside, and is everything we follow really looked at? | What moved last at each followed thing, what it was hollow and what it is full, with how far it went | What nobody can open, or what is only suggested, stands on the signal with its number; the lists are pieces with a mark for each thing on them by how it stands; pages read are one scale |
| `strategy.watchlist` | What is on this list, and when was each thing last seen? | Each followed thing up to today: a mark on its last visit, calm until the next was due and amber since; what moved, where something did | The first suggestion is answered on the signal, the others under it; pages read stand on a scale with the limit; the rules are one field of facts at the end |
| `strategy.watched` | What is it now, what was it before, and did anybody look lately? | Every step the figure took from the first change to our last visit, and hatched from there to today; without a figure, what was read of it large | How it stands, when it is looked at next and every act stand together, on the signal where something is wrong; what did not move is one sentence; searches with the same words stand once with their days |
| `strategy.research` | What did our searches bring, and what do we look for next? | The last searches by day, a ball for each find, a hollow ring where one brought nothing | The next search begins on the signal, with what it may take beside its button; the exact words stand large and quoted before anything is sent; the words it may use stand by the part of the profile they are from |
| `strategy.run` | What did this search bring, and what did it take? | The way from its words to its finds, a bead for each search, each page and each find | What was found, or why it waits and what may be done, stands on the signal; what it used of what it was allowed is one block of scales; the steps stand under their kind |
| `strategy.finds` | What was found outside that is worth an answer? | Every find as a ball over how well it fits, full where we said yes, a ring where it waits, hatched where we left it out | The best that waits stands on the signal with what speaks for it; the list stands under strong, weak and set aside, so no row repeats it, and its points stand at its end |
| `strategy.find` | Does it fit us, and what do we answer? | Its fit as a petal for each part, as wide as it counts, hatched where nothing is known | The answer stands on the signal; what speaks for it and against it stand under the answer they are weighed for, and what is known of it besides is one row; values of public pages are large with their source and day in one line, and two that disagree stand first, side by side |
| `strategy.coverage` | How much of what we follow do we really see? | How many were seen on time of all, as one large figure over a column of balls for each standing | A press on a column is the one filter; what nobody can open stands on the signal; the lanes run from the first day to now, and what nobody is to look at stands as names at the end |
| `strategy.exclusions` | What do we never want to see, and why? | Each name behind a hatched bar with the reason in the words of whoever left it out | Leaving another out stands on the signal; how many hold, by kind, stands beside it; what the profile leaves out leads there |
| `strategy.gaps` | What do people ask for and not get, and what do we say to it? | A shelf for each kind with an empty place for each gap, the taller the longer it has been missing, full where we said yes | The first that waits for our word stands on the signal with the number of all of them; what we could do about them is said once with how many it would answer; what all of a kind share stands at its head and the names beside it |
| `strategy.budget` | What may we still spend to know more, and what did it cost so far? | The money of the month as one room, full where it is left, over the days with what each cost and read | Research that stands still, or the first budget that waits for an answer with all its terms, is answered on the signal; the nearest limit stands beside it; every limit is a scale; what each kind of work took is balls and rings beside its cost |
| `strategy.accountability` | Did what we decided come as we said, and were we right? | Each outcome on a lane: a ring where it was expected, a ball where it came, and the way between them | A lesson or a kind of advice that waits for a word stands on the signal; whether decisions were carried out is one run beside it; how each part of the centre did is balls, full where it held |

## For whoever takes the next room

1. A register: `CenterRegister`. Three things are asked first: which state is the exception (`held` counts it, `lens` narrows
   to it), which two to four narrowings are worth a press, what all rows share (`useTellApart`, whose `notes` go into `notes`).
2. A record: a panel of two columns that leads with the answer, then panels in pairs. `RecordHead` is not used here,
   because the name stands in the command bar.
3. Two or more things with the same questions: `CompareTable`; three cases of anything: `CasesRange`.
4. A list whose rows are acted on: `layout/ListAndReading`, the acts in the reading.
5. Words for a lens or a head go into the file of the room (`i18n/strategy/<room>.{en,ar}.js`), in both languages.
6. What is left of the older look is named by `node docs/design/coverage.mjs --borrowed=strategy`, and the older names
   of colours and corners (`--radius-*`, `--warning-*`, `--info-*`) are replaced as a page is built.
7. What is missing on purpose is written into `docs/design/coverage/known/strategy.<key>.json`. The magnifier of the
   centre and the frame are in there already, for the pages of the first table; widen the names of its first five lines.
