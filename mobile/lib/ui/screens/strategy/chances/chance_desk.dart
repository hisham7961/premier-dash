/// How an opportunity and a paper on one are said, and what every page about them hands on: who may do what,
/// where a link leads, and what a form chooses from.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/chances_repository.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/cross_border.dart' show percentText;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/coded.dart';
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../strategy_links.dart';

/// The way from the first sign to what was learned. Three others end it before that.
const journey = [
  'discover',
  'qualify',
  'research',
  'evaluate',
  'simulate',
  'plan',
  'awaiting_approval',
  'approved',
  'in_progress',
  'completed',
  'outcome_review',
  'learned',
];
const ended = ['rejected', 'deferred', 'abandoned'];

const _signals = {
  // Stages.
  'awaiting_approval': Signal.warning,
  'in_progress': Signal.info,
  'completed': Signal.positive,
  'learned': Signal.positive,
  // Steps, and the state of a paper.
  'approved': Signal.positive,
  'waiting': Signal.info,
  'refused': Signal.danger,
  // What a paper comes to.
  'go': Signal.positive,
  'no_go': Signal.danger,
  'open': Signal.warning,
  'out_of_date': Signal.warning,
  // What was measured, and how one came out.
  'within': Signal.positive,
  'better': Signal.positive,
  'worse': Signal.danger,
  'reached': Signal.positive,
  'partly': Signal.warning,
  'missed': Signal.danger,
  // What the center asked.
  'found': Signal.positive,
  'held': Signal.info,
  'unavailable': Signal.warning,
  'failed': Signal.danger,
  // How strong a sign is.
  'strong': Signal.positive,
  'fair': Signal.info,
  // How something is known.
  'verified': Signal.positive,
  'quoted': Signal.info,
  'observed': Signal.info,
  'assumed': Signal.warning,
};

class ChanceDesk extends CodedWords {
  ChanceDesk({
    required Strings strings,
    required this.auth,
    required this.filters,
    required this.repository,
    this.isNarrowed = false,
    this.choices = const {},
  }) : super(strings, 'chances');

  final AuthController auth;
  final FiltersController filters;
  final ChancesRepository repository;

  /// The page is narrowed by the filters over it.
  final bool isNarrowed;

  /// `GET opportunities/choices`. Empty for whoever may only read.
  final Json choices;

  bool may(String permission) => auth.user?.can(permission) == true;

  bool get mayPrepare => may('strategy.prepare');

  VoidCallback? tap(BuildContext context, String address) =>
      centerTap(context, address, auth: auth, filters: filters);

  Widget chip(Object? coded) =>
      StateChip(label(coded) ?? notKnown, _signals[wordOf(coded)] ?? Signal.none);

  String title(Object? one) =>
      inLanguage(strings, mapOf(one)['title'], mapOf(one)['title_ar']) ?? '';

  String? country(Object? code) => code == null ? null : countryName(strings, code);

  /// `{amount, currency}` inside a sentence.
  String? sum(Object? sum) => amount(mapOf(sum)['amount'], mapOf(sum)['currency']);

  /// What was measured, in money or in pieces.
  String? measured(Object? value, Object? currency) => value == null
      ? null
      : currency == null
      ? count(value)
      : amount(value, currency);

  /// The place in the order with how much is known, or why there is none. Never one without the other.
  String priority(Json score) => switch (pointsText(strings, score['value'])) {
    null => sentenceOf(strings, score['why_none']) ?? t('priority.none'),
    final points => t('priority.is', {
      'value': named(points),
      'share': shareText(score['coverage']) ?? notKnown,
    }),
  };

  List<(String, String, String?)> options(String list, {Object? only}) =>
      optionsIn(choices[list], only: only);

  /// Who can be given something. Whoever has it now stays among them, also after they left the company.
  List<(String, String, String?)> people([Json? holds]) => [
    for (final one in [
      ...rowsOf(choices['people']),
      if (holds != null && !rowsOf(choices['people']).any((one) => one['id'] == holds['id'])) holds,
    ])
      ('${one['id']}', '${one['name']}', null),
  ];

  /// A figure a condition of a paper is about, in its own measure: money, a share of what was put in, or
  /// months.
  String? comesTo(Object? measure, Object? value, Object? currency) => value == null
      ? null
      : const ['irr', 'roi'].contains(measure)
      ? percentText(value)
      : measured(
          value,
          const ['npv', 'lowest_cash', 'net_cash', 'profit'].contains(measure) ? currency : null,
        );
}

/// An opportunity in a list: what it is, what comes next, and at the end its place in the order with how much is known.
/// Why it has no place is said here only where the list does not say it for all of them.
class ChanceRow extends StatelessWidget {
  const ChanceRow(this.desk, this.one, {super.key, this.hasStage = true, this.usual});

  final ChanceDesk desk;
  final Json one;
  final bool hasStage;

