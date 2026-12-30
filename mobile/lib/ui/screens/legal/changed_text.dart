/// The words of a text that changed: what went out of it struck through, what came in marked.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show directionOf;

/// One place of the text, under what happened to it.
///
/// Struck out and underlined as well as coloured, and said in words to somebody who listens. The
/// law keeps its own direction: an English article inside an Arabic page still runs left to right.
class Passage extends StatelessWidget {
  const Passage(this.passage, {super.key});

  final Json passage;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (hues, type) = (context.hues, context.type);
    final kind = '${passage['kind']}';
    final compared = rowsOf(passage['parts']);
    // A place that is new, or gone, is one run of words.
    final parts = [
      if (compared.isEmpty)
        kind == 'removed'
            ? ('removed', '${passage['before'] ?? ''}')
            : ('added', '${passage['after'] ?? ''}')
      else
        for (final part in compared) ('${part['do']}', '${part['words'] ?? ''}'),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Text(strings('legal.change.passage.$kind'), style: type.bodySmall),
        Text.rich(
          TextSpan(
            children: [
              for (final (index, (does, words)) in parts.indexed) ...[
                if (index > 0) const TextSpan(text: ' '),
                switch (does) {
                  'added' => TextSpan(
                    text: words,
                    semanticsLabel: '${strings('legal.change.wordsIn')} $words',
                    style: TextStyle(
                      fontWeight: type.titleMedium?.fontWeight,
                      backgroundColor: hues.sky.hue.withValues(alpha: 0.24),
                      decoration: TextDecoration.underline,
                      decorationColor: hues.sky.hue,
                      decorationThickness: 2,
                    ),
                  ),
                  'removed' => TextSpan(
                    text: words,
                    semanticsLabel: '${strings('legal.change.wordsOut')} $words',
                    style: TextStyle(
                      color: hues.coral.ink,
                      decoration: TextDecoration.lineThrough,
                      decorationColor: hues.coral.ink,
                    ),
                  ),
                  _ => TextSpan(text: words),
                },
              ],
            ],
          ),
          textDirection: directionOf(parts.map((part) => part.$2).join(' ')),
          style: type.bodyLarge?.copyWith(height: 1.7),
        ),
      ],
    );
  }
}
