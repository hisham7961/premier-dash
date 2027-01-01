/// Note 5 on the handset: more than one Odoo account, and every request addressed to the one
/// the screen names.
///
/// The defect this note records is a client that addressed a single connection by the literal
/// `1`, so a second connected account could never be seen or administered. The handset was a
/// degree worse than the web — it had no Odoo screen at all — so there is nothing here to
/// regression-test against; what these tests pin is that the screen built in its place cannot
/// acquire the same defect.
///
/// Four things are checked, in the order of how much they would cost to get wrong:
///
///  1. **Both accounts are listed, and each is addressed by its own id.** Including at the
///     source level, because a literal is a thing a later edit adds in one character and no
///     rendering test would notice for an installation with one account — which is every
///     installation on the day the regression lands.
///  2. **An answer never lands under the wrong account's name.** The two per-account reads are
///     cleared on selection and dropped if they arrive after the selection has moved again.
///  3. **The API key never reaches the screen.** Not the key, which the server never
///     serialises, and not the last four characters, which it does.
///  4. **A username with no e-mail address can be typed into the sign-in field.** Note ٤ made
///     the address optional; the field was still an address field.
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
import 'package:premier_dashboard/models/odoo_admin.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/act.dart' show Act;
import 'package:premier_dashboard/ui/screens/login_screen.dart';
import 'package:premier_dashboard/ui/screens/odoo_accounts_screen.dart';
import 'package:premier_dashboard/ui/kit/bar.dart' show WhoseMark;

/// The four characters the server publishes of an installed key, and which this client
/// deliberately does not parse. Searched for across the whole rendered tree.
const _lastFour = '9f2b';

/// Two connected accounts, as `GET /admin/odoo` sends them.
///
/// The older one is live, synchronised and holds two companies; the newer one was added
/// yesterday, is disabled, holds no company and its key is about to go. That pairing is the
/// point: it is the shape an owner's installation takes the week he connects a second account,
/// and it is the shape in which a screen written for one account looks like it is working.
///
/// `base_url` is an example host. The house rule is that no real Odoo hostname goes in code,
/// comments or docs, and a fixture is code.
Map<String, dynamic> _accountsPayload() => {
  'data': [
    {
      'id': 7,
      'name': 'الدفاتر الأولى',
      'base_url': 'https://books.example.test',
      'database_name': 'books',
      'provider': 'jsonrpc2',
      'is_demo': false,
      'is_active': true,
      'api_key': {
        'installed': true,
        'last_four': _lastFour,
        'created_at': '2026-10-09T08:00:00+00:00',
        'expires_at': '2027-02-28T08:00:00+00:00',
        'days_remaining': 71,
        'expired': false,
      },
      'read_only_verified_at': '2026-12-01T09:30:00+00:00',
      // P2: the three protocol facts, deliberately disagreeing. A pinned version under a
      // different detected protocol is the state the card exists to make visible.
      'protocol': 'xmlrpc',
      'protocol_mode': 'manual',
      'detected_protocol': 'jsonrpc',
      'configured_series': '17.0',
      'host': {
        'host': 'books.example.test',
        'approved': true,
        'state': 'approved',
        'approved_by_a_person': true,
        'approved_at': '2026-11-02T07:00:00+00:00',
        'note': null,
        'message': 'Approved.',
        'message_ar': 'تمت الموافقة.',
      },
      'health': {
        'state': 'healthy',
        'checked_at': '2026-12-19T06:00:00+00:00',
        'consecutive_failures': 0,
        'circuit_state': 'closed',
        'last_error': null,
      },
      'companies': [
        {
          'id': 3,
          'name': 'مخابز النهضة',
          'currency_code': 'KWD',
          'accent_color': '#1D4ED8',
          'is_active': true,
          'is_selected': true,
        },
        {
          'id': 4,
          'name': 'النهضة للتوزيع',
          'currency_code': 'KWD',
          'accent_color': '#B45309',
          'is_active': true,
          'is_selected': false,
        },
      ],
      'initial_sync_completed_at': '2026-10-11T22:14:00+00:00',
      'unresolved_errors': 2,
    },
    {
      'id': 12,
      'name': 'الدفاتر الثانية',
      // Grandfathered: a row written when approval records were introduced, from the host the
      // connection was already using. Approved in the table and by nobody in person.
      'host': {
        'host': 'second.example.test',
        'approved': true,
        'state': 'grandfathered',
        'approved_by_a_person': false,
        'approved_at': null,
        'note': null,
        'message': 'This host was recorded when approval records were introduced, from the host the connection was already using. Nobody has approved it.',
        'message_ar': 'سُجّل هذا المضيف عند استحداث سجلات الموافقة، نقلاً عن المضيف الذي كان الاتصال يستخدمه بالفعل. ولم يوافق عليه أحد.',
      },
      'base_url': 'https://second.example.test',
      'database_name': null,
      'provider': 'fixtures',
      'is_demo': true,
      'is_active': false,
      'api_key': {
        'installed': true,
        'last_four': 'c40d',
        'created_at': '2026-12-18T08:00:00+00:00',
        'expires_at': '2026-12-28T08:00:00+00:00',
        'days_remaining': 9,
        'expired': false,
      },
      'read_only_verified_at': null,
      'health': {
        'state': null,
        'checked_at': null,
        'consecutive_failures': 0,
        'circuit_state': 'closed',
        'last_error': null,
      },
      'companies': <Map<String, dynamic>>[],
      'initial_sync_completed_at': null,
      'unresolved_errors': 0,
    },
  ],
  'meta': {'total': 2, 'active': 1, 'note': null},
};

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

