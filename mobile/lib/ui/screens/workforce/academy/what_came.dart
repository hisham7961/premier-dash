/// What was expected of an advice beside what came of it: on one scale, hatched as long as it was a promise and whole
/// where it was seen, and by how much they differ.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import 'academy_words.dart';

/// By how much what came differs from what was expected, or null where nobody knows yet. Between two shares lie
/// points: from 55 % to 61 % is no growth by 6 %.
String? differenceTold(Strings strings, Json lesson) {
  final amount = mapOrNull(lesson['difference']);
  if (amount?['unit'] != '%') return amountTold(amount, isDifference: true);

  return strings.plural(
    'workforce.academy.lessons.points',
    (num.tryParse('${amount!['value']}') ?? 0).abs().round(),
    {
      'n': amountTold({...amount, 'unit': null}, isDifference: true),
    },
  );
}

/// A figure nobody has yet is said to be not known, never nought. Whether a difference is good hangs on the measure, so
/// it has a sign and no colour.
class WhatCame extends StatelessWidget {
  const WhatCame(
    this.lesson, {
    super.key,
    this.isShort = false,
    this.isBrief = false,
    this.isTyped = false,
  });

  final Json lesson;

  /// In a line of a list: what was expected and what came, and nothing else.
  final bool isShort;

  /// Under the name of its lesson, where a list opens on it: without what was before.
  final bool isBrief;

  /// Still being written: only what was typed, and no difference, which the server works out.
  final bool isTyped;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'lessons.$key');
    if (lesson['measure'] == null) return Quiet(word('noFigures'));

    double? size(String key) => double.tryParse('${mapOf(lesson[key])['value']}')?.abs();
    final all = [
      for (final key in const ['before', 'forecast', 'observed'])
        if (isTyped || key == 'before' ? !isShort && !isBrief && lesson[key] != null : true) key,
    ];
    final most = all.fold(0.0, (most, key) => math.max(most, size(key) ?? 0));
    final measure = isolated('${lesson['measure']}');

    return InHue(
      (hues) => hues.sky,
      child: Builder(
        builder: (context) {
          final hues = context.hues;
          final own = InHue.of(context).hue;
          Widget bar(String key) => Bullet(
            value: size(key),
            of: most,
            high: isShort
                ? 10
                : isBrief
                ? 18
                : 26,
            isNotYet: key == 'forecast',
            color: key == 'before' ? hues.mute.hue : own,
          );
          Widget name(String key) =>
              Text(word(key), style: context.type.bodySmall?.copyWith(color: context.shades.text2));
          Widget told(String key) => Text(
            amountTold(lesson[key]) ?? word('notYet'),
            style: lesson[key] == null
                ? context.type.bodySmall?.copyWith(color: context.shades.text2)
                : isShort
                ? context.type.labelMedium
                : context.type.titleMedium,
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: isShort ? Space.two : Space.three,
            children: [
              Text(
                measure,
                style: isShort || isBrief ? context.type.bodySmall : context.type.titleMedium,
              ),
              if (!isShort && !isTyped)
                MergeSemantics(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(
                        differenceTold(strings, lesson) ?? word('notYet'),
                        style: lesson['difference'] == null
                            ? context.type.headlineMedium?.copyWith(color: context.shades.text2)
                            : FigureSize.high.words(context),
                      ),
                      Quiet(word('difference')),
                    ],
                  ),
                ),
              for (final key in all)
                MergeSemantics(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: isShort ? 3 : Space.one,
                    children: [
                      Wrap(
                        alignment: WrapAlignment.spaceBetween,
                        crossAxisAlignment: WrapCrossAlignment.end,
                        spacing: Space.three,
                        children: [name(key), told(key)],
                      ),
                      bar(key),
                    ],
                  ),
                ),
            ],
          );
        },
      ),
    );
  }
}
