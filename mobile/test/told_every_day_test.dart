/// What the pages an owner opens every day tell in the states that are rare: home, finance, the treasury, the group and the
/// reports with a figure that is an estimate, unknown or closed, with a part that did not come, with nothing in it.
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
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/kit/mark.dart' show EstimateMark;
import 'package:premier_dashboard/ui/kit/page/block.dart' show Block, Missed;
import 'package:premier_dashboard/ui/kit/page/known.dart' show Basis;
import 'package:premier_dashboard/ui/screens/account_kinds_screen.dart';
import 'package:premier_dashboard/ui/screens/analytics_screens.dart';
import 'package:premier_dashboard/ui/screens/cash_flow_screen.dart';
import 'package:premier_dashboard/ui/screens/list_screens.dart';
import 'package:premier_dashboard/ui/screens/record_detail_screens.dart';
import 'package:premier_dashboard/ui/screens/dashboard_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

typedef Json = Map<String, dynamic>;

/// What the server says to one question: a body, or the number of its refusal.
typedef Answer = Object? Function(http.BaseRequest asked);

const _names = ['Cedarline', 'Birch Medical', 'Dune Trading', 'Ember Labs', 'Fern Clinics'];

void main() {
  late AuthController auth;
  late FiltersController filters;

  Future<void> open(
    WidgetTester tester,
    Map<String, Answer> answers,
    Widget Function() page, {
    List<String> may = const [],
    int companies = 1,
    Size size = const Size(700, 5200),
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
    });
    auth = AuthController(store: _Store(), httpClient: _Client(answers, may, companies));
    await auth.bootstrap(biometricRequired: false);
    filters = FiltersController()
      ..available = [
        for (final (at, name) in _names.take(companies).indexed)
          Company(id: at + 1, name: name, displayName: name, color: '#1D4ED8'),
      ];
    tester.view.physicalSize = size;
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
  Json kept(String name) =>
      jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync()) as Json;
  void doubt(Object? metric, String basis) => (metric! as Json)
    ..['state'] = 'estimated'
    ..['basis'] = basis;
  Future<void> unfold(WidgetTester tester, String figure) async {
    await tester.tap(
      find.byWidgetPredicate((one) => one is Basis && one.figures.any((its) => its.$1 == figure)),
    );
    await tester.pump(const Duration(milliseconds: 600));
  }

  group('home', () {
    Future<void> shown(
      WidgetTester tester,
      void Function(Json answer) change, {
      Map<String, Answer> beside = const {},
      int companies = 1,
    }) {
      final answer = kept('dashboard');
      change(answer['data'] as Json);

      return open(
        tester,
        {'/dashboard': (_) => answer, ...beside},
        () => DashboardScreen(auth: auth, filters: filters),
        companies: companies,
      );
    }

    testWidgets('a net profit that is an estimate has its mark on it', (tester) async {
      await shown(
        tester,
        (answer) => doubt(
          ((answer['headline'] as Json)['net_profit'] as Json)['current'],
          'Some expenses have no kind.',
        ),
      );

      expect(
        find.descendant(of: find.byType(Block).first, matching: find.byType(EstimateMark)),
        findsOneWidget,
      );
    });

    testWidgets('customers counted from orders half read say so and why', (tester) async {
      await shown(tester, (answer) {
        final counts = answer['customers'] as Json;
        for (final key in ['new', 'returning', 'total']) {
          doubt(counts[key], 'Orders of one company are not all read.');
        }
      });
      await unfold(tester, 'Returning');

      expect(says('Orders of one company are not all read.'), findsOneWidget);
    });

    testWidgets('customers nobody can count say why', (tester) async {
      await shown(tester, (answer) {
        (answer['customers'] as Json)['returning'] = {
          'state': 'unavailable',
          'reason': 'never_synced',
          'detail': 'The orders were never read.',
        };
      });

      expect(says('The orders were never read.'), findsOneWidget);
    });

    testWidgets('what was reached of a target says what it rests on', (tester) async {
      await shown(tester, (answer) {
        final target = answer['target'] as Json;
        for (final one in [target, ...?(target['by_metric'] as List?)?.cast<Json>()]) {
          doubt(one['achieved'], 'Half the orders were read.');
        }
      });
      await unfold(tester, 'Achieved');

      expect(says('Half the orders were read.'), findsWidgets);
    });

    testWidgets('whose figures these are is told where their shares cannot be', (tester) async {
      await shown(
        tester,
        (answer) => (answer['meta'] as Json)['companies'] = [1, 2, 3, 4, 5],
        companies: 5,
        beside: {'/analytics/query': (_) => 500},
      );

      for (final name in _names) {
        expect(says(name), findsWidgets);
      }
      expect(find.byType(Missed), findsWidgets);
    });
  });

  group('finance', () {
    Future<void> shown(WidgetTester tester, {void Function(Json payers)? change}) {
      final payers = kept('payment-behaviour');
      change?.call(payers['data'] as Json);

      return open(
        tester,
        {'/finance': (_) => kept('finance'), '/customers/payment-behaviour': (_) => payers},
        () => FinanceScreen(auth: auth, filters: filters),
        may: ['finance.view', 'finance.view_receivables'],
      );
    }

    testWidgets('nobody in the ranking is told with how many were left out', (tester) async {
      await shown(tester, change: (payers) => payers['rows'] = <Json>[]);

      expect(says('13 customers had too few'), findsOneWidget);
    });

    testWidgets('what is not yet due says how many invoices it is', (tester) async {
      await shown(tester);
      final current =
          (((kept('finance')['data'] as Json)['working_capital'] as Json)['receivables_ageing']
                  as Json)['current']
              as Json;
      final many = (current['meta'] as Json)['records'];

      expect(says('$many invoices'), findsOneWidget);
    });
  });

  group('invoices', () {
    Json row(int id, Json own) => {
      'id': id,
      'number': 'INV/$id',
      'company_id': 1,
      'move_type': 'out_invoice',
      'is_credit_note': false,
      'state': 'posted',
      'payment_state': 'paid',
      'customer': {'partner_id': id, 'name': 'Customer $id'},
      'invoice_date': '2026-11-01',
      'due_date': '2026-12-01',
      'currency': 'KWD',
      'currency_decimals': 3,
      'amount_total': '100.000',
      'amount_outstanding': '0.000',
      ...own,
    };
    Future<void> listed(WidgetTester tester, List<Json> rows) => open(tester, {
      '/invoices': (_) => {
        'data': rows,
        'meta': {'current_page': 1, 'last_page': 1, 'total': rows.length},
      },
    }, () => InvoicesScreen(auth: auth, filters: filters));

    testWidgets('one in payment is not read as one that is paid', (tester) async {
      await listed(tester, [
        row(1, {}),
        row(2, {'payment_state': 'in_payment'}),
      ]);

      expect(says('Settled'), findsOneWidget);
      expect(says('In payment'), findsOneWidget);
    });

    testWidgets('one called paid with a part nobody knows is called so', (tester) async {
      await listed(tester, [
        row(1, {'amount_outstanding': null}),
      ]);

      expect(says('Paid'), findsOneWidget);
    });

    testWidgets('a credit note says what became of it', (tester) async {
      await listed(tester, [
        row(1, {'is_credit_note': true}),
        row(2, {
          'is_credit_note': true,
          'payment_state': 'not_paid',
          'amount_outstanding': '100.000',
        }),
        row(3, {'is_credit_note': true, 'payment_state': 'reversed'}),
      ]);

      expect(says('Credit note'), findsNWidgets(3));
      expect(says('Not paid'), findsOneWidget);
      expect(says('Reversed'), findsOneWidget);
    });

    Future<void> opened(WidgetTester tester, Json own) {
      final answer = kept('invoice');
      (answer['data'] as Json).addAll(own);

      return open(
        tester,
        {'/invoices/59869': (_) => answer},
        () => RecordDetailScreen.invoice(auth: auth, id: 59869, title: 'INV', filters: filters),
        may: ['finance.view'],
      );
    }

    testWidgets('an entry of which lines are missing says so before it is opened', (tester) async {
      await opened(tester, {});

      expect(says('3 of the 5 lines'), findsOneWidget);
    });

    testWidgets('what is open is told where the state does not tell it', (tester) async {
      await opened(tester, {'payment_state': 'reversed', 'amount_outstanding': '20000.000000'});
      expect(says('Outstanding'), findsOneWidget);
    });

    testWidgets('what is open is not told twice', (tester) async {
      await opened(tester, {});
      expect(says('Outstanding'), findsNothing, reason: 'all of it, as its state says');
    });
  });

  testWidgets('an account of which a part has no kind says how much, closed', (tester) async {
    Json money(String amount) => {'amount': amount, 'currency': 'KWD', 'decimals': 3};
    Json account(int id, int unknown, String amount) => {
      'account_id': id,
      'company_id': 1,
      'code': '69$id',
      'name': 'Sundries $id',
      'currency': 'KWD',
      'postings': 4,
      'unknown': unknown,
      'amount': money('300.000'),
      'unknown_amount': money(amount),
      'first_on': '2026-11-02',
      'last_on': '2026-12-01',
      'said': <Json>[],
    };
    await open(
      tester,
      {
        '/finance/account-kinds': (_) => {
          'data': {
            'companies': [
              {'id': 1, 'name': 'Cedarline', 'expenses': <Json>[], 'closed': <Json>[]},
            ],
            'kinds': <Json>[],
            'accounts': [account(41, 4, '300.000'), account(42, 1, '75.000')],
          },
        },
      },
      () => AccountKindsScreen(auth: auth, filters: filters),
      may: ['finance.view'],
    );

    expect(says('of a kind not known'), findsOneWidget);
    expect(says('75.000'), findsOneWidget);
  });

  testWidgets('a day below zero only with what is assumed is told in its closed row', (
    tester,
  ) async {
    final answer = kept('cash-flow');
    final plan = answer['data'] as Json;
    (plan['inputs'] as Json)['legal_costs'] = {
      'items': [
        {
          'label': 'A retainer',
          'standing': 'owed',
          'on': '2026-12-20',
          'amount': plan['opening_cash'],
          'counted': plan['opening_cash'],
        },
      ],
      'in_window': plan['opening_cash'],
    };
    final days = plan['buckets'] as List;
    plan['buckets'] = [days.first];
    final day = days.first as Json;
    day['closing'] = {...day['closing'] as Json, 'value': '5.000'};
    day['closing_with_assumptions'] = {...day['closing'] as Json, 'value': '-5.000'};
    await open(tester, {
      '/analytics/cash-flow': (_) => answer,
    }, () => CashFlowScreen(auth: auth, filters: filters));

    expect(says('Only once your assumptions are applied'), findsOneWidget);
  });
}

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
  _Client(this.answers, this.may, this.companies);

  final Map<String, Answer> answers;
  final List<String> may;
  final int companies;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    final said = path == '/auth/me'
        ? {
            'user': {
              'id': 1,
              'name': 'Owner',
              'email': 'owner@example.test',
              'permissions': ['dashboard.view', ...may],
              'companies': [
                for (final (at, name) in _names.take(companies).indexed)
                  {'id': at + 1, 'name': name, 'currency_code': 'KWD', 'accent_color': '#1D4ED8'},
              ],
              'must_change_password': false,
              'two_factor_enabled': true,
            },
          }
        : answers[path]?.call(request) ?? {'data': <Object>[], 'meta': <String, Object?>{}};

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(said is int ? {'message': 'No.'} : said))),
      said is int ? said : 200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}
