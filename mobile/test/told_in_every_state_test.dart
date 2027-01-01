/// What a page of the trade tells in the states that are rare: an order nobody has billed, a list with nothing in it, a
/// figure the server does not know, an account with fewer rights. Each of these was said before the pages were thought
/// anew, and is said in their own design now.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/money.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/analytics_screens.dart';
import 'package:premier_dashboard/ui/kit/segments.dart';
import 'package:premier_dashboard/ui/screens/customers_screen.dart';
import 'package:premier_dashboard/ui/screens/dashboards_screen.dart';
import 'package:premier_dashboard/ui/kit/draw/draw.dart' show DrawingKey, Parts;
import 'package:premier_dashboard/ui/screens/dashboard_screen.dart';
import 'package:premier_dashboard/ui/kit/page/known.dart' show Basis;
import 'package:premier_dashboard/ui/screens/filter_sheet.dart';
import 'package:premier_dashboard/ui/screens/outlook_screen.dart';
import 'package:premier_dashboard/ui/screens/what_if_screen.dart';
import 'package:premier_dashboard/ui/screens/assistant_screen.dart';
import 'package:premier_dashboard/ui/screens/budgets_screen.dart';
import 'package:premier_dashboard/ui/screens/reorder_screen.dart';
import 'package:premier_dashboard/ui/screens/list_screens.dart';
import 'package:premier_dashboard/ui/screens/logistics_screens.dart';
import 'package:premier_dashboard/ui/screens/purchase_orders_screen.dart';
import 'package:premier_dashboard/ui/screens/settings_screen.dart';
import 'package:premier_dashboard/ui/screens/suppliers_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

typedef _Answer = Object? Function(Uri asked);

