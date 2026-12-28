import '../../models/papers.dart' show Json, rowsOf;
import 'enterprise_desk.dart';

/// What a company says of its own prices. No price in any store is changed by it.
class PriceRulesRepository {
  const PriceRulesRepository(this._desk);

  final EnterpriseDesk _desk;

  /// The rules in `data`, and in `meta` what one can be about and whether the reader may propose.
  Future<Json> all() => _desk.read('price-rules');

  Future<List<Json>> articles(String words) async =>
      rowsOf((await _desk.read('price-rules/articles', {'search': words}))['data']);

  Future<void> propose(Json rule) => _desk.post('price-rules', rule);

  Future<void> end(Object id) => _desk.post('price-rules/$id/end');
}
