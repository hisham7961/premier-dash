/// One company's own record: what is written in it, who says so, and what may be written next.
///
/// Nothing here is worked out on the phone. A date, a share or an amount travels as it was typed,
/// and what may not be written is refused by the server.
library;

import '../core/api_client.dart';
import '../models/papers.dart' show Json, rowsOf;

class CompanyRepository {
  const CompanyRepository(this._api, this.entityId);

  final ApiClient _api;
  final int entityId;

  String get _company => '/legal/entities/$entityId';

  Future<Json> _data(Future<Json> answer) async => (await answer)['data'] as Json;

  // ─── What is on record ───

  /// Where the company stands: every part of its record, what each lacks, what its books say.
  Future<Json> twin() => _data(_api.get('$_company/twin'));

  /// Where its books in Odoo show it buying and selling, beside where its record says it does.
  Future<Json> footprint() => _data(_api.get('$_company/footprint'));

  /// The kinds of fact with their fields, and what else a form offers.
  Future<Json> kinds() => _api.get('/legal/fact-keys');

  /// Every fact of the company, those that no longer hold included.
  Future<List<Json>> facts() async =>
      rowsOf((await _api.get('$_company/facts', query: {'history': '1'}))['data']);

  /// Its places of work, closed ones included, and the warehouses one can stand for.
  Future<Json> places() => _api.get('$_company/establishments', query: {'history': '1'});

  Future<List<Json>> registrations() async =>
      rowsOf((await _api.get('$_company/registrations', query: {'history': '1'}))['data']);

  /// Who owns it, how much of it is accounted for, and who is behind the owners.
  Future<Json> ownership() => _data(_api.get('$_company/ownership'));

  Future<Json> capital() => _data(_api.get('$_company/capital'));

  /// Who may sign for it and who acts on its behalf, by a decision on record.
  Future<List<Json>> authorities() async =>
      rowsOf((await _api.get('$_company/authorities'))['data']);

  /// Being formed, being closed, and what a bank was asked.
  Future<Json> lifecycle() => _api.get('$_company/lifecycle');

  Future<List<Json>> successions() async =>
      rowsOf((await _api.get('$_company/successions'))['data']);

  /// Everything that happened to it, newest first.
  Future<Json> timeline() => _api.get('$_company/timeline');

  Future<Json> standing() => _data(_api.get('$_company/governance-standing'));

  Future<List<Json>> decisions({String? state}) async => rowsOf(
    (await _api.get('$_company/governance-acts', query: {'record_state': ?state}))['data'],
  );

  Future<Json> decision(int id) => _data(_api.get('$_company/governance-acts/$id'));

  // ─── What a form offers ───

  Future<List<Json>> jurisdictions() async =>
      rowsOf((await _api.get('/legal/jurisdictions'))['data']);

  /// What the law asks of the form this company has, and the forms the rules of its place describe.
  Future<Json> formOfCompany() => _data(_api.get('$_company/form-of-company'));

  Future<List<Json>> authoritiesOf(int jurisdiction) async =>
      rowsOf((await _data(_api.get('/legal/jurisdictions/$jurisdiction')))['authorities']);

  /// The company's own documents whose title holds these words.
  Future<List<Json>> documents(String words) async => rowsOf(
    (await _api.get('$_company/documents', query: {if (words.isNotEmpty) 'q': words}))['data'],
  );

  /// Those of the platform's users who may be named in its record.
  Future<List<Json>> people() async =>
      rowsOf((await _api.get('$_company/lifecycle/people'))['data']);

  // ─── What is written ───

  Future<Json> changeParticulars(Json said) => _api.patch(_company, body: said);

  /// Says that an Odoo company is this one.
  Future<Json> confirmCompany(int link) => _api.post('$_company/companies/$link/verify');

  Future<Json> writeFact(Json said) => _api.post('$_company/facts', body: said);
  Future<Json> endFact(int id, Json said) => _api.post('$_company/facts/$id/end', body: said);
  Future<Json> setFactAside(int id, Json said) =>
      _api.post('$_company/facts/$id/withdraw', body: said);
  Future<Json> checkFact(int id) => _api.post('$_company/facts/$id/verify');

  Future<Json> writePlace(Json said) => _api.post('$_company/establishments', body: said);
  Future<Json> changePlace(int id, Json said) =>
      _api.patch('$_company/establishments/$id', body: said);
  Future<Json> closePlace(int id, Json said) =>
      _api.post('$_company/establishments/$id/close', body: said);
  Future<Json> checkPlace(int id) => _api.post('$_company/establishments/$id/verify');

  Future<Json> writeRegistration(Json said) => _api.post('$_company/registrations', body: said);
  Future<Json> changeRegistration(int id, Json said) =>
      _api.patch('$_company/registrations/$id', body: said);
  Future<Json> checkRegistration(int id) => _api.post('$_company/registrations/$id/verify');
}
