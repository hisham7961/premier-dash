/// What a tax page says about the approved rules it read: the rates that governed the period, and
/// the rules two versions both claim.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../theme/app_theme.dart';
import '../../kit/signs.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';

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
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final small = theme.textTheme.bodySmall;

    final title = strings.isArabic ? rate['title_ar'] ?? rate['title'] : rate['title'];
    final dates = Formats(strings.locale.languageCode)
        .range(rate['from'] as String?, rate['to'] as String?);
    final applies = rate['applies'] as String?;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 3,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: 12,
            children: [
              Expanded(
                child: Text(
                  isolated('${title ?? rate['rule_key'] ?? rate['key'] ?? ''}'),
                  style: theme.textTheme.bodyMedium?.copyWith(
                    color: colors.text,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ),
              Text(
                percentOf(rate['rate']),
                style: theme.textTheme.bodyLarge?.copyWith(
                  fontWeight: FontWeight.w500,
                  fontFeatures: const [FontFeature.tabularFigures()],
                ),
              ),
            ],
          ),
          if (rate['charged_on'] case final Map<dynamic, dynamic> part)
            ProseText(
              strings('legal.tax.chargedOnPart', {
                'part': '${part[strings.isArabic ? 'ar' : 'en']}',
              }),
              style: small,
            ),
          if (dates != null) Text(dates, style: small),
          if (rate['pack_version'] != null)
            Text(
              strings('legal.tax.fromPack', {'version': isolated('${rate['pack_version']}')}),
              style: small,
            ),
          if (applies != null)
            Text(
              strings('legal.tax.appliesTo.$applies'),
              style: small?.copyWith(
                color: applies == 'unknown' ? colors.warning : colors.muted,
                fontWeight: FontWeight.w500,
              ),
            ),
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

    return Notice(
      tone: PremierColors.of(context).warning,
      icon: Signs.warning,
      title: strings('legal.tax.contested', {
        'rules': Formats(strings.locale.languageCode).list(names),
      }),
      body: strings('legal.tax.contestedBody'),
    );
  }
}
