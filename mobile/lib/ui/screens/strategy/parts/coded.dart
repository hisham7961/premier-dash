/// The words of one piece of the center, and how what the server sends is said in them: a value with its
/// label, a name in two languages, a day, a sum, who settled something and when.
library;

import '../../../../core/formats.dart';
import '../../../../core/money.dart' show Decimal, MoneyFormat;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart' show isolated;
import 'project.dart' show amountSaid;
import 'said.dart';

/// The value of `{value, label}`.
String wordOf(Object? coded) => '${mapOf(coded)['value']}';

abstract class CodedWords {
  CodedWords(this.strings, this.piece);

  final Strings strings;

  /// Whose words they are: `markets` for `strategy.markets.…`.
  final String piece;

  late final formats = Formats(strings.locale.languageCode);

  String t(String key, [Map<String, Object?>? args]) => strings('strategy.$piece.$key', args);

  String many(String key, int count, [Map<String, Object?>? args]) =>
      strings.plural('strategy.$piece.$key', count, args);

  /// `Name: value`, a line of a row.
  String says(String name, Object? value) =>
      strings('strategy.parts.says', {'name': name, 'value': value});

  String get notKnown => strings('strategy.parts.notKnown');

  String? label(Object? coded) => sentenceOf(strings, mapOf(coded)['label']);

  String? labels(Object? coded) => names([for (final one in rowsOf(coded)) label(one)]);

  String name(Object? thing) => nameOf(strings, thing) ?? '';

  /// Names somebody wrote, one after another. Null where there are none.
  String? names(Iterable<Object?> all) => all.isEmpty
      ? null
      : formats.list([for (final one in all) named(one is Map ? name(one) : one)]);

  /// What a choice offers, out of `[{value, label}]`. [only] keeps some of them.
  List<(String, String, String?)> optionsIn(Object? coded, {Object? only}) => [
    for (final one in rowsOf(coded))
      if (only == null || listOf(only).contains(one['value']))
        ('${one['value']}', label(one) ?? '${one['value']}', null),
  ];

  String day(Object? iso) => isolated(formats.date(iso as String?));

  String time(Object? iso) => isolated(formats.dateTime(iso as String?));

  /// Who settled it, and when.
  String? byAndAt(Object? person, Object? at) =>
      person == null ? null : formats.facts(['$person', if (at is String) formats.dateTime(at)]);

  String count(Object? number) => switch (Decimal.tryParse('$number')) {
    null => notKnown,
    final one => named(const MoneyFormat().format(one, decimals: placesIn(number))),
  };

  /// The places of a number without the noughts at its end.
  static int placesIn(Object? number) {
    final text = '$number';

    return text.contains('.') ? placesOf(text.replaceFirst(RegExp(r'0+$'), '')) : 0;
  }

  String? amount(Object? value, Object? currency, {bool isWorkedOut = false}) =>
      amountSaid(strings, value, currency, isWorkedOut: isWorkedOut);
}