void main() {
  late AuthController auth;
  late FiltersController filters;

  Future<void> open(
    WidgetTester tester,
    Map<String, _Answer> answers,
    Widget Function() page, {
    List<String> may = const [],
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
    });
    auth = AuthController(store: _Store(), httpClient: _Client(answers, may));
    await auth.bootstrap(biometricRequired: false);
    filters = FiltersController()
      ..available = const [
        Company(id: 1, name: 'Cedarline', displayName: 'Cedarline', color: '#1D4ED8'),
      ];
    // Tall enough that all of a page is built.
    tester.view.physicalSize = const Size(700, 4200);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      MaterialApp(
        locale: const Locale('en'),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: page(),
      ),
    );
    for (var i = 0; i < 12; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }
  }

  Finder says(String words) => find.textContaining(words, findRichText: true);

  group('purchase orders', () {
    String day(int from) =>
        DateTime.now().add(Duration(days: from)).toIso8601String().substring(0, 10);
    Map<String, Object?> order(int id, {String state = 'purchase', String? billed, int? due}) => {
      'id': id,
      'number': 'P000$id',
      'state': state,
      'supplier': {'id': id, 'name': 'Supplier $id'},
      'date_order': day(-20),
      if (due != null) 'expected_date': day(due),
      'amount_total': '100',
      'currency': 'KWD',
      'currency_decimals': 3,
      'receipt_status': due == null ? 'full' : 'partial',
      'invoice_status': billed,
      'company_id': 1,
    };

    Future<void> list(
      WidgetTester tester,
      List<Map<String, Object?>> rows, {
      List<Map<String, Object?>> open_ = const [],
    }) => open(tester, {
      '/purchase-orders': (asked) => _rows(
        asked.queryParameters['receipt_status'] == null
            ? rows
            : asked.queryParameters['receipt_status'] == 'partial'
            ? open_
            : const [],
      ),
    }, () => PurchaseOrdersScreen(auth: auth, filters: filters));

    testWidgets('an order that nobody has billed says so, late or not', (tester) async {
      await list(tester, [
        order(1, billed: 'invoiced'),
        order(2, billed: 'no'),
        order(3, billed: 'to invoice', due: -4),
      ]);

      expect(says('nothing to bill'), findsOneWidget);
      expect(says('4 days late'), findsOneWidget);
      expect(says('to bill'), findsNWidgets(2), reason: 'late and waiting for its bill as well');
    });

    testWidgets('an order that is locked says so', (tester) async {
      await list(tester, [order(1, state: 'done', billed: 'invoiced'), order(2)]);

      expect(says('locked'), findsOneWidget);
    });

    testWidgets('what an order is, and is not, stands where nothing is outstanding', (
      tester,
    ) async {
      await list(tester, const []);

      expect(says('No purchase orders in this period.'), findsOneWidget);
      expect(says('A purchase order is a commitment, not an expense.'), findsOneWidget);
    });

    testWidgets('orders without a day are counted, and none is named as the next', (tester) async {
      await list(tester, [order(1)], open_: [order(5)]);

      expect(says('Part arrived'), findsWidgets);
      expect(says('Expected next'), findsNothing);
      expect(says('Ask about first'), findsNothing);
    });
  });

  group('suppliers', () {
    testWidgets('what is owed and not known is not read as nothing owed', (tester) async {
      Map<String, Object?> one(int id, Object owed) => {
        'id': '$id',
        'name': 'Supplier $id',
        'orders': 2,
        'committed': _ok('50'),
        'open_payable': owed,
        'company_ids': [1],
      };
      await open(
        tester,
        {
          '/suppliers': (_) => _rows([
            one(1, _ok('0')),
            one(2, {'state': 'unavailable', 'reason': 'no_rate'}),
          ]),
        },
        () => SuppliersScreen(auth: auth, filters: filters),
        may: ['finance.view_payables'],
      );

      expect(says('Open payable: not available'), findsOneWidget);
    });

    testWidgets('that nothing arrived without a bill is said', (tester) async {
      await open(
        tester,
        {
          '/suppliers/7': (_) => {
            'data': {
              'id': '7',
              'name': 'Supplier 7',
              'lifetime': {'orders': 1, 'committed': _ok('50')},
              'window': {'committed': _ok('50'), 'billed': _ok('0'), 'paid': _ok('0')},
              'open_payable': _ok('0'),
              'aging': {'current': _ok('0')},
              'open_commitments': {
                'orders_awaiting_receipt': 0,
                'awaiting_receipt': _ok('0'),
                'orders_awaiting_bill': 0,
                'awaiting_bill': _ok('0'),
              },
            },
          },
        },
        () => SupplierDetailScreen(auth: auth, filters: filters, id: '7', title: 'Supplier 7'),
        may: ['purchases.view'],
      );

      expect(says('not_permitted'), findsNothing);
      expect(says('Received, not yet billed'), findsOneWidget);
      expect(says('0 purchase orders'), findsOneWidget);
    });

    Future<void> one(WidgetTester tester, Map<String, Object?> told) => open(
      tester,
      {
        '/suppliers/7': (_) => {
          'data': {
            'id': '7',
            'name': 'Supplier 7',
            'lifetime': {'orders': 1, 'committed': _ok('50')},
            'window': {'committed': _ok('50'), 'billed': _ok('0'), 'paid': _ok('0')},
            'open_payable': _ok('80'),
            ...told,
          },
        },
      },
      () => SupplierDetailScreen(auth: auth, filters: filters, id: '7', title: 'Supplier 7'),
      may: ['purchases.view', 'finance.view_payables'],
    );

    testWidgets('an open bill names the day it was billed and the day it is due', (tester) async {
      await one(tester, {
        'recent_bills': [
          {
            'id': 4,
            'number': 'BILL/4',
            'amount_total': '80',
            'amount_residual': '80',
            'currency': 'KWD',
            'invoice_date': '2026-03-04',
            'due_date': '2026-04-15',
          },
        ],
      });
      await tester.tap(find.text('Bills'));
      await tester.pump(const Duration(milliseconds: 400));

      expect(says('4 Mar'), findsOneWidget);
      expect(says('late since'), findsOneWidget);
      expect(says('15 Apr'), findsOneWidget);
    });

    testWidgets(
      'an age of what is owed, and what is still to be billed, say why they are not known',
      (tester) async {
        await one(tester, {
          'aging': {
            'current': _ok('50'),
            'overdue_1_30': {
              'state': 'unavailable',
              'reason': 'missing_exchange_rate',
              'detail': 'No rate for the dirham in March.',
            },
          },
          'open_commitments': {
            'orders_awaiting_receipt': 0,
            'awaiting_receipt': _ok('0'),
            'orders_awaiting_bill': 2,
            'awaiting_bill': {
              'state': 'unavailable',
              'reason': 'missing_exchange_rate',
              'detail': 'No rate for the dirham in May.',
            },
          },
        });

        expect(says('No rate for the dirham in March.'), findsOneWidget);
        expect(says('2 purchase orders. No rate for the dirham in May.'), findsOneWidget);
      },
    );

    testWidgets('a period of which one figure is not known is not read as one without an order', (
      tester,
    ) async {
      await one(tester, {
        'window': {
          'committed': {
            'state': 'unavailable',
            'reason': 'missing_exchange_rate',
            'detail': 'No rate for the dirham in May.',
          },
          'billed': _ok('0'),
          'paid': _ok('0'),
        },
      });

      expect(says('No supplier was ordered from'), findsNothing);
      expect(says('No rate for the dirham in May.'), findsOneWidget);
      expect(find.text('Billed'), findsOneWidget);
      expect(find.text('Paid'), findsOneWidget);
    });
  });

  group('customers', () {
    Map<String, Object?> one(int id, Object owed) => {
      'id': '$id',
      'name': 'Customer $id',
      'orders': 2,
      'revenue': _ok('50'),
      'open_balance': owed,
    };

    testWidgets('a balance that is not known is not read as nothing owed', (tester) async {
      await open(
        tester,
        {
          '/customers': (_) => _rows([
            one(1, _ok('0')),
            one(2, {'state': 'unavailable', 'reason': 'no_rate'}),
          ]),
        },
        () => CustomersScreen(auth: auth, filters: filters),
        may: ['finance.view_receivables'],
      );

      expect(says('Open balance: not available'), findsOneWidget);
    });

    testWidgets('the segments are reached from an empty list, and the list from no segments', (
      tester,
    ) async {
      await open(tester, {
        '/customers/segments': (_) => {
          'data': {'state': 'unavailable', 'reason': 'not_permitted'},
        },
      }, () => CustomersScreen(auth: auth, filters: filters));
      Future<void> settle() async {
        for (var i = 0; i < 12; i++) {
          await tester.pump(const Duration(milliseconds: 120));
        }
      }

      await tester.tap(says('Segments'));
      await settle();
      expect(find.byType(FilterButton), findsNothing);
      await tester.tap(find.byTooltip('List'));
      await settle();
      expect(find.byType(FilterButton), findsOneWidget);
    });

    testWidgets('what is owed and may not be seen is named with its reason', (tester) async {
      await open(
        tester,
        {
          '/customers/7': (_) => {
            'data': {
              'id': '7',
              'name': 'Customer 7',
              'lifetime': {'orders': 1, 'revenue': _ok('50')},
              'window': {
                'revenue': _ok('50'),
                'invoiced': {'state': 'unavailable', 'reason': 'not_permitted'},
                'collected': _ok('0'),
              },
              'open_balance': {'state': 'unavailable', 'reason': 'not_permitted'},
            },
          },
        },
        () => CustomerDetailScreen(auth: auth, filters: filters, id: '7', title: 'Customer 7'),
        may: ['sales.view_customers'],
      );

      expect(says('Open balance'), findsOneWidget);
      expect(
        says(const Strings(Locale('en'))('metric.reason.not_permitted')),
        findsNWidgets(2),
        reason: 'of what is owed and of what was invoiced',
      );
    });
  });

  group('forecasts', () {
    Map<String, dynamic> kept(String name) =>
        jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
            as Map<String, dynamic>;
    Map<String, dynamic> within(Map<String, dynamic> map, String key) =>
        map[key] as Map<String, dynamic>;
    const notKnown = {'state': 'unavailable', 'reason': 'not_permitted'};
    final why = const Strings(Locale('en'))('metric.reason.not_permitted');

    testWidgets('what was looked for is said where nothing unusual was found', (tester) async {
      final answer = kept('analytics-forecast-weekly');
      within(answer, 'data')['anomalies'] = <Object>[];
      await open(tester, {
        '/analytics/metrics': (_) => kept('analytics-metrics'),
        '/analytics/forecast': (_) => answer,
      }, () => OutlookScreen(auth: auth, filters: filters));

      expect(says(const Strings(Locale('en'))('outlook.nothingUnusual')), findsOneWidget);
      expect(says(const Strings(Locale('en'))('outlook.anomaliesNote')), findsOneWidget);
    });

    testWidgets('every line says how far in percent it goes, and why nothing breaks even', (
      tester,
    ) async {
      final answer = kept('what-if');
      final data = within(answer, 'data');
      within(data, 'impact')['revenue'] = {
        'change': _ok('12'),
        'change_percent': {'state': 'ok', 'value': '37.5', 'unit': 'percent'},
      };
      data['break_even'] = {'revenue': notKnown, 'distance': notKnown};
      await open(tester, {
        '/analytics/what-if/levers': (_) => kept('what-if-levers'),
        '/analytics/what-if': (_) => answer,
      }, () => WhatIfScreen(auth: auth, filters: filters));
      await tester.tap(find.byType(Choice).first);
      await tester.pump();
      await tester.tap(says('Run').last);
      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(says('37.5'), findsOneWidget);
      expect(says(why), findsNWidgets(2));
    });

    testWidgets('a plan says why one of its figures is not known', (tester) async {
      await open(tester, {
        '/budgets': (_) => {
          'data': [
            {
              'subject': {'company_id': 1, 'measure': 'revenue', 'measure_label': 'Revenue'},
              'periods': [
                {
                  'period': {'type': 'month', 'start': '2026-12-01', 'end': '2026-12-31'},
                  'budget': _ok('10'),
                  'actual': _ok('5'),
                  'variance': notKnown,
                },
              ],
              'year': {
                'fiscal_year': 2026,
                'forecast': notKnown,
                'actual_to_date': {'state': 'unavailable', 'reason': 'no_rate'},
              },
            },
          ],
          'meta': <String, Object?>{},
        },
      }, () => BudgetsScreen(auth: auth, filters: filters));

      expect(says(why), findsNWidgets(2));
      expect(says(const Strings(Locale('en'))('budgets.yearActual')), findsOneWidget);
    });

    testWidgets('a plan names each figure that is an estimate, closed and open', (tester) async {
      Map<String, Object?> estimated(String value, String basis) => {
        ..._ok(value),
        'state': 'estimated',
        'basis': basis,
      };
      Map<String, Object?> plan(String measure, Object actual, {Object? year}) => {
        'subject': {
          'company_id': 1,
          'measure': measure,
          'measure_label': measure,
          'period_type': 'month',
        },
        'periods': [
          {
            'period': {'type': 'month', 'start': '2026-12-01', 'end': '2026-12-31'},
            'budget': _ok('10'),
            'actual': actual,
            'variance': _ok('1'),
          },
        ],
        'year': ?year,
      };
      await open(tester, {
        '/budgets': (_) => {
          'data': [
            plan(
              'Revenue',
              _ok('5'),
              year: {
                'fiscal_year': 2026,
                'budget': notKnown,
                'forecast': estimated('90', 'The pace so far, kept up.'),
                'actual_to_date': estimated('40', 'Some costs are of today.'),
              },
            ),
            plan('Gross profit', estimated('7', 'Some costs are of today.')),
          ],
          'meta': <String, Object?>{},
        },
      }, () => BudgetsScreen(auth: auth, filters: filters));

      // The year of the first, and the row of the second while it is closed.
      expect(says('Estimate'), findsNWidgets(3));
      expect(says(why), findsOneWidget, reason: 'the plan of the year');
      await tester.tap(says(const Strings(Locale('en'))('budgets.yearActual')).last);
      await tester.pump(const Duration(milliseconds: 400));
      expect(says('Some costs are of today.'), findsOneWidget);
    });

    testWidgets('what was is marked where it is an estimate itself, and so is every step', (
      tester,
    ) async {
      final answer = kept('what-if');
      final data = within(answer, 'data');
      final baseline = within(data, 'baseline');
      for (final line in baseline.values.whereType<Map>()) {
        line['state'] = 'ok';
      }
      Future<int> marks() async {
        await open(tester, {
          '/analytics/what-if/levers': (_) => kept('what-if-levers'),
          '/analytics/what-if': (_) => answer,
        }, () => WhatIfScreen(auth: auth, filters: filters));
        await tester.tap(find.byType(Choice).first);
        await tester.pump();
        await tester.tap(says('Run').last);
        for (var i = 0; i < 12; i++) {
          await tester.pump(const Duration(milliseconds: 120));
        }
        return says('Estimate').evaluate().length;
      }

      final measured = await marks();
      expect(says('Net profit, Estimate'), findsOneWidget);
      within(baseline, 'gross_profit')['state'] = 'estimated';
      await tester.pumpWidget(const SizedBox());
      expect(await marks(), measured + 1);
    });

    testWidgets('what is worth ordering is said over a band without a row', (tester) async {
      final answer = kept('reorder')..['data'] = <Object>[];
      within(answer, 'meta')['actionable'] = 3;
      await open(tester, {
        '/analytics/reorder': (_) => answer,
      }, () => ReorderScreen(auth: auth, filters: filters));

      expect(says(const Strings(Locale('en'))('reorder.actionable', {'n': 3})), findsOneWidget);
    });
  });

  group('home', () {
    Future<void> shown(WidgetTester tester, void Function(Map<String, dynamic> answer) change) {
      final answer = jsonDecode(
        File('../tools/screens/fixtures/dashboard.json').readAsStringSync(),
      ) as Map<String, dynamic>;
      change(answer['data'] as Map<String, dynamic>);

      return open(tester, {
        '/dashboard': (_) => answer,
      }, () => DashboardScreen(auth: auth, filters: filters));
    }

    testWidgets('a margin nobody can work out says why', (tester) async {
      await shown(tester, (answer) {
        (answer['margin'] as Map)['gross_margin_percent'] = {
          'state': 'unavailable',
          'reason': 'no_cost_basis',
          'detail': 'No cost was recorded in these days.',
        };
      });

      expect(says('No cost was recorded in these days.'), findsOneWidget);
    });

    testWidgets('a margin and a collection that are estimates say so and why', (tester) async {
      await shown(tester, (answer) {
        for (final (at, basis) in [
          ((answer['margin'] as Map)['gross_margin_percent'], 'Some costs are of today.'),
          (
            ((answer['headline'] as Map)['collections'] as Map)['current'],
            'Some rates are of the day before.',
          ),
        ]) {
          (at as Map)
            ..['state'] = 'estimated'
            ..['basis'] = basis;
        }
      });

      await tester.tap(find.byType(Basis).first);
      await tester.pump(const Duration(milliseconds: 600));
      expect(says('Some costs are of today.'), findsOneWidget);
      expect(says('Some rates are of the day before.'), findsOneWidget);
    });
  });

  group('drawings', () {
    testWidgets('parts beside one below nought are no shares of a whole', (tester) async {
      Future<int> touched(String ours, String theirs) async {
        await open(
          tester,
          const {},
          () => Material(
            child: Parts([
              ('Ours', Decimal.tryParse(ours), null),
              ('Theirs', Decimal.tryParse(theirs), null),
            ], says: 'Whose it is'),
          ),
        );
        expect(says('Theirs'), findsOneWidget);

        return find
            .descendant(of: find.byType(Parts), matching: find.byType(GestureDetector))
            .evaluate()
            .length;
      }

      final without = await touched('0', '0');
      expect(await touched('100', '20'), without + 2);
      expect(await touched('100', '-20'), without, reason: 'the other would fill the bar');
    });
  });

  group('dashboards', () {
    Map<String, dynamic> kept(String name) =>
        jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
            as Map<String, dynamic>;
    Future<List<Map<String, dynamic>>> built(
      WidgetTester tester,
      void Function(List<Map<String, dynamic>> widgets) change,
    ) async {
      final answer = kept('dashboard-render');
      final widgets = [
        for (final one in (answer['data'] as Map)['widgets'] as List)
          if (one['state'] == 'ok') one as Map<String, dynamic>,
      ];
      change(widgets);
      await open(tester, {
        '/dashboards': (_) => kept('dashboards'),
        '/dashboards/catalogue': (_) => kept('dashboard-catalogue'),
        '/dashboards/1/render': (_) => answer,
      }, () => DashboardsScreen(auth: auth, filters: filters));

      return widgets;
    }

    Map<String, dynamic> figureOf(Map<String, dynamic> one) =>
        (one['totals'] as Map).values.first as Map<String, dynamic>;
    void estimate(Object? metric) => (metric! as Map)
      ..['state'] = 'estimated'
      ..['basis'] = 'Some costs are of today.';

    testWidgets('a figure that is an estimate says so and why, and so does the one before it', (
      tester,
    ) async {
      await built(tester, (widgets) {});
      final others = says('Estimate').evaluate().length;
      await tester.pumpWidget(const SizedBox());
      await built(tester, (widgets) {
        estimate(figureOf(widgets[2])['current']);
        estimate(figureOf(widgets[3])['comparison']);
      });

      expect(says('Estimate'), findsNWidgets(others + 2));
      await tester.tap(find.byType(Basis).last);
      await tester.pump(const Duration(milliseconds: 400));
      expect(says('Some costs are of today.'), findsOneWidget);
    });

    testWidgets('a hatched month is named under a figure that is none itself', (tester) async {
      await built(tester, (widgets) {});
      expect(find.byType(DrawingKey), findsNothing);
      await tester.pumpWidget(const SizedBox());

      await built(tester, (widgets) {
        final course = widgets.firstWhere((one) => one['kind'] == 'line_chart');
        estimate((((course['rows'] as List).last as Map)['metrics'] as Map).values.first);
      });
      expect(find.byType(DrawingKey), findsOneWidget);
    });

    testWidgets('a course of one day is still a widget of the dashboard', (tester) async {
      await built(tester, (widgets) {
        final course = widgets.firstWhere((one) => one['kind'] == 'line_chart');
        course['rows'] = [(course['rows'] as List).last];
      });

      expect(says('One period is not a trend.'), findsWidgets);
    });

    testWidgets('the one that opens first is named among them', (tester) async {
      await built(tester, (widgets) {});
      await tester.tap(says('The whole business').first);
      await tester.pumpAndSettle();

      expect(says('opens first'), findsOneWidget);
    });
  });

  group('assistant', () {
    testWidgets('a conversation of which nothing may be seen can still be gone on with', (
      tester,
    ) async {
      final words = const Strings(Locale('en'));
      await open(tester, {
        '/ai/conversations/5': (_) => {
          'data': {'id': 5, 'title': '', 'title_withheld': true, 'messages': <Object>[]},
          'meta': {'withheld': 2},
        },
      }, () => ConversationScreen(auth: auth, filters: filters, conversation: 5));

      expect(says(words.plural('assistant.withheld', 2)), findsOneWidget);
      expect(says(words('assistant.openerTitle')), findsOneWidget);
    });
  });

  group('entrance', () {
    testWidgets('the accounts that open this one are named before what is said of them', (
      tester,
    ) async {
      await open(tester, {
        '/auth/federated': (_) => {
          'data': [
            {'provider': 'google', 'email_at_link': 'owner@example.test'},
          ],
        },
      }, () => SettingsScreen(auth: auth, settings: SettingsController()));

      expect(says('Linked sign-in accounts: these can open this account'), findsOneWidget);
    });
  });

  group('stock', () {
    testWidgets('a balance says what is free where that is not what is there', (tester) async {
      Map<String, Object?> row(int id, String free) => {
        'id': id,
        'product': {'id': id, 'name': 'Product $id'},
        'warehouse': 'Main',
        'quantity': '40',
        'reserved': '0',
        'available': free,
        'value': '5',
        'value_currency': 'KWD',
        'company_id': 1,
      };
      await open(
        tester,
        {
          '/inventory/balances': (_) => _rows([row(1, '40'), row(2, '31')]),
        },
        () => StockScreen(auth: auth, filters: filters),
        may: ['inventory.view'],
      );
      await tester.tap(says('By location').first);
      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(says('31 free to use'), findsOneWidget);
      expect(says('40 free to use'), findsNothing);
    });

    testWidgets('an item without any place says so before it is opened', (tester) async {
      await open(
        tester,
        {
          '/inventory/by-item': (_) => _rows([
            {
              'product': {'id': 1, 'name': 'Loose goods'},
              'total': {'on_hand': '3', 'reserved': '0', 'free_to_use': '3'},
              'places': <Object>[],
              'company_id': 1,
            },
          ]),
        },
        () => StockScreen(auth: auth, filters: filters),
        may: ['inventory.view'],
      );

      expect(says('Places: 0'), findsOneWidget);
    });

    testWidgets('where no product is watched it says of how many', (tester) async {
      await open(
        tester,
        {
          '/inventory': (_) => {
            'data': {
              'position': {'stock_value': _ok('900')},
              'attention': {
                'thresholds_not_set': {'count': 66, 'covered': 0},
              },
            },
            'meta': <String, Object?>{},
          },
        },
        () => InventoryScreen(auth: auth, filters: filters),
        may: ['inventory.view'],
      );

      expect(says('0 of 66 products monitored'), findsOneWidget);
    });
  });

  group('sales', () {
    testWidgets('an average that cannot be told says why, in the month without an order', (
      tester,
    ) async {
      const none = {'state': 'unavailable', 'reason': 'no_orders'};
      await open(
        tester,
        {
          '/sales': (_) => {
            'data': {
              'totals': {
                'order_count': {'state': 'ok', 'value': 0},
                'average_order_value': none,
                'tax': none,
              },
              'comparison': {
                'confirmed_orders': {'current': _ok('0')},
              },
            },
            'meta': <String, Object?>{},
          },
        },
        () => SalesScreen(auth: auth, filters: filters),
        may: ['sales.view_customers'],
      );

      expect(says('No orders in this period'), findsOneWidget);
      await tester.tap(says(const Strings(Locale('en'))('kpi.tax')).first);
      await tester.pump(const Duration(seconds: 1));
      await tester.pump(const Duration(seconds: 1));
      expect(says('No orders in this period'), findsNWidgets(2));
    });
  });

  group('orders', () {
    testWidgets('one that is completed says so', (tester) async {
      Map<String, Object?> order(int id, String state) => {
        'id': id,
        'number': 'S000$id',
        'state': state,
        'partner': {'id': id, 'name': 'Customer $id'},
        'date_order': '2026-12-02',
        'amount_total': '100',
        'currency': 'KWD',
        'company_id': 1,
      };
      await open(tester, {
        '/orders': (asked) => _rows(
          asked.queryParameters['invoice_status'] == null
              ? [order(1, 'sale'), order(2, 'done')]
              : const [],
        ),
      }, () => OrdersScreen(auth: auth, filters: filters));

      expect(says('completed'), findsOneWidget);
    });
  });
}

