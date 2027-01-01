/// What may follow at the competitors and what we chose to do: what leads each of the two lists.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/duties.dart' show daysBetween, howFar;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show isoDay;
import '../../legal/compliance_pieces.dart' show LinkLine;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/charts.dart' show Bead, Beads;
import '../parts/figures.dart' show daysNamed;
import '../parts/said.dart';
import '../parts/standing_of.dart' show StageBar;
import 'rival_words.dart';
import 'rivals_changed.dart' show sentenceRow;

/// The kinds of what may follow, in the order of how much is known of them.
const kindsAhead = ['forecast', 'observed_change', 'anomaly', 'hypothesis', 'to_watch'];

Object? kindAhead(Json one) => mapOf(one['kind'])['value'];

/// What was counted, what does not fit and what is only supposed never look alike.
HueStep? hueOfOutlook(BuildContext context, Object? kind) => switch (kind) {
  'forecast' => context.hues.violet,
  'observed_change' => context.hues.sky,
  'anomaly' => context.hues.coral,
  'to_watch' => context.hues.amber,
  _ => null,
};

/// The days something is expected on, inside a sentence.
String? expectedDays(Strings strings, Json one) => one['expected_from'] == null
    ? null
    : daysNamed(strings, {
        'start': one['expected_from'],
        'end': one['expected_to'] ?? one['expected_from'],
      });

/// The rows of [all] by their kind, the best known first.
List<(Object?, List<Json>)> byKind(List<Json> all) => [
  for (final kind in {...kindsAhead, ...all.map(kindAhead)})
    if ([
          for (final one in all)
            if (kindAhead(one) == kind) one,
        ]
        case final some when some.isNotEmpty)
      (kind, some),
];

/// What is expected first and when. Where nothing is known well enough for a day, how many there are of which kind
/// and what that means. Under it a bead for each: full where it was counted, hatched where it was worked out ahead,
/// an outline where it is supposed or only watched.
class AheadLead extends StatelessWidget {
  const AheadLead(this.all, {super.key, required this.reader, this.grip});

  final List<Json> all;
  final RivalReader reader;
  final Cuts? grip;

  /// The one with the nearest day, among those that stand.
  static Json? nextOf(List<Json> all) => ([
    for (final one in all)
      if (one['expected_from'] != null && mapOf(one['state'])['value'] == 'current') one,
  ]..sort((a, b) => '${a['expected_from']}'.compareTo('${b['expected_from']}'))).firstOrNull;

  /// The kind whose meaning it says, where nothing is expected on a day.
  static Object? toldOf(List<Json> all) => nextOf(all) != null
      ? null
      : byKind(all).reduce((a, b) => b.$2.length > a.$2.length ? b : a).$1;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final next = nextOf(all);
    final kinds = byKind(all);
    final (kind, most) = kinds.reduce((a, b) => b.$2.length > a.$2.length ? b : a);
    final open = next == null
        ? null
        : reader.tap(context, '/strategy/changes?outlook=${next['id']}');

    return Tile(
      rank: Rank.lead,
      grip: grip,
      padding: grip == null ? Tile.room : Tile.room.copyWith(bottom: Space.three),
      title: rivalSays(context, 'ahead.title'),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          if (next != null) ...[
            MediaQuery.withClampedTextScaling(
              maxScaleFactor: 1.25,
              child: Text(
                sentenceRow(strings, sentenceOf(strings, next['said']) ?? ''),
                textAlign: readersEdge(context),
                style: context.type.headlineSmall,
              ),
            ),
            Text(
              rivalSays(context, 'ahead.expected', {'days': expectedDays(strings, next)}),
              style: context.type.bodyMedium,
            ),
          ] else ...[
            Wrap(
              crossAxisAlignment: WrapCrossAlignment.end,
              spacing: Space.two,
              children: [
                Digits(Decimal.tryParse('${most.length}'), style: FigureSize.lead.style(context)),
                Padding(
                  padding: const EdgeInsets.only(bottom: Space.two),
                  child: Text(
                    codedOf(strings, most.first['kind']) ?? '',
                    style: context.type.titleMedium,
                  ),
                ),
              ],
            ),
            ProseText(rivalSays(context, 'ahead.means.$kind')),
          ],
          if (open != null) LinkLine(rivalSays(context, 'changes.effect'), open),
          AboveGrip(
            grip,
            child: PartsBelow(spacing: Space.one, [
              Beads([
                for (final (kind, some) in kinds)
                  for (final _ in some)
                    (
                      hueOfOutlook(context, kind),
                      switch (kind) {
                        'forecast' => Bead.amiss,
                        'observed_change' || 'anomaly' => Bead.done,
                        _ => Bead.ahead,
                      },
                    ),
              ]),
              if (kinds.length > 1)
                Text(
                  [
                    for (final (_, some) in kinds)
                      '${codedOf(strings, some.first['kind'])}: ${isolated(formats.count(some.length))}',
                  ].join(strings.isArabic ? '، ' : ', '),
                  style: context.type.bodySmall,
                ),
            ]),
          ),
        ]),
      ),
    );
  }
}

