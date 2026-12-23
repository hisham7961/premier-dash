/// The customer directory, as the app reads it.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/customers_screen.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart' show isolated;

void main() {
  group('CustomerRow', () {
    test('keeps revenue as a metric, not a number', () {
      final row = CustomerRow.from({
        'id': '1:1004',
        'name': 'Zenith Polyclinic',
        'is_company': true,
        'orders': 17,
        'revenue': {'state': 'ok', 'value': '347991.791', 'currency': 'KWD', 'decimals': 3},
        'open_balance': {'state': 'ok', 'value': '94912.100', 'currency': 'KWD', 'decimals': 3},
        'city': 'Ajman',
        'country': 'United Arab Emirates',
        'last_order_at': '2026-12-04T18:57:00+00:00',
      });

      // The identity the server sends, not a number: two connected Odoo accounts both
      // number their partners from 1, so the pair is what names one business.
      expect(row.id, '1:1004');
      expect(row.revenue.isAvailable, isTrue);
      // The string, digit for digit. A customer's revenue must not pass through a double on
      // its way to the screen.
      expect(row.revenue.raw, '347991.791');
      expect(row.revenue.decimals, 3);
      expect(
        row.place(const Formats('en')),
        '${isolated('Ajman')}, ${isolated('United Arab Emirates')}',
      );
      expect(
        row.place(const Formats('ar')),
        '${isolated('Ajman')}، ${isolated('United Arab Emirates')}',
      );
    });

    test('an unavailable balance is a state, never a zero', () {
      final row = CustomerRow.from({
        'id': '1:7',
        'name': 'Someone',
        'orders': 0,
        'revenue': {'state': 'ok', 'value': '0.000', 'currency': 'KWD'},
        'open_balance': {'state': 'unavailable', 'value': null, 'reason': 'not_permitted'},
      });

      expect(row.openBalance.state, MetricState.unavailable);
      expect(row.openBalance.isAvailable, isFalse);
      expect(row.openBalance.reason, 'not_permitted');
    });

    test('a customer with no location at all has no place line', () {
      final row = CustomerRow.from({'id': '1:9', 'name': 'Nowhere', 'orders': 1});
      expect(row.place(const Formats('en')), isNull);
    });
  });

  group('the analytics filter', () {
    test('names the company list what the API reads', () {
      // The app sent `company_ids`, which the API does not know, so choosing a company in
      // the filter sheet changed nothing: every figure stayed all-companies while the sheet
      // said otherwise. ResolveCompanyContext reads `companies`.
      final filters = FiltersController();
      filters.setCompanies({3, 1});

      final query = filters.query;

      expect(query['companies'], [1, 3]);
      expect(query.containsKey('company_ids'), isFalse);
    });
  });

  test('the customer screens compile', () {
    expect(CustomersScreen, isNotNull);
    expect(CustomerDetailScreen, isNotNull);
  });
}
