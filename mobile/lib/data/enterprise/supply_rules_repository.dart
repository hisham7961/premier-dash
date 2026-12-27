import '../../models/papers.dart' show Json, rowsOf;
import 'enterprise_desk.dart';

/// What a company says of its supply, and what a difference between a count and the books was.
class SupplyRulesRepository {
  const SupplyRulesRepository(this._desk);

  final EnterpriseDesk _desk;

  /// The rules in `data`, and in `meta` what one can be about and whether the reader may say one.
  Future<Json> all() => _desk.read('supply-rules');

  /// Consignments by a part of their number, each with its articles.
  Future<List<Json>> consignments(String words) async =>
      rowsOf((await _desk.read('supply-rules/consignments', {'search': words}))['data']);

  Future<void> say(Json rule) => _desk.post('supply-rules', rule);

  Future<void> end(Object id) => _desk.post('supply-rules/$id/end');

  Future<Json> differences() => _desk.read('stock-differences');

  Future<void> look(Json look) => _desk.post('stock-differences/looks', look);
}
