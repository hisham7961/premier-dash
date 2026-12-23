/// What waits for the person signed in, everybody's work, and the work that comes round by itself.
library;

import '../core/api_client.dart';
import '../models/papers.dart';

class WorkRepository {
  const WorkRepository(this._api);

  final ApiClient _api;

  static const _recurring = '/legal/standing-tasks';

  Future<Json> inbox([Map<String, String> filters = const {}]) =>
      _api.get('/legal/inbox', query: filters);

  /// Who has each piece of work and by when, and what nobody has, a page at a time.
  Future<Json> everybodys([Map<String, String> filters = const {}, int page = 1]) => _api.get(
    '/legal/inbox/everybody',
    query: {...filters, 'per_page': '12', if (page > 1) 'page': '$page'},
  );

  /// How far along a piece of work is, said by whoever holds it.
  Future<void> say(int task, String state, {String? reason}) =>
      _api.post('/legal/inbox/tasks/$task/progress', body: {'state': state, 'reason': ?reason});

  /// That it is done, with what was done and the paper that shows it where they were given.
  Future<void> finish(int task, Json told) =>
      _api.post('/legal/inbox/tasks/$task/progress', body: {'state': 'done', ...told});

  /// The same said of anybody's work, by whoever runs the board.
  Future<void> finishOnTheBoard(int task, Json told) =>
      _api.patch('/legal/tasks/$task', body: {'state': 'done', ...told});

  Future<void> handOver(int task, int person) =>
      _api.post('/legal/tasks/$task/assignment', body: {'assigned_to': person});

  Future<Json> recurring([String? entity]) => _api.get(_recurring, query: {'entity': ?entity});

  /// Sets one up, or changes the one named, which takes the whole of it.
  Future<void> keep(Json body, {int? id}) =>
      id == null ? _api.post(_recurring, body: body) : _api.put('$_recurring/$id', body: body);

  Future<void> remove(int id) => _api.delete('$_recurring/$id');

  /// Whether the legal work of the platform is running: what is counted every hour, from which number
  /// somebody is told, and the work that gave up.
  Future<Json> health() => _api.get('/admin/legal-work');
}
