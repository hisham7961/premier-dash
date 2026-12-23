/// A place on record as somebody who keeps the places changes it, the authorities of all of them, and
/// the searches of the web for where the law of one is published. What is read of one place is asked of
/// `RulesRepository`.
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

  /// Enters an authority of a place. `found` names what a search brought up, where it is made of that.
  Future<void> addAuthority(int place, Json body) =>
      _api.post('$_places/$place/authorities', body: body);

  /// The newest [most] times the web was searched for where its law is published, and in `meta` what is
  /// missing to search it.
  Future<Json> searches(int place, {required int most}) =>
      _api.get('$_places/$place/source-searches', query: {'per_page': '$most'});

  Future<Json> search(int place, int search) => _api.get('$_places/$place/source-searches/$search');

  Future<Json> askForSources(int place, Json body) =>
      _api.post('$_places/$place/source-searches', body: body);

  /// Puts what a search brought up aside, or back.
  Future<void> decideOnFind(int place, int search, int find, Json body) =>
      _api.put('$_places/$place/source-searches/$search/finds/$find', body: body);
}
