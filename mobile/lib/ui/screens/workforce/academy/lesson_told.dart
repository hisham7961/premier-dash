/// The words and figures of one lesson in the order they came: what came against what was expected, then the thread of
/// it, advised and assumed, decided, seen, how sure it is that the one came of the other, and what is done differently.
/// Whoever answers a request to adopt it reads the same.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import 'academy_words.dart';
import 'led_list.dart' show InFoot;
import 'what_came.dart';

class LessonTold extends StatelessWidget {
  const LessonTold(this.one, {super.key, this.isDrawnAbove = false});

  final Json one;

  /// What came of it leads the page already.
  final bool isDrawnAbove;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      if (!isDrawnAbove) LessonFigures(one, rank: Rank.usual),
      LessonThread(one),
      if (one['better'] != null) BetterWay(one),
    ],
  );
}

/// `What it assumed: the shops stay open, the price holds`
String _assumed(Strings strings, List<Object?> lines) =>
    '${academySay(strings, 'lessons.assumed')}: ${lines.isEmpty ? academySay(strings, 'lessons.assumedNone') : together(strings, [for (final line in lines) written('$line')])}';

/// When its figures were read and by whom, and that there are none.
List<String> lessonSays(BuildContext context, Json one) {
  final strings = Strings.of(context);

  return [
    if (one['measure'] == null) academySay(strings, 'lessons.noFigures'),
    if (one['observed_on'] case final Object day)
      academySay(strings, 'lessons.observedOn', {'day': dayOf(context, day)}),
    if (one['measured_by_the_board'] == true) academySay(strings, 'lessons.board'),
  ];
}

/// What was expected and what came. A lesson nobody measured leads with the advice it is about.
class LessonFigures extends StatelessWidget {
  const LessonFigures(this.one, {super.key, this.rank = Rank.lead, this.grip});

  final Json one;
  final Rank rank;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'lessons.$key', args);
    final isMeasured = one['measure'] != null;
    final advice = '${one['recommended']}';
    final says = lessonSays(context, one);

    return Tile(
      title: word(isMeasured ? 'figures' : 'advised'),
      rank: rank,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (isMeasured)
              WhatCame(one)
            else
              Text(
                advice,
                textDirection: directionOf(advice),
                textAlign: readersEdge(context),
                style: context.type.headlineMedium,
              ),
            if (!isMeasured) Quiet(_assumed(strings, listOf(one['assumed']))),
            if (says.isNotEmpty)
              InFoot(
                grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final line in says) Quiet(line)],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// From the advice to how sure it is, one under the other along a line: whole as far as somebody answered, broken from
/// there on.
class LessonThread extends StatelessWidget {
  const LessonThread(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'lessons.$key', args);
    String? said(Object? words) => words is String && words.isNotEmpty ? written(words) : null;
    Happening step(String key, String? what, String none, [String? about]) => Happening(
      word(key),
      what ?? word(none),
      about: about,
      isNotYet: what == null,
      saysSo: true,
    );
    final assumed = listOf(one['assumed']);

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (one['employee'] != null) WhoLine(one['employee'], size: 44),
          TimeLine([
            // Without figures the advice leads the page with what it assumed, and is not said again here.
            if (one['measure'] != null)
              Happening(
                word('advised'),
                written('${one['recommended']}'),
                about: assumed.isEmpty ? _assumed(strings, assumed) : null,
              ),
            if (one['measure'] != null && assumed.isNotEmpty)
              Happening(word('assumed'), [for (final line in assumed) written('$line')].join('\n')),
            step('decided', said(one['decided']), 'decidedNone', switch (one['decided_on']) {
              final Object day => word('decidedOn', {'day': dayOf(context, day)}),
              _ => null,
            }),
            if (said(one['came_of_it']) case final came?) Happening(word('cameOfIt'), came),
            step('cause', wordOf(strings, one['cause']), 'causeNone', said(one['cause_note'])),
            if (one['better'] == null) step('better', null, 'betterNone'),
          ]),
        ],
      ),
    );
  }
}

/// What the office does differently from now on: the lesson itself, large.
class BetterWay extends StatelessWidget {
  const BetterWay(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) {
    final better = '${one['better']}';

    return Tile(
      title: academySay(Strings.of(context), 'lessons.better'),
      block: (hues) => hues.teal,
      child: Builder(
        builder: (context) => Text(
          better,
          textDirection: directionOf(better),
          textAlign: readersEdge(context),
          style: context.type.titleLarge,
        ),
      ),
    );
  }
}
