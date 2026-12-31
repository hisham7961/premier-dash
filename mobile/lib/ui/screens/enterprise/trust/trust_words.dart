/// How the pages of trust say the server's words, and the figures of a month as they are and as they would be.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../links/match_parts.dart' show saidBy;

String trustSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.trust.$key', args);

/// A name or a sentence of the server: some come as one text, some in both languages.
String wordsOf(Strings strings, Object? one) =>
    one is String ? one : saidBy(strings, one) ?? namedIn(strings, one);

/// What the server calls something by `en` and `ar`.
String namedIn(Strings strings, Object? one) =>
    inLanguage(strings, mapOf(one)['en'], mapOf(one)['ar']) ?? '';

String restsOnIt(Strings strings, List<Json> figures) => figures.isEmpty
    ? trustSay(strings, 'noFigure')
    : '${trustSay(strings, 'touches')}: '
          '${[
            ...figures.take(_few).map((one) => namedIn(strings, one)),
            if (figures.length > _few) trustSay(strings, 'andMore', {'n': '${figures.length - _few}'}),
          ].join(strings.locale.languageCode == 'ar' ? '، ' : ', ')}';

const _few = 4;

/// The places an amount is written with: those of its currency, and more only where one of [amounts] holds more. The server
/// keeps some at one scale for every currency, and some without the noughts at their end.
int placesIn(Object? currency, Iterable<Object?> amounts) =>
    [
      for (final one in amounts)
        if (one != null)
          ('$one'.split('.').elementAtOrNull(1) ?? '').replaceFirst(RegExp(r'0+$'), '').length,
    ].fold(
      const {'KWD', 'BHD', 'OMR', 'JOD', 'IQD', 'TND', 'LYD'}.contains(currency) ? 3 : 2,
      math.max,
    );

/// Those figures that would be others, before and after.
class BeforeAfter extends StatelessWidget {
  const BeforeAfter(this.compared, {super.key});

  final Json compared;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final other = [
      for (final one in rowsOf(compared['rows']))
        if (one['is_other'] == true) one,
    ];
    final left = idOf(compared['left_out'] ?? 0);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (other.isEmpty) ProseText(trustSay(strings, 'noOther')),
        for (final one in other)
          RowTile(
            title: namedIn(strings, one['name']),
            children: [
              for (final when in const ['before', 'after'])
                FactRow(trustSay(strings, when), child: MetricText(Metric.from(one[when]))),
            ],
          ),
        if (left > 0) ProseText(strings.plural('enterprise.trust.leftOut', left)),
      ],
    );
  }
}
