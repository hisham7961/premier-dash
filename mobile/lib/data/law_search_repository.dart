/// The law as it is looked for without anybody entering an address: the pages that were found, the walks
/// through the public bodies of a place, what may be read in a day, and what one company wants looked for.
///
/// What is found here is evidence that something is published there. It is no law, and nothing rests on it
/// until a person has taken it up and accepted it.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';

class LawSearchRepository {
  const LawSearchRepository(this._api);

  final ApiClient _api;

  static const _found = '/legal/observed-sources';
  static const _rules = '/legal/law-research';

  static String _walks(int place) => '/legal/jurisdictions/$place/discoveries';
  static String _company(int entity) => '/legal/entities/$entity/law-research';

  /// One page of what was found: `state` says what became of them, and `view` narrows them to a place.
  Future<Json> found({
    required String state,
    Map<String, String> view = const {},
    String? topic,
    int page = 1,
  }) => _api.get(_found, query: {...view, 'state': state, 'topic': ?topic, 'page': '$page'});

  /// One of them with its words, and in `meta` whether the reader may decide on it and as what.
  Future<Json> seen(int source) => _api.get('$_found/$source');

  /// Makes a proposed source of it, sets it aside, or puts it back: `take-up`, `set-aside`, `put-back`.
  Future<void> decide(int source, String act, [Json body = const {}]) =>
      _api.post('$_found/$source/$act', body: body);

  /// The newest [most] walks through the public bodies of a place, and in `meta` the sites they are read from.
  Future<Json> walks(int place, {required int most}) =>
      _api.get(_walks(place), query: {'per_page': '$most'});

  Future<Json> walk(int place, int id) async =>
      mapOf((await _api.get('${_walks(place)}/$id'))['data']);

  Future<void> askForWalk(int place, Json body) => _api.post(_walks(place), body: body);

  /// Each draft of a run beside the approved rule it would replace.
  Future<List<Json>> beside(int place, int run) async =>
      rowsOf((await _api.get('/legal/jurisdictions/$place/rule-research/$run/comparison'))['data']);

  /// Whether the law is looked for without being asked, the limits, and what today took of them.
  Future<Json> rules() => _api.get(_rules);

  Future<void> setRules(Json body) => _api.put(_rules, body: body);

  Future<void> nameSite(Json body) => _api.post('$_rules/sites', body: body);

  Future<void> removeSite(int id) => _api.delete('$_rules/sites/$id');

  /// What one company wants looked for on its account, and a page of what was asked for on it.
  Future<Json> ofCompany(int entity, {int page = 1}) =>
      _api.get(_company(entity), query: {'page': '$page'});

  Future<void> prefer(int entity, Json body) => _api.put(_company(entity), body: body);

  Future<void> askForCompany(int entity, Json body) =>
      _api.post('${_company(entity)}/walks', body: body);
}
