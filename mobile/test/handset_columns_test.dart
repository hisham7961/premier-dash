import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/reports.dart';

/// Which columns a phone gives its four slots to.
///
/// The rule used to be positional — the four after the row title — and `ReportCatalogue`
/// declares money columns last in ten of the eleven record reports that declare any, so
/// position selected precisely the columns that were not the answer. A receivables report
/// showed customer, date, due date and days overdue, and dropped the balance.
ReportColumn _column(String id, String type, {String? currencyFrom}) => ReportColumn(
  id: id,
  label: id,
  labelAr: id,
  type: type,
  currencyFrom: currencyFrom,
  sort: null,
  note: null,
  noteAr: null,
  statusSet: null,
  localised: false,
);

/// `receivables_ageing` exactly as `ReportCatalogue` declares it.
List<ReportColumn> _receivables() => [
  _column('document', 'text'),
  _column('customer', 'text'),
  _column('date', 'date'),
  _column('due_date', 'date'),
  _column('days_overdue', 'count'),
  _column('currency', 'text'),
  _column('balance', 'money', currencyFrom: 'currency'),
];

/// `financial_summary` exactly as `ReportCatalogue` declares it — the one record report
/// whose money column falls inside the first four, and so the one that printed the currency
/// code twice on every row.
List<ReportColumn> _financialSummary() => [
  _column('figure', 'text'),
  _column('state', 'text'),
  _column('value', 'money', currencyFrom: 'currency'),
  _column('currency', 'text'),
  _column('reason', 'text'),
];

void main() {
  group('HandsetColumns', () {
    test('the money column survives, where position would have dropped it', () {
      final columns = HandsetColumns.of(_receivables());

      expect(columns.lead?.id, 'document');
      expect(columns.shown.map((c) => c.id), contains('balance'));

      // What the positional rule showed, for the contrast: no figure but the day count.
      final positional = _receivables().skip(1).take(4).map((c) => c.id).toList();
      expect(positional, isNot(contains('balance')));
    });

    test('a column that only names another column\'s currency is given no slot', () {
      final columns = HandsetColumns.of(_receivables());

      expect(columns.shown.map((c) => c.id), isNot(contains('currency')));
    });

    test('the currency is not printed twice when the report declares it beside the figure', () {
      final columns = HandsetColumns.of(_financialSummary());
      final value = columns.shown.firstWhere((c) => c.id == 'value');

      expect(columns.shown.map((c) => c.id), contains('value'));
      expect(columns.shown.map((c) => c.id), isNot(contains('currency')));

      // Nothing else on screen states this row's currency, so the figure carries it.
      expect(columns.showsCurrencyFor(value), isFalse);

      // The positional rule put both on screen, which is how the code came to appear twice.
      final positional = _financialSummary().skip(1).take(4).map((c) => c.id).toList();
      expect(positional, containsAll(<String>['value', 'currency']));
    });

    test('a report whose first column is the currency does not repeat it', () {
      final columns = HandsetColumns.of([
        _column('currency', 'text'),
        _column('total', 'money', currencyFrom: 'currency'),
      ]);
      final total = columns.shown.firstWhere((c) => c.id == 'total');

      expect(columns.lead?.id, 'currency');
      expect(columns.showsCurrencyFor(total), isTrue);
    });

    test('the chosen columns keep the order the report declared them in', () {
      final columns = HandsetColumns.of(_receivables());

      // Figures are chosen first but not hoisted: the reading order is the report's own.
      expect(columns.shown.map((c) => c.id).toList(), [
        'customer',
        'date',
        'days_overdue',
        'balance',
      ]);
    });

    test('no more than four columns are shown, however many are declared', () {
      final columns = HandsetColumns.of([
        _column('name', 'text'),
        for (var i = 0; i < 9; i++) _column('figure$i', 'money'),
        for (var i = 0; i < 9; i++) _column('word$i', 'text'),
      ]);

      expect(columns.shown, hasLength(HandsetColumns.slots));
      expect(
        columns.shown.every((c) => c.type == 'money'),
        isTrue,
        reason: 'figures are taken before words',
      );
    });

    test('text fills whatever room the figures leave', () {
      final columns = HandsetColumns.of([
        _column('name', 'text'),
        _column('total', 'money'),
        _column('state', 'text'),
        _column('note', 'text'),
      ]);

      expect(columns.shown.map((c) => c.id).toList(), ['total', 'state', 'note']);
    });

    test('a report with no columns at all asks for nothing', () {
      final columns = HandsetColumns.of(const <ReportColumn>[]);

      expect(columns.lead, isNull);
      expect(columns.shown, isEmpty);
    });

    test('a report of one column shows its title and nothing beneath', () {
      final columns = HandsetColumns.of([_column('name', 'text')]);

      expect(columns.lead?.id, 'name');
      expect(columns.shown, isEmpty);
    });

    test('a report that declares no figure shows none, and that is not a defect', () {
      // `tax_settings_review` is the one record report with no numeric column at all.
      final columns = HandsetColumns.of([
        _column('company', 'text'),
        _column('setting', 'text'),
        _column('value', 'text'),
        _column('source', 'text'),
      ]);

      expect(columns.shown.any((c) => c.isNumeric), isFalse);
      expect(columns.shown, hasLength(3));
    });
  });
}
