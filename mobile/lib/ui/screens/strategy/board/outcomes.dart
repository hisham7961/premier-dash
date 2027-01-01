/// What came of a decision against what was expected of it, and what was learned: on the page of the question and on the
/// one that looks back at all of them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import 'board_forms.dart';
import 'board_words.dart';

/// As expected or better is teal, worse coral. An outline is one nobody can tell.
HueStep? hueOfOutcome(Object? outcome, Spectrum hues) => switch (outcome) {
  'as_expected' || 'better' => hues.teal,
  'worse' => hues.coral,
  _ => null,
};

/// How far it lay from what was expected, as an amount and as a share of it.
String? apartSaid(BoardWords words, Json one, {bool withAmount = false}) {
  final amount = words.amount(one['variance'], mapOf(one['measure']));
  final share = words.percent(one['off_percent'], signed: true, most: 1);

  return switch ((amount, share)) {
    (final amount?, final share?) when withAmount => '$amount ($share)',
    _ => withAmount ? amount ?? share : share ?? amount,
  };
}

/// What else of the company fell into the same days: it may have moved the figure as well.
List<String> besideSaid(BoardWords words, Json one) => [
  if (listOf(one['beside']).length case final count when count > 0)
    words.counted('outcome.beside', count),
  if (one['beside_withheld'] == true) words('outcome.besideWithheld'),
];

/// One line from the least to the most of it: a ring where it was expected, a ball where it came, the way between them
/// whole, and a small mark where it stood before. It rises with the reading, as every amount does.
class OutcomeLane extends StatelessWidget {
  const OutcomeLane(this.one, {super.key, this.hue});

  final Json one;

  /// Of the ball. On a block of colour it takes the ink of the block.
  final HueStep? hue;

  static const double _tall = Space.six;

  @override
  Widget build(BuildContext context) {
    double? of(Object? value) => shareOf(value)?.toDouble();
    final expected = of(one['expected']);
    final came = of(mapOf(one['after'])['value']);
    final before = of(mapOf(one['before'])['value']);
    final all = [?expected, ?came, ?before];
    if (all.isEmpty) return const SizedBox.shrink();
    final low = all.reduce((a, b) => a < b ? a : b);
    final high = all.reduce((a, b) => a > b ? a : b);
    // Where all of them stand at one place they stand in the middle.
    double at(double value) => high == low ? 0.5 : (value - low) / (high - low);
    final own = hue?.hue ?? context.shades.text;

    return ExcludeSemantics(
      child: SizedBox(
        height: _tall,
        child: LayoutBuilder(
          builder: (context, room) {
            double x(double value) => at(value) * (room.maxWidth - _tall);
            Widget mark(double value, Widget child) => PositionedDirectional(
              start: x(value),
              width: _tall,
              top: 0,
              bottom: 0,
              child: Center(child: child),
            );

            return Stack(
              alignment: AlignmentDirectional.centerStart,
              children: [
                Container(
                  height: Space.three,
                  decoration: BoxDecoration(
                    color: context.shades.line,
                    borderRadius: BorderRadius.circular(Corner.pill),
                  ),
                ),
                if (expected != null && came != null && expected != came)
                  PositionedDirectional(
                    start: x(expected < came ? expected : came) + _tall / 2,
                    width: (x(came) - x(expected)).abs(),
                    height: Space.two,
                    top: (_tall - Space.two) / 2,
                    child: ColoredBox(color: own),
                  ),
                if (before != null)
                  mark(
                    before,
                    Container(width: 3, height: Space.four, color: context.shades.text3),
                  ),
                if (expected != null)
                  mark(
                    expected,
                    Container(
                      width: Space.five,
                      height: Space.five,
                      padding: const EdgeInsets.all(3),
                      decoration: bead(context, context.shades.text),
                      child: DecoratedBox(decoration: bead(context, context.shades.tile)),
                    ),
                  ),
                if (came != null)
                  mark(came, PointLight(hue, size: came == expected ? Space.three : _tall)),
              ],
            );
          },
        ),
      ),
    );
  }
}

