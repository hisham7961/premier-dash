/// The companies being entered, and beginning another.
///
/// Once a company has a record, everything about entering it is asked of that record
/// (`CompanyRepository`).
library;

import '../core/api_client.dart';
import '../models/json.dart' show mapOf;
import '../models/papers.dart' show Json, rowsOf;

class EnteringRepository {
  const EnteringRepository(this._api);

  final ApiClient _api;

  static const _path = '/legal/onboarding';

  Json _data(Json answer) => mapOf(answer['data']);

  /// What was begun and not finished, the Odoo companies that have no record yet, and in `meta` the
  /// ways a company can come in.
  Future<Json> begun() => _api.get(_path);

  /// The companies in Odoo that nobody has made a record of.
  Future<List<Json>> unclaimed() async => rowsOf(_data(await begun())['companies']);

  /// Who a company of this name might already be: a record here, or a company in Odoo without one.
  Future<List<Json>> alike(Map<String, String> called) async =>
      rowsOf(_data(await _api.get('/legal/entities/duplicates', query: called))['candidates']);

  Future<Json> begin(Json said) async => _data(await _api.post(_path, body: said));
}
