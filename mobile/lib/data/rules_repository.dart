/// Countries and places, the rules written for them, and how a rule answers what it is asked.
///
/// What is written here is a draft that applies to nobody. It is put in force only on an approval, which
/// the server asks for by its number, and an approval is given on the page of approvals.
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

  /// Held against the version in [against], or against the one in force.
  Future<Json> version(int subject, int version, {int? against}) => _api.get(
    '$_packs/$subject/versions/$version',
    query: {if (against != null) 'with': '$against'},
  );

  /// What a version would change for these legal entities, each on its own.
  Future<Json> effect(int subject, int version, Iterable<int> entities) => _api.get(
    '$_packs/$subject/versions/$version/impact',
    query: {'entities': entities.join(',')},
  );

  // ─── A version of a place's law ───

  Json _made(Json answer) => mapOf(answer['data']);

  /// Begins on a subject of a place: an empty pack under its name. Answers with its number.
  Future<int> begin(Json body) async => idOf(_made(await _api.post(_packs, body: body))['id']);

  /// A new version, empty, or with the rules of version [from] and their cases.
  Future<int> addVersion(int subject, Json body, {int? from}) async => idOf(
    _made(
      await _api.post('$_packs/$subject/versions${from == null ? '' : '/$from/next'}', body: body),
    )['id'],
  );

  Future<void> correctVersion(int subject, int version, Json body) =>
      _api.patch('$_packs/$subject/versions/$version', body: body);

  /// One step of a version: `dry-run`, `status`, `publication`, `publish` or `withdraw`.
  Future<void> act(int subject, int version, String step, [Json body = const {}]) =>
      _api.post('$_packs/$subject/versions/$version/$step', body: body);

  /// The version as it was hashed, so that what is saved can be read in elsewhere.
  Future<Object?> file(int subject, int version) async =>
      (await _api.get('$_packs/$subject/versions/$version/file'))['data'];

  /// What a file holds, with nothing kept of it.
  Future<Json> readFile(Json body) => _api.post('$_packs/import/preview', body: body);

  Future<Json> bringIn(Json body) async => _made(await _api.post('$_packs/import', body: body));

  // ─── Two rules that are one ───

  Future<void> raisePair(int subject, Json body) =>
      _api.post('$_packs/$subject/merge-reviews', body: body);

  /// `decision`, `approve`, `reject` or `withdraw`.
  Future<void> decidePair(int subject, int pair, String act, [Json body = const {}]) =>
      _api.post('$_packs/$subject/merge-reviews/$pair/$act', body: body);

  /// Pairs of rules somebody thinks are one duty.
  Future<Json> pairs(int subject) => _api.get('$_packs/$subject/merge-reviews');

  Future<Json> rule(int version) => _api.get('/legal/rule-versions/$version');

  /// Everything a rule can be made of. It has no other parts than these.
  Future<Json> grammar() async => _made(await _api.get('/legal/rule-grammar'));

  Future<int> addRule(int subject, Json body) async =>
      idOf(_made(await _api.post('$_packs/$subject/rules', body: body))['id']);

  Future<void> correctRule(int subject, int rule, Json body) =>
      _api.patch('$_packs/$subject/rules/$rule', body: body);

  /// Writes a version of a rule, or the draft in [version] anew. Answers with its number.
  Future<int> writeRule(int subject, int rule, Json body, {int? version}) async {
    final versions = '$_packs/$subject/rules/$rule/versions';
    if (version == null) return idOf(_made(await _api.post(versions, body: body))['id']);
    await _api.put('$versions/$version', body: body);

    return version;
  }

  static String _of(Json sheet) {
    int id(String part) => idOf(mapOf(sheet[part])['id']);

    return '$_packs/${id('pack')}/rules/${id('rule')}/versions/${id('version')}';
  }

  /// One step of the rule in [sheet]: `status`, `responsibility`, `citations`, `activation` or
  /// `activate`.
  Future<void> actOnRule(Json sheet, String step, [Json body = const {}]) =>
      _api.post('${_of(sheet)}/$step', body: body);

  Future<void> uncite(Json sheet, int text) => _api.delete('${_of(sheet)}/citations/$text');

  /// Puts a rule to made-up facts. Nothing is read from a company and nothing is kept.
  Future<Json> tryIt(Json sheet, Json evidence) async =>
      _made(await _api.post('${_of(sheet)}/simulate', body: {'evidence': evidence}));
}
