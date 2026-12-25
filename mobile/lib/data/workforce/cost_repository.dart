/// What an office costs: the month, its budgets, the lines of the one ledger, and who has room for what waits.
library;

import '../../models/json.dart';
import 'workforce_desk.dart';

/// Money comes and goes as the decimal text it is kept as. Nothing here adds it up.
class CostRepository {
  const CostRepository(this._desk);

  final WorkforceDesk _desk;

  static Future<Map<String, dynamic>> _data(Future<Map<String, dynamic>> answer) async =>
      mapOf((await answer)['data']);

  /// The month it is now where none is named.
  Future<Map<String, dynamic>> month([String? month]) =>
      _data(_desk.read('costs', {'month': ?month}));

  /// The month told apart by one thing: a department, a model, a provider …
  Future<Map<String, dynamic>> by(String what, [String? month]) =>
      _data(_desk.read('costs/by/$what', {'month': ?month}));

  /// The month as one of the reader's own files: `{id, format, status, download_url}`.
  Future<Map<String, dynamic>> file(String format, {required String by, required String month}) =>
      _data(_desk.post('costs/files', {'format': format, 'by': by, 'month': month}));

  Future<Map<String, dynamic>> lines(Map<String, String> narrowed, int page) =>
      _desk.read('costs/entries', {...narrowed, 'page': page});

  Future<Map<String, dynamic>> of(String what, int id) => _data(_desk.read('costs/of/$what/$id'));

  Future<Map<String, dynamic>> load() => _data(_desk.read('costs/load'));

  Future<Map<String, dynamic>> budgets() => _data(_desk.read('costs/budgets'));

  Future<Map<String, dynamic>> choices() => _data(_desk.read('costs/budgets/choices'));

  /// Asks for a budget, or sets it at once where whoever asks may do both.
  Future<void> ask(Map<String, dynamic> budget, {required bool now}) =>
      _desk.post(now ? 'costs/budgets/now' : 'costs/budgets', budget);

  /// A yes and a no are given to the budget that was read: its fingerprint goes with them.
  Future<void> answer(Map<String, dynamic> budget, {required bool yes, String? note}) => _desk.post(
    'costs/budgets/${budget['id']}/${yes ? 'approve' : 'refuse'}',
    {'digest': mapOf(budget['approval'])['digest'], 'note': ?note},
  );

  Future<void> withdraw(int budget) => _desk.post('costs/budgets/$budget/withdraw');

  Future<void> end(int budget) => _desk.post('costs/budgets/$budget/end');

  Future<void> bill(int line, {required String amount, required String receipt}) =>
      _desk.put('costs/entries/$line/bill', {'amount': amount, 'receipt': receipt});

  Future<void> divide(Map<String, dynamic> rule) => _desk.post('costs/division', rule);
}
