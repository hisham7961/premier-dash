/// Countries and places, the rules written for them, and how a rule answers what it is asked.
///
/// This app reads them. They are written, approved and published at a computer. A model can be asked
/// for drafts from here, because what it writes waits for that.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';

class RulesRepository {
  const RulesRepository(this._api);

  final ApiClient _api;

  static const _places = '/legal/jurisdictions';
  static const _packs = '/legal/packs';

  /// Every country and place, and how much of its law is held here.
  Future<Json> places() => _api.get('$_places/coverage');

  Future<Json> place(int id) => _api.get('$_places/$id');

  /// One place's law, subject by subject, on the day in [view].
  Future<Json> lawOf(int id, Map<String, String> view) =>
      _api.get('$_places/$id/coverage', query: view);

  /// The times a model was asked to draft its rules, and in `meta` whether and over what it can be.
  Future<Json> drafting(int place) => _api.get('$_places/$place/rule-research');

  Future<Json> draftsOf(int place, int run) => _api.get('$_places/$place/rule-research/$run');

  /// Over every accepted text of the place where [texts] names none.
  Future<Json> askForDrafts(int place, String subject, List<int> texts) => _api.post(
    '$_places/$place/rule-research',
    body: {'topic': subject, if (texts.isNotEmpty) 'source_version_ids': texts},
  );

  /// The rules that govern a place on [day], or today.
  Future<Json> inForce(int place, {String? day}) =>
      _api.get('/legal/rules/in-force', query: {'jurisdiction_id': '$place', 'on': ?day});

  /// The forms a company may take in a place on [day], or today, and what the rules ask of each.
  Future<Json> forms(int place, {String? day}) =>
      _api.get('$_places/$place/forms-of-company', query: {'on': ?day});

  /// Versions somebody is preparing, and what each waits for.
  Future<Json> inHand(Map<String, String> view) => _api.get('$_packs/in-hand', query: view);

  /// The subjects somebody has begun on.
  Future<Json> subjects(Map<String, String> view) =>
      _api.get(_packs, query: {...view, 'begun': '1'});

  Future<Json> subject(int id) => _api.get('$_packs/$id');

  Future<Json> version(int subject, int version) => _api.get('$_packs/$subject/versions/$version');

  /// What a version would change for these legal entities, each on its own.
  Future<Json> effect(int subject, int version, Iterable<int> entities) => _api.get(
    '$_packs/$subject/versions/$version/impact',
    query: {'entities': entities.join(',')},
  );

  /// Pairs of rules somebody thinks are one duty.
  Future<Json> pairs(int subject) => _api.get('$_packs/$subject/merge-reviews');

  Future<Json> rule(int version) => _api.get('/legal/rule-versions/$version');

  /// Puts a rule to made-up facts. Nothing is read from a company and nothing is kept.
  Future<Json> tryIt(Json sheet, Json evidence) async {
    int id(String part) => idOf(mapOf(sheet[part])['id']);

    return mapOf(
      (await _api.post(
        '$_packs/${id('pack')}/rules/${id('rule')}/versions/${id('version')}/simulate',
        body: {'evidence': evidence},
      ))['data'],
    );
  }
}
