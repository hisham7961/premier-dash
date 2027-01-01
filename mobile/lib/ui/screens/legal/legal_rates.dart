/// What a tax page says about the approved rules it read: the rates that governed the period, and
/// the rules two versions both claim.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import 'area_pieces.dart' show SmallWords;

/// A figure with as many decimals as it needs and no more: the column it is kept in pads it.
String unpadded(Object? figure) {
  final value = Decimal.tryParse(figure);
  if (value == null) return '—';

  final written = const MoneyFormat().format(value);

  return written.contains('.') ? written.replaceFirst(RegExp(r'\.?0+$'), '') : written;
}

/// A rate as a rule states it.
String percentOf(Object? rate) =>
    Decimal.tryParse(rate) == null ? '—' : isolateFigure('${unpadded(rate)}%');

/// The approved rates that governed a period: which rule states each one, between which dates, and
/// the rule pack it was published in.
///
/// Whether a rule holds for this entity is said where the server asked. A rule whose question could
/// not be answered is not one that does not apply, and the two are worded apart.
class RatesInForce extends StatelessWidget {
  const RatesInForce(this.rates, {super.key});

  /// `rates_in_force` or `rules_in_force`, as the server sends them. One charged on a part of the
  /// profit says which.
  final List<dynamic> rates;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      for (final (index, rate) in rates.whereType<Map<dynamic, dynamic>>().indexed) ...[
        if (index > 0) const SizedBox(height: Space.one),
        _Rate(rate.cast<String, dynamic>()),
      ],
    ],
  );
}

class _Rate extends StatelessWidget {
  const _Rate(this.rate);

  final Map<String, dynamic> rate;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;

    final title = strings.isArabic ? rate['title_ar'] ?? rate['title'] : rate['title'];
    final dates = Formats(strings.locale.languageCode)
        .range(rate['from'] as String?, rate['to'] as String?);
    final applies = rate['applies'] as String?;
    // With large letters the rate stands over its name, which then has the whole line.
    final isStacked = MediaQuery.textScalerOf(context).scale(1) > 1.3;
    final figure = Text(percentOf(rate['rate']), style: FigureSize.head.style(context));
    final words = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 2,
      children: [
        Text(
          isolated('${title ?? rate['rule_key'] ?? rate['key'] ?? ''}'),
          style: context.type.titleSmall,
        ),
        if (rate['charged_on'] case final Map<dynamic, dynamic> part)
          ProseText(
            strings('legal.tax.chargedOnPart', {'part': '${part[strings.isArabic ? 'ar' : 'en']}'}),
            style: small,
          ),
        if (dates != null) Text(dates, style: small),
        if (rate['pack_version'] != null)
          Text(
            strings('legal.tax.fromPack', {'version': isolated('${rate['pack_version']}')}),
            style: small,
          ),
        if (applies == 'unknown')
          NewsMark(strings('legal.tax.appliesTo.unknown'), news: News.watch)
        else if (applies != null)
          Text(strings('legal.tax.appliesTo.$applies'), style: small),
      ],
    );

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.two),
      child: isStacked
          ? Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [figure, words])
          : Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.three,
              children: [
                ConstrainedBox(constraints: const BoxConstraints(minWidth: 72), child: figure),
                Expanded(child: words),
              ],
            ),
    );
  }
}

/// Two approved versions of one rule claiming the same dates: named, because nothing is worked out
/// from the rule until one of them is withdrawn or replaced.
class ContestedRules extends StatelessWidget {
  const ContestedRules(this.rules, {super.key});

  /// `rules_ambiguous`, as the server sends it. For a list that is not empty.
  final Object? rules;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final names = [
      for (final rule in listOf(rules).whereType<Map<dynamic, dynamic>>())
        isolated('${rule['rule_key']}'),
    ];

    return Tile(
      block: (hues) => hues.amber,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Headline(
              strings('legal.tax.contested', {
                'rules': Formats(strings.locale.languageCode).list(names),
              }),
            ),
            SmallWords([strings('legal.tax.contestedBody')]),
          ],
        ),
      ),
    );
  }
}
