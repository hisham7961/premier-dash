/// How the costs of an office are written: in how many digits, what a part of them is called, how long
/// something took. Nothing is added up here, and what has no amount is said to be not known.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../strategy/parts/words.dart' show countOf;

String costSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.cost.$key', args);

/// What the costs can be told apart by, in the order it is offered in.
const costWays = [
  'department',
  'deployment',
  'role',
  'project',
  'order',
  'run',
  'model',
  'provider',
  'skill',
  'source',
  'purpose',
];

const _purposes = {
  'chat',
  'report',
  'insight',
  'classify',
  'summarise',
  'research_search',
  'voice',
};

double sizeOf(Object? amount) => double.tryParse('${amount ?? ''}') ?? 0;

/// The fewest digits, from two on, at which none of these amounts loses more than a hundredth of itself. A call
/// can cost less than a cent, and that is not nothing; and rows of 0.045 and 0.0153 told in cents do not come to
/// the sum beside them.
int digitsFor(Iterable<Object?> amounts) {
  final sizes = [for (final one in amounts) sizeOf(one).abs().toDouble()];
  bool keeps(int digits) =>
      sizes.every((one) => (double.parse(one.toStringAsFixed(digits)) - one).abs() <= one / 100);

  return const [2, 3, 4, 5].firstWhere(keeps, orElse: () => 6);
}

/// The same beside a limit, which is told as it was set: 0.055 is no 0.06.
int digitsOfLimit(Object? limit, Iterable<Object?> others) {
  final set = '${limit ?? ''}'.split('.');
  final its = set.length < 2 ? 0 : set[1].replaceFirst(RegExp(r'0+$'), '').length;

  return math.min(6, math.max(digitsFor([limit, ...others]), its));
}

/// An amount as it was given, with its currency, for the middle of a sentence.
String amountSaid(BuildContext context, Object? amount, Object? currency, {int? digits}) {
  final value = Decimal.tryParse(amount);
  if (value == null) return notPriced(Strings.of(context));
  final kept = '$amount'.contains('.') ? '$amount'.replaceFirst(RegExp(r'\.?0+$'), '') : '$amount';
  final point = kept.indexOf('.');
  final places = point < 0 ? 0 : kept.length - point - 1;

  return isolated(
    '${formatsOf(context).decimal(value, places: digits ?? (places < 2 ? 2 : places))} $currency',
  );
}

/// What stands where a call has no price. It is no nought.
String notPriced(Strings strings) => strings('strategy.parts.notKnown');

/// An amount of US dollars on a line of its own, or that it is not known.
class DollarText extends StatelessWidget {
  const DollarText(this.amount, {super.key, required this.digits, this.style});

  final Object? amount;
  final int digits;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) => amount == null
      ? Text(notPriced(Strings.of(context)), style: Theme.of(context).textTheme.bodySmall)
      : MoneyText(amount, currency: 'USD', decimals: digits, style: style);
}

/// What a part of the costs is called: by its name, or else by its number. Null of [of] is what belongs to
/// none.
String costCalled(Strings strings, String what, Object? of, Json names) {
  if (of == null) return costSay(strings, 'none.$what');
  if (what == 'purpose') {
    return costSay(strings, 'purposes.${_purposes.contains(of) ? of : 'other'}');
  }
  if (inLanguage(strings, names['name'], names['name_ar']) case final name? when name.isNotEmpty) {
    return isolated(name);
  }

  return of is int
      ? costSay(strings, 'numbered.$what', {'n': isolated('$of')})
      : costSay(strings, 'unnamed');
}

/// The same of what a line of the ledger names, `{id, name, name_ar}`.
String? costNamed(Strings strings, String what, Object? one) => switch (mapOrNull(one)) {
  final row? => costCalled(strings, what, row['id'], row),
  null => null,
};

/// A number of seconds as somebody would say it.
String lengthSaid(Strings strings, num seconds) {
  final (unit, many) = seconds < 60
      ? ('seconds', seconds.round())
      : seconds < 7200
      ? ('minutes', (seconds / 60).round())
      : ('hours', (seconds / 3600).round());

  return strings.plural('workforce.cost.length.$unit', many);
}

/// An amount of a limit in its own unit: dollars, told in the digits of the limit, a length of time or a count.
String limitSaid(BuildContext context, Json one, Object? value, {bool isBare = false}) {
  if ((one['unit'] ?? 'money') != 'money') return unitSaid(context, one['unit'], value);
  final digits = digitsOfLimit(one['limit'], [one['taken'], one['left']]);
  final amount = Decimal.tryParse(value);

  return isBare && amount != null
      ? isolated(formatsOf(context).decimal(amount, places: digits))
      : amountSaid(context, value, 'USD', digits: digits);
}

/// The same where it stands large or in half a line: the amount and its currency go into the next line together.
String limitWhole(BuildContext context, Json one, Object? value) =>
    limitSaid(context, one, value).replaceAll(' ', '\u00a0');

/// How much of a unit that is no money.
String unitSaid(BuildContext context, Object? unit, Object? amount) => switch (amount) {
  final num seconds when unit == 'seconds' => lengthSaid(Strings.of(context), seconds),
  _ => countOf(context, amount),
};

/// Every limit of a budget or a run that is not money, in sentences.
List<String> limitsSaid(BuildContext context, Object? limits) {
  final strings = Strings.of(context);

  return [
    for (final MapEntry(key: unit, value: its) in mapOf(limits).entries)
      if (unit == 'at_once')
        costSay(strings, 'budgets.together', {'most': countOf(context, its)})
      else
        for (final MapEntry(key: window, value: most) in mapOf(its).entries)
          costSay(strings, 'budgets.limit', {
            'unit': costSay(strings, 'units.$unit'),
            'most': unitSaid(context, unit, most),
            'window': costSay(strings, 'windows.$window'),
          }),
  ];
}

/// The months that can be read, the latest first, out of `{first, now, month}` of the server.
List<String> monthsOf(Json period) {
  final (now, first) = ('${period['now']}', '${period['first'] ?? period['now']}');
  final [year, month] = [for (final part in now.split('-')) int.parse(part)];
  final all = [
    for (var back = 0; back < 120; back++)
      if (DateTime(year, month - back) case final one)
        '${one.year}-${'${one.month}'.padLeft(2, '0')}',
  ].takeWhile((one) => one.compareTo(first) >= 0).toList();

  return {if (!all.contains(period['month'])) '${period['month']}', ...all}.toList();
}

String monthSaid(BuildContext context, Object? month) =>
    formatsOf(context).bucket('$month-01', 'month');
