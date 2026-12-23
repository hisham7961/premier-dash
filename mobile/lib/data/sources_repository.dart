/// Where the law is published, what was read there, and what is done about each text that changed.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';
import 'file_source.dart';

class SourcesRepository {
  const SourcesRepository(this._api);

  final ApiClient _api;

  static const _sources = '/legal/sources';
  static const _changes = '/legal/changes';

  // ─── Sources ───

  Future<Json> sources([Map<String, String> view = const {}]) => _api.get(_sources, query: view);

  /// For each country and place: what is on record about it, and who signed for that.
  Future<Json> places([Map<String, String> view = const {}]) =>
      _api.get('$_sources/coverage', query: view);

  /// Texts somebody has to bring, because their source could not be read.
  Future<Json> askedFor([Map<String, String> view = const {}]) =>
      _api.get('$_sources/requests', query: view);

  /// Texts behind rules in force that nobody has compared with the original, each with those rules.
  Future<Json> uncompared([Map<String, String> view = const {}]) =>
      _api.get('$_sources/uncompared', query: view);

  Future<Json> source(int id) => _api.get('$_sources/$id');

  Future<Json> looks(int id) => _api.get('$_sources/$id/checks');

  Future<Json> copies(int id) => _api.get('$_sources/$id/texts');

  /// One copy with its words.
  Future<Json> copy(int id, int text) async =>
      mapOf((await _api.get('$_sources/$id/texts/$text'))['data']);

  Future<void> add(Json body) => _api.post(_sources, body: body);

  /// What has to be said about a correction, where something else follows from it.
  Future<String?> correct(int id, Json body) async =>
      mapOf((await _api.patch('$_sources/$id', body: body))['meta'])['note'] as String?;

  Future<void> review(int id, Json body) => _api.post('$_sources/$id/review', body: body);

  Future<void> nameReader(int id, int? person) =>
      _api.put('$_sources/$id/reader', body: {'user_id': person});

  Future<void> allowReading(int id, {required bool allowed}) =>
      _api.put('$_sources/$id/fetch-permission', body: {'fetch_allowed': allowed});

  /// Asks for it to be read now and not at its hour.
  Future<void> readNow(int id) => _api.post('$_sources/$id/readings');

  /// Brings a text, as a file or as its words. The answer names the change it opened, if it differs
  /// from the text on record.
  Future<Json> bring(int id, {ChosenFile? file, String? words}) async {
    final path = '$_sources/$id/texts';
    if (file == null) return mapOf((await _api.post(path, body: {'text': words}))['data']);

    final answer = await _api.upload(path, field: 'file', filePath: file.path, filename: file.name);
    await file.forget();

    return mapOf(answer['data']);
  }

  Future<void> recordText(int id, Json body) => _api.post('$_sources/$id/versions', body: body);

  /// [act] is accept, reject or withdraw.
  Future<void> decideText(int id, int version, String act, Json body) =>
      _api.post('$_sources/$id/versions/$version/$act', body: body);

  /// How a text came out beside the original.
  Future<void> compare(int id, int version, Json body) =>
      _api.post('$_sources/$id/versions/$version/comparisons', body: body);

  Future<void> askToSign(int place, Json body) =>
      _api.post('$_sources/coverage/$place/certification', body: body);

  Future<void> sign(int place, Json body) =>
      _api.post('$_sources/coverage/$place/certify', body: body);

  // ─── Changed texts ───

  /// [module] is an area of compliance: the changes in the texts that its own rules quote.
  Future<Json> changes({
    required String state,
    int? source,
    String? module,
    Map<String, String> view = const {},
  }) => _api.get(
    _changes,
    query: {...view, 'state': state, 'source_id': ?source?.toString(), 'module': ?module},
  );

  /// Announced, and not in force yet.
  Future<Json> toCome([Map<String, String> view = const {}]) =>
      _api.get('$_changes/forthcoming', query: view);

  Future<Json> change(int id) => _api.get('$_changes/$id');

  /// Whom a change concerns, and for one [entity] what a new rate would come to on its own sales.
  Future<Json> impact(int id, {int? entity}) async => mapOf(
    (await _api.get('$_changes/$id/impact', query: {'entity': ?entity?.toString()}))['data'],
  );

  Future<void> read(int id, Json body) => _api.patch('$_changes/$id', body: body);

  /// Records the new text as a version of its source.
  Future<void> recordChanged(int id, Json body) => _api.post('$_changes/$id/version', body: body);

  Future<void> ask(int id, Json body) => _api.post('$_changes/$id/decision', body: body);

  /// [act] is accept or refuse.
  Future<void> decide(int id, String act, Json body) => _api.post('$_changes/$id/$act', body: body);

  Future<void> propose(int id, Json body) => _api.post('$_changes/$id/recommendations', body: body);

  /// [act] is accept or reject.
  Future<void> decideStep(int id, int step, String act, Json body) =>
      _api.post('$_changes/$id/recommendations/$step/$act', body: body);

  /// Approved rules that answer one question differently.
  Future<Json> disagreeing([Map<String, String> view = const {}]) =>
      _api.get('/legal/rules/conflicts', query: view);

  /// What was settled under a rule that has changed since.
  Future<Json> settledEarlier([Map<String, String> view = const {}]) =>
      _api.get('/legal/restatements', query: {...view, 'state': 'open'});

  Future<void> answerSettled(int id, Json body) =>
      _api.post('/legal/restatements/$id/answer', body: body);
}
