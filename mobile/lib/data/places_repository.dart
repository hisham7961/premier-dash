/// A place on record as somebody who keeps the places changes it, and the authorities of all of
/// them. What is read of one place is asked of `RulesRepository`.
library;

import '../core/api_client.dart';
import '../models/papers.dart';

class PlacesRepository {
  const PlacesRepository(this._api);

  final ApiClient _api;

  static const _places = '/legal/jurisdictions';

  /// Every authority on record, each with the place it belongs to.
  Future<List<Json>> authorities() async => rowsOf((await _api.get('/legal/authorities'))['data']);

  Future<Json> correct(int id, Json body) => _api.patch('$_places/$id', body: body);
}
