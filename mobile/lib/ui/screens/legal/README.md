# A page of the Legal & Compliance Center on the handset

Every page here stands in one frame. The frame gives it the title, the companies in the app bar,
the center's navigation, the choice of a legal entity and of a filing period, and pulling down to
ask again. The page gives it its regions.

## Adding a page

1. **One row in `LegalModule`** (`legal_modules.dart`): its name and its group, both as they
   stand in the web's `LEGAL_MODULES`, the id of its page as the server names it, and its arm in
   `screen`. That is the navigation and the parity list at once. Whose the page is the server says
   with `/auth/me`, and the row asks for no permission. A page that stays at a desk is named in
   `legalWebOnly` with the reason instead.
2. **One name in both tables** of `l10n/strings.dart`: `legal.modules.<name>`.
3. **The screen**, a `StatelessWidget` that returns a `LegalPage`:

```dart
class ThresholdsScreen extends StatelessWidget {
  const ThresholdsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.thresholds,
    title: Strings.of(context)('legal.threshold.title'),
    auth: auth,
    filters: filters,
    entity: true,          // answers for one legal entity
    period: true,          // and for one filing period
    regions: (context, subject) => [
      AsyncSection<Map<String, dynamic>>(
        load: () => LegalRepository(auth.api).thresholds(subject.entityId),
        builder: (context, answer) => _Limits(answer: answer),
      ),
    ],
  );
}
```

`test/legal_frame_test.dart` fails while the two clients' lists differ, or a name is missing in
either language.

## What a page may rely on

- `subject.entityId`, `subject.entity`, `subject.period` (`from`, `to`, `label`) are what the reader
  chose. The choice is kept while they move between pages and is dropped when they sign out.
- `subject.view` is the country, the activity, the day and the legal form the center is narrowed to, as the
  parameters of a request (a legal form chooses among companies, so a page of one is offered none), and `subject.viewed` says whether anything is. A page names the parts its
  answer can be narrowed by, `follows: const {ViewPart.place, ViewPart.day}`, and the frame puts
  the choice beside the row of pages (`ViewPicker`), long words on a line under it. Spread `...subject.view` into **every** request behind
  the page, the first page of a list and the narrowed one alike, and while `viewed` is true an empty
  list says `legal.view.nothing`. The parts are the web's, page by page (`legalView.test.mjs` there). A
  company's own page narrows nothing. A page outside the frame puts a `ViewPicker` in a `Card` itself
  and listens to `filters.legal`, as `industry_coverage_screen.dart` does.
- The company stands under the name of the page (`WhoseCompany`), its period beside the row of pages (`PeriodPick`). That it has no books, or is not
  formed yet, is a word beside that name; the whole sentence stands at the foot, where whose books a page reads is always
  said. A page that leads with why there are none (`LeadWithoutBooks`, or the reason of the server) says so with
  `saysNoBooks:`, and the frame leaves it out. Over what leads stands only that one company is shown where all were asked
  for, or a register that is turned off.
- **Every region is built anew when the entity, the period, the view or the companies change.** One company's
  figures never stand under another's name, not even while the next answer is on its way.
- `AsyncSection` draws its own waiting, refusal and stale states. What else its question depends on
  goes into its `key`: `AsyncSection(key: ValueKey(status), …)`.
- The reader and the chosen companies are part of every question by themselves (`reading.dart`): when
  they change, `AsyncSection`, `AsyncView` and `PagedList` let go of what they hold and ask again. A
  state that loads by hand takes `FollowsReading` and says how it forgets and how it asks.
- **A list that can be read over every company the reader may open says so with `several: true`.** The
  frame then offers "All companies I may open" to whoever may read several at once, and every other
  page goes on showing one company and says which. See "A list of several companies" below.
- **A company that is not on Odoo keeps books of its own**, and a page over a company's books reads them
  as well: `isNotOnOdoo(entity)` says so, `ownBooks` stands for them where a company's number would, and
  a question about them names no `company_id`. What an entry cannot say arrives as a missing figure with
  its reason, so the page draws nothing of its own in its place.
