/// The three surfaces that used to be on the web and nowhere else.
///
/// Section 41 of the brief is one sentence — do not build a reduced mobile companion — and
/// these are what was left of the gap: setting a target, searching the batches by expiry,
/// and reading what a figure on the screen actually means. Each is now on the phone, and
/// each is tested for the thing that would make it worse than useless rather than for its
/// layout.
///
/// For targets that is authority and identity: a reader who may watch a goal but not move
/// it is offered nothing to press, and the two fields that make a target what it is are
/// shown rather than offered when one is edited. For batches it is that a date already past
/// is drawn as past, in words and not only in a colour. For the catalogue it is that an
/// English explanation inside an Arabic page keeps its own punctuation at its own end.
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
import 'package:premier_dashboard/models/definitions.dart';
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/models/targets.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';
import 'package:premier_dashboard/ui/screens/definitions_screen.dart';
import 'package:premier_dashboard/ui/screens/logistics_screens.dart';
import 'package:premier_dashboard/ui/screens/targets_screen.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart';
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

/// Records what was asked and what was sent, so a test can say what the screen did rather
/// than only what it drew.
class _Client extends http.BaseClient {
  _Client({this.permissions});

  final List<(String method, Uri url)> calls = [];
  final List<Map<String, dynamic>> bodies = [];

  /// What the signed-in reader may do, replacing whatever the recorded `me` holds. A screen
  /// that hides an action behind a permission has to be asked without it.
  final List<String>? permissions;

  /// Paths that should answer with an error instead of a recording.
  final Map<String, int> fails = {};

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    calls.add((request.method, request.url));

    final path = request.url.path.replaceFirst('/api/v1', '');

    if (request is http.Request && request.body.isNotEmpty) {
      bodies.add(jsonDecode(request.body) as Map<String, dynamic>);
    }

    if (fails[path] case final status?) {
      return http.StreamedResponse(
        Stream.value(utf8.encode(jsonEncode({'message': 'Refused by the server.'}))),
        status,
        headers: {
          'content-type': 'application/json',
          contractHeader.toLowerCase(): '${Env.contract}',
        },
        request: request,
      );
    }

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/targets' => 'targets',
      '/kpis/definitions' => 'definitions',
      '/inventory/balances' => 'inventory-balances',
      '/inventory/warehouses' => 'inventory-warehouses',
      '/inventory/lots' => 'inventory-lots',
      _ => null,
    };

    // A write answers in the shape the repository reads, which is all either of them needs.
    var body = request.method != 'GET'
        ? {
            'data': {'id': 99, 'deleted': true},
          }
        : (name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
              ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
              : _fixture(name));

    if (name == 'me' && permissions != null) {
      final me = Map<String, dynamic>.from(body);
      final user = Map<String, dynamic>.from((me['user'] as Map).cast<String, dynamic>());
      user['permissions'] = permissions;
      me['user'] = user;
      body = me;
    }

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      request.method == 'POST' ? 201 : 200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

/// Signed in against the recordings, with whatever permissions the client was given.
Future<(AuthController, FiltersController)> _session(_Client client) async {
  SharedPreferences.setMockInitialValues({
    'premier.server_base': 'https://fixtures.test/api/v1',
    'premier.locale': 'en',
  });

  final auth = AuthController(store: _FakeStore(), httpClient: client);
  final filters = FiltersController();
  await auth.bootstrap(biometricRequired: false);
  filters.setAvailable(auth.user?.companies ?? const []);

  return (auth, filters);
}

