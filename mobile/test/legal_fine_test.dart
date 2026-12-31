/// The fine of a risk: what is sent when somebody records that it was paid, or that a payment was for something else, and a
/// sheet that waits for the server first and is not answered.
library;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show ApiException;
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/legal/act_sheet.dart';
import 'package:premier_dashboard/ui/screens/legal/area_pieces.dart' show CalmLine;
import 'package:premier_dashboard/ui/screens/legal/choosing.dart' show AskSheet;
import 'package:premier_dashboard/ui/screens/legal/duty_pieces.dart' show LoadedSheet;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_matters.dart';
import 'legal_screen.dart';

final _fined = {
  ...noFine,
  'standing': {
    'id': 4,
    'state': 'stands',
    'amount': money('4500.000'),
    'currency': 'KWD',
    'decided_on': '2026-11-02',
    'recorded_by': 'Second reader',
    'recorded_at': '2026-11-03T09:00:00.000000Z',
  },
  'left': money('3500.000'),
  'payments': [
    {'id': 9, 'on': '2026-12-01', 'amount': money('1000.000'), 'reference': 'EXAMPLE-9'},
  ],
  'may': {'record': true, 'pay': true, 'loosen': true, 'put_on_its_tax': false},
};

const _choices = {
  'data': {
    'books': <Json>[],
    'taxes': <Json>[],
    'places': <Json>[],
    'penalties': <Json>[],
    'payments': <Json>[],
    'starts_with': <String, Object?>{'currency': 'KWD'},
    'may_use_the_tax_registers': false,
  },
};

final _undecided = {
  ...noFine,
  'may': {'record': true, 'pay': false, 'loosen': false, 'put_on_its_tax': false},
};

/// What is offered to a reader of the tax registers: the books an entity keeps by itself have no number.
const _onTaxes = {
  'data': {
    'books': [
      {'id': null, 'name': 'First Trading Company', 'name_ar': 'الشركة الأولى', 'currency': 'KWD'},
    ],
    'taxes': [
      {'key': 'vat', 'label': 'Value added tax', 'label_ar': 'ضريبة القيمة المضافة'},
    ],
    'places': [
      {'id': 2, 'name': 'Bahrain', 'name_ar': 'البحرين'},
    ],
    'penalties': [
      {
        'id': 5,
        'amount': '750.000',
        'currency': 'KWD',
        'happened_on': '2026-12-02',
        'label': 'Value added tax',
        'label_ar': 'ضريبة القيمة المضافة',
        'place': 'Bahrain',
        'place_ar': 'البحرين',
        'reference': 'EXAMPLE-5',
      },
    ],
    'payments': <Json>[],
    'starts_with': <String, Object?>{'currency': 'KWD'},
    'may_use_the_tax_registers': true,
  },
};

/// The month the calendar opens on: that of the business, which is the next one some hours before midnight elsewhere.
final _month = Formats.toBusiness(DateTime.now()).toIso8601String().substring(0, 7);

Finder _inSheet(Finder what) => find.descendant(of: find.byType(AskSheet), matching: what);

Future<void> _takeDay(LegalScreen page, String label, String day) async {
  await page.tap(label);
  await page.tap(day);
  await page.tap('Take this day');
}

Future<LegalScreen> _risk(WidgetTester tester, Map<String, Object> more) async {
  final page = await openLegalScreen(
    tester,
    LegalModule.risks,
    answers: {
      ...aroundRisks(),
      risksPath: register([riskRow()]),
      '$risksPath/1': oneRisk({'fine': _fined}),
      ...aroundRisk(1),
      '$risksPath/1/fine': _choices,
      ...more,
    },
    permissions: worksOnThem,
  );
  await page.tap('Tax was paid short');

  return page;
}

Future<void> _alone(WidgetTester tester, Widget child) => tester.pumpWidget(
  MaterialApp(
    locale: const Locale('en'),
    supportedLocales: const [Locale('ar'), Locale('en')],
    localizationsDelegates: const [
      Strings.delegate,
      ...GlobalMaterialLocalizations.delegates,
      GlobalWidgetsLocalizations.delegate,
    ],
    theme: AppTheme.light(),
    home: Scaffold(body: SingleChildScrollView(child: child)),
  ),
);

