/// The piece a meeting of the board is led by: what it came to, over how far apart its options are, and what comes next.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/compliance_pieces.dart' show LinkLine, PageAct;
import '../look/look_words.dart' show WhileUnderWay;
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/said.dart';
import 'board_forms.dart';
import 'board_words.dart';

/// Where a question can stand, what is still open first.
const stagesInOrder = [
  'awaiting_approval',
  'under_review',
  'reopened',
  'deferred',
  'open',
  'draft',
  'approved',
  'in_progress',
  'closed',
  'outcome_measured',
  'rejected',
];

bool isUnsettled(Json decision) => const {
  'awaiting_approval',
  'under_review',
  'reopened',
  'deferred',
  'open',
  'draft',
}.contains(decision['state']);

/// What waits for somebody is amber, what lies before the board sky, what was decided teal, and what was refused coral. An
/// outline is what nobody works on by now.
HueStep? hueOfStage(String stage, Spectrum hues) => switch (stage) {
  'awaiting_approval' || 'reopened' => hues.amber,
  'under_review' => hues.sky,
  'approved' || 'in_progress' || 'outcome_measured' => hues.teal,
  'rejected' => hues.coral,
  _ => null,
};

HueStep? hueOfMeeting(Json session, BuildContext context) =>
    session['state'] == 'failed' ? context.hues.coral : context.hues.sky;

/// The questions of some meetings, each once, the one that was heard last first.
List<Json> heardQuestions(List<Json> sessions) => {
  for (final decision in [for (final one in sessions) ?mapOrNull(one['decision'])])
    '${decision['id']}': decision,
}.values.toList();

/// The option the others are held against has an outline, and each that somebody wrote a hue of its own.
Map<String, HueStep?> huesOfOptions(List<Json> options, Spectrum hues) {
  final own = [hues.violet, hues.azure, hues.aqua, hues.mute];
  var at = 0;

  return {
    for (final one in options)
      '${one['key']}': one['is_nothing'] == true ? null : own[at++ % own.length],
  };
}

String? pointsSaid(Strings strings, Object? value) => switch (pointsText(strings, value)) {
  final said? => isolated(said),
  null => null,
};

class SessionLead extends StatelessWidget {
  const SessionLead(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final BoardDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final open = desk.tap(context, '/strategy/decisions/${one['decision_id']}');

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: isolated(words.title(one['decision'])),
      onOpen: open == null ? null : (_) => open(),
      openSays: words('answer.toDecision'),
      padding: Tile.room.copyWith(bottom: grip == null ? null : 62),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (one['state'] == 'heard')
              ..._cameTo(context, words)
            else ...[
              WhileUnderWay(isOn: isUnderWay(one)),
              LargeSentence(
                words(
                  isUnderWay(one)
                      ? 'session.underWay'
                      : one['state'] == 'failed'
                      ? 'session.failed'
                      : 'voices.notHeard',
                ),
                style: context.type.headlineMedium,
              ),
              const SizedBox(height: Space.two),
              ProseText(
                words(isUnderWay(one) ? 'session.underWayBody' : 'session.failedBody'),
                style: context.type.bodySmall,
              ),
            ],
          ],
        ),
      ),
    );
  }

  List<Widget> _cameTo(BuildContext context, BoardWords words) {
    final result = mapOrNull(one['result']);
    if (result == null) {
      return [
        LargeSentence(
          words(one['result_withheld'] == true ? 'answer.withheld' : 'answer.none'),
          style: context.type.headlineSmall,
        ),
      ];
    }
    final confidence = mapOf(result['confidence']);
    final repeated = {for (final said in listOf(confidence['because'])) mapOf(said)['text']};

    return [
      LargeSentence(
        result['recommended'] == null
            ? words('answer.noRecommendation')
            : words('answer.recommends', {'what': isolated('${result['recommended_name']}')}),
        style: context.type.headlineMedium,
      ),
      const SizedBox(height: Space.two),
      SaidLines([
        for (final said in listOf(result['why']))
          if (!repeated.contains(mapOf(said)['text'])) said,
      ]),
      if (confidence.isNotEmpty) ConfidenceNote(confidence),
      const SizedBox(height: Space.three),
      OptionsOnScale(result, voices: rowsOf(one['voices'])),
    ];
  }
}

/// The options on one line of nought to a hundred: where each stands, between what it could come to if all that is not
/// known went against it or for it, and which voices speak for or against it.
class OptionsOnScale extends StatelessWidget {
  const OptionsOnScale(this.result, {super.key, this.voices = const []});

