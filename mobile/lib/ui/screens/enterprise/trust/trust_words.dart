/// How the pages of trust say the server's words, and the figures of a month as they are and as they would be.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText;
import '../links/match_parts.dart' show saidBy;
import '../views/figures.dart' show LengthBar, ViewFigure, longestOf;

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

/// Those figures that would be others: each as it is now and as it would be then, the two on one scale.
class BeforeAfter extends StatelessWidget {
  const BeforeAfter(this.compared, {super.key});

  final Json compared;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final left = idOf(compared['left_out'] ?? 0);
    final others = [
      for (final one in rowsOf(compared['rows']))
        if (one['is_other'] == true) one,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (others.isEmpty) ProseText(trustSay(strings, 'noOther'), style: context.type.bodyMedium),
        for (final one in others) _figure(context, one),
        if (left > 0)
          ProseText(
            strings.plural('enterprise.trust.leftOut', left),
            style: context.type.bodySmall,
          ),
      ],
    );
  }

  Widget _figure(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final both = {
      for (final when in const ['before', 'after']) when: Metric.from(one[when]),
    };
    final longest = longestOf(both.values);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        ProseText(namedIn(strings, one['name']), style: context.type.titleSmall),
        for (final MapEntry(key: moment, value: metric) in both.entries) ...[
          Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            spacing: Space.three,
            children: [
              Text(trustSay(strings, moment), style: context.type.bodyMedium),
              ViewFigure(metric, style: context.type.titleSmall),
            ],
          ),
          if (longest > 0)
            LengthBar.of(
              metric,
              longest,
              color: moment == 'before'
                  ? context.shades.text3
                  : (context.hues.block == null ? context.hues.teal.hue : null),
            ),
        ],
      ],
    );
  }
}
