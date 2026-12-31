/// What experiments of advertising are drawn as: what one showed is the span its difference lies in, on one scale around
/// nought; what is still going on is its days, and the lime piece says what it waits for.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../stretches.dart';
import 'experiment_parts.dart';

double _of(Object? told) => double.tryParse('$told') ?? 0;

/// Whether two groups were held against each other, so that there is a span to be drawn.
bool isCompared(Json one) =>
    one['state'] == 'read' && mapOrNull(one['measured'])?['difference'] != null;

/// The scale several spans share: from the least to the most of them, with nought on it and room at both ends.
class SpanScale {
  SpanScale(Iterable<Json> all) {
    final ends = [
      0.0,
      for (final one in all) ...[
        _of(mapOf(one['measured'])['from']),
        _of(mapOf(one['measured'])['to']),
      ],
    ]..sort();
    final room = ends.last == ends.first ? 1.0 : (ends.last - ends.first) * 0.06;
    _low = ends.first - room;
    _wide = ends.last - ends.first + 2 * room;
  }

  late final double _low;
  late final double _wide;

  double at(Object? told) => (_of(told) - _low) / _wide;
}

/// Teal runs with the reading: more among those who saw it. Coral runs against it: less. Whole where chance decided who
/// was left out, hatched where it was only observed; grey hatching holds nought, and an outline had too few people.
class SpanLane extends StatelessWidget {
  const SpanLane(this.one, this.scale, {super.key, this.high = 18});

  final Json one;
  final SpanScale scale;
  final double high;

  @override
  Widget build(BuildContext context) {
    final its = mapOf(one['measured']);
    final (StretchLook look, HueStep Function(Spectrum) hue) = switch (one['verdict']) {
      'no_difference' => (StretchLook.hatched, (hues) => hues.mute),
      'more' || 'less' => (
        one['result'] == 'randomised' ? StretchLook.whole : StretchLook.hatched,
        one['verdict'] == 'more' ? (hues) => hues.teal : (hues) => hues.coral,
      ),
      _ => (StretchLook.outline, (hues) => hues.mute),
    };

    return Stretches(
      [(from: scale.at(its['from']), to: scale.at(its['to']), look: look, hue: hue)],
      high: high,
      marks: [scale.at(0)],
      seen: scale.at(its['difference']),
    );
  }
}

/// What the line of nought says, and what lies on both sides of it. An end the word of nought comes near stays without its own.
class SpanAxis extends StatelessWidget {
  const SpanAxis(this.scale, {super.key});

  final SpanScale scale;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final nought = scale.at(0);
    final near = 0.3 * MediaQuery.textScalerOf(context).scale(1);
    Widget word(String key, double at) => Align(
      alignment: AlignmentDirectional(at * 2 - 1, 0),
      child: Text(adSay(strings, key), style: context.type.bodySmall),
    );

    return ExcludeSemantics(
      child: Stack(
        children: [
          if (nought > near) word('less', 0),
          word('noDifference', nought),
          if (nought < 1 - near) word('more', 1),
        ],
      ),
    );
  }
}

/// From its first day to its last: whole as far as it has run, hatched where it is still only planned. Days run from left to
/// right in both languages.
class DaysOfTrial extends StatelessWidget {
  const DaysOfTrial(this.one, {super.key, required this.today});

  final Json one;
  final String today;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (from, to) = (one['starts_on'], one['ends_on'] ?? one['planned_until']);
    if (from == null) return Text(adSay(strings, 'noDays'));
    final (first, now) = (DateTime.parse('$from'), DateTime.parse(today));
    final last = to == null ? null : DateTime.parse('$to');
    // One that runs on past its last planned day is drawn as long as it has run.
    final end = last == null || one['state'] == 'running' && now.isAfter(last) ? now : last;
    final wide = end.difference(first).inDays + 1;
    double at(DateTime day) => ((day.difference(first).inDays + 1) / wide).clamp(0.0, 1.0);
    final begun = one['state'] != 'drafted';
    final ran = !begun ? 0.0 : at(one['state'] == 'running' || last == null ? now : last);
    HueStep hue(Spectrum hues) => hues.teal;
    Widget day(Object? told, String key) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(adSay(strings, key), style: context.type.bodySmall),
        Text(told == null ? adSay(strings, 'noDays') : isolated(formatsOf(context).date('$told'))),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Stretches(
          [
            if (ran > 0) (from: 0, to: ran, look: StretchLook.whole, hue: hue),
            if (ran < 1) (from: ran, to: 1, look: StretchLook.hatched, hue: hue),
          ],
          high: 26,
          isTime: true,
          marks: [if (begun && ran < 1) ran],
        ),
        Row(
          textDirection: TextDirection.ltr,
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          spacing: Space.three,
          children: [
            Flexible(child: IntrinsicWidth(child: day(from, 'firstDay'))),
            Flexible(child: IntrinsicWidth(child: day(to, 'lastDay'))),
          ],
        ),
      ],
    );
  }
}

