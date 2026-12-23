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

  /// The exchange rates an authority of the place publishes, newest list first, a page at a time.
  Future<Json> rates(int place, {int page = 1}) =>
      _api.get('$_places/$place/exchange-rates', query: {if (page > 1) 'page': '$page'});

  Future<Json> recordRates(int place, Json body) =>
      _api.post('$_places/$place/exchange-rates', body: body);

  Future<Json> correctRates(int place, int list, Json body) =>
      _api.put('$_places/$place/exchange-rates/$list', body: body);

  /// `approve`, `refuse` or `withdraw`.
  Future<Json> decideRates(int place, int list, String act, Json body) =>
      _api.post('$_places/$place/exchange-rates/$list/$act', body: body);
}
