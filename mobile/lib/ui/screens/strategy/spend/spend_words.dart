/// Amounts, limits and names as the pages about the budget write them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../kit/kit.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/said.dart' show cutTo, shareOf;

String told(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.spend.$key', args);

/// The name a row carries, in the reader's language.
String nameHere(BuildContext context, Object? one) => nameOf(Strings.of(context), one) ?? '';

/// An amount with its currency, to as many places as it is kept with unless [places] says otherwise.
String amount(BuildContext context, Object? value, Object? currency, {int? places}) {
  final kept = '$value';
  final point = kept.indexOf('.');
  final number = formatsOf(context)
      .decimal(Decimal.tryParse(kept), places: places ?? (point < 0 ? 0 : kept.length - point - 1));

  return isolated('$number $currency');
}

/// A figure of the server inside a sentence.
String amountOf(BuildContext context, Json metric) =>
    amount(context, metric['value'], metric['currency'], places: metric['decimals'] as int?);

String countOf(BuildContext context, Object? number) => switch (shareOf(number)) {
  final value? => formatsOf(context).count(value),
  null => Strings.of(context)('strategy.parts.notKnown'),
};

/// So many pages, bytes or seconds in words. Bytes are read as megabytes and seconds as minutes.
String amountIn(BuildContext context, Object? unit, Object? taken) {
  final value = shareOf(taken);
  if (value == null) return Strings.of(context)('strategy.parts.notKnown');
  if (unit == 'seconds') {
    return told(context, 'minutes', {'count': countOf(context, (value / 60).round())});
  }
  if (unit != 'bytes') return countOf(context, value);

  final (size, name) = value >= 1e9 ? (value / 1e9, 'GB') : (value / 1e6, 'MB');

  // Cut and not rounded, as everywhere: what was read is never told as more than it was.
  return amount(context, cutTo(size, size == size.roundToDouble() ? 0 : 1), name);
}

/// A figure with words between its digits, as "51 of 6,000": it reads the way of the language, where digits alone run from
/// left to right.
class SaidFigure extends StatelessWidget {
  const SaidFigure(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) => Text(words, style: FigureSize.row.style(context));
}
