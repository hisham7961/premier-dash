# A page of the Legal & Compliance Center on the handset

Every page here stands in one frame. The frame gives it the title, the companies in the app bar,
the center's navigation, the choice of a legal entity and of a filing period, and pulling down to
ask again. The page gives it its regions.

## Adding a page

1. **One row in `LegalModule`** (`legal_modules.dart`): its name, its group, the permissions it
   costs, all three as they stand in the web's `LEGAL_MODULES`, and its arm in `screen`. That is
   the navigation, the gate and the parity list at once. A page that stays at a desk is named in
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
- **Every region is built anew when the entity, the period or the companies change.** One company's
  figures never stand under another's name, not even while the next answer is on its way.
- `AsyncSection` draws its own waiting, refusal and stale states. What else its question depends on
  goes into its `key`: `AsyncSection(key: ValueKey(status), …)`.
- After a write, `SectionedPage.refresh(context)` asks every region again and keeps what is on
  screen until the answers are in.
- A record opened from a list is a screen of its own, pushed with `MaterialPageRoute`. It is not a
  row in `LegalModule`.
- A question with a few answers is `ChoiceMenu` in place or `showChoiceSheet` from the bottom edge.

## Looking at it

`test/live_shots.dart` photographs any row of `LegalModule` against a running server. Its head says
how. Look at Arabic and English, light and dark, and at `SHOT_SCALE=1.5`.
