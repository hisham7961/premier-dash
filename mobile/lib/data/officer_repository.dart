/// What the legal officer does for one entity by itself, and what a person does outside for it once
/// that has been approved.
library;

import '../core/api_client.dart';
import '../models/papers.dart';

class OfficerRepository {
  const OfficerRepository(this._api, this.entity);

  final ApiClient _api;
  final int entity;

  String get _officer => '/legal/entities/$entity/officer';
  String get _outside => '/legal/entities/$entity/outward';

  /// Whether it works for this entity, what its last run came to, and all it could be let do.
  Future<Json> standing() => _api.get(_officer);

  /// Lets it work, or changes what it may do. It works on the authority of whoever says so.
  Future<void> allow(Json body) => _api.put('$_officer/leave', body: body);

  Future<void> stop() => _api.delete('$_officer/leave');

  /// Once, without waiting for its hour.
  Future<void> workNow() => _api.post('$_officer/runs');

  /// Each time it worked, the latest first.
  Future<Json> runs({int page = 1}) =>
      _api.get('$_officer/runs', query: {'page': '$page', 'per_page': '10'});

  /// What it put forward: `proposed`, `accepted`, `declined` or `lapsed`.
  Future<Json> suggestions(String state) =>
      _api.get('$_officer/suggestions', query: {'state': state, 'per_page': '50'});

  Future<void> accept(int suggestion, Json body) =>
      _api.post('/legal/officer/suggestions/$suggestion/accept', body: body);

  Future<void> decline(int suggestion, String why) =>
      _api.post('/legal/officer/suggestions/$suggestion/decline', body: {'note': why});

  // ─── Outside ───

  /// What was asked for and approved, what was done and the paper that shows it, and what was tried
  /// from here.
  Future<Json> outside() => _api.get(_outside);

  /// The records of one kind an act can be about, by a part of their name.
  Future<List<Json>> records(String kind, String words) async =>
      rowsOf((await _api.get('$_outside/records', query: {'kind': kind, 'q': words}))['data']);

  Future<void> ask(Json body) => _api.post('$_outside/approvals', body: body);

  /// Hands over exactly what was approved, once.
  Future<void> attempt(String operation, int approval) =>
      _api.post('$_outside/attempts', body: {'operation': operation, 'approval_id': approval});

  /// That a person did it, with the paper that shows it.
  Future<void> record(int approval, Json body) =>
      _api.post('$_outside/outcomes', body: {...body, 'approval_id': approval});
}

/// One run, by its number alone, which is all a link from a record names.
Future<Json> officerRun(ApiClient api, int id) => api.get('/legal/officer/runs/$id');
