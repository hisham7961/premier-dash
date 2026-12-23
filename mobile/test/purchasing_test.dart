/// The purchasing surface, as the app reads it: suppliers and purchase orders.
library;

import 'package:flutter/widgets.dart' show BuildContext, Builder, Locale, SizedBox;
import 'package:material_ui/material_ui.dart' show MaterialApp;
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/purchase_orders_screen.dart';
import 'package:premier_dashboard/ui/screens/suppliers_screen.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart' show isolated;

void main() {
  group('SupplierRow', () {
    test('keeps committed and the payable as metrics, not numbers', () {
      final row = SupplierRow.from({
        'id': '1:1117',
        'name': 'AlNahda Supplies',
        'is_company': true,
        'orders': 7,
        'committed': {'state': 'ok', 'value': '639555.751', 'currency': 'KWD', 'decimals': 3},
        'open_payable': {'state': 'ok', 'value': '354611.228', 'currency': 'KWD', 'decimals': 3},
        'city': 'Khobar',
        'country': 'Saudi Arabia',
        'last_order_at': '2026-12-04T00:00:00+00:00',
      });

      // `"<connectionId>:<odooId>"`. An Odoo id alone names two suppliers at once.
      expect(row.id, '1:1117');
      // The string, digit for digit. A supplier's committed total must not pass through a
      // double on its way to the screen.
      expect(row.committed.raw, '639555.751');
      expect(row.committed.decimals, 3);
      expect(row.openPayable.raw, '354611.228');
      expect(row.place(const Formats('en')), '${isolated('Khobar')}, ${isolated('Saudi Arabia')}');
    });

    test('a withheld payable is a state, never a zero', () {
      // finance.view_payables is a separate permission: the supplier is still listed, the
      // figure is not. A zero here would read as "owes nothing", which is a different fact.
      final row = SupplierRow.from({
        'id': '1:4000',
        'name': 'Zenith Instruments',
        'orders': 1,
        'committed': {'state': 'ok', 'value': '6000.000', 'currency': 'KWD'},
        'open_payable': {'state': 'unavailable', 'value': null, 'reason': 'not_permitted'},
      });

      expect(row.openPayable.state, MetricState.unavailable);
      expect(row.openPayable.isAvailable, isFalse);
      expect(row.openPayable.reason, 'not_permitted');
    });

    test('a supplier with no exchange rate on file reports why, and is still a row', () {
      final row = SupplierRow.from({
        'id': '1:5000',
        'name': 'Gulf Medical Supplies',
        'orders': 2,
        'committed': {'state': 'unavailable', 'value': null, 'reason': 'missing_exchange_rate'},
        'open_payable': {'state': 'ok', 'value': '0.000', 'currency': 'KWD'},
      });

      expect(row.name, 'Gulf Medical Supplies');
      expect(row.committed.isAvailable, isFalse);
      expect(row.committed.reason, 'missing_exchange_rate');
    });

    test('a supplier with no location at all has no place line', () {
      final row = SupplierRow.from({'id': '1:9', 'name': 'Nowhere', 'orders': 1});
      expect(row.place(const Formats('en')), isNull);
    });
  });

  group('PurchaseOrderRow', () {
    test('reads the number, the supplier and both Odoo statuses', () {
      final row = PurchaseOrderRow.from({
        // A purchase order is a row and its id is a number. Only a counterparty carries the
        // `"<connectionId>:<odooId>"` pair.
        'id': 1550,
        'number': 'P0200113',
        'company_id': 2,
        'supplier': {'partner_id': 567, 'partner_odoo_id': 1115, 'name': 'Pearl Bay'},
        'date_order': '2026-12-13T09:00:00+00:00',
        'expected_date': '2027-01-14T09:00:00+00:00',
        'state': 'purchase',
        'receipt_status': 'pending',
        'invoice_status': 'to invoice',
        'currency': 'EUR',
        'amount_untaxed': '222587.760000',
        'amount_total': '233717.160000',
      });

      expect(row.name, 'P0200113');
      expect(row.supplier, 'Pearl Bay');
      expect(row.state, 'purchase');
      expect(row.receiptStatus, 'pending');
      expect(row.invoiceStatus, 'to invoice');
      // Its own currency, not a converted one: a list that totals mixed currencies lies.
      expect(row.currency, 'EUR');
      expect(row.amountTotal, '233717.160000');
    });

    test('an order a role may not price still names its quantities', () {
      // The server omits the price fields rather than zeroing them, so the row carries null
      // amounts and the screen prints the reason instead of a column of dashes.
      final row = PurchaseOrderRow.from({
        'id': 2,
        'number': 'P0200114',
        'state': 'purchase',
        'supplier': {'name': 'Pearl Bay'},
      });

      expect(row.amountTotal, isNull);
      expect(row.amountUntaxed, isNull);
      expect(row.name, 'P0200114');
    });

    test('an order with no number at all falls back to its id, never to blank', () {
      final row = PurchaseOrderRow.from({'id': 44, 'state': 'draft'});
      expect(row.name, '44');
    });
  });

  group('status labels', () {
    // A chip with no label prints the key: a reader would see
    // "purchases.state.purchase" where "Confirmed" belongs. Every value Odoo can send is
    // checked in both languages, because the Arabic table is the default one.
    const states = ['draft', 'sent', 'purchase', 'done', 'cancel'];
    const receipts = ['pending', 'partial', 'full'];
    const billing = ['to invoice', 'invoiced', 'no'];

    for (final locale in ['ar', 'en']) {
      test('every purchasing status has a $locale label', () {
        final strings = Strings(Locale(locale));
        for (final key in [
          for (final state in states) 'purchases.state.$state',
          for (final receipt in receipts) 'purchases.receipt.$receipt',
          for (final status in billing) 'purchases.billing.$status',
          for (final bucket in [
            'current',
            'overdue_1_30',
            'overdue_31_60',
            'overdue_61_90',
            'overdue_90_plus',
          ])
            'aging.$bucket',
          'nav.suppliers',
          'nav.purchases',
          'suppliers.committedNote',
          'purchases.basisNote',
          'purchases.pricingForbidden',
        ]) {
          expect(strings(key), isNot(key), reason: '$key has no $locale label');
        }
      });
    }

    testWidgets('each order state is given a tone', (tester) async {
      final context = await themedContext(tester);

      for (final state in states) {
        expect(purchaseStateTone(context, state), isNotNull);
      }
      expect(purchaseStateTone(context, 'purchase'), isNot(purchaseStateTone(context, 'cancel')));
    });
  });

  group('the record window', () {
    // The record lists take explicit dates while the analytics endpoints take the preset by
    // name, so these have to match DateRange::preset() in the API exactly. The day they
    // disagree, a list opened from a figure holds different records from the figure.
    final onThe3rd = DateTime(2026, 6, 3);

    for (final (preset, start, end) in [
      ('today', '2026-06-03', '2026-06-03'),
      ('yesterday', '2026-06-02', '2026-06-02'),
      // Seven days including today, not seven days before it.
      ('last_7_days', '2026-05-28', '2026-06-03'),
      ('last_30_days', '2026-05-05', '2026-06-03'),
      ('last_90_days', '2026-03-06', '2026-06-03'),
      ('this_month', '2026-06-01', '2026-06-03'),
      // May has 31 days; the window must end on the 31st, not on a fixed 30.
      ('last_month', '2026-05-01', '2026-05-31'),
      ('this_quarter', '2026-04-01', '2026-06-03'),
      ('this_year', '2026-01-01', '2026-06-03'),
      ('last_year', '2025-01-01', '2025-12-31'),
    ]) {
      test('$preset covers $start to $end', () {
        final filters = FiltersController()..setPreset(preset);
        final (from, to) = filters.window(onThe3rd);

        expect(from, DateTime.parse(start));
        expect(to, DateTime.parse(end));
      });
    }

    test('a custom range is sent as the two days chosen', () {
      final filters = FiltersController()..setCustom(DateTime(2026, 2, 14), DateTime(2026, 2, 28));

      expect(filters.recordQuery['range'], 'custom');
      expect(filters.recordQuery['from'], '2026-02-14');
      expect(filters.recordQuery['to'], '2026-02-28');
    });

    test('a preset is sent by name, not as dates this device worked out', () {
      // The server resolves `range` with the same DateRange the figures use. Sending dates
      // instead put a second definition of a calendar month on the handset (ARC-05).
      final filters = FiltersController()..setPreset('this_month');

      expect(filters.recordQuery['range'], 'this_month');
      expect(filters.recordQuery.containsKey('from'), isFalse);
      expect(filters.recordQuery.containsKey('to'), isFalse);
    });

    test('the window names the company parameter the API reads', () {
      final filters = FiltersController()..setCompanies({3, 1});

      expect(filters.recordQuery['companies'], [1, 3]);
      expect(filters.recordQuery.containsKey('company_ids'), isFalse);
    });

    test('February in a leap year ends on the 29th', () {
      final filters = FiltersController()..setPreset('last_month');
      final (from, to) = filters.window(DateTime(2028, 3, 15));

      expect(from, DateTime.parse('2028-02-01'));
      expect(to, DateTime.parse('2028-02-29'));
    });
  });

  test('the purchasing screens compile', () {
    expect(SuppliersScreen, isNotNull);
    expect(SupplierDetailScreen, isNotNull);
    expect(PurchaseOrdersScreen, isNotNull);
    expect(PurchaseOrderDetailScreen, isNotNull);
  });
}

/// A [BuildContext] under the light theme.
///
/// The state-to-tone helpers read their colour from the theme now rather than from a
/// constant, because a semantic tone has to invert: a loss is #B91C1C on white and #F87171
/// on #111A2B, and one value cannot clear 4.5:1 on both. So they need a context, and a plain
/// `test` has none.
Future<BuildContext> themedContext(WidgetTester tester) async {
  late BuildContext captured;
  await tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.light(),
      home: Builder(
        builder: (context) {
          captured = context;
          return const SizedBox.shrink();
        },
      ),
    ),
  );

  return captured;
}