  final Json result;
  final List<Json> voices;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final strings = words.strings;
    final options = rowsOf(result['options']);
    final hues = huesOfOptions(options, context.hues);
    String word(String key, [Json? args]) => words('matrix.$key', args);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final one in options)
          () {
            final key = one['key'];
            final blockers = listOf(one['blockers']);
            String named(bool Function(Json voice) does) => words.list([
              for (final voice in voices)
                if (does(voice)) words.named(voice['name']),
            ]);
            final speakFor = named((v) => v['position'] == 'for' && v['option'] == key);
            final against = named((v) => listOf(v['against']).contains(key));

            return FoldRow(
              name: isolated('${one['name']}'),
              lead: PointLight(hues['$key']),
              // With a figure in every row the lines under them are of one length, and one scale.
              figureText: pointsSaid(strings, one['score']) ?? words.notKnown,
              about: [
                if (one['score'] == null) word(blockers.isNotEmpty ? 'blocked' : 'tooLittle'),
                if (speakFor.isNotEmpty) strings('strategy.phone.room.forIt', {'who': speakFor}),
                if (against.isNotEmpty) strings('strategy.phone.room.againstIt', {'who': against}),
              ].join(' '),
              beneath: one['lowest'] == null && one['score'] == null
                  ? null
                  : OptionScale(one, hue: hues['$key']),
              within: (_) => KnownOfOption(one),
            );
          }(),
      ],
    );
  }
}

/// What stands in the way of an option, how much of it is known, and what it could come to.
class KnownOfOption extends StatelessWidget {
  const KnownOfOption(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final strings = words.strings;
    final blockers = listOf(one['blockers']);
    String word(String key, [Json? args]) => words('matrix.$key', args);
    String of(String name, String value) =>
        strings('strategy.parts.says', {'name': name, 'value': value});

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (blockers.isNotEmpty) SaidLines(blockers, isInTheWay: true),
        Pairs([
          if (shareText(one['coverage']) case final share?) (word('known'), share),
          if (one['lowest'] != null)
            (
              word('span'),
              one['lowest'] == one['highest']
                  ? word('fixed')
                  : word('between', {
                      'low': pointsSaid(strings, one['lowest']) ?? words.notKnown,
                      'high': pointsSaid(strings, one['highest']) ?? words.notKnown,
                    }),
            ),
        ]),
        ProseText(
          [
            of(word('score'), word('scoreNote')),
            if (one['lowest'] != null && one['lowest'] != one['highest'])
              of(word('span'), word('spanNote')),
          ].join('. '),
          style: context.type.bodySmall?.copyWith(color: context.shades.text3),
        ),
      ],
    );
  }
}

/// Where one option stands between nought and a hundred, and between what it could come to. It rises with the reading.
class OptionScale extends StatelessWidget {
  const OptionScale(this.option, {super.key, required this.hue});

  final Json option;
  final HueStep? hue;

  @override
  Widget build(BuildContext context) {
    double? at(Object? value) => shareOf(value)?.toDouble().clamp(0, 100);
    final low = at(option['lowest']);
    final high = at(option['highest']);
    final score = at(option['score']);
    final own = hue?.hue ?? context.shades.text3;
    const tall = Space.three;

    return ExcludeSemantics(
      child: SizedBox(
        height: tall,
        child: LayoutBuilder(
          builder: (context, room) {
            final wide = room.maxWidth - tall;
            double x(double value) => value / 100 * wide;

            return Stack(
              alignment: AlignmentDirectional.centerStart,
              children: [
                Container(
                  height: 2,
                  decoration: BoxDecoration(
                    color: context.shades.line,
                    borderRadius: BorderRadius.circular(1),
                  ),
                ),
                if (low != null && high != null)
                  PositionedDirectional(
                    start: x(low),
                    width: x(high) - x(low) + tall,
                    top: tall / 4,
                    height: tall / 2,
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        color: own.withValues(alpha: 0.38),
                        borderRadius: BorderRadius.circular(tall / 4),
                      ),
                    ),
                  ),
                if (score != null) PositionedDirectional(start: x(score), child: PointLight(hue)),
              ],
            );
          },
        ),
      ),
    );
  }
}

