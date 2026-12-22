/// What waits for the person signed in, and the work that comes round by itself.
library;

import '../core/api_client.dart';
import '../models/papers.dart';

class WorkRepository {
  const WorkRepository(this._api);

  final ApiClient _api;

  static const _recurring = '/legal/standing-tasks';

  Future<Json> inbox([Map<String, String> filters = const {}]) =>
      _api.get('/legal/inbox', query: filters);

  /// How far along a piece of work is, said by whoever holds it.
  Future<void> say(int task, String state, {String? reason}) =>
      _api.post('/legal/inbox/tasks/$task/progress', body: {'state': state, 'reason': ?reason});

  Future<Json> recurring([String? entity]) => _api.get(_recurring, query: {'entity': ?entity});

  /// Those who may open an entity's records, and so can be given its work.
  Future<List<Json>> people(int entity) async =>
      rowsOf((await _api.get('$_recurring/people', query: {'entity': '$entity'}))['data']);

  /// Sets one up, or changes the one named, which takes the whole of it.
  Future<void> keep(Json body, {int? id}) =>
      id == null ? _api.post(_recurring, body: body) : _api.put('$_recurring/$id', body: body);

  Future<void> remove(int id) => _api.delete('$_recurring/$id');

  /// Whether the legal work of the platform is running: what is counted every hour, from which number
  /// somebody is told, and the work that gave up.
  Future<Json> health() => _api.get('/admin/legal-work');
}