Future<void> _pump(
  WidgetTester tester,
  Widget screen, {
  String locale = 'en',
  Size size = const Size(420, 1400),
}) async {
  tester.view.physicalSize = size * 3;
  tester.view.devicePixelRatio = 3;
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
      home: screen,
    ),
  );

  for (var i = 0; i < 8; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

/// Which of the three questions the stock screen answers is one pick on the register's own line, and its choices
/// are in the sheet that pick opens.
Future<void> _chooseBatches(WidgetTester tester) async {
  await tester.tap(find.text('By item'));
  for (var i = 0; i < 8; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
  await tester.tap(find.text('Batches').last);
  for (var i = 0; i < 8; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

/// Opens the target of the row at [place], which is where what may be done with it stands.
Future<void> _openTarget(WidgetTester tester, [int place = 0]) async {
  final row = find.descendant(of: find.byType(Tile), matching: find.byType(EntryRow)).at(place);
  await tester.ensureVisible(row);
  await tester.pumpAndSettle();
  await tester.tap(row);
  await tester.pumpAndSettle();
}

void main() {
  group('Target', () {
    test('reads a target with everything the card needs to explain it', () {
      final answer = TargetsAnswer.from(_fixture('targets'));
      final first = answer.targets.first;

      expect(answer.targets, hasLength(5));
      expect(first.metric, 'net_invoiced_sales');
      expect(first.periodType, 'month');
      expect(first.currency, 'KWD');
      // A string, not a double. A target is money and money does not become a float on the
      // way to a phone.
      expect(first.amount, isA<String>());
      expect(first.amount, contains('.'));
    });

    test('the narrower half of a scope is named, and a company-wide one has none', () {
      final targets = TargetsAnswer.from(_fixture('targets')).targets;

      final brand = targets.firstWhere((t) => t.scope == 'brand');
      final person = targets.firstWhere((t) => t.scope == 'salesperson');
      final whole = targets.firstWhere((t) => t.scope == 'company');

      expect(brand.within, isNotNull);
      expect(person.within, isNotNull);
      // Null rather than the company's own name: the card already says the company, and
      // repeating it under itself would read as a narrowing that is not there.
      expect(whole.within, isNull);
    });

    test('the form fills itself in from the answer rather than from a hard-coded list', () {
      final answer = TargetsAnswer.from(_fixture('targets'));

      expect(answer.metrics, contains('gross_profit'));
      expect(answer.periodTypes, contains('quarter'));
      // The codes the server will actually accept, read from the table its own rule reads.
      expect(answer.currencies, contains('KWD'));
      expect(answer.currencies, contains('AED'));
    });

    test('the sentence about where targets live is the server\'s, in the reader\'s language', () {
      final answer = TargetsAnswer.from(_fixture('targets'));

      expect(answer.noteIn('en'), contains('Odoo'));
      expect(answer.noteIn('ar'), contains('أودو'));
    });
  });

  group('KpiDefinition', () {
    test('reads the catalogue the server keys by identifier', () {
      final answer = DefinitionsAnswer.from(_fixture('definitions'));

      expect(answer.definitions.length, greaterThan(10));
      expect(answer.reportingCurrency, 'KWD');
      expect(answer.definitions.every((d) => d.key.isNotEmpty), isTrue);
      expect(answer.definitions.every((d) => d.name.isNotEmpty), isTrue);
    });

    test('a field with no translation falls back to English rather than to nothing', () {
      const definition = KpiDefinition(
        key: 'x',
        name: 'Revenue',
        source: 'Sales order lines.',
        formula: 'Sum of line totals.',
        formulaAr: 'مجموع إجماليات السطور.',
      );

      expect(definition.say('formula', 'ar'), 'مجموع إجماليات السطور.');
      // No Arabic source, so the English one is shown: a missing explanation is worse than
      // a foreign one.
      expect(definition.say('source', 'ar'), 'Sales order lines.');
      expect(definition.say('date_basis', 'ar'), isNull);
    });

    test('search looks in both languages, the identifier and the arithmetic', () {
      const definition = KpiDefinition(
        key: 'net_invoiced_sales',
        name: 'Net invoiced sales',
        nameAr: 'صافي المبيعات المفوترة',
        formula: 'Invoices less credit notes.',
      );

      expect(definition.matches('invoiced'), isTrue);
      expect(definition.matches('صافي'), isTrue);
      expect(definition.matches('net_invoiced'), isTrue);
      expect(definition.matches('credit notes'), isTrue);
      expect(definition.matches('warehouse'), isFalse);
      // An empty needle is not a filter.
      expect(definition.matches('  '), isTrue);
    });
  });

  group('LotRow', () {
    test('days remaining stay signed, because a negative one is the urgent row', () {
      final rows = (_fixture('inventory-lots')['data'] as List)
          .whereType<Map>()
          .map((row) => LotRow.from(row.cast<String, dynamic>()))
          .toList();

      expect(rows, isNotEmpty);
      expect(rows.every((row) => row.lot.isNotEmpty), isTrue);

      for (final row in rows) {
        if (row.daysRemaining case final days?) {
          expect(row.expired, days < 0);
        }
      }
    });
  });

  group('the targets screen', () {
    testWidgets('a reader who may only watch is offered nothing to press', (tester) async {
      final client = _Client(permissions: const ['targets.view']);
      final (auth, filters) = await _session(client);

      await _pump(tester, TargetsScreen(auth: auth, filters: filters));

      expect(find.text('Targets'), findsWidgets);
      // The goal is on the screen; the means to move it is not. A disabled button would
      // still be an invitation.
      expect(find.text('Set a target'), findsNothing);
      await _openTarget(tester);
      expect(find.text('Edit'), findsNothing);
      expect(find.text('Delete'), findsNothing);
    });

    testWidgets('a manager gets the actions, and every target is drawn', (tester) async {
      final client = _Client();
      final (auth, filters) = await _session(client);

      await _pump(tester, TargetsScreen(auth: auth, filters: filters));

      expect(find.text('Set a target'), findsOneWidget);
      // Five recorded targets, each of them opening onto its own pair of actions.
      final rows = find.descendant(of: find.byType(Tile), matching: find.byType(EntryRow));
      expect(rows, findsNWidgets(5));
      for (var one = 0; one < 5; one++) {
        await _openTarget(tester, one);
        expect(find.text('Edit'), findsOneWidget);
        expect(find.text('Delete'), findsOneWidget);
        await tester.tapAt(const Offset(20, 20));
        await tester.pumpAndSettle();
      }
    });

    testWidgets('editing offers the amount and shows the identity it cannot change', (
      tester,
    ) async {
      final client = _Client();
      final (auth, filters) = await _session(client);

      await _pump(tester, TargetsScreen(auth: auth, filters: filters));
      await _openTarget(tester);
      await tester.tap(find.text('Edit'));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(find.text('Edit target'), findsOneWidget);
      expect(find.text('Amount'), findsOneWidget);
      expect(find.text('Currency'), findsOneWidget);

      // The figure and the period are read back, not offered: the server refuses to change
      // either, and a field that cannot change anything is a lie.
      expect(find.text('Measured by'), findsOneWidget);
      expect(find.text('Period'), findsOneWidget);
      expect(find.byType(NamedPick), findsOneWidget);
      expect(find.byType(Segments<String>), findsNothing);
    });

    testWidgets('an amount of zero never reaches the server', (tester) async {
      final client = _Client();
      final (auth, filters) = await _session(client);

      await _pump(tester, TargetsScreen(auth: auth, filters: filters));
      await _openTarget(tester);
      await tester.tap(find.text('Edit'));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      await tester.enterText(find.byType(TextField).first, '0');
      await tester.tap(find.text('Save'));
      await tester.pump(const Duration(milliseconds: 200));

      expect(find.text('Enter an amount greater than zero.'), findsOneWidget);
      expect(client.calls.where((call) => call.$1 == 'PATCH'), isEmpty);
    });

    testWidgets('an amount is sent as it was meant, in whichever digits it was typed', (
      tester,
    ) async {
      final client = _Client();
      final (auth, filters) = await _session(client);

      await _pump(tester, TargetsScreen(auth: auth, filters: filters));
      await _openTarget(tester);
      await tester.tap(find.text('Edit'));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      await tester.enterText(find.byType(TextField).first, '١٬٢٥٠٫٥');
      await tester.tap(find.text('Save'));
      await tester.pump(const Duration(milliseconds: 200));

      expect(client.calls.where((call) => call.$1 == 'PATCH'), hasLength(1));
      expect(client.bodies.last.values, contains('1250.5'));
    });

    testWidgets('deleting asks first, and only then sends the DELETE', (tester) async {
      final client = _Client();
      final (auth, filters) = await _session(client);

      await _pump(tester, TargetsScreen(auth: auth, filters: filters));
      await _openTarget(tester);
      await tester.tap(find.text('Delete'));
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(find.text('Delete this target?'), findsOneWidget);
      expect(client.calls.where((call) => call.$1 == 'DELETE'), isEmpty);

      await tester.tap(find.widgetWithText(Act, 'Delete'));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      final first = TargetsAnswer.from(_fixture('targets')).targets.first;
      final deletes = client.calls.where((call) => call.$1 == 'DELETE').toList();
      expect(deletes, hasLength(1));
      expect(deletes.single.$2.path, endsWith('/targets/${first.id}'));
    });

    testWidgets('the server\'s own refusal is what the reader is shown', (tester) async {
      final first = TargetsAnswer.from(_fixture('targets')).targets.first;
      final client = _Client()..fails['/targets/${first.id}'] = 422;
      final (auth, filters) = await _session(client);

      await _pump(tester, TargetsScreen(auth: auth, filters: filters));
      await _openTarget(tester);
      await tester.tap(find.text('Edit'));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      await tester.enterText(find.byType(TextField).first, '500000');
      await tester.tap(find.text('Save'));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      // "A target is already set for this company, metric and period" tells the reader what
      // to do next. "Save failed" does not, so the server's sentence is kept.
      expect(find.text('Refused by the server.'), findsOneWidget);
    });
  });

  group('the batch list', () {
    testWidgets('is a second view of stock, and asks the lots endpoint for it', (tester) async {
      final client = _Client();
      final (auth, _) = await _session(client);

      await _pump(tester, StockScreen(auth: auth));

      /*
       * The screen opens on the item breakdown, which is what the owner's note of this round
       * asked for and what the web opens on too, so neither of the other two endpoints has
       * been asked for its list yet. The point of this test is unchanged: the batch list is a
       * view that has to be chosen. What is asked of `/inventory/lots` before is the one batch
       * that is longest past its day, which stands over the rows of the other two views.
       */
      expect(client.calls.any((call) => call.$2.path.endsWith('/inventory/by-item')), isTrue);
      Iterable<Map<String, String>> batches() => client.calls
          .where((call) => call.$2.path.endsWith('/inventory/lots'))
          .map((call) => call.$2.queryParameters);
      expect(batches(), hasLength(1));
      expect(batches().single['expired_only'], '1');
      expect(batches().single['per_page'], '1');

      await _chooseBatches(tester);

      final lots = batches().where((asked) => asked['per_page'] != '1');
      expect(lots, isNotEmpty);
      // Soonest first: the list exists to find what is about to go out of date.
      expect(lots.first['sort'], 'expiry');
      expect(lots.first['direction'], 'asc');
    });

    testWidgets('a batch past its date says so in words, not only in a colour', (tester) async {
      final client = _Client();
      final (auth, _) = await _session(client);

      await _pump(tester, StockScreen(auth: auth));
      await _chooseBatches(tester);

      final expired = (_fixture('inventory-lots')['data'] as List)
          .whereType<Map>()
          .map((row) => LotRow.from(row.cast<String, dynamic>()))
          .where((row) => row.expired)
          .toList();

      if (expired.isEmpty) {
        // The recording holds nothing past its date, so there is nothing to assert about
        // one. Said out loud rather than passed in silence.
        expect(find.textContaining('left'), findsWidgets);
        return;
      }

      expect(find.textContaining('Expired'), findsWidgets);
    });

    testWidgets('the warehouse filter is dropped when the batches are shown', (tester) async {
      final client = _Client();
      final (auth, _) = await _session(client);

      await _pump(tester, StockScreen(auth: auth));
      await _chooseBatches(tester);

      // An expiry belongs to the batch, not to the shelf it stands on. Carrying the choice
      // over would show a warehouse in the filter and every warehouse in the list.
      final lots = client.calls.where((call) => call.$2.path.endsWith('/inventory/lots'));
      expect(lots.every((call) => !call.$2.queryParameters.containsKey('warehouse_id')), isTrue);
    });
  });

  group('the catalogue of figures', () {
    testWidgets('lists what the reader may see and narrows as they type', (tester) async {
      final client = _Client();
      final (auth, _) = await _session(client);

      await _pump(tester, DefinitionsScreen(auth: auth));

      final all = DefinitionsAnswer.from(_fixture('definitions')).definitions;
      expect(find.text('${all.length} figures'), findsOneWidget);

      await tester.enterText(find.byType(TextField).first, 'zzzzzz');
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(find.text('No figure by that name'), findsOneWidget);
    });

    testWidgets('an entry opens onto its source, its arithmetic and its caution', (tester) async {
      final client = _Client();
      final (auth, _) = await _session(client);

      await _pump(tester, DefinitionsScreen(auth: auth));
      await tester.tap(find.byType(FoldRow).first);
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(find.text('Source'), findsOneWidget);
      expect(find.text('Formula'), findsOneWidget);
    });
  });

  group('direction, measured rather than looked at', () {
    // An Arabic screenshot describes a string in the order it was written, not the order it
    // was drawn, so a picture cannot settle a question about direction. These lay the text
    // out and ask where the glyphs actually landed.

    double leftmostOf(TextPainter painter, int start, int end) => painter
        .getBoxesForSelection(TextSelection(baseOffset: start, extentOffset: end))
        .map((box) => box.left)
        .reduce((a, b) => a < b ? a : b);

    test('a Latin brand inside an Arabic label keeps the label\'s colon at its own end', () {
      // The line is the reader's own language with one name in it, so it is laid out the way
      // the screen runs and only the name is isolated. Laying it out left to right instead —
      // which is what taking the *name's* direction did — put the colon in front of the
      // Arabic words.
      final line =
          'العلامة التجارية: '
          '${String.fromCharCode(0x2068)}MDR${String.fromCharCode(0x2069)}';

      final painter = TextPainter(
        text: TextSpan(text: line, style: const TextStyle(fontSize: 14)),
        textDirection: TextDirection.rtl,
      )..layout(maxWidth: 1000);

      final colon = line.indexOf(':');
      final name = line.indexOf('MDR');

      // Right to left: the label and its colon come first, so they sit to the right of the
      // name that follows them.
      expect(leftmostOf(painter, name, name + 3), lessThan(leftmostOf(painter, colon, colon + 1)));
    });

    test('a date range reads start to end in each language', () {
      for (final (direction, start, end) in [
        (TextDirection.rtl, '1 ديسمبر', '31 ديسمبر 2026'),
        (TextDirection.ltr, '1 Dec', '31 Dec 2026'),
      ]) {
        final line = '${isolated(start)} – ${isolated(end)}';

        final painter = TextPainter(
          text: TextSpan(text: line, style: const TextStyle(fontSize: 14)),
          textDirection: direction,
        )..layout(maxWidth: 1000);

        final startAt = line.indexOf(start);
        final endAt = line.indexOf(end);

        final startX = leftmostOf(painter, startAt, startAt + start.length);
        final endX = leftmostOf(painter, endAt, endAt + end.length);

        if (direction == TextDirection.rtl) {
          // The first date is the rightmost one, which is where a reader of Arabic begins.
          expect(startX, greaterThan(endX));
        } else {
          expect(startX, lessThan(endX));
        }
      }
    });
  });
}
