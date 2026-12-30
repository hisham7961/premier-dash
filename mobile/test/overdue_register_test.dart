/// What the invoice register calls a debt.
///
/// The owner opens this list to chase late payers. Odoo reports a customer credit note's
/// residual as a positive magnitude — the repository's own fixtures carry the sign on
/// `amount_residual_signed` and a comment saying so — and the register's overdue branch is
/// driven from the unsigned column, so an unapplied credit arrived with a positive
/// outstanding figure and a day count and was drawn with the same red "N days overdue" chip
/// as money owed to the business. Someone is sent to demand payment from a customer who is in
/// fact owed it.
///
/// The API has carried `is_credit_note` since the register shipped and neither client read
/// it. These tests are the client half: the row says which document it is, and a credit note
/// is never drawn as overdue. The server half — keeping credit notes out of the `overdue=1`
/// filter and returning a null `days_overdue` for one — is in the handoffs.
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
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/list_screens.dart';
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

/// An overdue invoice and an unapplied credit note, exactly as the controller sends them:
/// both with a positive `amount_outstanding` and a positive `days_overdue`, and only one of
/// them a debt.
class _Register extends http.BaseClient {
  _Register({this.refusesInvoices = false});

  final bool refusesInvoices;

  static const _rows = [
    {
      'id': 1,
      'number': 'INV-OVERDUE',
      'state': 'posted',
      'payment_state': 'not_paid',
      'customer': {'name': 'Delta Care Pharmacy'},
      'invoice_date': '2026-01-01',
      'due_date': '2026-02-01',
      'amount_total': '1000.000',
      'amount_outstanding': '1000.000',
      'currency': 'KWD',
      'days_overdue': 322,
      'is_credit_note': false,
    },
    {
      'id': 2,
      'number': 'CN-UNAPPLIED',
      'state': 'posted',
      'payment_state': 'not_paid',
      'customer': {'name': 'Nahda Trading'},
      'invoice_date': '2026-01-02',
      'due_date': '2026-02-02',
      'amount_total': '400.000',
      'amount_outstanding': '400.000',
      'currency': 'KWD',
      'days_overdue': 321,
      'is_credit_note': true,
    },
  ];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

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
      '/invoices' => {
        'data': _rows,
        'meta': {'total': 2, 'current_page': 1, 'last_page': 1},
      },
      '/finance' => {'data': <String, dynamic>{}},
      _ => {
        'data': <dynamic>[],
        'meta': {'total': 0, 'current_page': 1, 'last_page': 1},
      },
    };

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      refusesInvoices && request.url.path.endsWith('/invoices') ? 500 : 200,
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

  test('the row reads the document type the API has always sent', () {
    expect(
      InvoiceRow.from(const {'id': 1, 'number': 'CN-1', 'is_credit_note': true}).isCreditNote,
      isTrue,
    );
    expect(
      InvoiceRow.from(const {'id': 1, 'number': 'INV-1', 'is_credit_note': false}).isCreditNote,
      isFalse,
    );
    // Absent means invoice: a payload with no such key predates the field and is a register
    // of invoices.
    expect(InvoiceRow.from(const {'id': 1, 'number': 'INV-1'}).isCreditNote, isFalse);
  });

  testWidgets('a register that could not be read does not say that there is nothing in it', (
    tester,
  ) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'ar',
    });

    tester.view.physicalSize = const Size(390, 1600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    final auth = AuthController(store: _FakeStore(), httpClient: _Register(refusesInvoices: true));
    final filters = FiltersController();
    await auth.bootstrap(biometricRequired: false);

    await tester.pumpWidget(
      MaterialApp(
        theme: withTestFont(AppTheme.light()),
        locale: const Locale('ar'),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: InvoicesScreen(auth: auth, filters: filters),
      ),
    );

    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    const strings = Strings(Locale('ar'));
    expect(find.text(strings('state.error')), findsOneWidget);
    expect(find.textContaining(strings('invoices.countedZero')), findsNothing);
  });

  testWidgets('a credit note is named, and is never drawn as overdue', (tester) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
    });

    tester.view.physicalSize = const Size(390, 1600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    final auth = AuthController(store: _FakeStore(), httpClient: _Register());
    final filters = FiltersController();
    await auth.bootstrap(biometricRequired: false);

    await tester.pumpWidget(
      MaterialApp(
        theme: withTestFont(AppTheme.light()),
        locale: const Locale('en'),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: InvoicesScreen(auth: auth, filters: filters),
      ),
    );

    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    // Whom it is owed by leads the row and the number stands on the quiet line under it, among the facts of
    // the record; both are on the screen and neither is a line of its own.
    expect(find.text('Delta Care Pharmacy'), findsOneWidget);
    expect(find.textContaining('INV-OVERDUE'), findsOneWidget);
    expect(find.textContaining('CN-UNAPPLIED'), findsOneWidget);

    // The debt keeps its chip.
    expect(find.text('322 days overdue'), findsOneWidget);

    // The credit does not get one, however positive its residual is.
    expect(
      find.text('321 days overdue'),
      findsNothing,
      reason: 'a credit note is money the business owes; it cannot be overdue to the business',
    );
    expect(find.text('Credit note'), findsOneWidget);
  });
}