void main() {
  testWidgets('a payment of a fine names the risk, and is sent with its amount and its day', (
    tester,
  ) async {
    Object? sent;
    final page = await _risk(tester, {
      'POST $risksPath/1/fine/payments': (Asked asked) {
        sent = asked.body;

        return (201, {'data': _fined});
      },
    });
    await page.tap('Record a payment');
    expect(
      find.descendant(
        of: find.byType(AskSheet),
        matching: find.textContaining('Tax was paid short'),
      ),
      findsOneWidget,
    );
    expect(
      find.descendant(
        of: find.byType(AskSheet),
        matching: find.textContaining(RegExp(r'^Still to pay: .*3,500\.000')),
      ),
      findsOneWidget,
    );

    // Nothing is sent without the amount.
    await page.tap('Record it');
    expect(sent, isNull);

    await page.enter('Amount paid (KWD)', '1,250.5');
    await page.tap('Record it');
    expect(sent, containsPair('amount', '1250.5'));
    expect((sent as Map)['paid_on'], isNotNull);
    expect(sent as Map, isNot(contains('which')));
  });

  testWidgets(
    'a fine that was decided is sent with its amount, its day, its paper and its reason, and a '
    'refusal stands in the sheet',
    (tester) async {
      final sent = <Object?>[];
      final page = await _risk(tester, {
        '$risksPath/1': oneRisk({'fine': _undecided}),
        '/legal/entities/1/documents': {
          'data': [
            {'id': 8, 'title': 'Decision of the authority', 'title_ar': 'قرار الجهة'},
          ],
        },
        'POST $risksPath/1/fine': (Asked asked) {
          sent.add(asked.body);

          return sent.length == 1
              ? (
                  422,
                  {
                    'message': 'The decision carries a later day.',
                    'errors': {
                      'decided_on': ['The decision carries a later day.'],
                    },
                  },
                )
              : (201, {'data': _fined});
        },
      });
      await page.tap('Record the fine that was set');
      expect(_inSheet(find.textContaining('Tax was paid short')), findsOneWidget);

      // Nothing is sent before all it needs is there, and each question left open says so.
      await page.tap('Record it');
      expect(sent, isEmpty);
      expect(page.times('This is needed first.'), 4);

      await tester.enterText(_inSheet(find.byType(TextField)).first, '4,500');
      await page.settle();
      await _takeDay(page, 'Decided on', '12');
      await page.enter('Number of the decision', 'EXAMPLE-12');
      await page.tap('The decision in the archive');
      await tester.enterText(find.byType(TextField).last, 'Decision');
      await tester.pump(const Duration(seconds: 1));
      await page.settle();
      await page.tap('Decision of the authority');
      await page.enter('What was decided and why', 'Paid short in one quarter.');
      await page.tap('Record it');

      final body = {
        'amount': '4500',
        'currency': 'KWD',
        'decided_on': '$_month-12',
        'reference': 'EXAMPLE-12',
        'document_id': 8,
        'reason': 'Paid short in one quarter.',
      };
      expect(sent, [body]);
      expect(_inSheet(find.text('The decision carries a later day.')), findsOneWidget);

      await page.tap('Record it');
      expect(sent, [body, body]);
      expect(find.byType(AskSheet), findsNothing);
    },
  );

  testWidgets('a fine its tax register has already is sent as that penalty, without an amount', (
    tester,
  ) async {
    Object? sent;
    final page = await _risk(tester, {
      '$risksPath/1': oneRisk({'fine': _undecided}),
      '$risksPath/1/fine': _onTaxes,
      'POST $risksPath/1/fine': (Asked asked) {
        sent = asked.body;

        return (201, {'data': _fined});
      },
    });
    await page.tap('Record the fine that was set');
    await page.tap('Where it is owed');
    await page.tap('It is on the tax register already');
    await page.tap('The penalty on the tax register');
    await tester.tap(find.textContaining('750.000').last);
    await page.settle();
    await page.tap('The paper it rests on');
    await page.tap('A paper that is not on file here');
    await page.enter('What was decided and why', 'Paid short in one quarter.');
    await tester.enterText(_inSheet(find.byType(TextField)).first, 'Letter of the authority');
    await page.settle();
    await page.tap('Record it');

    expect(sent, {
      'legal_tax_liability_event_id': 5,
      'paper': 'Letter of the authority',
      'reason': 'Paid short in one quarter.',
    });
  });

  testWidgets('a fine that turns out to be on a tax is sent with the tax, its place and its days', (
    tester,
  ) async {
    Object? sent;
    final page = await _risk(tester, {
      '$risksPath/1': oneRisk({
        'fine': {
          ..._fined,
          'may': {'record': false, 'pay': false, 'loosen': false, 'put_on_its_tax': true},
        },
      }),
      '$risksPath/1/fine': _onTaxes,
      'POST $risksPath/1/fine/tax-register': (Asked asked) {
        sent = asked.body;

        return {'data': _fined};
      },
    });
    await page.tap('Move it to a tax');
    expect(_inSheet(find.textContaining('Tax was paid short')), findsOneWidget);
    await page.tap('Tax');
    await page.tap('Value added tax');
    await page.tap('Country or state of the tax');
    await page.tap('Bahrain');
    await _takeDay(page, 'Period from', '1');
    await _takeDay(page, 'Period to', '28');
    await page.tap('Move it');

    expect(sent, {
      'tax': {
        'tax': 'vat',
        'jurisdiction_id': 2,
        'period_from': '$_month-01',
        'period_to': '$_month-28',
        'company_id': null,
      },
    });
  });

  testWidgets('a payment is taken off a fine by its number, after the sheet has named its amount', (
    tester,
  ) async {
    final taken = <String>[];
    final page = await _risk(tester, {
      'DELETE $risksPath/1/fine/payments/9': (Asked asked) {
        taken.add(asked.path);

        return {'data': _fined};
      },
    });
    await page.tap('Take it off this fine');
    expect(page.says('The payment of 1,000.000 KWD stays among the legal costs'), isTrue);
    expect(taken, isEmpty);

    await page.tap('Take it off this fine');
    expect(taken, ['$risksPath/1/fine/payments/9']);
  });

  testWidgets('a sheet that was not answered says why and asks again', (tester) async {
    var asked = 0;
    await _alone(
      tester,
      LoadedSheet<String>(
        load: () async => ++asked == 1
            ? throw ApiException(status: 500, code: 'server_error', message: 'Refused')
            : 'Those it can go to',
        builder: (_, known) => Text(known),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.byType(RefusalNote), findsOneWidget);

    await tester.tap(find.text('Try again'));
    await tester.pumpAndSettle();
    expect(asked, 2);
    expect(find.text('Those it can go to'), findsOneWidget);
    expect(find.byType(RefusalNote), findsNothing);
  });

  testWidgets(
    'the count of those at rest stands at the end of their line, and open they are named once',
    (tester) async {
      await _alone(
        tester,
        const SizedBox(
          width: 340,
          child: CalmLine(
            'Met',
            [
              'Registration before the first sale in this market',
              'A certified place of manufacture',
              'A representative who answers here',
            ],
            [
              Text('Registration before the first sale in this market'),
              Text('A certified place of manufacture'),
              Text('A representative who answers here'),
            ],
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(
        tester.getTopLeft(find.text('3')).dx,
        greaterThan(tester.getTopRight(find.text('Met')).dx),
      );
      expect(find.textContaining('A certified place of manufacture'), findsOneWidget);

      await tester.tap(find.text('Met'));
      await tester.pumpAndSettle();
      expect(find.textContaining('A certified place of manufacture'), findsOneWidget);
    },
  );
}
