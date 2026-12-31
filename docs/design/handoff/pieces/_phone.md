**The app, iOS and Android.** The owner opens this product on a phone between two meetings; the app is the first thing they judge. What stands today is mostly the old layout in new clothes: a stack of label and value rows, choices laid out as three rows of chips, seven grey boxes of caution before the first drawing (`cash-flow` is the plainest example). That is exactly what the owner sent back. Think every screen anew, as WAVE.md says; the shapes below are for the phone.

Read `docs/design/PHONE.md` (the kit; everything is built of it), `docs/design/pages/phone-finance.md`, `docs/design/pages/phone-centres.md`, and the page of your centre in `docs/design/pages/`: what the web settled for the same page (its question, what leads, what was joined or folded) holds here too, laid out for a hand. Where the web stands already, look at its pictures beside the old screen.

**The kit is not read, it is looked up**: its sources are 10,800 lines and fill a context before the first screen is drawn. `python3 /tmp/premier-v4/tools/kit.py` (25 KB) names every part with one line of what it is and how it is made; `kit.py - Gripping Tile` tells all that is said of these; `kit.py legal` (or `strategy`, `workforce`, `enterprise`) names file by file what the screens of a centre share, and `kit.py legal LegalPage` how one of them is made. Open the source of a part only where you change it. A word of the app is found with `grep -n "'legal\.law\." mobile/lib/l10n/strings.dart | cut -c1-160`, never by printing a dictionary.

**The first ten minutes, in this order and nothing else** (what is read once more at every step is what costs)
1. This page, `docs/design/PHONE.md`, your piece, `notes/KEY.md`, and the notes of the other pieces of the same centre in the app (`ls docs/design/handoff/notes/m*.md`; the law: `ml2.md`): what holds for all pages of the centre stands there once.
2. `mobile/lib/ui/screens/CENTRE/README.md` (`legal`, `strategy`, `workforce`, `enterprise`): the frame of a page, whose it is, what it is narrowed to, its parts that come by themselves, asking again after an act, tests. Its sources stay shut; its table "Drawing what it says" names the old parts, the kit has the new ones.
3. `dev.sh KEY PORT`, `phone.sh KEY PORT`, then **all** screens of your part as they are on one sheet: `bash /tmp/premier-v4/tools/drawn.sh KEY OUT.jpg '/legal/rules,/legal/sources' ar-light-390,en-dark-390 HEIGHT=1500`, and beside it the web's pages of the same (`snap.mjs … ar-light-390`). With both in front of you write down for each screen what leads, what grips into it and what goes: five lines, before any code. Screens of one shape are built one after the other, the second out of the first.
4. The source of the first screen, and then to work: change, `drawn.sh`, look, change. Two rounds are usual, five are too many.

**The shape of the code**, as `rules_screen.dart` has it:
```dart
regions: (context, subject) => [
  AsyncSection<Json>(rows: 6, panel: true, load: () => …, builder: (context, answer) => _Rules(…)),
],
// inside: the black piece, and what waits gripping into it
Gripping.isFor(context) ? Gripping(above: (grip) => _lead(context, grip), below: (grip) => _waiting(context, grip)) : …one under the other
Tile(title: …, rank: Rank.lead, grip: grip, child: Builder(builder: (context) => InHue((hues) => hues.sky, child: Column(…  // Digits(n, style: FigureSize.lead.style(context)), the drawing
Tile(rank: isMine ? Rank.signal : Rank.usual, grip: grip, child: Builder(builder: (context) => Column(children: [BesideGrip(grip, child: Headline(…)), …, ActRow([RecordAct.asking(…)], done: …)])))
RowPanel(title: …, about: …said once for all rows…, children: [EntryRow(name: …, about: …, figure: …, goesOn: true, onTap: …), FoldRow(…)])
```
After an act: `SectionedPage.refresh(context)`. Words of the law, the money and the frame stand in `l10n/strings.dart` in both tables; those of the strategy, the workforce and the connected companies come out of the web's (`node tools/v6/phone_words.mjs PIECE`), and what only the app says stands in `PIECE_phone.dart` beside them.

