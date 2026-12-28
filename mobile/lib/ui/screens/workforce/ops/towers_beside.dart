/// The towers of all offices of a reader beside each other: a card for each, with what is wrong in it, what waits, how
/// it runs and what its day cost. Each number leads to its list in that office, and nothing is added up over two of them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart' show PlaceClock;
import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/office_time.dart';
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show NoteBox;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../cost/cost_words.dart' show digitsFor;
import '../memory/memory_words.dart' show WarnLine;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/said_mark.dart';
import 'health_words.dart' show clockStands;
import 'ops_parts.dart';
import 'ops_words.dart';

/// How an office runs, in the order of the web. Here a nought is told: beside other offices one that is left out
/// reads as not known.
const besideEachOther = [
  'employees.at_work',
  'employees.busy',
  'work.open',
  'work.in_review',
  'work.done_today',
];

class TowersBeside extends StatefulWidget {
  const TowersBeside(this.ops, {super.key, required this.tap, required this.offices});

  final OpsRepository ops;
  final Tap tap;

  /// The offices of the reader as the center lists them. Each has the clock of its place.
  final List<Json> offices;

  @override
  State<TowersBeside> createState() => _TowersBesideState();
}

class _TowersBesideState extends State<TowersBeside> {
  /// So many pages are here. A refresh asks for each of them again.
  int _pages = 1;
  bool _isAsking = false;

  Future<void> _more(BuildContext within) async {
    setState(() {
      _pages++;
      _isAsking = true;
    });
    await within.findAncestorStateOfType<AsyncSectionState<Json>>()?.refresh();
    if (mounted) setState(() => _isAsking = false);
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: const ValueKey('all'),
    rows: 8,
    panel: true,
    load: () => widget.ops.beside(pages: _pages),
    builder: (context, answer) {
      final strings = Strings.of(context);
      final (now, meta) = (mapOf(answer['data']), mapOf(answer['meta']));
      final offices = rowsOf(now['offices']);
      final stands = clockStands(context, mapOf(now['clock']));
      final hasMore = _pages < ((meta['last_page'] as num?) ?? 1);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          OldNote(answer),
          // One clock looks after all of them, so it is said once and before any of their numbers.
          if (stands != null) NoteBox(tone: Urgency.danger, lines: [stands]),
          if (offices.isEmpty) QuietLine(opsSay(strings, 'beside.none')),
          for (final office in offices)
            OfficeTime(
              clock: PlaceClock.of(
                widget.offices.where((one) => one['id'] == office['id']).firstOrNull?['clock'],
              ),
              child: _Office(office, tap: widget.tap, isWatched: stands == null),
            ),
          if (hasMore && _isAsking)
            const Center(child: PressedMark())
          else if (hasMore)
            Builder(builder: (within) => LinkLine(strings('app.more'), () => _more(within))),
          QuietLine(opsSay(strings, 'beside.counted', {'when': momentOf(context, meta['as_of'])})),
          const EachMinute(),
        ],
      );
    },
  );
}

class _Office extends StatelessWidget {
  const _Office(this.office, {required this.tap, required this.isWatched});

  final Json office;
  final Tap tap;

  /// The clock looks, so that nothing wrong is known and not only not found.
  final bool isWatched;

  Tap get _there =>
      (link) => tap(link == null ? null : '$link?office=${office['id']}');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => opsSay(strings, 'beside.$key');
    final counts = mapOrNull(office['counts']);
    final held = mapOrNull(office['held']);
    final needs = counts == null ? const <String>[] : needsNow(counts);
    final wrong = [
      for (final key in needs)
        if (toneOfCount(key) != null) key,
    ];
    final waits = [
      for (final key in needs)
        if (toneOfCount(key) == null) key,
    ];

    return RowsCard(
      title: isolated(inLanguage(strings, office['name'], office['name_ar']) ?? ''),
      note: [
        if (office['kind'] == 'group') t('group'),
        clockName(strings, office['clock']),
      ].join(strings.isArabic ? '، ' : ', '),
      rows: [
        if (held != null)
          _Line(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 4,
              children: [
                WarnLine(t('held.${held['scope']}.${held['kind']}')),
                Builder(builder: (context) => SinceWhen(since: held['since'])),
              ],
            ),
          ),
        if (counts == null)
          _Line(
            child: ProseText(
              saidIn(strings, office['why']) ?? t('notKnown'),
              style: Theme.of(context).textTheme.titleSmall,
            ),
          )
        else ...[
          if (wrong.isEmpty)
            _Line(
              child: isWatched
                  ? SaidMark(t('nothingWrong'), Signal.positive, Signs.check)
                  : FactRow(t('wrong'), value: t('notKnown'), quiet: true),
            ),
          for (final key in [...wrong, ...waits])
            CountLine(key, countIn(counts, key), tap: _there, tone: toneOfCount(key), how: false),
          _Line(child: _Beside(counts, tap: _there)),
          _Line(child: _cost(context, strings, t)),
        ],
      ],
      foot: [
        if (counts != null)
          if (_there('/workforce/tower') case final open?)
            LinkLine(opsPhone(strings, 'itsTower'), open),
      ],
    );
  }

  Widget _cost(BuildContext context, Strings strings, String Function(String) t) {
    final cost = mapOrNull(office['cost_today']);
    if (cost == null) {
      return ProseText(
        saidIn(strings, office['cost_why']) ?? '${t('cost')}: ${t('notKnown')}',
        style: Theme.of(context).textTheme.bodySmall,
      );
    }
    final unmeasured = (cost['unmeasured'] as num? ?? 0).toInt();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        FactRow(
          t('cost'),
          child: MoneyText(
            cost['total'],
            currency: '${cost['currency'] ?? 'USD'}',
            decimals: digitsFor([
              for (final part in const ['total', 'actual', 'estimated', 'held']) cost[part],
            ]),
          ),
        ),
        if (unmeasured > 0) QuietLine(strings.plural('workforce.ops.tower.unmeasured', unmeasured)),
      ],
    );
  }
}

/// How the office runs, small and beside each other, each a way to its list.
class _Beside extends StatelessWidget {
  const _Beside(this.counts, {required this.tap});

  final Json counts;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;

    return Wrap(
      spacing: 18,
      children: [
        for (final key in besideEachOther)
          Semantics(
            button: true,
            child: InkWell(
              onTap: tap(listOfCount(key)),
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 44, minWidth: 44),
                child: Center(
                  widthFactor: 1,
                  child: Text.rich(
                    TextSpan(
                      children: [
                        TextSpan(
                          text: countOf(context, countIn(counts, key)),
                          style: theme.titleSmall?.copyWith(
                            fontFeatures: const [FontFeature.tabularFigures()],
                          ),
                        ),
                        TextSpan(text: ' ${opsSay(strings, 'counts.$key')}'),
                      ],
                    ),
                    style: theme.bodySmall,
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }
}

class _Line extends StatelessWidget {
  const _Line({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) =>
      Padding(padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10), child: child);
}