/// What it waits for today, on the signal where this reader can take the step; and once the board was asked, what follows.
class NextOfTrial extends StatelessWidget {
  const NextOfTrial(
    this.one, {
    super.key,
    required this.today,
    required this.acts,
    required this.link,
    this.title,
    this.onOpen,
    this.grip,
  });

  final Json one;
  final String today;

  /// Null for who may only read.
  final ExperimentActs? acts;

  /// The way to the decision, where the reader may go there.
  final VoidCallback? link;

  /// Its heading where it stands in a list, and the way to its page with it.
  final String? title;
  final VoidCallback? onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => adSay(strings, key, args);
    final next = awaitsOf(one, today);
    final act = acts?.named(one, next?.act);
    final decision = mapOrNull(one['decision']);
    final lessons = rowsOf(decision?['lessons']);
    final isListed = title != null;

    return Tile(
      rank: act == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(title ?? t(next == null ? 'follows' : 'todayIs'))),
            if (isListed)
              EntryRow(
                name: isolated('${one['title']}'),
                about: together(strings, [
                  tryDays(context, one),
                  amidLine(t('measures.${one['measure']}')),
                  amidLine(t('controls.${one['control']}')),
                ]),
                goesOn: true,
                onTap: onOpen,
              ),
            if (next != null)
              ProseText(
                t('needs.${next.key}', {
                  'day': one['starts_on'] == null
                      ? ''
                      : isolated(formatsOf(context).date('${one['starts_on']}')),
                }),
                style: isListed ? null : context.type.titleLarge,
              )
            else if (decision?['id'] == null)
              ProseText(t('decisionHidden'), style: context.type.titleLarge)
            else if (lessons.isEmpty)
              ProseText(t('noLesson'), style: context.type.titleLarge),
            for (final lesson in lessons)
              ProseText(isolated('${lesson['text']}'), style: context.type.titleMedium),
            if (act != null)
              ActBar(
                first: act,
                others: [if (!isListed && acts!.mayAskBoard(one)) acts!.named(one, 'board')!],
              ),
            if (next == null && link != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(t('openDecision'), onPressed: link),
              ),
          ],
        ),
      ),
    );
  }
}

/// The difference itself, with its sign, as the server measured it: to the hundredth.
Widget differenceOf(BuildContext context, Json one, {FigureSize size = FigureSize.head}) => Digits(
  Decimal.tryParse('${mapOf(one['measured'])['difference']}'),
  style: size.style(context),
  decimals: 2,
  signed: true,
);

/// What whole and hatched say of the spans that are drawn: whether chance decided who was left out.
class HowCompared extends StatelessWidget {
  const HowCompared(this.all, {super.key});

  final Iterable<Json> all;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.four,
    runSpacing: Space.one,
    children: [
      for (final (result, look) in const [
        ('randomised', StretchLook.whole),
        ('observed', StretchLook.hatched),
      ])
        if (all.any((one) => one['result'] == result))
          Row(
            mainAxisSize: MainAxisSize.min,
            spacing: Space.two,
            children: [
              SizedBox(
                width: 22,
                child: Stretches([
                  (from: 0, to: 1, look: look, hue: (hues) => hues.teal),
                ], high: 10),
              ),
              Flexible(
                child: Text(
                  adSay(Strings.of(context), 'results.$result'),
                  style: context.type.bodySmall,
                ),
              ),
            ],
          ),
    ],
  );
}
