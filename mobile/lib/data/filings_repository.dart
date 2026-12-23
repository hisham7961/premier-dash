/// What a legal entity files with its authorities, what the tax on its profit adds back or leaves
/// out, and the reports people here put together for an authority that asks for its own layout.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';
import 'every_company.dart';

class FilingsRepository {
  const FilingsRepository(this._api);

  final ApiClient _api;

  static const _filings = '/legal/filings';

  Future<Json> _data(Future<Json> answer) async => mapOf((await answer)['data']);

  /// Says only that it was done, so that the page behind it reads the filing again.
  Future<bool> _done(Future<Json> answer) async {
    await answer;

    return true;
  }

  // ─── The register ───

  /// One page of an entity's filings, and what is said about all of them. Of every company the reader
  /// may open where [entity] is null, with what is said about each apart.
  Future<Json> list(int? entity, Json query) => _api.get(
    _filings,
    query: {...query, if (entity == null) ...everyCompany else 'legal_entity_id': entity},
  );

  /// What the entity owes and has not opened a filing for, with who takes each and on which forms.
  Future<Json> options(int entity) => _data(_api.get('/legal/entities/$entity/filing-options'));

  /// Answers with the filing it opened.
  Future<Json> open(Json body) => _data(_api.post(_filings, body: body));

  Future<Json> one(int id) => _data(_api.get('$_filings/$id'));

  /// Opens another version of a filing the authority has. Answers with the new one.
  Future<Json> amend(int id, String reason) =>
      _data(_api.post('$_filings/$id/amendments', body: {'reason': reason}));

  // ─── What it says ───

  Future<bool> chooseForm(int id, int? form) =>
      _done(_api.patch('$_filings/$id', body: {'form_definition_id': form}));

  Future<bool> answer(int id, Json answers) =>
      _done(_api.put('$_filings/$id/answers', body: {'answers': answers}));

  // ─── Its documents ───

  Future<bool> makeDocument(int id, Json body) =>
      _done(_api.post('$_filings/$id/documents', body: body));

  String documentFile(int document) => '$_filings/documents/$document/download';

  Future<List<Json>> taxonomies(int authority) async =>
      rowsOf((await _api.get('/legal/taxonomies', query: {'authority_id': authority}))['data']);

  // ─── Its signatures: `review`, `approval` ───

  Future<bool> ask(int id, String stage) =>
      _done(_api.post('$_filings/$id/$stage', body: const {}));

  Future<bool> decide(int id, String stage, Json body) =>
      _done(_api.post('$_filings/$id/$stage/decision', body: body));

  // ─── The authority ───

  Future<bool> handIn(int id, Json body) =>
      _done(_api.post('$_filings/$id/submissions', body: body));

  Future<bool> addReceipt(int submission, int paper) => _done(
    _api.put('$_filings/submissions/$submission/receipt', body: {'receipt_document_id': paper}),
  );

  Future<bool> recordOutcome(int submission, Json body) =>
      _done(_api.put('$_filings/submissions/$submission/outcome', body: body));

  /// Asks the authority's own system what became of one that was sent to it from here. Whatever it
  /// answers is written on the filing, also where this is refused because it was no decision.
  Future<bool> askAbout(int submission) =>
      _done(_api.post('$_filings/submissions/$submission/check', body: const {}));

  /// Whether the platform could hand it over itself, and everything that is missing for that.
  Future<Json> sending(int id) => _data(_api.get('$_filings/$id/submission'));

  Future<bool> askToSend(int id) =>
      _done(_api.post('$_filings/$id/external-approval', body: const {}));

  Future<bool> send(int id) => _done(_api.post('$_filings/$id/submit', body: const {}));

  // ─── What the tax on profit adds back or leaves out ───

  Future<Json> adjustments(int entity, Json query) =>
      _data(_api.get('/legal/entities/$entity/tax-adjustments', query: query));

  Future<bool> recordAdjustment(int entity, Json body) =>
      _done(_api.post('/legal/entities/$entity/tax-adjustments', body: body));

  Future<bool> takeOutAdjustment(int id, String reason) =>
      _done(_api.delete('/legal/tax-adjustments/$id', body: {'reason': reason}));

  /// What was earned, sold, paid or owned in one of the places that tax the profit.
  Future<bool> recordOfAPlace(int entity, Json body) =>
      _done(_api.post('/legal/entities/$entity/tax-place-figures', body: body));

  Future<bool> takeOutOfAPlace(int id, String reason) =>
      _done(_api.delete('/legal/tax-place-figures/$id', body: {'reason': reason}));

  // ─── Reports put together here ───

  static const _reports = '/legal/custom-reports';

  Future<List<Json>> reports() async => rowsOf((await _api.get(_reports))['data']);

  /// Its rows as they are now, and what the report is.
  Future<Json> runReport(int id) => _api.get('$_reports/$id/run');

  Future<Json> makeReport(Json body) => _data(_api.post(_reports, body: body));

  Future<Json> changeReport(int id, Json body) => _data(_api.put('$_reports/$id', body: body));

  Future<bool> discardReport(int id) => _done(_api.delete('$_reports/$id'));

  /// The file of a report, in the format it was saved with.
  Future<Json> exportReport(int id) => _data(_api.post('$_reports/$id/export', body: const {}));

  /// The figures a report can be made of, and what each can be split by.
  Future<List<Json>> figures() async => rowsOf((await _api.get('/analytics/metrics'))['data']);

  Future<Json> groupings() => _api.get('/analytics/dimensions');
}
