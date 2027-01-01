/// What an improvement is worth, by the last word said of it, over every word so far on one scale from nought. No two of
/// them are ever added.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart' show placeOf;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide placeOf;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/company_words.dart' show dayIn;
import '../links/match_parts.dart' show saidBy;
import '../stretches.dart';
import '../views/figures.dart' show ViewFigure, figureSaid;
import 'assure_parts.dart';

/// Those of the five that were said, in the order of their time.
List<Json> saidOf(Object? values) => [
  for (final one in rowsOf(values))
    if (one['version'] != null) one,
];

class WorthSaid extends StatelessWidget {
  const WorthSaid(this.values, {super.key, this.grip});

  final Object? values;

  /// What grips in below: the last line keeps clear of it, and the drawing over it is whole.
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
    final said = saidOf(values);
    if (said.isEmpty) {
      return AboveGrip(
        grip,
        child: ProseText(t('worthNobody'), style: FigureSize.head.words(context)),
      );
    }
    final last = said.last;
    final cost = last['cost_said'];
    final afterCost = cost == null
        ? t('costNobody')
        : (double.tryParse('$cost') ?? 1) == 0
        ? t('costNothing')
        : t('afterCost', {'net': figureSaid(strings, Metric.from(last['net']))});
    final ends = [for (final one in said) _ends(Metric.from(one['amount']))];
    final all = [
      for (final (from, to) in ends.nonNulls) ...[from, to],
    ];
    final least = all.fold(0.0, math.min);
    final most = all.fold(0.0, math.max);
    final wide = most - least == 0 ? 1.0 : most - least;
    double at(double amount) => (amount - least) / wide;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            _amount(context, Metric.from(last['amount'])),
            Text(t('words.${last['kind']}'), style: context.type.titleSmall),
          ],
        ),
        for (final (at_, one) in said.indexed)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              // One word alone is named over its bar already.
              if (said.length > 1)
                if (identical(one, last))
                  Text(t('words.${one['kind']}'), style: context.type.bodySmall)
                else
                  Wrap(
                    alignment: WrapAlignment.spaceBetween,
                    spacing: Space.three,
                    children: [
                      Text(t('words.${one['kind']}'), style: context.type.bodySmall),
                      ViewFigure(Metric.from(one['amount']), style: context.type.labelMedium),
                    ],
                  ),
              Stretches(
                [if (ends[at_] case (final from, final to)?) ..._parts(one['kind'], from, to, at)],
                high: said.length > 1 ? 16 : 44,
                marks: [if (least < 0) at(0)],
              ),
            ],
          ),
        for (final one in said)
          if (mapOrNull(one['moved']) case final moved?)
            NewsMark(
              '${t('words.${one['kind']}')}: ${t('movedTo')} '
              '${isolated(figureSaid(strings, Metric.from(moved['amount'])))}',
              news: News.watch,
            ),
        AboveGrip(grip, child: ProseText(afterCost, style: context.type.bodyMedium)),
      ],
    );
  }

  /// From the least to the most is two figures and stands smaller than one.
  static Widget _amount(BuildContext context, Metric amount) => MediaQuery.withClampedTextScaling(
    maxScaleFactor: 1.25,
    child: !amount.isRange
        ? Figure(amount, size: FigureSize.lead)
        // With large letters the two stand under each other, and are not drawn small to fit one line.
        : Gripping.isFor(context)
        ? FittedBox(
            fit: BoxFit.scaleDown,
            alignment: AlignmentDirectional.centerStart,
            child: ViewFigure(amount, style: FigureSize.head.words(context)),
          )
        : ViewFigure(amount, style: FigureSize.head.words(context)),
  );

  static (double, double)? _ends(Metric amount) {
    if (amount.isRange) {
      final (low, high) = (double.tryParse('${amount.low}'), double.tryParse('${amount.high}'));

      return low == null || high == null ? null : (low, high);
    }
    final place = placeOf(amount);

    return place == null ? null : (place, place);
  }

  /// What holds for the least and for the most alike stands next to nought; what lies between them is open.
  static List<Stretch> _parts(
    Object? kind,
    double from,
    double to,
    double Function(double amount) at,
  ) {
    final look = kind == 'measured' || kind == 'verified' ? StretchLook.whole : StretchLook.hatched;
    HueStep Function(Spectrum) hue(double end) => end <= 0
        ? (hues) => hues.coral
        : kind == 'measured'
        ? (hues) => hues.teal
        : (hues) => hues.violet;
    Stretch part(double a, double b, StretchLook look) =>
        (from: at(a), to: at(b), look: look, hue: hue(b));

    return [
      if (from > 0) part(0, from, look),
      if (to < 0) part(to, 0, look),
      if (from < 0 && to < 0 && from != to) part(from, to, StretchLook.outline),
      if (from < 0 && to >= 0) part(from, 0, StretchLook.outline),
      if (to > math.max(0, from)) part(math.max(0, from), to, StretchLook.outline),
    ];
  }
}

/// What each word rests on: who said it or which figure, for which days, and what it costs. The last one stands open.
List<Widget> groundsOf(BuildContext context, Object? values, {bool isEarlier = false}) {
  final strings = Strings.of(context);
  String t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);
  String day(Object? on) => dayIn(strings, on) ?? '';
  String figure(Object? read) => mapOrNull(mapOrNull(read)?['value']) == null
      ? t('unread')
      : figureSaid(strings, Metric.from(mapOf(read)['value']));
  final said = saidOf(values);
  final unsaid = [
    if (!isEarlier)
      for (final one in rowsOf(values))
        if (one['version'] == null) t('words.${one['kind']}'),
  ];

  Widget row(Json one) {
    final ground = mapOf(one['ground']);
    final knowsCost = one['cost_said'] != null;

    return FoldRow(
      name: t('words.${one['kind']}'),
      about: one['by'] == null
          ? t('readBy', {'day': day(one['at'])})
          : t('writtenBy', {'name': isolated('${one['by']}'), 'day': day(one['at'])}),
      isOpen: identical(one, said.last) && !isEarlier,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          for (final words in [
            t('grounds.${ground['by']}', {
              'name': saidBy(strings, ground['name']) ?? '',
              'before': figure(ground['before']),
              'after': figure(ground['after']),
            }),
            if (one['note'] != null) t('noteLine', {'text': isolated('${one['note']}')}),
            if (one['beside'] != null) t('besideLine', {'text': isolated('${one['beside']}')}),
          ])
            ProseText(words, style: context.type.bodyMedium),
          Pairs([
            (t('days'), t('span', {'from': day(one['from_day']), 'to': day(one['until_day'])})),
            (t('worth'), figureSaid(strings, Metric.from(one['amount']))),
            (
              t('cost'),
              knowsCost ? figureSaid(strings, Metric.from(one['cost'])) : t('costUnknown'),
            ),
            if (knowsCost) (t('net'), figureSaid(strings, Metric.from(one['net']))),
          ]),
        ],
      ),
    );
  }

  return [
    for (final one in said) row(one),
    if (unsaid.isNotEmpty)
      EntryRow(name: unsaid.join(strings.isArabic ? '، ' : ', '), about: t('notYet')),
  ];
}
