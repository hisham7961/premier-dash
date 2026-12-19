import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/money.dart';

/// No money figure on this handset decides its own precision.
///
/// Every one of the 27 `MoneyText` call sites here used to pass `decimals: 3`. Three is the
/// dinar's precision and the owner's home currency, so a dinar figure read correctly and every
/// dirham, riyal, euro and dollar figure printed a fils that currency has not got — 1,234.500
/// where the books say 1,234.50. The server writes each amount at the column's stored scale of
/// six and now publishes `currency_decimals` beside every currency code it serves, so the
/// precision is a fact this app reads rather than a number it assumes.
void main() {
  group('moneyDecimals', () {
    test('takes the server\'s answer and nobody else\'s', () {
      expect(moneyDecimals([2]), 2);
      expect(moneyDecimals([0]), 0);
      expect(moneyDecimals([3]), 3);

      // The first answer wins, so a row's own precision beats the page's.
      expect(moneyDecimals([2, 3]), 2);
      expect(moneyDecimals([null, 2]), 2);
      expect(moneyDecimals([null, null, 0]), 0);
    });

    test('takes nothing that is not a precision for one', () {
      // A string is what a loosely serialised payload would carry; a negative or absurd number
      // is not a number of decimal places.
      expect(moneyDecimals(['2']), 3);
      expect(moneyDecimals([-1]), 3);
      expect(moneyDecimals([9]), 3);
      expect(moneyDecimals([2.5]), 3);
    });

    test('falls back to the home currency, and only where nothing answered', () {
      // Reached only where a payload predates the precision keys — an older cached response.
      // It keeps the screen reading as it did rather than silently changing a figure.
      expect(moneyDecimals(const []), 3);
      expect(moneyDecimals([null, null]), 3);
      expect(moneyDecimals(const [], fallback: 2), 2);
    });

    test('the figure\'s own scale is never the fallback for a record row', () {
      // Amounts arrive at the column's stored scale of six, so reading the places off the
      // figure prints six of them: this is why the hard-coded 3 existed and why decimalsOf
      // must not be what replaces it.
      expect(decimalsOf(const ['105.000000']), 6);
      expect(moneyDecimals(const []), 3);
    });
  });

  group('the rule, across the app', () {
    final dart = Directory('lib')
        .listSync(recursive: true)
        .whereType<File>()
        .where((file) => file.path.endsWith('.dart'))
        .toList();

    test('no widget hard-codes how many decimals a currency has', () {
      final offenders = <String>[];

      for (final file in dart) {
        final lines = file.readAsLinesSync();

        for (var i = 0; i < lines.length; i++) {
          // The argument, not the word: a comment that happens to read "... decimals: 23890000
          // at power 6" is prose about the arithmetic, not a call site.
          if (!RegExp(r'decimals: \d+[,)]').hasMatch(lines[i])) continue;
          if (lines[i].trimLeft().startsWith('//')) continue;

          /*
           * A percentage is not money and its precision is a presentation choice, not a fact
           * about a currency: `subscriptions.retentionPercent` at nought places and a churn
           * rate at one are both deliberate. So a literal is allowed where the same call says
           * `percent: true`, and nowhere else. The window is the call, not the file.
           */
          final from = i - 6 < 0 ? 0 : i - 6;
          final to = i + 6 >= lines.length ? lines.length - 1 : i + 6;
          final call = lines.sublist(from, to + 1).join('\n');

          if (call.contains('percent: true') || call.contains('pointsUnit')) continue;

          offenders.add('${file.path}:${i + 1} — ${lines[i].trim()}');
        }
      }

      expect(
        offenders,
        isEmpty,
        reason:
            'A money figure states its own precision instead of the server\'s:\n'
            '  ${offenders.join('\n  ')}',
      );
    });

    test('the rule above is reading the files it thinks it is', () {
      // A search assertion that matches nothing passes for ever, including after a rename.
      expect(dart.length, greaterThan(40), reason: 'only ${dart.length} .dart files under lib/');

      final usingHelper = dart
          .where((file) => file.readAsStringSync().contains('moneyDecimals'))
          .length;

      expect(
        usingHelper,
        greaterThanOrEqualTo(10),
        reason: 'only $usingHelper files read the server\'s precision; the helper has gone',
      );
    });
  });
}
