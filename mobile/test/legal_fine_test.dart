/// The fine of a risk: what is sent when somebody records that it was paid, or that a payment was for something else, and a
/// sheet that waits for the server first and is not answered.
library;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show ApiException;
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

    // Nothing is sent without the amount.
    await page.tap('Record it');
    expect(sent, isNull);

    await page.enter('Amount paid (KWD)', '1,250.5');
    await page.tap('Record it');
    expect(sent, containsPair('amount', '1250.5'));
    expect((sent as Map)['paid_on'], isNotNull);
    expect(sent as Map, isNot(contains('which')));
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