**How a screen of the app is made**
- **The first view answers.** One dark tile with the figure or the day or the state that answers, its drawing under the figure and readable with the thumb; the one matter that waits, on the signal, with its answer under the thumb. No paragraph, no caution and no choice stands before it: what holds a figure back is one line that opens (`StateLine`), what it is shown for is one line of picks (`ScopeLine`), the rest of the choices is a sheet.
- **A hand, not a mouse.** The acts stand under the thumb (`ThumbBar`, `Doing`), at least 48 points high; what is done to a row is done on the row (a swipe with its button beside it, never a swipe alone); a sheet for three to eight fields or a choice, a page for what has its own address; the way back is one gesture. Nothing needs two hands.
- **Lists are read, not scanned like tables.** Two lines a row: the name with the figure at the end, under it the one thing that differs. What all rows agree on is said once. A register opens with one line (`RegisterLine`) and its first row is in sight without a scroll.
- **Depth is short.** Three lines behind a row open under it; a record is one page whose parts lie one after another with their names in sight, and not five screens of three lines each: join them, keep their addresses.
- **Drawings are drawn for 340 points**: one series, the days as columns with the running total stepped over them, a readout that follows the finger, the table one press away.
- **Big letters and a small window**: at one and a half times the text and 360 points wide nothing is cut, laid over or broken inside a word; in a window of 780 and more two columns.
- **Both systems at home**: the edge swipe back on iOS and the predictive back on Android, their own share sheet, their own date wheel, haptics only where something was changed, safe areas at both ends, nothing financial in the switcher or on the lock screen. `Platform` differences that stand already stay.
- **Movement** says where something came from and stops with the setting for less of it; no list slides in row by row.
- Each state is seen: coming in the shape of what comes, empty with the next act, wrong with again, forbidden, old, held back, offline with what was read last, waiting for a second person, done.

