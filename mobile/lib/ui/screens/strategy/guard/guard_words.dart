/// What the pages of the guardians share: their words, the colour of each code, and figures beside one another.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/strategy/guard_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' show Json, nameOf;
import '../../../../state/app_state.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../parts/facts.dart' show kindOf;
import '../parts/said.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';

const guardians = [
  'revenue',
  'profit',
  'customer',
  'inventory',
  'supplier',
  'cash',
  'market',
  'operational',
];
const severities = ['critical', 'high', 'medium', 'low'];
const incidentStates = ['open', 'taken', 'snoozed', 'muted', 'settled', 'closed'];
const remedyStates = ['waiting', 'approved', 'underway', 'done', 'measured', 'refused', 'dropped'];
const verdicts = ['right', 'false_alarm', 'known'];

/// Whom a page of the guardians is for: what it asks from, and what its reader may do.
class GuardDesk {
  GuardDesk(this.auth, this.filters, StrategySubject subject)
    : repository = GuardRepository(subject.desk);

  final AuthController auth;
  final FiltersController filters;
  final GuardRepository repository;

  bool get mayPrepare => auth.user?.can('strategy.prepare') ?? false;
  bool get mayAdminister => auth.user?.can('strategy.administer') ?? false;

  /// What a press on something that leads to [link] does. Null where the reader has no such page.
  VoidCallback? tap(BuildContext context, String? link) =>
      centerTap(context, link, auth: auth, filters: filters);

  /// Where a request that waits is read and decided.
  VoidCallback? toDecisions(BuildContext context) =>
      tap(context, '/strategy/decisions') ?? tap(context, '/legal/inbox');
}

