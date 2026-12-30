/// The points of a brief, wherever one is read: how grave each is as a light, its day, and under it what it rests on,
/// what can be made of it and the page it came from.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/figure_text.dart' show isolateFiguresInProse;
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/primitives.dart' show ProseText, directionOf, isolated;
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import 'office_parts.dart';

/// The gravest first, as the points of a brief are weighed.
const gravities = ['critical', 'high', 'medium', 'low'];

/// A point nobody weighed presses no more than the least.
String gravityOf(Json fact) =>
    gravities.contains(fact['severity']) ? fact['severity'] as String : 'low';

bool isGrave(Json fact) => const ['critical', 'high'].contains(fact['severity']);

/// Null is a point nothing is told of here.
HueStep? hueOfGravity(Object? severity, Spectrum hues) => switch (severity) {
  'critical' => hues.coral,
  'high' => hues.amber,
  'medium' => hues.sky,
  null => null,
  _ => hues.teal,
};

/// A sentence of the server as the name of a row. A row lays a name out by the letters it holds, and a sentence that is
/// about a name in the other letters still runs the way it was written.
String asSaid(Strings strings, String said) {
  if (!strings.isArabic) return said;
  final whole = isolateFiguresInProse(said);

  return directionOf(whole) == TextDirection.rtl ? whole : '\u2067$whole\u2069';
}

String gravitySaid(Strings strings, String severity) =>
    strings('strategy.parts.severity.$severity');

/// A point: it opens where it stands, on what it rests on, what can be made of it and the page it came from.
class BriefPoint extends StatelessWidget {
  const BriefPoint(this.fact, {super.key, required this.brief, required this.desk, this.of});

  final Json fact;
  final Json brief;
  final OfficeDesk desk;

  /// The part of the brief it is from, where the points of several stand together.
  final String? of;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final said = sentence(context, fact['said']) ?? '';
    final (severity, stale) = (fact['severity'], fact['stale']);

    return FoldRow(
      name: asSaid(strings, said),
      about: beside(strings, [
        of,
        // That nothing presses is not said of every point.
        if (severity is String && severity != 'low') gravitySaid(strings, severity),
        if (stale == null) dayOf(context, fact['on']),
      ]),
      lead: PointLight(hueOfGravity(severity, context.hues)),
      beneath: stale == null ? null : Freshness(asOf: fact['on'] as String?, stale: stale),
      within: (context) => Align(
        alignment: AlignmentDirectional.centerStart,
        child: PointGround(fact, brief: brief, desk: desk),
      ),
    );
  }
}

/// What stands behind a point: on what its figure rests, the way to its page, its records, and following it up.
class PointGround extends StatelessWidget {
  const PointGround(this.fact, {super.key, required this.brief, required this.desk});

  final Json fact;
  final Json brief;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final said = sentence(context, fact['said']) ?? '';
    final open = desk.tap(context, fact['link'] as String?);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (mapOrNull(fact['figure']) case final figure?)
          for (final note in figureNotes(
            [('', Metric.from(figure['metric']))],
            strings,
            basis: true,
          ))
            // The sentence says the figure. What it leaves out is only on what the figure rests.
            if (!said.contains(note.text))
              Padding(
                padding: const EdgeInsets.only(bottom: Space.two),
                child: ProseText(note.text, style: context.type.bodySmall),
              ),
        PointActs(
          fact,
          said: said,
          brief: brief,
          desk: desk,
          first: open == null ? null : Act(strings('kit.open'), onPressed: open),
        ),
      ],
    );
  }
}

/// A sentence that is set large already grows by a quarter at most, so that no address in it breaks and the act under it
/// stays in the window.
class LargeSentence extends StatelessWidget {
  const LargeSentence(this.text, {super.key, this.style});

  final String text;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) =>
      MediaQuery.withClampedTextScaling(maxScaleFactor: 1.25, child: ProseText(text, style: style));
}

class PointLight extends StatelessWidget {
  const PointLight(this.hue, {super.key, this.size = Space.three});

  final HueStep? hue;
  final double size;

  @override
  Widget build(BuildContext context) => Container(
    width: size,
    height: size,
    decoration: BoxDecoration(
      shape: BoxShape.circle,
      color: hue?.hue,
      border: hue == null ? Border.all(color: context.shades.text3) : null,
    ),
  );
}

/// The points of a part as its lights, the gravest first. Whoever hears the page hears how many there are.
class PointLights extends StatelessWidget {
  const PointLights(this.facts, {super.key});

  final List<Json> facts;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Wrap(
      spacing: Space.one,
      runSpacing: Space.one,
      children: [
        for (final fact in byGravity(facts))
          PointLight(hueOfGravity(gravityOf(fact), context.hues), size: Space.two),
      ],
    ),
  );
}

/// The gravest first, and among those as grave as each other in the order they came.
List<Json> byGravity(List<Json> facts) => [
  for (final severity in gravities)
    for (final fact in facts)
      if (gravityOf(fact) == severity) fact,
];

/// One of what waits, where many of them are read under each other: how grave as a light, what it is, and until or
/// since when.
Widget waitingEntry(BuildContext context, Json one, OfficeDesk desk) {
  final strings = Strings.of(context);
  final isDue = one['due_on'] != null;

  return EntryRow(
    name: asSaid(strings, sentence(context, one['title']) ?? ''),
    about: beside(strings, [
      if (one['severity'] case final String severity when severity != 'low')
        gravitySaid(strings, severity),
      say(context, isDue ? 'waiting.due' : 'waiting.since', {
        'day': isolated(dayOf(context, isDue ? one['due_on'] : one['since']) ?? notKnown(context)),
      }),
      if (one['is_theirs'] == false) say(context, 'waiting.others'),
    ]),
    lead: PointLight(hueOfGravity(gravityOf(one), context.hues)),
    goesOn: true,
    onTap: desk.tap(context, one['link'] as String?),
  );
}
