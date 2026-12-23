/// The places on record as somebody who keeps them changes them, their authorities, the days nobody works
/// there, and the searches of the web for where the law of one is published. What is read of one place is asked of
/// `RulesRepository`.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';

class PlacesRepository {
  const PlacesRepository(this._api);

  final ApiClient _api;

  static const _places = '/legal/jurisdictions';

  /// Every authority on record, each with the place it belongs to.
  Future<List<Json>> authorities() async => rowsOf((await _api.get('/legal/authorities'))['data']);

  /// Puts a place on the list. Nothing is written about its law by that.
  Future<void> add(Json body) => _api.post(_places, body: body);

  /// Adds the places the platform suggests, and answers how many there were.
  Future<int> addFirst() async =>
      (mapOf((await _api.post('$_places/first-places'))['data'])['places'] as num?)?.toInt() ?? 0;

  /// One that something refers to is kept, and the refusal says so.
  Future<void> remove(int id) => _api.delete('$_places/$id');

  Future<Json> correct(int id, Json body) => _api.patch('$_places/$id', body: body);

  /// Enters an authority of a place. `found` names what a search brought up, where it is made of that.
  Future<void> addAuthority(int place, Json body) =>
      _api.post('$_places/$place/authorities', body: body);

  Future<void> correctAuthority(int place, int authority, Json body) =>
      _api.patch('$_places/$place/authorities/$authority', body: body);

  Future<void> removeAuthority(int place, int authority) =>
      _api.delete('$_places/$place/authorities/$authority');

  /// The weekend of a place, and the holidays of one [year] with whether that list is the whole one.
  Future<Json> holidays(int place, int year) async =>
      mapOf((await _api.get('$_places/$place/holidays', query: {'year': '$year'}))['data']);

  /// The list replaces the one on record for the year.
  Future<void> recordHolidays(int place, int year, Json body) =>
      _api.put('$_places/$place/holidays/$year', body: body);

  Future<void> recordWeekend(int place, Json body) =>
      _api.put('$_places/$place/weekend', body: body);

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