Map<String, Object?> _ok(String value) => {
  'state': 'ok',
  'value': value,
  'currency': 'KWD',
  'decimals': 3,
};

Map<String, Object?> _rows(
  List<Map<String, Object?>> rows, [
  Map<String, Object?> more = const {},
]) => {
  'data': rows,
  'meta': {'current_page': 1, 'last_page': 1, 'total': rows.length, 'per_page': 25, ...more},
};

class _Store extends SecureStore {
  @override
  Future<String?> readToken() async => 'fixture-token';
  @override
  Future<void> writeToken(String token) async {}
  @override
  Future<void> clearToken() async {}
  @override
  Future<String?> readDeviceId() async => 'fixture-device';
  @override
  Future<void> writeDeviceId(String id) async {}
}

class _Client extends http.BaseClient {
  _Client(this.answers, this.may);

  final Map<String, _Answer> answers;
  final List<String> may;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    final body = path == '/auth/me'
        ? {
            'user': {
              'id': 1,
              'name': 'Owner',
              'email': 'owner@example.test',
              'permissions': ['dashboard.view', ...may],
              'companies': [
                {'id': 1, 'name': 'Cedarline', 'currency_code': 'KWD', 'accent_color': '#1D4ED8'},
              ],
              'must_change_password': false,
              'two_factor_enabled': true,
            },
          }
        : answers[path]?.call(request.url) ?? {'data': <Object>[], 'meta': <String, Object?>{}};

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}