/// The first that nobody can foretell yet: what to look at, what is missing for more, and the press that makes it
/// somebody's task.
class WatchFirst extends StatelessWidget {
  const WatchFirst(this.one, {super.key, required this.act, this.isTold = false, this.grip});

  final Json one;

  /// What it means that something is only watched is said on the page already.
  final bool isTold;
  final Widget act;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'ahead.$key', args);
    final instead = sentencesOf(strings, one['instead']);
    final quiet = [
      if (!isTold) t('means.to_watch'),
      if (expectedDays(strings, one) case final days?) t('expected', {'days': days}),
      if (instead.isNotEmpty) t('instead', {'why': instead.join(' ')}),
      if (sentenceOf(strings, one['out_of_date']) case final before?) ...[
        before,
        if (dayOf(context, one['worked_on']) case final day?)
          '${rivalSays(context, 'effect.workedOn')}: $day',
      ],
    ];

    return Tile(
      rank: Rank.signal,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          BesideGrip(
            grip,
            child: Text(
              strings('strategy.phone.rivals.watchFirst'),
              style: context.type.titleSmall,
            ),
          ),
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.25,
            child: Text(
              sentenceRow(strings, sentenceOf(strings, one['said']) ?? ''),
              textAlign: readersEdge(context),
              style: context.type.headlineSmall,
            ),
          ),
          if (sentencesOf(strings, one['limits']) case final limits when limits.isNotEmpty)
            ProseText(limits.join(' ')),
          if (quiet.isNotEmpty) ProseText(quiet.join('\n'), style: context.type.bodySmall),
          act,
        ]),
      ),
    );
  }
}

/// Where an answer stands on its way, in the order of its steps.
const answerSteps = ['chosen', 'carried_out', 'looked_at'];

/// The answers that still have a day before them, the nearest first.
List<Json> answersDue(List<Json> all) => [
  for (final one in all)
    if (one['review_on'] != null &&
        const {'chosen', 'carried_out'}.contains(mapOf(one['state'])['value']))
      one,
]..sort((a, b) => '${a['review_on']}'.compareTo('${b['review_on']}'));

/// The answer that is looked at next: its day and how far that is, what was chosen and because of what, and how
/// many of its steps are done.
class AnswerDue extends StatelessWidget {
  const AnswerDue(this.one, {super.key, required this.reader});

  final Json one;
  final RivalReader reader;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'answers.$key', args);
    final day = '${one['review_on']}'.substring(0, 10);
    final far = daysBetween(isoDay(Formats.toBusiness(DateTime.now())), day);
    final open = reader.tap(context, '/strategy/changes?view=answers&response=${one['id']}');

    return Tile(
      rank: Rank.lead,
      title: t('reviewOn'),
      onOpen: open == null ? null : (_) => open(),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          Text(dayOf(context, day) ?? '', style: FigureSize.lead.words(context)),
          Text(
            howFar(strings, far),
            style: context.type.bodyMedium?.copyWith(
              color: far < 0 ? context.hues.coral.ink : null,
            ),
          ),
          StageBar(
            steps: [
              for (final step in answerSteps) rivalSays(context, 'words.response_states.$step'),
            ],
            at: answerSteps.indexOf('${mapOf(one['state'])['value']}'),
          ),
          PartsBelow(spacing: Space.one, [
            Text(codedOf(strings, one['chosen']) ?? '', style: context.type.titleMedium),
            ProseText(sentenceRow(strings, sentenceOf(strings, one['about']) ?? '')),
          ]),
          if (one['because'] case final String why) QuoteText(why),
          Text(
            t('chosenBy', {
              'name': isolated('${one['chosen_by'] ?? strings('strategy.parts.notKnown')}'),
              'day': dayOf(context, one['chosen_at']),
            }),
            style: context.type.bodySmall,
          ),
        ]),
      ),
    );
  }
}