**What may not change**: what the app asks and sends (one thing is allowed since 31 December: a page may also *read* an address that the web's page of the same thing read in the release before already, by the same rights; the page stands whole without that answer, what comes from it keeps its place while it is on its way, says it with "again" when it fails, and is not there for a reader to whom it is closed; never something new to send, never a new address), its models and repositories where they read answers, rights, the second factor, the lock, what is kept on the device, the words' meaning. Words come from `mobile/lib/l10n`, which is written from the web's dictionaries for the centres (`node tools/v6/phone_words.mjs …`): a new word goes into the web's dictionary first where the file says it is generated.

**Small things that hold everywhere.** Words that stand beside each other take the comma of their language, `strings.isArabic ? '، ' : ', '`, also where only the reader hears them (`semanticLabel`, `Semantics(label:)`); rights and addresses written in Latin letters keep the Latin one. What is sent about the views of the centre of the business goes through its desk (`EnterpriseDesk.doing`), which says in the address whose companies they are. A figure counts with the words of its number (`strings.plural`), nothing says "1 days". A code of the server that has a word is said by its word. Of our own words joined on one line the first keeps its capital and the later ones begin small (`amidLine` of `models/papers.dart`; a name, a day and an abbreviation stay as they are). A count over a list whose first entry stands above it says how many more there are. A sheet that asks more than four things folds those that may wait (`mayWait` of `AskSheet` and `FormSheet`).

**What a page is for** is one sentence that the frame says: under the name of the page in the sheet of all pages, and with the button that opens it for whoever hears the page. Which sentence that is stands in `mobile/lib/ui/screens/center/purposes.dart` by the id of the page, the same as on the web; a page does not begin with it any more, and one that is missing there gets its line there.

**Days run from left to right in both languages**, everything else with the reading: a drawing of days is never turned round for Arabic, and a day written into a row that is set from left to right takes the direction of the page (`textDirection`), or Arabic scrambles it.

**A figure that is kept, in a box to be changed**, is read there as the screen reads it (the decimals of its currency), and goes back exactly as it came unless a hand changed it. **Names of classes**: only what is pushed or opened ends in `Screen`, `Sheet` or `Dialog`; a ground or a part that is called so is taken by the walk for an opened page and wants a proof of its own. A reason for the proof names the thing that moved, never everything of a screen (`what: "."`, `^/XScreen$`).

**Pictures and proof**: `prove.mjs CENTER --phone --only='^(Name|Name)$' --quick` while at work (names as in `docs/design/coverage/phone.md`; Flutter draws them, so look at them with the Read tool: Arabic and English, light and dark, the phone, the tablet, big letters). Tests: `flutter analyze` over what you touched, `python3 /tmp/premier-v4/tools/near-phone.py` for the tests that speak of what you changed; the whole suite runs on GitHub. A test that finds a thing by an old widget is changed to find it by what the reader sees, never weakened.

The tour opens at once whatever lies folded on a page, in its sheets and after a press, and takes it down under the path `folded`: what stands in a fold is found, and what a proof still names is gone or stands under another name. A fold has to say that it is one, for whoever hears the page as well (`Semantics(expanded:)`, `ExpansionTile`, or a button called “Show all” or “عرض الكل”).

Your lines are `mobile:…` in `docs/design/coverage/phone.md`; `done/CENTER.KEY.json` and `known/CENTER.KEY.json` as on the web.

**What is left out because it is drawn above is left out only where the drawing stands** (31 December, from the judge of `ml2`: a page of the law lost its days that way, where nothing could be drawn). A row that says nothing of a figure, a day or a state since the lead of the page draws it asks the same question the lead asks before it draws; where the lead draws nothing, the row says it.

**An act may stand at one more place, and never at one less** (31 December, asked by `ms1` for the finds). Where the first piece of a list hands over the one thing that waits, it may be answered there if all of this holds; if one does not, the piece keeps its place and leads to the page of the thing:
- it is the same act: the same address and body, for the same right, with the same questions first (the reason of a refusal, the window that names what is confirmed); never one touch and done;
- what the decision rests on stands in the piece itself, as the page of the thing shows it (what was found, where, how sure, what follows from it; of an approval what is approved and for whom), and the page is one press away;
- the page of the thing has it still, and so has every place where the release before had it.
Who judges holds the piece beside the page of the thing for this. Each such place is named in the hand-in, for the owner is told of them (`FOR_THE_REPORT.md`).

**What the judges of the law name for every page of the app** (31 December):
- a page that asks several questions says of an answer that did not come *which* it was: `AsyncSection(called: …)` with the name of the piece; without it every piece shows the same full error;
- without a connection the page says it once, in its frame: the section that only asks whose the parts are says `isFrame: true` (`LegalPage` has it; the frames of the strategy, the workforce and the connected companies are to be looked at for it);
- a section whose first piece is black says `panel: true`, or it comes as white rows;
- a row in a list says its day without the year that everybody knows: `formats.dayInList`, and `formats.momentInList` where it has an hour (from the judge of `mb0`);
- a round press with a sign and no words has a key, so that a proof and `phone.sh` can press it and draw the sheet behind it;
- a sentence never lies on the bare ground between two pieces: it stands at the foot of the piece it speaks of (from the judge of `ms1`); a chosen filter is in sight whole, and a link under a text begins at the text's edge: both come from the kit (`ms1` mends them there);
- `EntryRow(under:)` without a figure stands under the name (kit, since 17:10 of 31 December); `WordLink` begins at the edge of the text above it by itself, `ScopeLine` puts what narrows the list now first, `Gripping` lays its two pieces beside each other from 680 points on: nothing of this is done by hand on a page;
- on a tablet a page stands in two columns from 780: the law has it (`LegalPage(hasSides:)`, `Sides`, `Aside`), and the frame of the strategy takes it from there (`ms1`);
- what is said from inside an open sheet stands in the sheet: `toast` and a `SnackBar` lie on the page behind it and nobody sees them (from a judge of `mb0`; over 86 sheets and the 419 parts they are made of only the ask sheet did it, 31 December, 17:20);
- no page takes a part from another centre: what two centres use moves into the kit (`workforce_behind_test` holds it);
- a nought leads only where something was counted. Where nothing was ever read, `LeadWord` says that it is not known yet, and the first day of a house (`pd_first`) is where that is seen.
- changed in the kit and in the law for everybody (31 December, `ml0`): `EntryRow(figureText:)` sets an Arabic day apart by itself; `NameAndFigure` puts a figure under the name where the name would wrap in less than 42 % of the line; `FormSheet` and `AskSheet` take `folds` (several lines, each with a name and saying what it is set to; what is needed and empty stays in sight) and `follows` (what the press does, beside the button); `LegalPage(mainAct: MainButton(…))` stands at the foot and floats no more.
