/// The words and figures of one lesson in the order they came: advised and assumed, decided, expected and seen, how
/// sure it is that the one came of the other, and what is done differently. Whoever answers a request to adopt it
/// reads the same.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../studio/studio_parts.dart' show linesCard;
import 'academy_words.dart';
import 'lessons_screen.dart' show WhatCame;

class LessonTold extends StatelessWidget {
  const LessonTold(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'lessons.$key', args);
    final theme = Theme.of(context).textTheme;
    Widget said(Object? words, String none) =>
        words is String ? ProseText(written(words)) : QuietLine(word(none));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        linesCard(word('advised'), [
          ProseText(written('${one['recommended']}')),
          Text(word('assumed'), style: theme.titleSmall),
          if (listOf(one['assumed']) case final lines when lines.isNotEmpty)
            for (final line in lines) ProseText('• ${written('$line')}')
          else
            QuietLine(word('assumedNone')),
        ]),
        linesCard(word('decided'), [
          said(one['decided'], 'decidedNone'),
          if (one['decided_on'] case final Object day)
            QuietLine(word('decidedOn', {'day': dayOf(context, day)})),
        ]),
        linesCard(word('figures'), [
          WhatCame(one),
          if (one['observed_on'] case final Object day)
            QuietLine(word('observedOn', {'day': dayOf(context, day)})),
          if (one['measured_by_the_board'] == true) QuietLine(word('board')),
          if (one['came_of_it'] case final String words) ...[
            Text(word('cameOfIt'), style: theme.titleSmall),
            ProseText(written(words)),
          ],
        ]),
        linesCard(word('cause'), [
          if (wordOf(strings, one['cause']) case final cause?)
            ProseText(cause, style: theme.bodyLarge?.copyWith(fontWeight: FontWeight.w500))
          else
            QuietLine(word('causeNone')),
          if (one['cause_note'] case final String note) ProseText(written(note)),
        ]),
        linesCard(word('better'), [said(one['better'], 'betterNone')]),
      ],
    );
  }
}