/// What it came to, large, over the line it lies on against what was expected.
class OutcomeDrawn extends StatelessWidget {
  const OutcomeDrawn(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final measure = mapOf(one['measure']);
    final after = mapOf(one['after']);
    final came = words.amount(after['value'], measure);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          beside(words.strings, [
            isolated(words.named(measure['name'])),
            words.days(one['from'], one['to']),
          ]),
          style: context.type.bodySmall,
        ),
        if (came != null)
          Wrap(
            crossAxisAlignment: WrapCrossAlignment.end,
            spacing: Space.two,
            children: [
              Text(came, style: FigureSize.high.words(context)),
              Padding(
                padding: const EdgeInsets.only(bottom: Space.one),
                child: Text(words('outcome.after'), style: context.type.bodySmall),
              ),
            ],
          )
        else
          LargeSentence(words.read(after, measure), style: context.type.titleMedium),
        const SizedBox(height: Space.two),
        OutcomeLane(one, hue: hueOfOutcome(one['outcome'], context.hues)),
        const SizedBox(height: Space.two),
        Pairs([
          (words('outcome.expected'), words.amount(one['expected'], measure) ?? words.notKnown),
          if (apartSaid(words, one, withAmount: true) case final apart?)
            (words('outcome.apart'), apart),
        ]),
      ],
    );
  }
}

/// How it was measured: what stood there before, who told it, what else fell into the same days, and that a figure which
/// moved after a decision proves nothing. The last is said every time.
class OutcomeFacts extends StatelessWidget {
  const OutcomeFacts(this.one, {super.key, this.isWhole = true});

  final Json one;

  /// With the drawing, where no piece over it has it.
  final bool isWhole;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final measure = mapOf(one['measure']);
    final before = mapOrNull(one['before']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (isWhole) ...[
          Text(words.named(one['outcome_name']), style: context.type.titleMedium),
          OutcomeDrawn(one),
        ],
        if (before != null)
          Pairs([
            (
              words('outcome.before'),
              words.line([words.read(before, measure), words.days(before['from'], before['to'])]),
            ),
          ]),
        if (one['note'] case final String note when note.isNotEmpty)
          ProseText(
            words('outcome.told', {
              'who': words.person(one['told_by']) ?? words('lessons.somebody'),
              'what': isolated(note),
            }),
          ),
        for (final said in besideSaid(words, one)) ProseText(said, style: context.type.bodySmall),
        SaidLines([...listOf(one['could_not_say']), one['is_no_proof']], isQuiet: true),
      ],
    );
  }
}

/// A lesson that waits is amber, one that is told teal, one that is told no more an outline.
HueStep? hueOfLesson(Object? state, Spectrum hues) => switch (state) {
  'proposed' => hues.amber,
  'approved' => hues.teal,
  _ => null,
};

/// Approves a lesson or takes it out of use, with a word about it.
PageAct reviewLesson(BoardDesk desk, BoardWords words, Json one, String state) => asksAbout(
  words('lessons.$state'),
  about: isolated('${one['text']}'),
  body: words('lessons.${state}Note'),
  said: words('lessons.is_$state'),
  asks: (_) => [noteAsk(words('form.note'))],
  send: (sent) async {
    await desk.repository.reviewLesson(idOf(one['id']), state, sent);

    return null;
  },
);

/// What was learned, a row each in the words it was written in. A lesson is told to the next question of its kind only once
/// somebody approved it, and in this company alone.
class LessonRows extends StatelessWidget {
  const LessonRows(this.lessons, {super.key, required this.desk, this.leads = false});

  final List<Json> lessons;
  final BoardDesk desk;

  /// With the way to the question each came of.
  final bool leads;

  @override
  Widget build(BuildContext context) =>
      ShortList([for (final one in lessons) _row(context, BoardWords(context), one)]);

  Widget _row(BuildContext context, BoardWords words, Json one) {
    String word(String key, [Json? args]) => words('lessons.$key', args);

    return FoldRow(
      name: isolated('${one['text']}'),
      lead: PointLight(hueOfLesson(one['state'], context.hues)),
      about: beside(words.strings, [
        words.named(one['state_name']),
        if (leads) words('kinds.${one['kind']}'),
      ]),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ProseText(
            words.line([
              word('writtenBy', {
                'who': words.person(one['written_by']) ?? word('somebody'),
                'day': words.day(one['written_at']) ?? '',
              }),
              if (words.person(one['reviewed_by']) case final who?)
                word('reviewedBy', {'who': who, 'day': words.day(one['reviewed_at']) ?? ''}),
            ]),
            style: context.type.bodySmall,
          ),
          if (one['review_note'] case final String note when note.isNotEmpty)
            ProseText(isolated(note)),
          if (leads)
            if (desk.tap(context, '/strategy/decisions/${one['decision_id']}') case final open?)
              WordLink.on(words('answer.toDecision'), onPressed: open),
          if (desk.can('strategy.approve') && one['state'] != 'retired')
            ActBar(
              firm: false,
              first: reviewLesson(
                desk,
                words,
                one,
                one['state'] == 'proposed' ? 'approved' : 'retired',
              ),
              others: [if (one['state'] == 'proposed') reviewLesson(desk, words, one, 'retired')],
            ),
        ],
      ),
    );
  }
}
