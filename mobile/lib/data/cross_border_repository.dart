/// Business across borders, as one legal entity has it on record: what crossed one, who is abroad
/// for it, who it is related to, what was agreed between them, and what a treaty changes.
///
/// Nothing here writes to the books: each answer says what a person recorded, what the books hold,
/// and what an approved rule made of the two.
library;

import '../core/api_client.dart';
import '../models/papers.dart';
import 'every_company.dart';

class CrossBorderRepository {
  const CrossBorderRepository(this._api, this.entity);

  final ApiClient _api;

  /// Null for every company the reader may open, over which only what was agreed is read.
  final int? entity;

  String _of(String what) => '/legal/entities/$entity/$what';

  Future<Json> _get(String what, [Json query = const {}]) => _api.get(_of(what), query: query);
  Future<Json> _post(String what, [Json body = const {}]) => _api.post(_of(what), body: body);

  // ─── What crossed a border ───

  Future<Json> crossings(Json query) => _get('crossings', query);

  /// [about] is `documents` or `classes`.
  Future<Json> crossing(String about, int id) => _get('crossings/$about/$id');
  Future<Json> describe(int document, Json body) =>
      _post('crossings/documents/$document/description', body);
  Future<Json> ask(String about, int id) => _post('crossings/$about/$id/determination');
  Future<Json> recordClass(Json body) => _post('crossings/classes', body);
  Future<Json> confirmRecord(int id, Json body) =>
      _post('crossings/records/$id/confirmation', body);
  Future<Json> endRecord(int id, Json body) => _post('crossings/records/$id/end', body);

  Future<Json> classifications(Json query) => _get('crossings/classifications', query);
  Future<Json> classify(Json body) => _post('crossings/classifications', body);
  Future<Json> confirmClassification(int id, Json body) =>
      _post('crossings/classifications/$id/confirmation', body);

  // ─── Whom it dealt with, country by country ───

  Future<Json> dealings(Json query) => _get('dealings', query);
  Future<Json> dealingRecords(Json query) => _get('dealings/records', query);
  Future<Json> traded(Json query) => _get('dealings/traded', query);

  // ─── Who is there ───

  Future<Json> presences([Map<String, String> view = const {}]) => _get('presences', view);
  Future<Json> recordPresence(Json body) => _post('presences', body);
  Future<Json> confirmPresence(int id, Json body) => _post('presences/$id/confirmation', body);
  Future<Json> endPresence(int id, Json body) => _post('presences/$id/end', body);
  Future<Json> askPresence(int country) =>
      _post('presences/determination', {'jurisdiction_id': country});

  /// [step] is `conclusion-request`, which asks a second person, or `conclusion`, which records the
  /// very words they approved.
  Future<Json> conclude(int answer, String step, Json body) =>
      _post('presences/answers/$answer/$step', body);

  // ─── Related parties, and the ledger each side keeps ───

  Future<Json> parties([Json span = const {}]) => _get('related-parties', span);
  Future<List<Json>> counterparties(String words) async =>
      rowsOf((await _get('related-parties/counterparties', {'search': words}))['data']);
  Future<Json> transactions(Json query) => _get('related-parties/transactions', query);
  Future<Json> recordParty(Json body) => _post('related-parties', body);
  Future<Json> confirmParty(int id, Json body) => _post('related-parties/$id/confirmation', body);
  Future<Json> endParty(int id, Json body) => _post('related-parties/$id/end', body);

  Future<Json> recordFact(int party, Json body) => _post('related-parties/$party/facts', body);
  Future<Json> confirmFact(int party, int fact, Json body) =>
      _post('related-parties/$party/facts/$fact/confirmation', body);
  Future<Json> endFact(int party, int fact, Json body) =>
      _post('related-parties/$party/facts/$fact/end', body);

  Future<Json> ledgers(int party, Json span) => _get('related-parties/$party/ledgers', span);
  Future<Json> pair(int party, Json body) => _post('related-parties/$party/pairs', body);
  Future<Json> unpair(int party, int link) =>
      _api.delete(_of('related-parties/$party/pairs/$link'));

  // ─── Which of the owner's entities may be read side by side ───

  Future<Json> links() => _api.get('/legal/intercompany-links');
  Future<Json> askLink(Json body) => _api.post('/legal/intercompany-links', body: body);
  Future<Json> approveLink(int link, int approval) =>
      _api.post('/legal/intercompany-links/$link/approval', body: {'approval_id': approval});
  Future<Json> revokeLink(int link, Json body) =>
      _api.post('/legal/intercompany-links/$link/revocation', body: body);

  // ─── What was agreed ───

  Future<Json> agreements([Json query = const {}]) => listOver(_api, entity, 'arrangements', query);
  Future<Json> agreement(int id, Json span) => _get('arrangements/$id', span);
  Future<Json> recordAgreement(Json body) => _post('arrangements', body);
  Future<Json> changeAgreement(int id, Json body) =>
      _api.patch(_of('arrangements/$id'), body: body);

  /// [what] is `entries`, `evidence` or `withholding`.
  Future<Json> addToAgreement(int id, String what, Json body) =>
      _post('arrangements/$id/$what', body);
  Future<Json> removeFromAgreement(int id, String what, int row) =>
      _api.delete(_of('arrangements/$id/$what/$row'));

  // ─── The file that explains a price ───

  Future<Json> pricingFiles(Json span) => _get('transfer-pricing', span);
  Future<Json> pricingFile(int id) => _get('transfer-pricing/$id');
  Future<Json> draftPricingFile(Json body) => _post('transfer-pricing', body);
  Future<Json> changePricingFile(int id, Json body) =>
      _api.patch(_of('transfer-pricing/$id'), body: body);

  /// [step] is `approval-request`, `approval` or `export`.
  Future<Json> pricingStep(int id, String step, [Json body = const {}]) =>
      _post('transfer-pricing/$id/$step', body);
}

/// What each of the owner's entities owes, one beside another and never added together.
class ComparedRepository {
  const ComparedRepository(this._api);

  final ApiClient _api;

  Future<Json> entities(Json query) => _api.get('/legal/group-comparison', query: query);
}

/// Tax treaties, which belong to pairs of countries and to no entity.
class TreatiesRepository {
  const TreatiesRepository(this._api);

  final ApiClient _api;

  Future<Json> treaties() => _api.get('/legal/treaties');

  /// Every other country on record, and whether anybody has looked for a treaty with it.
  Future<Json> coverage(int country) =>
      _api.get('/legal/treaties/coverage', query: {'jurisdiction_id': country});

  Future<Json> record(Json body) => _api.post('/legal/treaties', body: body);
  Future<Json> draft(int treaty, Json body) =>
      _api.post('/legal/treaties/$treaty/versions', body: body);
  Future<Json> change(int treaty, int version, Json body) =>
      _api.put('/legal/treaties/$treaty/versions/$version', body: body);

  /// [step] is `verification`, `activation-request`, `activation` or `withdrawal`.
  Future<Json> step(int treaty, int version, String step, [Json body = const {}]) =>
      _api.post('/legal/treaties/$treaty/versions/$version/$step', body: body);
}
