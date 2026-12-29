/// My decisions, as the phone keeps them — V3 §29.
///
/// What is filed is a finding's identity, not its figures, and the two orderings on the screen
/// are the whole of its judgement: the rows asking for something today come first, and a
/// follow-up with no date is never overdue, because it was never due.
///
/// The second half tests the other end of the same mechanism — filing a decision from the
/// insights screen, which the handset could not do at all before.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/decisions.dart';
import 'package:premier_dashboard/models/insights.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/decisions_screen.dart';
import 'package:premier_dashboard/ui/screens/insights_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
        as Map<String, dynamic>;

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

class _DecisionClient extends http.BaseClient {
  _DecisionClient({this.book, this.insights = 'insights-decided-en'});

  final Map<String, dynamic>? book;
  final String insights;

  final List<Uri> asked = [];
  final List<Map<String, dynamic>> posted = [];
  final List<String> deleted = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    if (request.method == 'POST' && path == '/insights/decisions') {
      posted.add(jsonDecode((request as http.Request).body) as Map<String, dynamic>);
      return _reply(request, {'data': <String, dynamic>{}});
    }

    if (request.method == 'DELETE' && path.startsWith('/insights/decisions/')) {
      deleted.add(path.split('/').last);
      return _reply(request, {'data': <String, dynamic>{}});
    }

    final body = switch (path) {
      '/insights/decisions' => book ?? _fixture('insight-decisions'),
      '/insights' => _fixture(insights),
      '/auth/me' => _fixture('me'),
      '/companies' => _fixture('companies'),
      _ => {'data': <dynamic>[], 'meta': <String, dynamic>{}},
    };

    return _reply(request, body);
  }

  http.StreamedResponse _reply(http.BaseRequest request, Map<String, dynamic> body) =>
      http.StreamedResponse(
        Stream.value(utf8.encode(jsonEncode(body))),
        200,
        headers: {
          'content-type': 'application/json',
          contractHeader.toLowerCase(): '${Env.contract}',
        },
        request: request,
      );
}

