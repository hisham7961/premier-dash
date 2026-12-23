/// How sure text recognition was of a file's words: at a glance, and page by page behind that.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/papers.dart' show Json, rowsOf;
import 'primitives.dart';

/// Which pages to compare with the file first is said in the sentences the server sends beside it.
class PageCertainty extends StatelessWidget {
  const PageCertainty(this.recognition, {super.key});

  /// `{pages: [{page, words, confidence, finished}]}`, the confidence out of a hundred.
  final Json recognition;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final style = Theme.of(context).textTheme.bodySmall;
    final pages = rowsOf(recognition['pages']);
    final sure = [
      for (final page in pages)
        if (page case {'words': true, 'confidence': final num confidence}) confidence.round(),
    ]..sort();

    if (sure.isEmpty) return const SizedBox.shrink();

    final said = ProseText(
      sure.first == sure.last
          ? strings('recognition.certainty', {'percent': '${sure.first}%'})
          : strings('recognition.range', {'low': '${sure.first}%', 'high': '${sure.last}%'}),
      style: style,
    );

    if (pages.length == 1) return said;

    return ExpansionTile(
      dense: true,
      shape: const Border(),
      collapsedShape: const Border(),
      tilePadding: EdgeInsets.zero,
      childrenPadding: const EdgeInsets.only(bottom: 8),
      expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
      title: said,
      children: [
        Wrap(
          spacing: 16,
          runSpacing: 2,
          children: [
            for (final page in pages)
              ProseText(
                strings('recognition.page', {
                  'n': page['page'],
                  'said': switch (page) {
                    {'finished': false} => strings('recognition.notThrough'),
                    {'words': true, 'confidence': final num confidence} => '${confidence.round()}%',
                    _ => strings('recognition.noWords'),
                  },
                }),
                style: style,
              ),
          ],
        ),
      ],
    );
  }
}
