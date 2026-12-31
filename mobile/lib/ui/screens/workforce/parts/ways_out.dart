/// What is missing, each by its name, with the way to where it is given; and what work is held by.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show LinkLine;
import 'asking.dart' show QuietLine;
import 'moments.dart';

/// The `ways` of the server: `{key, text, text_ar, open, open_ar, to}`. What is told in full above brings its way
/// only, and several that lead to one page lead there once.
class WaysOut extends StatelessWidget {
  const WaysOut(this.ways, {super.key, required this.tap, this.onlyTheWay = false});

  final Object? ways;

  /// Null where this app or this reader has no such page.
  final VoidCallback? Function(String? link) tap;

  /// Where the sentence above has named it already.
  final bool onlyTheWay;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final all = rowsOf(ways);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        for (final (at, one) in all.indexed) ...[
          if (inLanguage(strings, one['text'], one['text_ar']) case final said? when !onlyTheWay)
            ProseText(isolated(said)),
          if (!all.skip(at + 1).any((next) => next['to'] == one['to']))
            if ((inLanguage(strings, one['open'], one['open_ar']), tap(one['to'] as String?)) case (
              final said?,
              final open?,
            ))
              LinkLine(
                said,
                open,
                // Where not all that is missing is given there, it says what is.
                below: onlyTheWay && all.any((other) => other['to'] != one['to'])
                    ? QuietLine(_isFor(strings, all, one['to']))
                    : null,
              ),
        ],
      ],
    );
  }

  static String _isFor(Strings strings, List<Json> all, Object? to) => {
    for (final one in all)
      if (one['to'] == to) ?inLanguage(strings, one['text'], one['text_ar']),
  }.map(isolated).join(strings.isArabic ? '، ' : ', ');
}

/// Who put the work to rest, when and why, how far that reaches, and where it is lifted. Whoever may not read the
/// holds of the office reads since when.
class WorkIsHeld extends StatelessWidget {
  const WorkIsHeld(this.hold, {super.key, required this.tap});

  final Json hold;
  final VoidCallback? Function(String? link) tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('workforce.work.hold.$key', args);
    String? named(Object? one) => inLanguage(strings, mapOf(one)['name'], mapOf(one)['name_ar']);
    final when = momentOf(context, hold['asked_at']);
    final by = named(hold['asked_by']);
    final reaches = [?named(hold['scope']), ?named(hold['about'])].join(': ');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        ProseText(
          by == null ? t('since', {'when': when}) : t('by', {'name': isolated(by), 'when': when}),
        ),
        if (reaches.isNotEmpty) QuietLine(t('reaches', {'what': isolated(reaches)})),
        if (hold['why'] case final String why when why.trim().isNotEmpty)
          ProseText('${t('why')} ${isolated(why.trim())}'),
        if (tap(hold['to'] as String?) case final open?) LinkLine(t('there'), open),
      ],
    );
  }
}