/// Records every path asked for, so a test can say what the screen did and not only what it
/// drew. The whole question here is which account each request named.
class _Client extends http.BaseClient {
  _Client({
    this.permissions = const ['admin.view', 'admin.manage_odoo'],
    this.connected = true,
    this.accounts,
  });

  /// The accounts payload to serve, or null for the standard one. A test that needs one field
  /// different should not have to restate the whole fixture.
  final Map<String, dynamic>? accounts;

  final List<String> paths = [];
  final List<Map<String, dynamic>> bodies = [];
  final List<String> permissions;

  /// False for an installation that has connected no Odoo account at all.
  final bool connected;

  /// Paths that should answer with a status instead of a body.
  final Map<String, int> fails = {};

  /// The setup step the diagnosis says is in the way, or null for an account that is ready.
  String? blockedBySetup;

  /// What the diagnosis says the data sets are failing on, grouped as the server groups them.
  List<Map<String, dynamic>> failures = const [];

  /// The newest failure's own three facts, as the server redacted them.
  Map<String, dynamic>? lastError;

  /// The capability ladder the last connection test recorded, or null where none has been run.
  List<Map<String, dynamic>>? ladder;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    paths.add(path);

    if (request is http.Request && request.body.isNotEmpty) {
      bodies.add(jsonDecode(request.body) as Map<String, dynamic>);
    }

    Map<String, dynamic> body;
    var status = 200;

