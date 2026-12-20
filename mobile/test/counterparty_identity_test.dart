/// A counterparty is identified by a pair, not by a number.
///
/// Two connected Odoo accounts both number their partners from 1, so a bare Odoo id names two
/// unrelated businesses at once. The identity is `"<connectionId>:<odooId>"` — `"2:901"` — and
/// `GET /api/v1/customers`, `/suppliers` and the record routes carry it as a string.
///
/// The Dart client typed it as `int` in five places and the reason that was invisible is this:
/// every Dart fixture carried an int id, so every test agreed with the client and neither
/// agreed with the server. Two of the five were live faults — `as int` on a string throws, so
/// the customers and suppliers lists stopped parsing altogether, and
/// `(body['id'] as num?)?.toInt() ?? 0` did not throw, which is worse: it yielded nought for
/// every row, so every tap on the segmentation and slow-payer lists opened `/customers/0`.
///
/// So these tests parse a realistic payload and assert that the tap target is the same token
/// the server sent, and that something which is not an identity fails where a test can see it.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/models/segmentation.dart';

Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
        as Map<String, dynamic>;

void main() {
  group('the list rows', () {
    test('a customer keeps the identity the server sent', () {
      final row = CustomerRow.from(const {
        'id': '2:901',
        'name': 'Zenith Polyclinic',
        'is_company': true,
        'orders': 14,
      });

      expect(row.id, '2:901');
      expect(row.name, 'Zenith Polyclinic');
    });

    test('a supplier keeps it too', () {
      final row = SupplierRow.from(const {'id': '2:901', 'name': 'AlNahda Logistics'});

      expect(row.id, '2:901');
    });

    test('and neither accepts a bare Odoo id in its place', () {
      // Deliberately intolerant. A client that quietly accepted either shape would make this
      // change invisible and the next one too — and a bare `901` is not merely a different
      // spelling of `"2:901"`: it is the identity of nothing, and resolving it would be the
      // very collapse of two businesses into one that the pair exists to prevent.
      expect(
        () => CustomerRow.from(const {'id': 901, 'name': 'Zenith Polyclinic'}),
        throwsA(isA<ApiException>().having((e) => e.code, 'code', 'malformed_response')),
      );
      expect(
        () => SupplierRow.from(const {'id': 901, 'name': 'AlNahda Logistics'}),
        throwsA(isA<ApiException>().having((e) => e.code, 'code', 'malformed_response')),
      );
    });
  });

  group('the measured lists', () {
    test('a scored customer carries the identity, not nought', () {
      // This read `(body['id'] as num?)?.toInt() ?? 0`, which does not throw on a string: it
      // produced 0, and every row on the segmentation list pointed at `/customers/0`.
      final segmentation = Segmentation.from(_fixture('customer-segments'));

      expect(segmentation.customers, isNotEmpty);
      for (final customer in segmentation.customers) {
        expect(customer.id, isNot('0'));
        expect(customer.id, contains(':'), reason: 'an identity is a pair, not a number');
      }
    });

    test('a slow payer carries it as well', () {
      final payers = SlowPayers.from(_fixture('payment-behaviour'));

      expect(payers.rows, isNotEmpty);
      for (final row in payers.rows) {
        expect(row.id, isNot('0'));
        expect(row.id, contains(':'));
      }
    });
  });

  group('the captured fixtures', () {
    // The reason this was invisible. Every fixture in the repository carried an int id, so
    // the whole Dart suite agreed with the client and none of it agreed with the server.
    for (final (name, path) in const [
      ('customers', 'data'),
      ('suppliers', 'data'),
      ('customer-segments', 'customers'),
      ('payment-behaviour', 'rows'),
    ]) {
      test('$name carries identities rather than numbers', () {
        final body = _fixture(name);
        final data = body['data'];
        final rows = path == 'data'
            ? (data as List)
            : ((data as Map).cast<String, dynamic>()[path] as List);

        expect(rows, isNotEmpty);
        for (final row in rows.cast<Map>()) {
          expect(
            row['id'],
            isA<String>(),
            reason: '$name holds an id of ${row['id'].runtimeType}, which no longer parses',
          );
          expect('${row['id']}', contains(':'));
        }
      });
    }
  });

  group('a search hit', () {
    test('reads a counterparty identity and a row id from the same field', () {
      // `/search` hands back both kinds under `id`: a row id for an order, an invoice, a
      // product or a purchase order, and a counterparty identity for a customer or a
      // supplier. The kind decides which reading is right, so the hit carries both.
      final counterparty = SearchHit.from(const {'id': '2:901', 'title': 'Zenith Polyclinic'});
      expect(counterparty.identity, '2:901');

      final record = SearchHit.from(const {'id': 4120, 'title': 'INV/2026/00412'});
      expect(record.id, 4120);
      expect(record.identity, '4120');
    });
  });
}
