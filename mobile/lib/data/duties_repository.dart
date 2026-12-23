/// What a legal entity owes, how each duty stands and what that rests on.
///
/// An act on a duty can move its status, its evidence and its history at once, so a page reads the
/// duty again after one.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';
import 'every_company.dart';

class DutiesRepository {
  const DutiesRepository(this._api);

  final ApiClient _api;

  String _of(int duty) => '/legal/obligations/$duty';

  /// Every entity in reach, a line each, counted over what [view] leaves.
  Future<Json> entities([Json view = const {}]) => _api.get('/legal/status', query: view);

  /// The duties of every company the reader may open, a page at a time, and what was counted for each.
  Future<Json> ofEvery([Json filters = const {}]) =>
      _api.get('/legal/status/duties', query: {...filters, ...everyCompany});

  Future<Json> report(int entity, [Json filters = const {}]) =>
      _api.get('/legal/status/$entity', query: filters);

  /// How many duties the approved rules put on every company in view, by place and by company.
  Future<Json> whatApplies([Map<String, String> view = const {}]) =>
      _api.get('/legal/discovery', query: view);

  /// What each thing the companies in view do brings them in each place, and what no approved rule
  /// speaks about.
  Future<Json> byActivity([Map<String, String> view = const {}]) =>
      _api.get('/legal/obligations/matrix', query: view);

  /// One company's duties, each with its answer and the rule and the readings behind it.
  Future<Json> whatAppliesTo(int entity, Map<String, String> filters, {int page = 1}) =>
      _api.get('/legal/discovery/$entity', query: {...filters, 'page': '$page'});

  /// The duties a person can add to this company, and the periods of each that are on record.
  Future<Json> toAdd(int entity) async =>
      mapOf((await _api.get('/legal/entities/$entity/obligations/choices'))['data']);

  /// Answers with the duty that was added. One on record already is refused, and says which it is.
  Future<Json> add(int entity, Json body) async =>
      mapOf((await _api.post('/legal/entities/$entity/obligations', body: body))['data']);

  Future<Json> duty(int id) => _api.get(_of(id));

  /// What was paid and billed in the books of its companies, to name one as evidence. `meta.left_out`
  /// says what the reader lacks where some of it is withheld.
  Future<Json> transactions(int id, String words) =>
      _api.get('${_of(id)}/transactions', query: {'q': words});

  Future<List<Json>> history(int id) async =>
      rowsOf((await _api.get('${_of(id)}/evaluations'))['data']);

  /// One old answer, worked out again from what was kept with it.
  Future<Json> again(int id, int evaluation) async =>
      mapOf((await _api.get('${_of(id)}/evaluations/$evaluation/replay'))['data']);

  /// [act] is the last part of the address: `evidence`, `evidence/4/accept`, `overrides`, `assign`.
  Future<bool> act(int id, String act, Json body) async {
    await _api.post('${_of(id)}/$act', body: body);

    return true;
  }
}
