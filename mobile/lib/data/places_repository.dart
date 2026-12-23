/// A place on record as somebody who keeps the places changes it. What is read of one is asked of
/// `RulesRepository`.
library;

import '../core/api_client.dart';
import '../models/papers.dart';

class PlacesRepository {
  const PlacesRepository(this._api);

  final ApiClient _api;

  static const _places = '/legal/jurisdictions';

  Future<Json> correct(int id, Json body) => _api.patch('$_places/$id', body: body);
}