/// What the page asks for next, on the ground of the signal, or null where nothing does: the board called again, one of
/// the options chosen, or somebody asked to find out what is not known.
Widget Function(Cuts? grip)? nextOf(BuildContext context, BoardDesk desk, Json one) {
  final words = BoardWords(context);
  final decision = mapOf(one['decision']);
  final isOlder = one['state'] == 'heard' && one['asks_the_same_still'] == false;
  final result = mapOrNull(one['result']);

  if ((one['state'] == 'failed' || isOlder) &&
      decision['state'] == 'under_review' &&
      desk.can(mayPrepare)) {
    final again = convokes(desk, words, idOf(one['decision_id']), 'convokeAgain');

    return (grip) => _Next(
      grip,
      head: words(isOlder ? 'session.older' : 'session.failed'),
      says: words(isOlder ? 'session.olderBody' : 'session.failedBody'),
      act: again.label,
      onAct: () => again.form!(context),
    );
  }
  if (isOlder) {
    return (grip) => _Next(grip, head: words('session.older'), says: words('session.olderBody'));
  }
  final gaps = rowsOf(result?['gaps']);
  // It waits for a yes without an answer of the board: what is not known is what the yes has to bear.
  if (decision['state'] == 'awaiting_approval' &&
      result?['recommended'] == null &&
      gaps.isNotEmpty) {
    return (grip) => GapsDeck(one, desk: desk, grip: grip);
  }
  if (result == null || decision['state'] != 'under_review') return null;
  final open = desk.tap(context, '/strategy/decisions/${one['decision_id']}');
  if (result['recommended'] != null) {
    return (grip) => _Next(
      grip,
      head: words('answer.recommended'),
      says: words('answer.nextChoose'),
      act: words('answer.toDecision'),
      onAct: open,
    );
  }

  return (grip) => gaps.isEmpty
      ? _Next(grip, head: words('answer.notRecommended'), says: words('answer.nextSettle'))
      : GapsDeck(one, desk: desk, grip: grip);
}

class _Next extends StatelessWidget {
  const _Next(this.grip, {required this.head, required this.says, this.act, this.onAct});

  final Cuts? grip;
  final String head;
  final String says;
  final String? act;
  final VoidCallback? onAct;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          BesideGrip(grip, child: Text(head, style: context.type.labelLarge)),
          const SizedBox(height: Space.three),
          ProseText(says, style: context.type.bodyLarge),
          if (act != null && onAct != null) ...[
            const SizedBox(height: Space.four),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(act!, kind: ActKind.main, onPressed: onAct),
            ),
          ],
        ],
      ),
    ),
  );
}

/// What a gap is about: the option by its name, and what it is judged by.
String aboutGap(BoardWords words, Json session, Json gap) => words.line([
  if (optionName(mapOf(session['version']), gap['option']) case final name?)
    words('open.ofOption', {'name': isolated(name)}),
  if (gap['part'] case final String part
      when words.strings.or('strategy.board.criteria.$part', '').isNotEmpty)
    words('criteria.$part'),
]);

/// Somebody is asked to find out what is not known, with the gap in its own words as the name of the work.
PageAct giveGap(BoardDesk desk, BoardWords words, Object? session, [Json? gap]) => giveWork(
  desk,
  words,
  (sent) => desk.repository.settle(idOf(session), sent),
  label: gap == null ? null : words('open.give'),
  title: gap == null ? null : words.said(gap['said']) ?? '',
);

/// What stands between the board and an answer, one gap at a time.
class GapsDeck extends StatelessWidget {
  const GapsDeck(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final BoardDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final gaps = rowsOf(mapOf(one['result'])['gaps']);
    final gives = desk.can(mayPrepare);
    final isNext = mapOf(one['decision'])['state'] == 'under_review';

    return Matters(
      [
        for (final (at, gap) in gaps.indexed)
          Matter(
            key: at,
            what: words.said(gap['said']) ?? '',
            kind: aboutGap(words, one, gap),
            why: isNext ? words('answer.nextSettle') : null,
            yes: gives
                ? Answer(words('open.give'), Signs.personCheck, () async {
                    await giveGap(desk, words, one['id'], gap).form!(context);

                    // It is not known until somebody finds out, so it stays.
                    return false;
                  })
                : null,
          ),
      ],
      title: words('open.title'),
      emptySays: words('open.none'),
      grip: grip,
      allSays: words.strings('statistics.showAll', {'n': '${gaps.length}'}),
      onAll: () => openSheet<void>(
        context,
        title: words('open.title'),
        about: words('open.subtitle'),
        builder: (_) => GapRows(one, desk: desk),
      ),
    );
  }
}

/// All that is not known of the options, a row each, with the press that gives it to somebody.
class GapRows extends StatelessWidget {
  const GapRows(this.one, {super.key, required this.desk});

  final Json one;
  final BoardDesk desk;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final gives = desk.can(mayPrepare);

    return ShortList([
      for (final gap in rowsOf(mapOf(one['result'])['gaps']))
        EntryRow(
          name: words.said(gap['said']) ?? '',
          about: aboutGap(words, one, gap),
          beneath: gives
              ? Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: LinkLine(
                    words('open.give'),
                    () => giveGap(desk, words, one['id'], gap).form!(context),
                  ),
                )
              : null,
        ),
    ]);
  }
}
