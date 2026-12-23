/// What the legal assistant has for one legal entity beside the conversation itself: the reviews the
/// executives made of it, and its history in one line of days.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';

class WorkspaceRepository {
  const WorkspaceRepository(this._api, this.entity);

  final ApiClient _api;
  final int entity;

  String get _of => '/legal/entities/$entity';

  /// The latest first. `meta` says how far ahead one may look and whether it may have words.
  Future<Json> reviews({int page = 1}) =>
      _api.get('$_of/executive-reviews', query: {'page': '$page', 'per_page': '20'});

  Future<Json> review(int id) async =>
      mapOf((await _api.get('$_of/executive-reviews/$id'))['data']);

  /// Asks for one. It is made behind the scenes, so what is answered is one that has begun.
  Future<Json> askForReview(Json body) async =>
      mapOf((await _api.post('$_of/executive-reviews', body: body))['data']);

  /// What was asked, written, decided, filed and put on file, read from the records that hold it.
  Future<Json> history({
    List<String> kinds = const [],
    String? from,
    String? to,
    int page = 1,
    int perPage = 50,
  }) => _api.get(
    '$_of/memory',
    query: {'kinds': kinds, 'from': ?from, 'to': ?to, 'page': '$page', 'per_page': '$perPage'},
  );
}