    if (fails[path] case final code?) {
      status = code;
      body = {'error': 'refused', 'message': 'Refused by the server.'};
    } else if (path == '/auth/me') {
      body = {
        'user': {
          'id': 1,
          'name': 'المالك',
          'email': 'owner@example.test',
          'permissions': permissions,
          'companies': <Map<String, dynamic>>[],
          'security': {'two_factor_enabled': false, 'must_change_password': false},
        },
      };
    } else if (path == '/auth/login') {
      body = {'token': 'issued'};
      status = 201;
    } else if (path == '/admin/odoo') {
      body = connected
          ? (accounts ?? _accountsPayload())
          : {
              'data': <dynamic>[],
              'meta': {'total': 0, 'active': 0, 'note': null},
            };
    } else if (path.endsWith('/data')) {
      body = {
        'data': {
          'mirror_total': path.contains('/7/') ? 14732 : 0,
          'connection_records_total': 0,
          'local_configuration_total': path.contains('/7/') ? 6 : 0,
          'local_configuration': path.contains('/7/')
              ? {'sales_targets': 4, 'notification_rules': 2}
              : <String, dynamic>{},
          'companies': <Map<String, dynamic>>[],
        },
        'meta': <String, dynamic>{},
      };
    } else if (path.endsWith('/diagnostics')) {
      body = {
        'data': {
          'connection': {'id': 7, 'name': 'Second account', 'provider': 'json2'},
          'can_synchronise': blockedBySetup == null,
          'blocking': blockedBySetup == null
              ? null
              : {
                  'step': blockedBySetup,
                  'step_title': 'Authorise the server address',
                  'reason': 'the_host_is_not_on_this_installations_list',
                  'reason_text': 'This installation has not been told it may reach that address.',
                  'action': 'api.v1.admin.odoo.hosts.authorize',
                },
          'last_attempt': null,
          'failures': failures,
          'last_error': lastError,
          'capabilities': ladder,
          'capabilities_checked_at': ladder == null ? null : '2026-12-20T09:00:00+00:00',
          'last_successful_connection_at': null,
          'last_successful_sync_at': null,
          'setup': <String, dynamic>{},
        },
        'meta': {'has_ever_connected': false, 'has_ever_synchronised': false},
      };
    } else if (path.endsWith('/capabilities')) {
      body = {
        'data': [
          {
            'model': 'sale.order',
            'available': true,
            'readable': true,
            'missing_fields': <String>[],
          },
          {
            'model': 'account.move',
            'available': true,
            'readable': true,
            'missing_fields': ['amount_residual'],
          },
        ],
        'meta': {'probed': 2, 'incomplete': 1},
      };
    } else {
      body = {'data': <dynamic>[], 'meta': <String, dynamic>{}};
    }

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      status,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

Future<AuthController> _session(_Client client) async {
  final auth = AuthController(store: _FakeStore(), httpClient: client);
  await auth.bootstrap(biometricRequired: false);
  return auth;
}

Future<void> _pump(
  WidgetTester tester,
  Widget screen, {
  String locale = 'ar',
  double textScale = 1.0,
  Size size = const Size(390, 1600),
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
      builder: (context, child) => MediaQuery(
        data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(textScale)),
        child: child!,
      ),
      home: screen,
    ),
  );

  for (var i = 0; i < 10; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

/// Every string drawn anywhere in the tree.
List<String> _allText(WidgetTester tester) => [
  for (final widget in tester.allWidgets)
    if (widget is Text) widget.data ?? widget.textSpan?.toPlainText() ?? '',
];

List<OdooAccount> _accounts() => OdooAccount.listFrom(_accountsPayload());

/// Opens the row of a part: what it says at length lies under it.
Future<void> _open(WidgetTester tester, String name) async {
  final row = find.text(name);
  await tester.ensureVisible(row);
  await tester.tap(row);
  await tester.pump(const Duration(milliseconds: 400));
}

void main() {
  group('choosing which account is read', () {
    test('an account asked for by name wins, because that is how a reminder arrives', () {
      // The key-expiry reminder is about one account's key and deep-links with its id. Landing
      // on whichever account sorts first would send the owner to replace the wrong key.
      expect(resolveAccountSelection(_accounts(), requestedId: 12, currentId: 7), 12);
    });

    test('a stale link falls through to a usable screen rather than selecting nothing', () {
      expect(resolveAccountSelection(_accounts(), requestedId: 99), 7);
    });

    test('the account already being read stays selected across a refresh', () {
      expect(resolveAccountSelection(_accounts(), currentId: 12), 12);
    });

    test('with nothing asked for it is the oldest account, which is the first by id', () {
      expect(resolveAccountSelection(_accounts()), 7);
    });

    test('no accounts means no selection, not a selection of nothing', () {
      expect(resolveAccountSelection(const [], requestedId: 7), isNull);
    });

    test('an id the list does not hold resolves to null and never to the first account', () {
      // The difference between this and `resolveAccountSelection` is deliberate and is what
      // stops a request being addressed to an account other than the one named on the card:
      // selection falls back, reading does not.
      expect(accountById(_accounts(), 99), isNull);
      expect(accountById(_accounts(), 12)?.name, 'الدفاتر الثانية');
    });
  });

  group('each account keeps its own key', () {
    OdooKeyState key({bool installed = true, bool expired = false, int? days}) =>
        OdooKeyState(installed: installed, expired: expired, daysRemaining: days);

    test('a key with two months to run is fine and one inside a fortnight is not', () {
      expect(keyUrgency(key(days: 71)), KeyUrgency.fine);
      expect(keyUrgency(key(days: 14)), KeyUrgency.soon);
    });

    test('a key with no recorded expiry is unknown, not fine', () {
      // Missing data is never presented as reassurance: an account whose expiry was never
      // recorded cannot be put on the reminder schedule at all, so "fine" is a claim the data
      // does not support.
      expect(keyUrgency(key()), KeyUrgency.unknown);
    });

    test('a missing key is a half-finished account and an expired one has stopped reading', () {
      expect(keyUrgency(key(installed: false)), KeyUrgency.soon);
      expect(keyUrgency(key(expired: true, days: 0)), KeyUrgency.expired);
    });

    test('the notice names the accounts nearest the deadline first, expired ahead of close', () {
      final accounts = OdooAccount.listFrom({
        'data': [
          {
            'id': 1,
            'name': 'A',
            'api_key': {'installed': true, 'days_remaining': 9},
          },
          {
            'id': 2,
            'name': 'B',
            'api_key': {'installed': true, 'expired': true},
          },
          {
            'id': 3,
            'name': 'C',
            'api_key': {'installed': true, 'days_remaining': 2},
          },
          // Well inside its life: not on the list at all.
          {
            'id': 4,
            'name': 'D',
            'api_key': {'installed': true, 'days_remaining': 60},
          },
          // No key: a setup nobody finished, which its own row says. Not a reminder.
          {
            'id': 5,
            'name': 'E',
            'api_key': {'installed': false},
          },
          // Installed, no expiry recorded — reported, and after the real deadlines.
          {
            'id': 6,
            'name': 'F',
            'api_key': {'installed': true, 'days_remaining': null},
          },
        ],
      });

      expect(keysNeedingAttention(accounts).map((account) => account.name).toList(), [
        'B',
        'C',
        'A',
      ]);
    });

    test('the two accounts in the fixture report their own expiry and not a shared one', () {
      final accounts = _accounts();

      expect(accounts.first.key.daysRemaining, 71);
      expect(accounts.last.key.daysRemaining, 9);
      expect(keyUrgency(accounts.first.key), KeyUrgency.fine);
      expect(keyUrgency(accounts.last.key), KeyUrgency.soon);
    });
  });

  group('what an account holds, and the guard over removing it', () {
    test('an account with companies or a finished first read does not look empty', () {
      expect(accountLooksEmpty(_accounts().first), isFalse);
      expect(accountLooksEmpty(_accounts().last), isTrue);
    });

    test('host approvals alone are enough for the server to refuse a removal', () {
      // `ConnectionRetention::holdsData()` counts them, so a card that read only the mirror
      // would say "this account holds nothing" about an account the server then refuses to
      // remove — which is worse than saying nothing.
      final inventory = AccountDataInventory.from({
        'data': {
          'mirror_total': 0,
          'connection_records_total': 1,
          'local_configuration_total': 0,
          'local_configuration': <String, dynamic>{},
        },
      });

      expect(inventory.holdsAnything, isTrue);
    });

    test('the kinds of the owner\'s own work are carried through by name', () {
      final inventory = AccountDataInventory.from({
        'data': {
          'mirror_total': 12,
          'local_configuration_total': 6,
          'local_configuration': {'sales_targets': 4, 'notification_rules': 2},
        },
      });

      expect(inventory.localConfigurationKinds, ['sales_targets', 'notification_rules']);
    });
  });

  group('the payload', () {
    test('each account carries its own companies and the two accounts share none', () {
      final accounts = _accounts();
      final first = accounts.first.companies.map((held) => held.company.id).toSet();

      expect(first, {3, 4});
      expect(accounts.last.companies, isEmpty);
      expect(first.intersection(accounts.last.companies.map((h) => h.company.id).toSet()), isEmpty);
    });

    test('the owner\'s chosen accent reaches the company, so the chip is his colour', () {
      expect(_accounts().first.companies.first.company.color, '#1D4ED8');
    });

    test('a company kept out of Premier is not reported as inactive in Odoo', () {
      // Two different questions, and the server is careful to keep them apart. Collapsing them
      // would blame Odoo for the owner's own choice about what his dashboard shows.
      final hidden = _accounts().first.companies.last;

      expect(hidden.isSelected, isFalse);
      expect(hidden.isActive, isTrue);
    });

    test('a company row with neither flag reads as active and selected', () {
      final account = OdooAccount.from({
        'id': 1,
        'name': 'A',
        'companies': [
          {'id': 9, 'name': 'C'},
        ],
      });

      expect(account.companies.single.isActive, isTrue);
      expect(account.companies.single.isSelected, isTrue);
    });
  });

  /// Both host questions must say yes before an account reads anything, so an owner looking at
  /// an account that is connected, keyed and reading nothing deserves to be told which of the two
  /// said no — rather than being left to conclude the synchronisation is broken. The server has
  /// sent this block since V3 and nothing ever read it.
  group('the approved host', () {
    test('an account carries its own host and whether a person approved it', () {
      final accounts = _accounts();

      expect(accounts.first.host.host, 'books.example.test');
      expect(accounts.first.host.approved, isTrue);
      expect(accounts.first.host.approvedByAPerson, isTrue);
    });

    /// The state that must not read as the other two. A grandfathered row records what was
    /// already happening; drawing it as approved would turn that into a decision somebody made.
    test('a grandfathered row is approved in the table and by nobody in person', () {
      final second = _accounts().last;

      expect(second.host.approved, isTrue);
      expect(second.host.approvedByAPerson, isFalse);
      expect(second.host.approvedAt, isNull);
    });

    test('an account whose payload carries no host block reads as unapproved', () {
      // Not as approved. A key this app cannot find is not a key that is fine.
      final account = OdooAccount.from({'id': 1, 'name': 'A'});

      expect(account.host.approved, isFalse);
      expect(account.host.approvedByAPerson, isFalse);
      expect(account.host.host, isNull);
    });

    testWidgets('the chosen account says whether its host was approved, and by whom', (
      tester,
    ) async {
      final client = _Client();
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth));
      await _open(tester, 'المضيف المعتمد');

      expect(find.text('books.example.test'), findsOneWidget);
      expect(find.text('معتمد'), findsOneWidget);

      // And the server's own sentence, in the reader's own language.
      expect(find.textContaining('تمت الموافقة'), findsWidgets);
    });

    testWidgets('a grandfathered host is not drawn as approved', (tester) async {
      final client = _Client();
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth, requestedAccountId: 12));
      await _open(tester, 'المضيف المعتمد');

      expect(find.text('لم يعتمده أحد'), findsOneWidget);
      expect(find.text('معتمد'), findsNothing);
      expect(find.textContaining('ولم يوافق عليه أحد'), findsWidgets);
    });

    /// Read-only, and saying so. Changing it sits behind re-authentication with every other act
    /// that decides a destination, and source administration is a written parity exception —
    /// so the screen points at the web rather than offering a button that would be refused.
    testWidgets('the screen offers no way to approve and says where it is done', (tester) async {
      final client = _Client();
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth));
      await _open(tester, 'المضيف المعتمد');

      expect(find.textContaining('من الويب'), findsWidgets);

      final source = File('lib/ui/screens/odoo_accounts_screen.dart').readAsStringSync();
      expect(
        source.contains('host-approval'),
        isFalse,
        reason: 'this screen must not write a host approval',
      );
    });
  });

  group('the screen', () {
    testWidgets('lists both accounts and reads the first one by its own id', (tester) async {
      final client = _Client();
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth));

      expect(find.textContaining('الدفاتر الأولى'), findsWidgets);
      expect(find.textContaining('الدفاتر الثانية'), findsWidgets);

      // The list, then this account's own two reads. Not `/admin/odoo/1/...`: the oldest
      // account here is 7, and a screen that addressed "the first connection" by the literal
      // the web used would have asked for an account that does not exist.
      expect(client.paths, contains('/admin/odoo'));
      expect(client.paths, contains('/admin/odoo/7/data'));
      expect(client.paths, contains('/admin/odoo/7/capabilities'));
      expect(client.paths.any((path) => path.startsWith('/admin/odoo/12/')), isFalse);
    });

    testWidgets('choosing the other account re-reads everything under that account', (
      tester,
    ) async {
      final client = _Client();
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth));
      await tester.tap(find.textContaining('الدفاتر الثانية').first);
      await tester.pump();
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(client.paths, contains('/admin/odoo/12/data'));
      expect(client.paths, contains('/admin/odoo/12/capabilities'));

      // And the account now named on the cards is the one that was just read: the second
      // account holds no company, so the sentence saying so is what proves the panels moved
      // rather than kept the first account's answer under the second account's name.
      expect(
        _allText(tester).any((text) => text.contains('لا يحمل هذا الحساب أي شركة بعد')),
        isTrue,
      );
    });

    testWidgets('every company of the chosen account is labelled, granted or not', (tester) async {
      // The reader here holds no company at all — `/auth/me` sends an empty list — which is
      // exactly the owner the week he adds a second Odoo account. A chip that resolved an id
      // against that grant would draw nothing and the card would read as empty.
      final client = _Client();
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth));

      expect(find.byType(WhoseMark), findsNWidgets(2));
      expect(find.textContaining('مخابز النهضة'), findsOneWidget);
      expect(find.textContaining('النهضة للتوزيع'), findsOneWidget);
      // And the one the owner has kept out of Premier says so, beside its name.
      expect(find.text('غير معروضة في بريمير'), findsOneWidget);
    });

    testWidgets('no part of the API key reaches the screen', (tester) async {
      final client = _Client();
      final auth = await _session(client);

      // Every card laid out, not only the ones above the fold: the promise is about the whole
      // screen, and a `ListView` does not build what is not visible.
      await _pump(tester, OdooAccountsScreen(auth: auth), size: const Size(390, 3200));
      await _open(tester, 'مفتاح الواجهة');
      await _open(tester, 'البروتوكول والإصدار');
      await _open(tester, 'ما يحمله هذا الحساب');

      final drawn = _allText(tester).join('\n');

      expect(drawn.contains(_lastFour), isFalse, reason: 'the last four characters of the key');
      expect(drawn.contains('c40d'), isFalse, reason: 'the other account\'s, either');
      // What IS drawn is the expiry, which is the only thing about a key this screen is for.
      expect(drawn.contains('بقي'), isTrue);
    });

    testWidgets('an installation with no account connected says so rather than drawing a list', (
      tester,
    ) async {
      final client = _Client(connected: false);
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth));

      expect(find.text('لا يوجد حساب أودو متصل'), findsOneWidget);
      // And nothing was asked about an account, because there is no account to ask about —
      // not "the first one", which is what a default id would have made this.
      expect(client.paths.any((path) => path.startsWith('/admin/odoo/')), isFalse);
    });

    testWidgets('a refusal is a refusal and not an empty screen', (tester) async {
      final client = _Client(permissions: const ['admin.view'])..fails['/admin/odoo'] = 403;
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth));

      // The server's answer, said as a refusal. A reader who may not read this must not be
      // shown a blank page they take for "nothing is connected".
      expect(find.text('غير مسموح'), findsWidgets);
      // And nothing per-account was asked for, because nothing was selected.
      expect(client.paths.any((path) => path.startsWith('/admin/odoo/')), isFalse);
    });

    testWidgets('holds its shape in English and at one and a half times the text size', (
      tester,
    ) async {
      // `test/handset_layout_test.dart` does this for every screen it knows about and does not
      // know about this one; it is another cluster's file, so the check lives here until the
      // registration lands. An overflow is a thrown exception, which is the assertion.
      final client = _Client();
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth), locale: 'en', textScale: 1.5);

      expect(find.text('Odoo accounts'), findsWidgets);
      expect(tester.takeException(), isNull);
    });
  });

  group('the source, because a literal is one character', () {
    String source(String path) => File(path).readAsStringSync();

    test('no connection id is written into a path anywhere in the client', () {
      // The whole of note 5 was `const CONNECTION_ID = 1` on the web. A rendering test on an
      // installation with one connected account cannot see that defect, because the literal
      // and the real id agree — which is every installation on the day it is reintroduced.
      final offenders = <String>[];

      for (final path in [
        'lib/data/repositories.dart',
        'lib/ui/screens/odoo_accounts_screen.dart',
        'lib/models/odoo_admin.dart',
      ]) {
        for (final match in RegExp(r"/admin/odoo/\d").allMatches(source(path))) {
          offenders.add('$path: ${match.group(0)}');
        }
      }

      expect(offenders, isEmpty);
    });

    test('the screen builds no URL of its own', () {
      // Every request goes through `OdooAdminRepository`, which takes the account. A path
      // assembled in a widget is how one ends up addressed to whatever was in scope.
      //
      // A quoted path, not the bare words: both files name these routes in prose, which is the
      // house style and is the opposite of a defect.
      expect(source('lib/ui/screens/odoo_accounts_screen.dart').contains("'/admin/odoo"), isFalse);
    });

    test('the key model does not parse the four characters the server publishes', () {
      // A field that is never parsed cannot be rendered by a later edit to a widget, which is a
      // stronger promise than remembering not to draw it. The quoted key, for the same reason
      // as above: both files explain in prose why they do not read it.
      expect(source('lib/models/odoo_admin.dart').contains("'last_four'"), isFalse);
      expect(source('lib/ui/screens/odoo_accounts_screen.dart').contains("'last_four'"), isFalse);
    });

    test('nothing in this surface writes to a log', () {
      // "Never logged" is the third of the three promises about the key, and the only one that
      // is about this client rather than about the server. There is no logging framework in
      // this app; what there is is `print`, and one left behind in a catch block would put a
      // whole payload into the device log, where an Odoo address and a key block would sit.
      for (final path in [
        'lib/data/repositories.dart',
        'lib/ui/screens/odoo_accounts_screen.dart',
        'lib/models/odoo_admin.dart',
      ]) {
        expect(RegExp(r'\b(print|debugPrint|log)\(').hasMatch(source(path)), isFalse, reason: path);
      }
    });

    test('no outbound write to Odoo was added', () {
      // Odoo is read-only platform-wide. The repository reads; it holds no post, put, patch or
      // delete, and the two routes that reach the owner's server at all — the connection test
      // and the capability probe — are deliberately not called from a handset.
      final repository = source('lib/data/repositories.dart');
      final start = repository.indexOf('class OdooAdminRepository');
      expect(start, isNot(-1));
      final body = repository.substring(start);

      for (final verb in ['_api.post(', '_api.put(', '_api.patch(', '_api.delete(']) {
        expect(body.contains(verb), isFalse, reason: verb);
      }
      expect(body.contains('/test'), isFalse);
      expect(body.contains('probe'), isFalse);
    });
  });

  group('signing in with a username and no e-mail address', () {
    testWidgets('the field is not an address field and does not say it is', (tester) async {
      final client = _Client();
      final auth = AuthController(store: _FakeStore(), httpClient: client);
      await auth.bootstrap(biometricRequired: false);

      await _pump(tester, LoginScreen(auth: auth), locale: 'en');

      final field = tester.widget<TextField>(find.byType(TextField).first);

      // `TextInputType.emailAddress` is the handset's equivalent of the web's `type="email"`:
      // it does not refuse a bare username the way the browser did, but it opens the keyboard
      // with an `@` and a `.com` and — on iOS — no space bar, which tells somebody holding a
      // username that they are in the wrong box.
      expect(field.keyboardType, TextInputType.text);
      expect(field.autofillHints, contains(AutofillHints.username));
      expect(find.text('Username or email address'), findsWidgets);
      expect(find.text('Email'), findsNothing);
    });

    testWidgets('a bare username is sent, under the field name the limiter buckets on', (
      tester,
    ) async {
      final client = _Client();
      final auth = AuthController(store: _FakeStore(), httpClient: client);
      await auth.bootstrap(biometricRequired: false);

      await _pump(tester, LoginScreen(auth: auth), locale: 'en');

      await tester.enterText(find.byType(TextField).first, 'ali');
      await tester.enterText(find.byType(TextField).last, '1234');
      await tester.tap(find.widgetWithText(Act, 'Sign in'));
      await tester.pump();
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(client.paths, contains('/auth/login'));
      final sent = client.bodies.firstWhere((body) => body.containsKey('password'));

      // The payload key stays `email` and carries either identifier. Renaming it would drop
      // every request into one shared bucket in the server's per-account login rate limiter,
      // which reads `email` off the request — see `LoginController`'s own docblock.
      expect(sent['email'], 'ali');
      expect(sent.containsKey('username'), isFalse);
      // A four-character password is what the owner asked for in note ٤ and is accepted: the
      // client adds no minimum of its own on top of the server's policy.
      expect(sent['password'], '1234');
    });
  });

  group('a failure in one panel is that panel\'s failure', () {
    testWidgets('a refused inventory leaves the rest of the account on screen', (tester) async {
      final client = _Client()..fails['/admin/odoo/7/data'] = 403;
      final auth = await _session(client);

      // Tall enough that every card is laid out. A `ListView` does not build what is below the
      // fold, and the panel under test is the last card on the screen.
      await _pump(tester, OdooAccountsScreen(auth: auth), size: const Size(390, 3200));

      // The account, its key and its companies are all still there; only the panel that could
      // not be read says so.
      expect(find.textContaining('مخابز النهضة'), findsOneWidget);
      expect(find.textContaining('الدفاتر الأولى'), findsWidgets);
      expect(tester.takeException(), isNull);
      // The panel that could not be read says which refusal it was, rather than drawing a
      // zero. An account whose inventory is unreadable is not an account that holds nothing.
      expect(find.text('غير مسموح'), findsWidgets);
      expect(_allText(tester).any((text) => text.contains('لا يحمل هذا الحساب شيئاً')), isFalse);
    });
  });

  /// The owner's own complaint, on the handset: thirty data sets failed and the screen said
  /// *thirty*. A count measures how persistent a problem is and says nothing about what it is.
  group('why an account is not synchronising', () {
    testWidgets('a setup step that is in the way is named, with what to do next', (tester) async {
      final client = _Client()..blockedBySetup = 'host_authorized';
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth), size: const Size(390, 3200));

      expect(client.paths, contains('/admin/odoo/7/diagnostics'));
      expect(find.text('هذا الحساب لا يُزامَن حالياً'), findsOneWidget);
      expect(
        _allText(tester).any((text) => text.contains('الخطوة التالية')),
        isTrue,
        reason: 'the step in the way is named, not merely that something is',
      );
      expect(_allText(tester).any((text) => text.contains('Authorise the server address')), isTrue);
    });

    testWidgets('the cause the data sets are failing on is said once, with its remedy', (
      tester,
    ) async {
      final client = _Client()
        ..failures = [
          {
            'category': 'unsafe_host',
            'permanent': true,
            'datasets': 24,
            'title': {'en': 'The address is not authorised', 'ar': 'العنوان غير مُصرَّح به'},
            'fix': {'en': 'Authorise it.', 'ar': 'صرِّح به من شاشة حسابات أودو.'},
            'setup_step': 'host_authorized',
          },
        ];
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth), size: const Size(390, 3200));

      // The Arabic of the pair, not the English — the server writes both and the reader gets
      // theirs.
      expect(find.text('العنوان غير مُصرَّح به'), findsOneWidget);
      expect(_allText(tester).any((text) => text.contains('صرِّح به من شاشة حسابات أودو')), isTrue);
      expect(
        _allText(tester).any((text) => text.contains('24')),
        isTrue,
        reason: 'how many data sets are on this one cause',
      );
    });

    /// The owner photographed exactly this: the advice said *look at the sanitised message and
    /// the stage beside this*, and neither was beside it.
    testWidgets('an unclassified failure shows what threw, where, and what it said', (
      tester,
    ) async {
      final client = _Client()
        ..failures = [
          {
            'category': 'internal_error',
            'permanent': true,
            'datasets': 33,
            'title': {'en': 'This platform failed', 'ar': 'أخفقت هذه المنصّة أثناء القراءة'},
            'fix': {'en': 'Report it.', 'ar': 'أبلغ عنه مع الرسالة والمرحلة.'},
            'setup_step': null,
          },
        ]
        ..lastError = {
          'model': 'res.partner',
          'error_code': 'internal_error',
          'message': 'Call to a member function name() on null',
          'stage': 'discovery',
          'exception': 'TypeError',
          'occurred_at': '2026-12-21T17:58:00+00:00',
        };
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth), size: const Size(390, 3200));

      final texts = _allText(tester);
      expect(texts.any((text) => text.contains('TypeError')), isTrue, reason: 'what threw');
      expect(texts.any((text) => text.contains('discovery')), isTrue, reason: 'where in the step');
      expect(
        texts.any((text) => text.contains('Call to a member function name() on null')),
        isTrue,
        reason: 'what it said, as the server redacted it',
      );
    });

    testWidgets('an account with nothing wrong says nothing about it', (tester) async {
      final auth = await _session(_Client());

      await _pump(tester, OdooAccountsScreen(auth: auth), size: const Size(390, 3200));

      expect(find.text('هذا الحساب لا يُزامَن حالياً'), findsNothing);
      expect(_allText(tester).any((text) => text.contains('ما العمل')), isFalse);
    });
  });

  /// The owner's screenshot: a green tick, "JSON-2", a verified key, and every field discovery
  /// failing. The one word was written from a probe whose only test was that nothing threw, so
  /// the rungs behind it are drawn out — the ones that passed, the one that stopped, and the ones
  /// that were never reached, which are a third answer and not a failure.
  group('what an account has been shown to do', () {
    testWidgets('the rung that stopped it is named, and what follows reads as untested', (
      tester,
    ) async {
      final client = _Client()
        ..ladder = [
          {
            'capability': 'server_reachable',
            'state': 'passed',
            'required': true,
            'title': {'en': 'Server reachable', 'ar': 'الخادم قابل للوصول'},
            'detail': 'Odoo answered.',
            'detail_ar': 'أجاب أودو.',
          },
          {
            'capability': 'authentication',
            'state': 'passed',
            'required': true,
            'title': {'en': 'Authentication successful', 'ar': 'نجحت المصادقة'},
            'detail': null,
            'detail_ar': null,
          },
          {
            'capability': 'field_discovery',
            'state': 'failed',
            'required': true,
            'title': {'en': 'Field discovery successful', 'ar': 'نجح اكتشاف الحقول'},
            'detail': 'No field at all.',
            'detail_ar': 'لا حقل البتة.',
          },
          {
            'capability': 'company_access',
            'state': 'not_attempted',
            'required': true,
            'title': {'en': 'Company access verified', 'ar': 'تحقَّق الوصول إلى الشركات'},
            'detail': null,
            'detail_ar': null,
          },
        ];
      final auth = await _session(client);

      await _pump(tester, OdooAccountsScreen(auth: auth), size: const Size(390, 3600));
      await _open(tester, 'ما ثبت أن هذا الحساب يستطيعه');

      expect(find.text('ما ثبت أن هذا الحساب يستطيعه'), findsOneWidget);
      // Not verified, whatever the health chip above it says.
      expect(find.text('غير متحقِّق'), findsOneWidget);
      // Each rung in its own words, including the Arabic sentence the server sent.
      expect(find.text('نجح اكتشاف الحقول'), findsOneWidget);
      expect(find.text('لا حقل البتة.'), findsOneWidget);
      // And the rung below it reads as untested rather than as passed or failed.
      expect(find.text('لم تُختبَر'), findsWidgets);
    });

    testWidgets('an account nobody has tested says so rather than drawing a blank ladder', (
      tester,
    ) async {
      final auth = await _session(_Client());

      await _pump(tester, OdooAccountsScreen(auth: auth), size: const Size(390, 3600));

      expect(
        _allText(tester).any((text) => text.contains('لم يختبر أحد هذا الحساب بعد')),
        isTrue,
        reason: 'an empty ladder drawn as a list of blanks reads as a list of passes',
      );
      expect(find.text('متحقِّق'), findsNothing);
    });
  });

  group('protocol and version', () {
    testWidgets('the three facts are drawn apart so a disagreement is visible', (tester) async {
      /*
       * P2. The owner's report was that there is no way to see which protocol an account speaks
       * or which Odoo it is talking to. One line saying "Odoo 17" would hide whether that was
       * detected or entered — and 17.0 is entered for this account while the server answered a
       * different protocol from the one it is set to, which is exactly the state worth seeing.
       */
      final auth = await _session(_Client());

      await _pump(tester, OdooAccountsScreen(auth: auth), size: const Size(390, 4200));
      await _open(tester, 'البروتوكول والإصدار');

      expect(find.text('البروتوكول والإصدار'), findsOneWidget);

      final texts = _allText(tester);

      expect(texts.any((text) => text.contains('يتحدث الآن')), isTrue);
      expect(texts.any((text) => text.contains('البروتوكول الذي أجاب به الخادم')), isTrue);
      expect(texts.any((text) => text.contains('الإصدار المُدخَل هنا')), isTrue);

      // What it speaks and what answered are both named, and they are not the same.
      expect(find.text('XML-RPC'), findsOneWidget);
      expect(find.text('JSON-RPC'), findsOneWidget);
      expect(find.text('17.0'), findsOneWidget);
    });

    testWidgets('a protocol name is one left-to-right run inside the Arabic card', (tester) async {
      // `JSON-RPC` is Latin with a hyphen and `17.0` is a number with a dot, both inside an
      // Arabic card. Without isolation the hyphen and the dot jump to the wrong end, which looks
      // like a bug and sometimes is a different value.
      final auth = await _session(_Client());

      await _pump(tester, OdooAccountsScreen(auth: auth), size: const Size(390, 4200));
      await _open(tester, 'البروتوكول والإصدار');

      final run = tester.widget<Directionality>(
        find.ancestor(of: find.text('XML-RPC'), matching: find.byType(Directionality)).first,
      );

      expect(run.textDirection, TextDirection.ltr);
    });

    testWidgets('an account nobody has asked says so rather than naming a protocol', (
      tester,
    ) async {
      // Null is "not asked yet", not a protocol. Drawing a default in its place would be this
      // screen claiming a probe nobody ran.
      final payload = _accountsPayload();
      final account = (payload['data'] as List).cast<Map<String, dynamic>>().first;

      // Removed rather than set to null: the map is `Map<String, dynamic>` at the top and its
      // literal values make its inferred value type non-nullable, so assigning null throws
      // before the screen is ever built.
      account.remove('detected_protocol');
      account.remove('configured_series');

      final auth = await _session(_Client(accounts: payload));

      await _pump(tester, OdooAccountsScreen(auth: auth), size: const Size(390, 4200));
      await _open(tester, 'البروتوكول والإصدار');

      final texts = _allText(tester);

      expect(texts.any((text) => text.contains('لم يُسأل بعد')), isTrue);
      // And no version is entered, which is not the same as one nobody knows.
      expect(texts.any((text) => text == 'لا شيء'), isTrue);
    });
  });
}
