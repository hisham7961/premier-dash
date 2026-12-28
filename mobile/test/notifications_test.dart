/// The alerts feed, which is the one list in this product whose job is to be complete.
///
/// Two defects, and the second is the one that makes the first matter:
///
///  - the screen asked for page one and nothing else, and read neither `meta.total` nor
///    `meta.last_page`, so an owner with more than thirty alerts was shown thirty and told
///    nothing was missing — incomplete information presented as complete;
///  - no row was tappable. `grep -n 'onTap\|InkWell\|GestureDetector'` over the screen
///    returned nothing, while the payload has carried `deep_link` since alerts shipped and
///    the handset has had the screens to open. An alert about an overdue invoice was a dead
///    end on the device the owner is most likely to read it on.
library;

import 'dart:convert';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/notifications_screen.dart';
import 'package:premier_dashboard/ui/screens/record_detail_screens.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fonts.dart';

class _FakeStore extends SecureStore {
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

/// Forty-two alerts over two pages of thirty, as the server paginates them: page one holds
/// thirty, page two the remaining twelve, and `meta.total` says forty-two throughout.
class _Alerts extends http.BaseClient {
  final List<Uri> asked = [];

  static Map<String, dynamic> _alert(int index) {
    // Three kinds: one that names an invoice, one that names a section, one that names
    // nothing. Only the first has a screen on the handset.
    final kind = index % 3;

    return {
      'id': index,
      'type': switch (kind) {
        0 => 'overdue_invoice',
        1 => 'budget_overspent',
        _ => 'daily_summary',
      },
      'severity': switch (kind) {
        0 => 'danger',
        1 => 'warning',
        _ => 'info',
      },
      'title_en': 'Alert $index',
      'title_ar': 'تنبيه $index',
      'body_en': 'Something happened, number $index.',
      'body_ar': 'حدث شيء، رقم $index.',
      'data': <String, dynamic>{},
      'deep_link': switch (kind) {
        0 => '/invoices/${700 + index}',
        1 => '/budgets',
        _ => null,
      },
      'company_id': 1,
      'read_at': null,
      'created_at': '2026-12-01T08:00:00+00:00',
    };
  }

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');
    final page = int.tryParse(request.url.queryParameters['page'] ?? '1') ?? 1;

    final body = switch (path) {
      '/auth/me' => {
        'user': {
          'id': 1,
          'name': 'Owner',
          'email': 'owner@fixtures.test',
          'permissions': ['*'],
          'companies': <dynamic>[],
          'security': {'must_change_password': false, 'two_factor_enabled': false},
        },
      },
      '/notifications' => {
        'data': [for (var i = (page - 1) * 30; i < (page == 1 ? 30 : 42); i++) _alert(i)],
        'meta': {'total': 42, 'unread': 42, 'current_page': page, 'last_page': 2},
      },
      _ => {
        'data': <dynamic>[],
        'meta': {'total': 0, 'current_page': 1, 'last_page': 1},
      },
    };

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

void main() {
  setUpAll(loadTestFonts);

  late AuthController auth;
  late _Alerts client;

  setUp(() async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
    });

    client = _Alerts();
    auth = AuthController(store: _FakeStore(), httpClient: client);
    await auth.bootstrap(biometricRequired: false);
  });

  Future<void> open(WidgetTester tester, {String locale = 'en'}) async {
    tester.view.physicalSize = const Size(390, 1200);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      MaterialApp(
        theme: withTestFont(AppTheme.light()),
        locale: Locale(locale),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: NotificationsScreen(auth: auth, filters: FiltersController()),
      ),
    );

    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }
  }

  Future<void> toTheBottom(WidgetTester tester) async {
    await tester.drag(find.byType(CustomScrollView), const Offset(0, -6000));
    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }
  }

  testWidgets('states the server own total, not the number of rows it holds', (tester) async {
    await open(tester);

    // Thirty on screen, forty-two in the feed. The count comes from `meta.total`, which
    // neither client read. A register's line holds a count to the word it counts, so the spaces in it
    // are the ones that never break.
    // The register opens with one line that says both: how many are on screen and how many there are.
    expect(
      find.text(Strings.bound('30 of 42 results')),
      findsOneWidget,
      reason: 'the line of the register says the server own total',
    );
  });

  testWidgets('reaches the rest of the feed as the reader scrolls', (tester) async {
    await open(tester);
    expect(client.asked.where((u) => u.path.endsWith('/notifications')), hasLength(1));

    await toTheBottom(tester);
    // Page two arrives below the fold the scroll that fetched it reached, so the reader goes
    // on scrolling into it.
    await toTheBottom(tester);
    await toTheBottom(tester);

    final pages = client.asked
        .where((u) => u.path.endsWith('/notifications'))
        .map((u) => u.queryParameters['page'])
        .toList();
    expect(pages, containsAll(<String>['1', '2']), reason: 'page two was never asked for');
    expect(find.text('Alert 41'), findsOneWidget, reason: 'the last alert is unreachable');
  });

  testWidgets('an alert that names a record opens it', (tester) async {
    await open(tester);

    // Alert 0 names /invoices/700.
    await tester.tap(find.text('Alert 0'));
    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    expect(find.byType(RecordDetailScreen), findsOneWidget);
    expect(
      client.asked.any((u) => u.path.endsWith('/invoices/700')),
      isTrue,
      reason: 'the record the alert is about is the record that opens',
    );
  });

  testWidgets('an alert with no screen behind it draws no tap target', (tester) async {
    await open(tester);

    // Alert 1 names /budgets — a section, not a record — and alert 2 names nothing at all.
    for (final title in ['Alert 1', 'Alert 2']) {
      final card = find.ancestor(of: find.text(title), matching: find.byType(Card));
      expect(card, findsOneWidget);
      expect(
        find.descendant(of: card, matching: find.byType(InkWell)),
        findsNothing,
        reason: '$title has nowhere to go; an affordance that does nothing is worse than none',
      );
    }

    // And the one that does have somewhere to go has one.
    final actionable = find.ancestor(of: find.text('Alert 0'), matching: find.byType(Card));
    expect(find.descendant(of: actionable, matching: find.byType(InkWell)), findsWidgets);
  });

  testWidgets('the Arabic reader reads the Arabic the server wrote', (tester) async {
    await open(tester, locale: 'ar');

    expect(find.text('تنبيه 0'), findsOneWidget);
  });

  test('asking for the unread ones uses the parameter the endpoint reads', () async {
    // `unread_only`, which is what NotificationController reads. This sent `unread`, which it
    // does not know, so the filter never applied.
    await auth.notifications.index(unreadOnly: true);

    final asked = client.asked.lastWhere((u) => u.path.endsWith('/notifications'));
    expect(asked.queryParameters['unread_only'], '1');
    expect(asked.queryParameters.containsKey('unread'), isFalse);
  });
}