String say(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.guard.$key', args);

String sayMany(BuildContext context, String key, Object? count, [Map<String, Object?>? args]) =>
    Strings.of(context).plural('strategy.guard.$key', shareOf(count)?.toInt() ?? 0, args);

String notKnown(BuildContext context) => Strings.of(context)('strategy.parts.notKnown');

String? sentence(BuildContext context, Object? said) => sentenceOf(Strings.of(context), said);

/// The words for a severity.
String gravity(BuildContext context, String severity) =>
    Strings.of(context)('strategy.parts.severity.$severity');

/// The name of a figure, as the register of figures calls it.
String figureName(BuildContext context, Object? one) =>
    nameOf(Strings.of(context), one) ?? notKnown(context);

String? moment(BuildContext context, Object? at) =>
    at is String ? formatsOf(context).dateTime(at) : null;

String? dayOf(BuildContext context, Object? on) =>
    on is String ? formatsOf(context).date(on) : null;

/// Two days as the guardians send them, `[from, to]`.
String? spanOf(BuildContext context, Object? days) => switch (days) {
  [final String from, final String to] => formatsOf(context).range(from, to),
  _ => null,
};

String countOf(BuildContext context, Object? number) => switch (shareOf(number)) {
  final value? => formatsOf(context).count(value),
  null => notKnown(context),
};

/// A share as it was worked out, with two places at the most.
String shareIn(BuildContext context, Object? percent) =>
    valueText(Strings.of(context), percent, 'percent') ?? notKnown(context);

/// A change in percent, or in points where the figure is a share itself. It says where it is not known.
String changeText(BuildContext context, Object? change, {bool inPoints = false}) {
  final value = change == null ? null : Decimal.tryParse('$change');
  if (value == null) return notKnown(context);
  final written = const MoneyFormat().format(
    value,
    decimals: placesOf(change).clamp(0, 1),
    signed: true,
  );

  return inPoints
      ? say(context, 'incident.points', {'value': isolated(written)})
      : isolated('$written%');
}

/// What a lever is moved by, with its sign.
String signedShare(BuildContext context, Object? percent) => switch (Decimal.tryParse('$percent')) {
  final value? => isolated(
    '${const MoneyFormat().format(value, decimals: placesOf(percent).clamp(0, 2), signed: true)}%',
  ),
  null => notKnown(context),
};

/// How many there are of each severity, the gravest first, without those there are none of.
List<(String, int)> openOf(Object? open) => [
  for (final severity in severities)
    if (shareOf(mapOf(open)[severity])?.toInt() ?? 0 case final count when count > 0)
      (severity, count),
];

int totalOf(Object? open) => openOf(open).fold(0, (sum, one) => sum + one.$2);

/// What was put off or muted is still there, and the gravest of it says how much that matters.
String? putOffOf(BuildContext context, Object? some) => totalOf(some) == 0
    ? null
    : sayMany(context, 'guardians.putOff', totalOf(some), {
        'worst': gravity(context, openOf(some).first.$1),
      });

Signal signalOfIncident(Object? state) => switch (state) {
  'open' => Signal.warning,
  'taken' => Signal.info,
  'settled' => Signal.positive,
  _ => Signal.none,
};

Signal signalOfRemedy(Object? state) => switch (state) {
  'waiting' || 'approved' || 'underway' || 'done' => Signal.info,
  'refused' => Signal.warning,
  _ => Signal.none,
};

Signal signalOfOutcome(Object? outcome) => switch (outcome) {
  'reached' => Signal.positive,
  'partly' => Signal.info,
  'missed' => Signal.warning,
  'worse' => Signal.danger,
  _ => Signal.none,
};

Signal signalOfClue(Object? role) => switch (role) {
  'supports' => Signal.info,
  'contradicts' || 'alternative' => Signal.warning,
  _ => Signal.none,
};

Signal signalOfCheck(Object? state) => switch (state) {
  'good' || 'nothing' => Signal.positive,
  'found' || 'held' || 'set_aside' => Signal.warning,
  'failed' => Signal.danger,
  _ => Signal.none,
};

Signal signalOfSource(Object? state) => switch (state) {
  'read' => Signal.positive,
  'arriving' => Signal.info,
  'stale' || 'never' => Signal.warning,
  'failed' => Signal.danger,
  _ => Signal.none,
};

Signal signalOfProposal(Object? state) => switch (state) {
  'suggested' || 'proposed' => Signal.info,
  'adopted' => Signal.positive,
  'refused' => Signal.warning,
  _ => Signal.none,
};

/// How the server names the kind of a figure, as a part of the center draws it.
MetricKind kindIn(Object? kind, Metric metric) =>
    kind == 'percentage' ? MetricKind.percent : kindOf({'kind': kind}, metric);

/// A few figures about one thing under one another. Why one is missing stands beneath, once, and names it
/// where it is not true of all of them.
class FiguresOf extends StatelessWidget {
  const FiguresOf(this.figures, {super.key, this.kind, this.beneath = const []});

  /// What each is called and the figure as the server sent it.
  final List<(String, Object?)> figures;
  final Object? kind;

  /// Rows that stand with them.
  final List<Widget> beneath;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final read = [for (final (label, figure) in figures) (label, Metric.from(figure))];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        for (final (label, metric) in read)
          FigureRow(
            start: Text(label, style: small),
            end: MetricText(metric, kind: kindIn(kind, metric)),
          ),
        ...beneath,
        SaidLines(notesOf(strings, read), isQuiet: true),
      ],
    );
  }
}

/// Why some of these figures are missing and what others rest on, each sentence once.
List<String> notesOf(Strings strings, List<(String, Metric)> figures) => [
  for (final note in figureNotes(figures, strings, basis: true))
    note.all
        ? note.text
        : '${note.labels.map(isolated).join(strings.isArabic ? '، ' : ', ')}: ${note.text}',
];

/// Which data were looked at: whether they were read, when last, and since when they are known.
class SourcesCard extends StatelessWidget {
  const SourcesCard(this.sources, {super.key, required this.title, this.note});

  final List<Json> sources;
  final String title;
  final String? note;

  /// The server's words for a source stand inside sentences too, so they begin small. Here they begin a row.
  static String _opening(String? words) =>
      words == null || words.isEmpty ? '' : '${words[0].toUpperCase()}${words.substring(1)}';

  @override
  Widget build(BuildContext context) => RowsCard(
    title: title,
    note: note,
    empty: say(context, 'guardians.noSources'),
    rows: [
      for (final one in sources)
        RowTile(
          title: _opening(sentence(context, one['name'])),
          chips: [
            StateChip(_opening(sentence(context, one['state_said'])), signalOfSource(one['state'])),
          ],
          lines: [
            '${say(context, 'guardians.read')}: '
                '${isolated(moment(context, one['last_read']) ?? say(context, 'guardians.neverRead'))}',
            '${say(context, 'guardians.from')}: '
                '${isolated(dayOf(context, one['read_back_to']) ?? notKnown(context))}',
          ],
        ),
    ],
  );
}
