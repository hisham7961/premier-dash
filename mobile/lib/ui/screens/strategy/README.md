# The strategic center on the phone

One entry of the menu leads into it. Every page of it stands on one frame, which draws the navigation of
the center, the company in view, what the page is narrowed to, the saved views, and why a page stays
closed. A page draws its regions and nothing else.

## Adding a page

1. Its address, by its id, in `lib/models/strategy_pages.dart`. The id and the address are the server's
   (`StrategyPages.php`), and `reader_pages_test.dart` compares the two.
2. Its row in `pages/<piece>.dart`, with the same name, group and filters as in the web's
   `lib/strategy/pages/<piece>.js`. A record, or a page that is found by its name alone, stands `behind` another.
3. Its words in `lib/l10n/strategy/<piece>.dart`, in both tables. The page is called
   `strategy.<piece>.pages.<name>`.
4. Its screen:

```dart
class BrandsScreen extends StatelessWidget {
  const BrandsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.brands',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final brands = BrandsRepository(subject.desk);

      return [
        AsyncSection(title: ..., load: brands.standing, builder: ...),
        AsyncSection(title: ..., load: brands.gaps, builder: ...),
      ];
    },
  );
}
```

A repository takes the desk (`lib/data/strategy/strategy_desk.dart`) and no company: the desk knows whose
records are asked for, whether that is one company or several, and what the page takes. The frame makes the
regions anew when any of that changes, so an answer to what was in view before is dropped. A page never asks
by a company or a filter it holds itself.

A long list is a `CenterList` (`parts/listing.dart`): it holds the search and the filters, loads the first page and
asks for the next. No page asks for everything at once.

What a link asks for besides its page, `?tab=offers` or `?fact=7`, reaches the page in `at` as its number does. A
record that has no address of its own on the web, but opens in its list, is a screen of its own here on the same page id.

What stays on the web is named in `strategyWebOnly` with its reason. Only a form of administration may.

## Links

`strategyLink(context, address, auth: ..., filters: ...)` opens an address of the center, and is null where
this app has no such page or it is not the reader's. Draw no tap target then. `legalLink` hands over what
begins with `/strategy/`, so notices, the assistant, tasks and reports open these pages as well. It opens
`/finance` and `/insights` with the companies and the days that stand in the address
(`FiltersController.follow`), and stores no choice. Where the reader cannot bring all of them into view
(`canFollow`) it is null. The companies that are open are asked for again before anything is drawn.

## Shared parts

| File | What it draws |
| --- | --- |
| `parts/said.dart` | `SaidLines`, `StandingChip`, `SeverityChip`, `ConfidenceNote`, `Freshness` (`stale` as the server sends it), `Coverage`; `RegionNotes` and `nothingHere` for what is withheld, old or empty; `pointsText`, `shareText`, `valueText` |
| `parts/facts.dart` | `FactValue`: one fact in one place, or that it is not known and why |
| `parts/lights.dart` | `PointLight` and `lightsOf` for a state and the states of a list, `SureSteps` for how sure something is, `quietly` for the lines under a name, `LargeSentence` |
| `parts/statement.dart` | `StatementTile` over facts, `EvidenceList` over `{rows, withheld}`, a row that opens for each, `showEvidence` asks for it in a sheet, `GapsNote` |
| `parts/asking.dart` | `actAsking`: an act told something first, sent once; `CenterReader`: what somebody may do and open; `LinkStart` |
| `parts/words.dart` | A coded value, a day and a count as text, `codedChip`, `PartsBelow`, `ListNote` |
| `parts/law_link.dart` | `LawQuestion`: the way to the compliance center, and where a question was taken up there |
| `parts/listing.dart` | `CenterList`: a list that is searched, narrowed and read by page; `CenterTabs` |
| `parts/record.dart` | `RecordSection`: one record, or that it is not here, in the words of its page where it has some |
| `parts/told.dart` | `FiguresOf`: figures under one another and why one is missing; days, moments, counts and shares as text |
| `parts/asked_acts.dart` | `pressAct` and `askAct`: a button that sends once, or asks in a sheet first; `doneOrReadAgain` reads the page again where the server refuses because something changed; `noteAsk`. A sheet over a record that changed (409) is put away, the bar says why, and what was typed is there when it is opened again over what stands now; `goesOn` keeps it open for words that hold either way, and `askedOver` does the same for a sheet of its own |
| `parts/former.dart` | `FormerAnswers`: who answered a question before it was asked again (`answered_before`). It draws nothing where nobody did |
| `parts/hangs.dart` | `HangsOnPlans`: the plans a record led to, which part of each, how far that work is and by when |
| `parts/ways.dart` | `WaysOut`: how many ways to search work now, a light for each way, and behind the press why the others do not |
| `parts/score.dart` | `ScoreCard`: the score beside the rose of its parts, how much is known and how sure, what stands in the way, the parts one by one in a fold |
| `parts/figures.dart` | `CenterFigure`: a figure with its days and its companies. `daysTold` is a line of its own, `daysNamed` stands inside a sentence ("About {days}") |
| `parts/standing_of.dart` | `StageBar`, `LawCard` (`isInItsRow` under a row that says the state already), `hueOfLaw`, `TowerTile` |
| `parts/compare.dart` | `CompareCards`: a card for each, brought up by its name or a stroke, beside each other where there is room; `ComparedLine.fact` for a fact of the server |
| `parts/charts.dart` | `ScatterField` and `StepMatrix`, each with its list. An axis is a `ScatterAxis` and says how far it runs |
| `parts/project.dart` | `ProjectFigures`: what a plan comes to, the only one of its kind: what is left at the end in its three cases on one scale, every other figure a row with the two other cases under it, how it is worked out and what would change it most in folds; `projectLines`, `figureIn`, `measureOf`; `ProjectCash`: its cash month by month, with a sentence that says where it is lowest; `amountSaid` |
| `parts/coded.dart` | `CodedWords`: the words of one piece and how the server's values, names, days and sums are said in them. The desk of a piece extends it |
| `parts/decide.dart` | `askingAct`: a decision that asks first, with a reason where one is kept. After a refusal the page is read again |
| `parts/narrowed.dart` | `NarrowedAnswer`: one answer that is searched and narrowed and is no list by page, as a comparison or a board |

Answers are read as they come: a sentence is `{text, text_ar}` and goes to `sentenceOf` or `SaidLines`, a number may be a
text and goes to `shareOf`, and `kind` of a figure says how it is written.

What may be done is an `ActBar` of `PageAct`s: a press goes out once, a refusal stands under the button, and the
page asks again. A line over time is `TrendChart`, a ranking `BarList`, a row `RowTile` in a `RowsCard`, a form `FormSheet`.
What waits for a decision is `WaitingRequest` (`planning_decisions.dart`): it sends back the fingerprint of
what was shown, asks for the password where the server wants it, and offers nobody a decision on what they
asked for themselves.

There is one assistant. A page that lets somebody ask opens `ConversationScreen(about: ConversationAbout(…))` with whom it
is about and whose records are read (`inView`), a question to begin with (`first`), and why nothing can be asked
(`closed`), in which case what was asked before is only read. A line of an answer that carries a mark draws it as a chip.

## Tests

`test/strategy_screen.dart` opens a page on answers of the test. `strategy_frame_test.dart` holds the frame,
`strategy_parts_test.dart` the shared parts, and `strategy_shared_parts_test.dart` what no page may build again.