  /// What the list says once under its rows of those that have no place.
  final String? usual;

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('pipeline.$key', args);
    final (owner, step, on) = (mapOrNull(one['owner']), one['next_step'], one['next_step_on']);
    final score = mapOf(one['score']);
    final points = pointsText(desk.strings, score['value']);
    final whyNone = sentenceOf(desk.strings, score['why_none']);
    // What was only just found is so in most rows, and that nobody has it goes without saying.
    final isFound = wordOf(one['stage']) == journey.first;
    final blockers = sentencesOf(desk.strings, one['blockers']);
    String plain(String words) => words.replaceFirst(RegExp(r'\.$'), '');

    final ahead = [
      if (one['deferred_until'] case final until?) plain(t('deferred', {'day': desk.day(until)})),
      if (step != null)
        plain(
          t(on == null ? 'next' : 'nextOn', {'step': named(plain('$step')), 'day': desk.day(on)}),
        ),
      if (owner != null)
        plain(t('of', {'name': named(owner['name'])}))
      else if (!isFound)
        plain(t('nobody')),
    ];

    return EntryRow(
      name: isolated(desk.title(one)),
      about: beside(desk.strings, [
        for (final (at, words) in [
          if (hasStage && !isFound) ?desk.label(one['stage']),
          ?desk.label(one['type']),
          // A name keeps its capital.
          if (desk.country(one['country']) case final country?) isolated(country),
          if (one['reopened'] == true) t('reopened'),
          // Of those that have no place, one that is not as most are says why, or how far it is known.
          if (points == null && usual == null)
            whyNone ?? desk.t('priority.none')
          else if (points == null && whyNone != usual)
            score['coverage'] == null
                ? whyNone ?? desk.t('priority.none')
                : t('known', {'share': shareText(score['coverage']) ?? desk.notKnown}),
        ].indexed)
          at == 0 ? words : amidLine(words),
      ]),
      figureText: points,
      under: points == null
          ? null
          : t('known', {'share': shareText(score['coverage']) ?? desk.notKnown}),
      beneath: blockers.isEmpty && ahead.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (ahead.isNotEmpty)
                  ProseText(
                    beside(desk.strings, [
                      for (final (at, words) in ahead.indexed) at == 0 ? words : amidLine(words),
                    ]),
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  ),
                for (final line in blockers)
                  ProseText(
                    t('inTheWay', {'what': line}),
                    style: context.type.bodySmall?.copyWith(color: context.shades.critical),
                  ),
              ],
            ),
      goesOn: true,
      onTap: desk.tap(context, '/strategy/pipeline/${one['id']}'),
    );
  }
}

/// The opportunities that are here, and once under them why most of them have no place in the order.
class ChanceRows extends StatelessWidget {
  const ChanceRows(this.rows, {super.key, required this.desk, required this.hasStages});

  final List<Json> rows;
  final ChanceDesk desk;
  final bool hasStages;

  @override
  Widget build(BuildContext context) {
    final whys = <String, int>{};
    for (final one in rows) {
      final score = mapOf(one['score']);
      if (score['value'] != null) continue;
      if (sentenceOf(desk.strings, score['why_none']) case final why?) {
        whys[why] = (whys[why] ?? 0) + 1;
      }
    }
    final usual = whys.entries
        .where((one) => one.value > 1)
        .fold<MapEntry<String, int>?>(
          null,
          (most, one) => most == null || one.value > most.value ? one : most,
        );

    return Tile(
      padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.two),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in rows)
            ChanceRow(desk, one, key: ValueKey(one['id']), hasStage: hasStages, usual: usual?.key),
          if (usual != null)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: Space.two),
              child: ProseText(
                desk.t('pipeline.usualScore', {'what': usual.key}),
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
            ),
        ],
      ),
    );
  }
}

/// A paper in a list: whether what was asked is met, what it lacks, how much money it needs at once, and
/// whether its newest version was read.
class PaperRow extends StatelessWidget {
  const PaperRow(this.desk, this.one, {super.key, this.ofOne = false});

  final ChanceDesk desk;
  final Json one;

  /// They are all about the opportunity in view, which is not named again.
  final bool ofOne;

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('papers.$key', args);
    final (verdict, gaps) = (mapOrNull(one['verdict']), mapOf(one['gaps']));
    final lacking = rowsOf(gaps['rows']).length;

    return RowTile(
      title: isolated('${one['name']}'),
      chips: [
        if (verdict != null) desk.chip(verdict),
        if (one['review'] != null) desk.chip(one['review']),
      ],
      lines: [
        if (!ofOne && one['opportunity'] != null) isolated(desk.title(one['opportunity'])),
        if (lacking > 0) desk.many('papers.lacks', lacking),
        if (gaps['withheld'] == true) desk.strings('strategy.parts.region.withheld'),
        desk.says(t('columns.needed'), desk.sum(one['needed']) ?? t('notWorkedOut')),
        if (((one['round'] as num?) ?? 1) > 1) t('round', {'n': desk.count(one['round'])}),
        if (one['written_on'] case final String at)
          t('writtenAs', {'n': desk.count(one['version']), 'when': desk.time(at)}),
        if (one['out_of_date'] != null) sentenceOf(desk.strings, one['out_of_date']),
      ],
      onTap: desk.tap(context, '/strategy/papers/${one['id']}'),
    );
  }
}
