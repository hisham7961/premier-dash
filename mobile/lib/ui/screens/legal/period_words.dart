/// A period of a rule, in words: over what a limit is measured, how often a thing falls due, and
/// what a charge is for each of. The law sets windows of any length, so a number of months is read
/// out of the window's own name and is not a list kept here.
library;

import '../../../l10n/strings.dart';

final _rolling = RegExp(r'^rolling_(\d+)_months$');

int? _monthsOf(Object? period) => int.tryParse(_rolling.firstMatch('$period')?.group(1) ?? '');

/// "the last 24 months"
String windowText(Strings strings, Object? window) => switch (_monthsOf(window)) {
  final months? => strings.plural('legal.threshold.rolling', months),
  null => strings('legal.threshold.window.$window'),
};

/// "every quarter"
String oftenText(Strings strings, Object? period) => switch (_monthsOf(period)) {
  final months? => strings.plural('legal.scenario.every.months', months),
  null => strings('legal.scenario.every.$period'),
};

/// "100.000 KWD for each quarter", or the charge alone where the rule names no period.
String chargeText(Strings strings, String charge, Object? per) {
  if (per == null) return charge;

  final often = 'legal.risk.terms.per.$per';

  return switch (_monthsOf(per)) {
    final months? => strings.plural('legal.risk.terms.per.months', months, {'charge': charge}),
    null => strings.or(often, '').isEmpty ? charge : strings(often, {'charge': charge}),
  };
}