void main() {
  group('the book', () {
    test('keeps identity rather than figures, and says so', () {
      final book = DecisionBook.from(_fixture('insight-decisions'));

      expect(book.decisions, hasLength(3));
      expect(book.counts['saved'], 2);
      expect(book.counts['follow_up'], 1);
      expect(book.noteText(false), contains('keeps its identity and not its figures'));
      expect(book.noteText(true), isNotEmpty);

      // A fingerprint, not a row of numbers: that is what a decision is filed against.
      expect(book.decisions.first.fingerprint, isNotEmpty);
    });

    test('a dated follow-up comes before an undated one, never among the saved', () {
      final book = DecisionBook.from(_fixture('insight-decisions'));

      expect(book.followUps.map((d) => d.id), [1]);
      expect(book.followUps.single.kind, 'forecast_cash_shortage');
      expect(book.followUps.single.followUpOn, '2027-01-12');
      // Newest first among the rest.
      expect(book.saved.map((d) => d.id), [3, 2]);
      expect(book.saved.every((d) => !d.isFollowUp), isTrue);
    });

    test('a follow-up with no date is never overdue', () {
      const dated = SavedDecision(
        id: 1,
        kind: 'revenue_shift',
        state: 'follow_up',
        followUpOn: '2026-12-01',
      );
      const undated = SavedDecision(id: 2, kind: 'revenue_shift', state: 'follow_up');

      final today = DateTime(2026, 12, 18);
      expect(dated.isOverdue(today), isTrue);
      expect(undated.isOverdue(today), isFalse);
      expect(undated.hasDate, isFalse);
      // The day itself is not late.
      expect(
        const SavedDecision(
          id: 3,
          kind: 'revenue_shift',
          state: 'follow_up',
          followUpOn: '2026-12-18',
        ).isOverdue(today),
        isFalse,
      );
    });

    test('a decision about a product carries which product', () {
      final book = DecisionBook.from(_fixture('insight-decisions'));
      final stock = book.decisions.firstWhere((d) => d.kind == 'excess_inventory');

      expect(stock.subject, '7');
      expect(stock.subjectName, 'NordMed Zinc Complex 500ml');
      expect(stock.companies, [1]);
      expect(stock.periodStart, '2026-11-19');
    });
  });

  group('a finding', () {
    test('carries what a decision has to be filed against', () {
      final answer = InsightsAnswer.from(_fixture('insights-decided-en'));
      final finding = answer.insights.first;

      expect(finding.kind, 'revenue_shift');
      expect(finding.periodStart, '2026-11-19');
      expect(finding.periodEnd, '2026-12-18');
      expect(finding.companyIds, [1]);
      expect(finding.fingerprint, isNotEmpty);
      expect(finding.decision?.state, 'saved');
      expect(finding.decision?.note, isNotEmpty);
      expect(finding.decision?.followUpOn, isNull);
    });
  });

  group('the screen', () {
    late AuthController auth;
    late _DecisionClient client;

    Future<void> start({
      Map<String, dynamic>? book,
      String insights = 'insights-decided-en',
    }) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _DecisionClient(book: book, insights: insights);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, Widget home, {String locale = 'en'}) async {
      tester.view.physicalSize = const Size(900, 5200);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          locale: Locale(locale),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: home,
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('puts what is due before what is merely kept', (tester) async {
      await start();
      await open(tester, DecisionsScreen(auth: auth, today: DateTime(2026, 12, 18)));

      expect(find.text('My decisions'), findsOneWidget);
      expect(find.text('To follow up'), findsOneWidget);
      await tester.tap(find.text('The finding is kept, not its figures'));
      await tester.pumpAndSettle();
      expect(find.textContaining('measured again each time you open them'), findsOneWidget);
      // Due in January, read on the eighteenth of December: a date, not a reproach.
      expect(find.textContaining('Due '), findsOneWidget);
      expect(find.textContaining('Overdue since'), findsNothing);
    });

    testWidgets('a date that has passed is marked overdue in a word', (tester) async {
      await start();
      await open(tester, DecisionsScreen(auth: auth, today: DateTime(2027, 3, 1)));

      expect(find.textContaining('Overdue since'), findsOneWidget);
      expect(find.textContaining('Due '), findsNothing);
    });

    testWidgets('withdrawing one asks the server to forget it', (tester) async {
      await start();
      await open(tester, DecisionsScreen(auth: auth, today: DateTime(2026, 12, 18)));

      await tester.tap(find.text('Remove').first);
      await tester.pumpAndSettle();

      expect(client.deleted, isNotEmpty);
      expect(client.deleted.first, '1');
    });

    testWidgets('nothing filed is an empty state, not an empty list', (tester) async {
      await start(book: {'data': <dynamic>[], 'meta': <String, dynamic>{}});
      await open(tester, DecisionsScreen(auth: auth));

      expect(find.text('Nothing saved yet'), findsOneWidget);
    });

    testWidgets('Arabic names the same things in Arabic', (tester) async {
      await start();
      await open(
        tester,
        DecisionsScreen(auth: auth, today: DateTime(2026, 12, 18)),
        locale: 'ar',
      );

      expect(find.text('قراراتي'), findsOneWidget);
      expect(find.text('للمتابعة'), findsWidgets);
      expect(find.text('إزالة'), findsWidgets);
    });
  });

  group('filing from a finding', () {
    late AuthController auth;
    late FiltersController filters;
    late _DecisionClient client;

    Future<void> start() async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _DecisionClient();
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester) async {
      tester.view.physicalSize = const Size(900, 6000);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          locale: const Locale('en'),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: InsightsScreen(auth: auth, filters: filters),
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('files the identity of the finding, not its figures', (tester) async {
      await start();
      await open(tester);

      // The first finding is already saved; dismissing it files a different state against the
      // same identity.
      await tester.tap(find.widgetWithText(ChoiceChip, 'Dismiss').first);
      await tester.pumpAndSettle();

      expect(client.posted, hasLength(1));
      final sent = client.posted.single;
      expect(sent['kind'], 'revenue_shift');
      expect(sent['state'], 'dismissed');
      expect(sent['period_start'], '2026-11-19');
      expect(sent['period_end'], '2026-12-18');
      expect(sent['companies'], [1]);
      // No figures travel with it: what is stored is which check, about what, over when.
      expect(sent.containsKey('figures'), isFalse);
    });

    testWidgets('pressing the standing choice again withdraws it', (tester) async {
      await start();
      await open(tester);

      // The fixture's first finding is saved, so Save is the pressed choice.
      await tester.tap(find.widgetWithText(ChoiceChip, 'Save').first);
      await tester.pumpAndSettle();

      expect(client.posted, isEmpty);
      // Withdrawing needs the stored row's id, so the book is read to find the fingerprint.
      expect(client.deleted, ['2']);
    });
  });

  group('the business day', () {
    test('is what decides whether a follow-up is late, not the handset clock', () {
      // The screen read `DateTime.now()` when no date was injected. A reader in London at
      // 22:00 is already on tomorrow by their phone, so a follow-up due tomorrow was shown
      // as overdue; a reader west of the business is told the opposite. The server resolves
      // "today" in the business timezone — Asia/Kuwait, UTC+3 year round — and whether a
      // decision is late is a fact about the business, not about where the phone is.
      final instant = DateTime.utc(2026, 12, 18, 22, 30);
      final business = Formats.toBusiness(instant);

      expect(business.day, 19, reason: 'UTC+3 is already on the next day at 22:30 UTC');
      expect(business.hour, 1);

      // And the other way round: a handset three hours behind the business.
      expect(Formats.toBusiness(DateTime.utc(2026, 12, 19, 0, 30)).day, 19);
    });
  });
}
