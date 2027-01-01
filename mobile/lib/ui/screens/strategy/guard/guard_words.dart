/// What the pages of the guardians share: their words, the colour of each code, and figures beside one another.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/strategy/guard_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, nameOf;
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../parts/said.dart';
import '../parts/told.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';

export '../parts/told.dart';

const guardians = [
  'revenue',
  'profit',
  'customer',
  'inventory',
  'supplier',
  'cash',
  'market',
  'operational',
  'sources',
  'marketing',
  'commerce',
  'treasury',
  'supply',
  'technology',
  'excellence',
  'enterprise',
];
const severities = ['critical', 'high', 'medium', 'low'];
const incidentStates = ['open', 'taken', 'snoozed', 'muted', 'settled', 'closed'];
const remedyStates = ['waiting', 'approved', 'underway', 'done', 'measured', 'refused', 'dropped'];
const verdicts = ['right', 'false_alarm', 'known', 'not_worth_it'];

/// Whom a page of the guardians is for: what it asks from, and what its reader may do.
class GuardDesk {
  GuardDesk(this.auth, this.filters, StrategySubject subject)
    : repository = GuardRepository(subject.desk);

  final AuthController auth;
  final FiltersController filters;
  final GuardRepository repository;

  bool get mayPrepare => auth.user?.can('strategy.prepare') ?? false;
  bool get mayApprove => auth.user?.can('strategy.approve') ?? false;
  bool get mayAdminister => auth.user?.can('strategy.administer') ?? false;

  /// What a press on something that leads to [link] does. Null where the reader has no such page.
  VoidCallback? tap(BuildContext context, String? link) =>
      centerTap(context, link, auth: auth, filters: filters);

  /// Where a request that waits is read and decided.
  VoidCallback? toDecisions(BuildContext context) =>
      tap(context, '/strategy/decisions') ?? tap(context, '/legal/inbox');
}

/// What a guardian costs in a day, in the words of the web. Seconds become minutes once there are enough of them.
String? costOfADay(BuildContext context, Object? told) {
  final costs = mapOrNull(told);
  final seconds = shareOf(
    costs?['seconds_a_day'] is String
        ? num.tryParse('${costs?['seconds_a_day']}')
        : costs?['seconds_a_day'],
  );
  if (costs == null || seconds == null) return null;
  final isLong = seconds >= 90;
  final time = (seconds / (isLong ? 60 : 1)).round();

  return [
    say(context, isLong ? 'guardian.costMinutes' : 'guardian.costSeconds', {
      'questions': countOf(context, costs['questions']),
      'looks': countOf(context, costs['looks_at_most']),
      'time': countOf(context, time < 1 ? 1 : time),
    }),
    say(context, costs['is_measured'] == true ? 'guardian.costMeasured' : 'guardian.costEstimated'),
    say(context, 'guardian.costNothingOutside'),
  ].join(' ');
}

String say(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.guard.$key', args);

String sayMany(BuildContext context, String key, Object? count, [Map<String, Object?>? args]) =>
    Strings.of(context).plural('strategy.guard.$key', shareOf(count)?.toInt() ?? 0, args);

/// The name of a figure, as the register of figures calls it.
String figureName(BuildContext context, Object? one) =>
    nameOf(Strings.of(context), one) ?? notKnown(context);

/// Two days as the guardians send them, `[from, to]`.
String? spanOf(BuildContext context, Object? days) => switch (days) {
  [final String from, final String to] => formatsOf(context).range(from, to),
  _ => null,
};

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

/// Which data were looked at: whether they were read, when last, and since when they are known.
class SourcesCard extends StatelessWidget {
  const SourcesCard(this.sources, {super.key, required this.title, this.note});

  final List<Json> sources;

  /// None where the line it lies behind says it.
  final String? title;
  final String? note;

  /// The server's words for a source stand inside sentences too, so they begin small. Here they begin a row.
  static String _opening(String? words) =>
      words == null || words.isEmpty ? '' : '${words[0].toUpperCase()}${words.substring(1)}';

  @override
  Widget build(BuildContext context) {
    String read(Json one) =>
        '${say(context, 'guardians.read')}: '
        '${isolated(moment(context, one['last_read']) ?? say(context, 'guardians.neverRead'))}';
    String from(Json one) =>
        '${say(context, 'guardians.from')}: '
        '${isolated(dayOf(context, one['read_back_to']) ?? notKnown(context))}';
    String state(Json one) => _opening(sentence(context, one['state_said']));
    // What is the same of every one of them is said once over them, and a row says what differs.
    bool isShared(String Function(Json) says) =>
        sources.length > 1 && sources.map(says).toSet().length == 1;
    final shared = [
      for (final says in [state, read, from])
        if (isShared(says)) says(sources.first),
    ];

    return RowsCard(
      title: title,
      note: note == null && shared.isEmpty ? null : [?note, ...shared].join('\n'),
      empty: say(context, 'guardians.noSources'),
      rows: [
        for (final one in sources)
          RowTile(
            title: _opening(sentence(context, one['name'])),
            chips: [if (!isShared(state)) StateChip(state(one), signalOfSource(one['state']))],
            lines: [
              for (final says in [read, from])
                if (!isShared(says)) says(one),
            ],
          ),
      ],
    );
  }
}
