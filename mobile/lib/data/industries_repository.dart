/// What a business does, which rules that brings, and what has been researched where.
library;

import '../core/api_client.dart';
import '../models/papers.dart';

class IndustriesRepository {
  const IndustriesRepository(this._api);

  final ApiClient _api;

  String _of(int entity) => '/legal/entities/$entity/activities';

  /// The activities, the countries and the requirements of one entity, and the list the activities
  /// are named from.
  Future<Json> scope(int entity) => _api.get(_of(entity));

  Future<Json> record(int entity, Json body) => _api.post(_of(entity), body: body);

  Future<Json> confirm(int entity, int fact, Json body) =>
      _api.post('${_of(entity)}/$fact/confirmation', body: body);

  Future<Json> end(int entity, int fact, Json body) =>
      _api.post('${_of(entity)}/$fact/end', body: body);

  /// Every country on record, a page at a time, with what is known about each activity in it.
  Future<Json> coverage(int page) =>
      _api.get('/legal/activity-coverage', query: {'page': page, 'per_page': 50});
}