- After a write, `SectionedPage.refresh(context)` asks every region again and keeps what is on
  screen until the answers are in.
- A record opened from a list is a screen of its own, pushed with `MaterialPageRoute`. It is not a
  row in `LegalModule`.
- A question with a few answers is `ChoiceMenu` in place or `showChoiceSheet` from the bottom edge.

## A list of several companies

One company is what a page opens on. Where `subject.every` is true the reader asked for all of them, and
`subject.entity` must not be read: there is none.

```dart
regions: (context, subject) {
  final desk = deskOf(subject, auth, filters);     // of the chosen company, or of every one

  return [
    AsyncSection<Json>(
      load: () => listOver(auth.api, desk.listed, 'cases', subject.view),
      builder: (context, answer) => desk.every ? _ofEvery(answer) : _ofOne(answer),
    ),
  ];
}
```

- `listOver` (`data/every_company.dart`) asks for a list at the company's own address, or at the one whose
  lines name their company. What the reader may open is decided by the server at every request, whatever
  the app believes.
- `EachCompany` (`each_company.dart`) says what each company has, a line a company. **Nothing is added up
  over companies**: a figure, an amount or a share that is of one company is left out of the page of all of
  them, and a sentence says it is read one company at a time.
- A line names its company (`desk.whose(strings, row)`) and opens under it: `desk.openUnder(context, row, …)`.
  While the record is read the center is of that company, and the list behind it is of all of them as before
  (`LegalScope.reading`).
- `namesNone(context, meta)` says how much a country or an activity left out only because nobody wrote one on
  it. Put it under the list.
- `PagedList` is a list with nothing to search it by; `SearchedList` and `PagedRows` are the others
  (`searched_list.dart`).

## Drawing what it says

A page says one thing first. These draw it, and each keeps the place of a figure that is missing and
says why (`widgets/figures.dart`):

| To draw | Use |
|---|---|
| The figure the page is about, and what it covers | `LeadFigure` |
| Several figures that answer one question | `FigureStrip` of `Figure`s |
| One figure inside a line | `MetricText` |
| How the figures were worked out, for whoever asks | `ExplainNotes` |
| The approved rates that governed a period | `RatesInForce` (`legal_rates.dart`) |
| Two versions of one rule that claim the same dates | `ContestedRules` |
| A titled part of the page with anything else in it | `SectionCard` |
| The way from a register to its own report | `reportLine` (`report_line.dart`) |

- **A figure arrives as a `Metric`** and is handed on as one. A page never prints its `value`, and so
  never prints an estimate as a record or a missing figure as a nought.
- **A reason is said once** beneath the figures it is about, in the server's own sentence. Where a
  payload words one refusal in two places, print it from one of them.
- **A sentence with a figure in it is a `ProseText`**, which keeps a sign, a per-cent sign or a
  currency code beside its digits in an Arabic line. A name, a key or a date is `isolated(…)`.
- **The words are the web's.** Copy a key's text from `resources/js/i18n/{en,ar}.js`.

## Testing it

`test/legal_screen.dart` opens a page in its real frame over answers the test states, and reads it
as a reader would:

```dart
final page = await openLegalScreen(tester, LegalModule.thresholds, answers: {
  '/legal/entities/1/thresholds': {'data': {…}, 'meta': {…}},
  '/legal/entities/1/thresholds/forecast': 403,
}, locale: 'ar');

expect(page.says('بُلغ الحدّ'), isTrue);
expect(page.driftingFigures(), isEmpty);
```

A request with no answer fails the test. Give a figure as the server sends it (`money`, `estimate`,
`unavailable`), and hold at least these: the figure missing, the reader without the permission, the
page in Arabic with no English left in it, and nothing cut at `textScale: 1.5`.

## Looking at it

`test/live_shots.dart` photographs any row of `LegalModule` against a running server. Its head says
how. Look at Arabic and English, light and dark, and at `SHOT_SCALE=1.5`.
