/// The advice as a drawing: what each piece weighs and what it takes, and which one is begun with.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../parts/lights.dart';
import '../parts/said.dart';
import 'presence_words.dart';

const _efforts = ['small', 'medium', 'large'];

String stateOfAdvice(Json one) => '${mapOf(one['state'])['value']}';

/// What a piece of advice is about has one hue wherever it is drawn.
HueStep hueOfArea(Object? area, Spectrum hues) => switch (area) {
  'site' => hues.teal,
  'content' => hues.violet,
  'reputation' => hues.orchid,
  _ => hues.sky,
};

/// One piece of advice as a ball: a ring while nobody has taken it up, whole once somebody has.
class AdviceMark extends StatelessWidget {
  const AdviceMark(this.one, {super.key, this.size = Space.three});

  final Json one;
  final double size;

  @override
  Widget build(BuildContext context) {
    final hue = hueOfArea(one['area'], context.hues);
    final isTaken = stateOfAdvice(one) != 'proposed';

    return SizedBox.square(
      dimension: size,
      child: DecoratedBox(
        decoration: bead(
          context,
          isTaken ? hue.hue : null,
          edge: hue.hue,
          width: size > Space.five ? 5 : 2,
        ),
      ),
    );
  }
}

/// All advice that is here by what it weighs and what it takes: the first priority on top, little work where the reader
/// begins. So what is worth most and takes least stands in the first corner. A touch opens one.
class AdviceField extends StatelessWidget {
  const AdviceField(this.rows, {super.key, this.grip, required this.open});

  final List<Json> rows;
  final Cuts? grip;
  final VoidCallback? Function(Json one) open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'advice.$key', args);
    final priorities = {for (final one in rows) (shareOf(one['priority']) ?? 0).toInt()}.toList()
      ..sort();
    final areas = {for (final one in rows) '${one['area']}'}.toList();

    return Tile(
      rank: Rank.lead,
      title: t('field'),
      grip: grip,
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall;
          Widget key(Widget mark, String says) => Row(
            mainAxisSize: MainAxisSize.min,
            spacing: Space.two,
            children: [
              ExcludeSemantics(child: mark),
              Flexible(child: Text(says, style: quiet)),
            ],
          );
          Widget cell(int priority, String effort) => Wrap(
            children: [
              for (final one in rows)
                if (shareOf(one['priority']) == priority && codeOfEffort(one) == effort)
                  Semantics(
                    button: true,
                    label:
                        '${sentenceOf(strings, one['said'])}. '
                        '${t('priority', {'n': countOf(context, priority)})}. '
                        '${codedOf(strings, one['state']) ?? ''}',
                    child: InkResponse(
                      onTap: open(one),
                      radius: Space.five,
                      child: Padding(
                        padding: const EdgeInsets.all(Space.two),
                        child: AdviceMark(one, size: Space.six),
                      ),
                    ),
                  ),
            ],
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              for (final priority in priorities) ...[
                Text(t('priority', {'n': countOf(context, priority)}), style: quiet),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.two,
                  children: [
                    for (final effort in _efforts)
                      Expanded(
                        child: DecoratedBox(
                          decoration: BoxDecoration(
                            color: Ground.raised(context),
                            borderRadius: BorderRadius.circular(Corner.inner),
                          ),
                          child: ConstrainedBox(
                            constraints: const BoxConstraints(minHeight: Space.six + Space.four),
                            child: cell(priority, effort),
                          ),
                        ),
                      ),
                  ],
                ),
              ],
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [
                  for (final effort in _efforts)
                    Expanded(
                      child: Text(
                        presenceSays(context, 'efforts.$effort'),
                        style: quiet,
                        textAlign: TextAlign.center,
                      ),
                    ),
                ],
              ),
              if (areas.length > 1)
                Wrap(
                  spacing: Space.four,
                  runSpacing: Space.one,
                  children: [
                    for (final area in areas)
                      key(
                        PointLight(hueOfArea(area, context.hues)),
                        '${t('areas.$area')} '
                        '${isolated(countOf(context, rows.where((one) => '${one['area']}' == area).length))}',
                      ),
                  ],
                ),
              AboveGrip(
                grip,
                child: Wrap(
                  spacing: Space.four,
                  runSpacing: Space.one,
                  children: [
                    if (rows.any((one) => stateOfAdvice(one) == 'proposed') &&
                        rows.any((one) => stateOfAdvice(one) == 'taken')) ...[
                      key(_ring(context, null), t('proposed')),
                      key(_ring(context, context.shades.text2), t('taken')),
                    ],
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  static String codeOfEffort(Json one) => '${mapOf(one['effort'])['value']}';

  Widget _ring(BuildContext context, Color? fill) => SizedBox.square(
    dimension: Space.three,
    child: DecoratedBox(decoration: bead(context, fill, edge: context.shades.text2, width: 2)),
  );
}

/// The first that nobody has taken up, on the signal: what to do, what it takes, and what is supposed to come of it.
class BeginWith extends StatelessWidget {
  const BeginWith(this.one, {super.key, this.grip, required this.open, this.isAsked = true});

  final Json one;
  final Cuts? grip;
  final VoidCallback? open;

  /// Whether this reader may take it up.
  final bool isAsked;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'advice.$key', args);

    return Tile(
      rank: isAsked ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(grip, child: Text(t('first'), style: context.type.titleSmall)),
          LargeSentence(sentenceOf(strings, one['said']) ?? '', style: context.type.titleLarge),
          Text(
            beside(strings, [
              t('priority', {'n': countOf(context, one['priority'])}),
              amidLine(codedOf(strings, one['effort'])),
              if (one['asks_the_law'] == true) amidLine(presenceSays(context, 'asksLaw')),
              namesOf(context, calledOf(strings, one['offers'], one['called'])),
            ]),
            style: context.type.bodySmall,
          ),
          if (sentenceOf(strings, one['supposed_effect']) case final effect?) ProseText(effect),
          if (open != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                t('steps'),
                // The signal is for a step this reader can take, and reading on is none.
                kind: isAsked ? ActKind.main : ActKind.usual,
                after: Signs.onward,
                onPressed: open,
              ),
            ),
        ]),
      ),
    );
  }
}

/// How far one has come: proposed, taken up, done. What lies behind and where it stands is whole, what is to come hatched.
class AdviceWay extends StatelessWidget {
  const AdviceWay(this.steps, {super.key, required this.at, this.area});

  final List<String> steps;
  final int at;
  final Object? area;

  @override
  Widget build(BuildContext context) {
    final hue = hueOfArea(area, context.hues);

    return Semantics(
      label: steps[at],
      child: ExcludeSemantics(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.one,
          children: [
            for (final (index, step) in steps.indexed)
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.one,
                  children: [
                    SizedBox(
                      height: Space.six,
                      width: double.infinity,
                      child: index > at
                          ? Hatched(radius: BorderRadius.circular(Corner.mark), step: 5)
                          : DecoratedBox(
                              decoration: bead(
                                context,
                                index == at ? hue.hue : hue.deep,
                                corner: Corner.mark,
                              ),
                            ),
                    ),
                    Text(
                      step,
                      style: index == at ? context.type.titleSmall : context.type.bodySmall,
                    ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}
