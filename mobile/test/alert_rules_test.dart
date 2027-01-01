/// The rules of the alerts: where they stand, what is off, and that a change keeps everything else of the rule.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/ui/screens/alert_rules_screen.dart';

import 'legal_screen.dart';

Json _alert(
  String type,
  String name, {
  bool enabled = true,
  bool configurable = true,
  List<String> thresholds = const [],
  Json? rule,
}) => {
  'type': type,
  'name': name,
  'name_ar': name,
  'description': 'About $name.',
  'description_ar': 'About $name.',
  'configurable': configurable,
  'thresholds': thresholds,
  'rule': rule,
  'enabled': enabled,
};

const _rules = '/notifications/rules';

Future<LegalScreen> _open(
  WidgetTester tester, {
  Object saved = const {'data': <String, Object>{}},
}) => openLegalScreen(
  tester,
  LegalModule.overview,
  permissions: const ['dashboard.view'],
  page: (auth, filters) => AlertRulesScreen(auth: auth),
  answers: {
    _rules: {
      'data': [
        _alert(
          'large_sale',
          'A large sale',
          thresholds: const ['threshold_amount'],
          rule: const {
            'threshold_amount': '500.000000',
            'threshold_currency': 'KWD',
            'max_per_day': 4,
            'channels_chosen': true,
            'channels': ['in_app', 'whatsapp'],
          },
        ),
        _alert('low_stock', 'Stock is low', enabled: false),
        _alert('legal_deadline', 'A day of the law'),
        _alert('security_sign_in', 'A new sign-in', configurable: false),
      ],
      'meta': {
        'channels': [
          {'key': 'in_app', 'label': 'In the app', 'label_ar': 'In the app', 'available': true},
          {'key': 'whatsapp', 'label': 'WhatsApp', 'label_ar': 'WhatsApp', 'available': false},
        ],
      },
    },
    'PUT $_rules': saved,
  },
);

void main() {
  testWidgets('each matter is one row, and what is off is named without opening it', (
    tester,
  ) async {
    final page = await _open(tester);

    expect(page.says('Sales, money and stock'), isTrue);
    expect(page.says('Law and compliance'), isTrue);
    expect(page.says('Strategy and competitors'), isFalse, reason: 'this reader has none of it');
    expect(page.says('Stock is low'), isTrue);
    expect(page.says('A large sale'), isFalse);

    await page.tap('Sales, money and stock');
    expect(page.says('A large sale'), isTrue);
    // One that nobody can switch off has no switch.
    await page.tap('Always on');
    expect(page.says('A new sign-in'), isTrue);
    expect(find.byType(Switch), findsNWidgets(2));
  });

  testWidgets('a switch sends the whole rule, without the way that is not there any more', (
    tester,
  ) async {
    final page = await _open(tester);
    await page.tap('Sales, money and stock');
    await page.tap('A large sale');

    final sent = page.asked.lastWhere((one) => one.method == 'PUT').body! as Map;
    expect(sent, {
      'type': 'large_sale',
      'enabled': false,
      'max_per_day': 4,
      'channels': ['in_app'],
      'threshold_amount': '500.000000',
      'threshold_currency': 'KWD',
    });
  });

  testWidgets('a limit is changed in its sheet and goes with its currency', (tester) async {
    final page = await _open(tester);
    await page.tap('Sales, money and stock');
    // The server keeps six places after the point; nobody writes a limit so.
    expect(page.says('500.000000'), isFalse);
    await tester.tap(find.textContaining('Amount').first);
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).last, '750');
    await page.tap('Save');

    final sent = page.asked.lastWhere((one) => one.method == 'PUT').body! as Map;
    expect(sent['threshold_amount'], '750');
    expect(sent['threshold_currency'], 'KWD');
    expect(sent['enabled'], isTrue);
  });

  testWidgets('a refused switch says so at the alert it was pressed for', (tester) async {
    final page = await _open(
      tester,
      saved: (
        422,
        {
          'error': 'refused',
          'message': 'This alert cannot be changed now.',
          'message_ar': 'This alert cannot be changed now.',
        },
      ),
    );
    await page.tap('Sales, money and stock');
    await page.tap('A large sale');

    expect(page.says('This alert cannot be changed now.'), isTrue);
  });
}
