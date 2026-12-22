/// What a legal entity owes, how each duty stands and what that rests on.
///
/// An act on a duty can move its status, its evidence and its history at once, so a page reads the
/// duty again after one.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';

class DutiesRepository {
  const DutiesRepository(this._api);

  final ApiClient _api;

  String _of(int duty) => '/legal/obligations/$duty';

  /// Every entity in reach, a line each.
  Future<Json> entities() => _api.get('/legal/status');

  Future<Json> report(int entity, [Map<String, String> filters = const {}]) =>
      _api.get('/legal/status/$entity', query: filters);

  Future<Json> duty(int id) => _api.get(_of(id));

  Future<List<Json>> history(int id) async =>
      rowsOf((await _api.get('${_of(id)}/evaluations'))['data']);

  /// One old answer, worked out again from what was kept with it.
  Future<Json> again(int id, int evaluation) async =>
      mapOf((await _api.get('${_of(id)}/evaluations/$evaluation/replay'))['data']);

  Future<List<Json>> people(int id) async => rowsOf((await _api.get('${_of(id)}/people'))['data']);

  /// [act] is the last part of the address: `evidence`, `evidence/4/accept`, `overrides`, `assign`.
  Future<bool> act(int id, String act, Json body) async {
    await _api.post('${_of(id)}/$act', body: body);

    return true;
  }
}
