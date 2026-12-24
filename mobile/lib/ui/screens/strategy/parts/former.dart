/// What was decided about a question before it was asked again: by whom, when and why. It covers today's
/// question no more, and says so.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart' show rowsOf;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import 'words.dart';

class FormerAnswers extends StatelessWidget {
  const FormerAnswers(this.answers, {super.key});

  /// `[{state: {value, label}, by, at, because}]`, the newest first. Nothing is drawn where there is none.
  final Object? answers;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final rows = rowsOf(answers);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.parts.former.$key', args);

    if (rows.isEmpty) return const SizedBox.shrink();

    return Folded(
      bare: true,
      title: t('title'),
      children: [
        PartsBelow(spacing: 6, [
          ProseText(t('note'), style: small),
          for (final one in rows) ...[
            ProseText(
              t(one['by'] == null ? 'byNobodyNamed' : 'by', {
                'state': codedOf(strings, one['state']) ?? strings('strategy.parts.notKnown'),
                'name': isolated('${one['by'] ?? ''}'),
                'day': dayOf(context, one['at']) ?? strings('strategy.parts.notKnown'),
              }),
            ),
            if (one['because'] case final String why) QuoteText(why),
          ],
        ]),
      ],
    );
  }
}
