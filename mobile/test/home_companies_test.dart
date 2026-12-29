/// The home with one company, with nine of them, and with one that has no figures.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/dashboard_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_advice.dart' show Json;
import 'legal_screen.dart';

const _names = [
  'Amber Medical',
  'Basalt Trading',
  'Cobalt Care',
  'Delta Supplies',
  'Ember Labs',
  'Fern Clinics',
  'Garnet Pharma',
  'Harbour Goods',
  'Iris Diagnostics',
];

Json _money(String? value) => {
  'state': value == null ? 'unavailable' : 'ok',
  'value': value,
  'currency': 'KWD',
  'decimals': 3,
};

Json _pair(String? value) => {
  'current': _money(value),
  'comparison': _money(value),
  'percent': {'state': 'unavailable', 'value': null},
};

Json _home(int companies, {String? orders = '900000.000'}) => {
  'data': {
    'headline': {'confirmed_orders': _pair(orders)},
    'position': <String, dynamic>{},
    'margin': <String, dynamic>{},
    'customers': <String, dynamic>{},
    'trend': {'points': <Json>[], 'granularity': 'month'},
    'target': null,
    'meta': {
      'range': {'preset': 'this_year', 'start': '2026-01-01', 'end': '2026-12-29'},
      'companies': [for (var id = 1; id <= companies; id++) id],
      'reporting_currency': 'KWD',
      'reporting_currency_decimals': 3,
      'freshness': {'age_seconds': 60, 'is_stale': false},
    },
  },
};

/// What was ordered from each of the first ones. The last of them sold nothing in these days.
Json _byCompany(int companies) => {
  'data': {
    'rows': [
      for (var id = 1; id < companies; id++)
        {
          'keys': {'company': id},
          'labels': {'company': _names[id - 1]},
          'bucket': null,
          'metrics': {
            'revenue': {
              ..._pair('${(companies - id) * 25000}.000'),
              'percent': {'state': 'ok', 'value': id.isEven ? '-4.20' : '9.10'},
              'direction': id.isEven ? 'down' : 'up',
              'favourable': id.isOdd,
            },
          },
        },
    ],
    'totals': <String, dynamic>{},
    'metrics': ['revenue'],
    'total_groups': companies - 1,
  },
  'meta': <String, dynamic>{},
};

Future<(LegalScreen, FiltersController)> _open(
  WidgetTester tester,
  int companies, {
  String locale = 'en',
  String? orders = '900000.000',
}) async {
  late FiltersController chosen;
  final page = await openLegalScreen(
    tester,
    LegalModule.simulator,
    answers: {
      '/dashboard': _home(companies, orders: orders),
      '/kpis/definitions': {'data': <Json>[]},
      '/insights': {'data': <Json>[], 'meta': <String, dynamic>{}},
      'POST /analytics/query': _byCompany(companies),
    },
    permissions: const ['dashboard.view'],
    locale: locale,
    page: (auth, filters) {
      chosen = filters
        ..setAvailable([
          for (var id = 1; id <= companies; id++)
            Company(id: id, name: _names[id - 1], displayName: _names[id - 1]),
        ]);

      return DashboardScreen(auth: auth, filters: filters);
    },
  );

  return (page, chosen);
}

void main() {
  testWidgets('nine companies stand against each other, and one that sold nothing is named', (
    tester,
  ) async {
    final (page, chosen) = await _open(tester, 9);
    if (Platform.environment['SHOT_DIR'] case final into?) {
      await expectLater(find.byType(DashboardScreen), matchesGoldenFile('$into/nine.png'));
    }

    expect(page.lines, contains('9 companies'), reason: 'on the leading tile');
    expect(page.lines, contains('Companies'));
    for (final name in _names.take(8)) {
      expect(page.says(name), isTrue, reason: name);
    }
    expect(page.says('No orders in these days: Iris Diagnostics'), isTrue);

    // A press reads the page for that one alone.
    await page.tap('Cobalt Care');
    expect(chosen.companyIds, {3});
  });

  testWidgets('with one company nothing is put against anything', (tester) async {
    final (page, _) = await _open(tester, 1);

    expect(page.lines, isNot(contains('Companies')));
    expect(page.asked.where((one) => one.method == 'POST'), isEmpty);
  });

  testWidgets('without a figure the page says it is not available, and writes no nought', (
    tester,
  ) async {
    final (page, _) = await _open(tester, 1, orders: null, locale: 'ar');

    expect(page.says('غير متاح'), isTrue);
    expect([
      for (final line in page.lines)
        if (RegExp(r'^[-+−]?0(\.0+)?( KWD)?$').hasMatch(line)) line,
    ], isEmpty);
  });
}
