/// What has gone wrong at one legal entity or may, and the disputes that follow from it.
///
/// The server works out every amount, count and deadline and says what this reader may not see of
/// them. Nothing here adds, dates or judges anything.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';
import 'every_company.dart';

class RisksRepository {
  const RisksRepository(this._api, this.entityId);

  final ApiClient _api;

  /// Null for every company the reader may open, over which only the register is read.
  final int? entityId;

  String get _entity => '/legal/entities/$entityId';
  String get _risks => '$_entity/risks';

  Future<Json> _data(Future<Json> answer) async => mapOf((await answer)['data']);
  Future<List<Json>> _rows(Future<Json> answer) async => rowsOf((await answer)['data']);

  /// The register narrowed by [filters], with the critical breaches no filter removes.
  Future<Json> list(Map<String, String> filters) => listOver(_api, entityId, 'risks', filters);

  Future<Json> risk(int id) => _data(_api.get('$_risks/$id'));
  Future<List<Json>> history(int id) => _rows(_api.get('$_risks/$id/history'));

  // ─── What it comes to, over the risks found between two days ───

  Future<Json> exposure(String from, String to, [Map<String, String> view = const {}]) =>
      _data(_api.get('$_entity/penalty-exposure', query: {...view, 'from': from, 'to': to}));

  Future<Json> grid(String from, String to, [Map<String, String> view = const {}]) => _data(
    _api.get('$_entity/risk-heatmap', query: {...view, 'from': from, 'to': to, 'open': '1'}),
  );

  Future<Json> forecast(String from, String to, {required int months}) => _data(
    _api.get('$_entity/penalty-forecast', query: {'from': from, 'to': to, 'horizon': '$months'}),
  );

  // ─── Writing ───

  Future<Json> record(Json body) => _data(_api.post(_risks, body: body));

  /// Puts right or completes one that is open. [body] holds only what changed, and why.
  Future<Json> correct(int id, Json body) =>
      _data(_api.post('$_risks/$id/corrections', body: body));

  Future<Json> confirm(int id, Json body) => _data(_api.post('$_risks/$id/promotion', body: body));

  Future<Json> move(int id, String state) =>
      _data(_api.post('$_risks/$id/remediation', body: {'remediation_state': state}));

  Future<Json> addEvidence(int id, Json body) =>
      _data(_api.post('$_risks/$id/evidence', body: body));

  Future<Json> giveTask(int id, Json body) => _data(_api.post('$_risks/$id/actions', body: body));

  Future<Json> moveTask(int id, int task, Json body) =>
      _data(_api.post('$_risks/$id/actions/$task', body: body));

  /// Asking to close one and closing it are two acts, with a second person's answer between them.
  Future<Json> askToClose(int id, Json body) =>
      _data(_api.post('$_risks/$id/closure-approval', body: body));

  Future<Json> close(int id, int approval) =>
      _data(_api.post('$_risks/$id/closure', body: {'approval_id': approval}));

  /// The words a risk and its evidence are described with, and the figures evidence can bear on.
  Future<Json> vocabulary() => _data(_api.get('/legal/risk-vocabulary'));

  // ─── What an authority decided about it ───

  /// What a fine can be recorded with: the taxes it may be one on, the penalties their registers have
  /// already, and the payments among the legal costs that may have been of it.
  Future<Json> fineChoices(int id) => _data(_api.get('$_risks/$id/fine'));

  /// The next four answer with the fine as it then stands, and in `meta` that it waits for a second
  /// person where it does.
  Future<Json> recordFine(int id, Json body) => _api.post('$_risks/$id/fine', body: body);

  Future<Json> putFineOnItsTax(int id, Json body) =>
      _api.post('$_risks/$id/fine/tax-register', body: body);

  Future<Json> payFine(int id, Json body) => _api.post('$_risks/$id/fine/payments', body: body);

  Future<Json> loosenPayment(int id, int cost) => _api.delete('$_risks/$id/fine/payments/$cost');

  // ─── The rule it breaks ───

  /// The approved rules of [place] on [day], or of the risk's own place and day where it has them,
  /// with what each asks that no record answers.
  Future<Json> rules(int id, {String? day, int? place}) => _data(
    _api.get(
      '$_risks/$id/rules',
      query: {'happened_on': ?day, if (place != null) 'jurisdiction_id': '$place'},
    ),
  );

  /// Names the rule, or answers what it asks. With nothing in [body] the conditions are looked at
  /// again.
  Future<Json> nameRule(int id, [Json body = const {}]) =>
      _data(_api.put('$_risks/$id/rule', body: body));

  // ─── What an approved rule would charge ───

  /// The penalty rules of the day it was due, or of the day the server falls back to.
  Future<Json> penaltyRules(int id, String? due) =>
      _data(_api.get('$_risks/$id/penalty-rules', query: {'late_from': ?due}));

  Future<List<Json>> estimates(int id) => _rows(_api.get('$_risks/$id/penalty-estimates'));

  Future<Json> estimate(int id, Json body) =>
      _data(_api.post('$_risks/$id/penalty-estimates', body: body));
}

/// Violations, objections, appeals and claims, each tied to the one it contests.
class CasesRepository {
  const CasesRepository(this._api, this.entityId);

  final ApiClient _api;

  /// Null for every company the reader may open, over which only the list is read.
  final int? entityId;

  String get _entity => '/legal/entities/$entityId';
  String get _cases => '$_entity/cases';

  Future<Json> _data(Future<Json> answer) async => mapOf((await answer)['data']);
  Future<List<Json>> _rows(Future<Json> answer) async => rowsOf((await answer)['data']);

  Future<Json> list(Map<String, String> filters) => listOver(_api, entityId, 'cases', filters);

  /// The case with what is said about all of it: `data` and `meta`.
  Future<Json> read(int id) => _api.get('$_cases/$id');

  Future<List<Json>> history(int id) => _rows(_api.get('$_cases/$id/history'));

  Future<Json> open(Json body) => _data(_api.post(_cases, body: body));

  /// Only a case nobody has lodged yet can be rewritten.
  Future<Json> revise(int id, Json body) => _data(_api.patch('$_cases/$id', body: body));

  /// Gives one that is under way a new day, or puts right what is on record about it. [body] holds
  /// only what changed, and why.
  Future<Json> correct(int id, Json body) =>
      _data(_api.post('$_cases/$id/corrections', body: body));

  Future<Json> move(int id, Json body) => _data(_api.post('$_cases/$id/stage', body: body));

  Future<Json> tieRisk(int id, Json body) => _data(_api.post('$_cases/$id/risks', body: body));

  Future<Json> contest(int id, int contested) =>
      _data(_api.post('$_cases/$id/contest', body: {'contests_case_id': contested}));

  // ─── Papers between the business and its lawyers ───

  Future<List<Json>> privilegedPapers(int id) =>
      _rows(_api.get('$_cases/$id/privileged-documents'));

  Future<List<Json>> documents() => _rows(_api.get('$_entity/documents'));

  Future<Json> markPaper(int document, Json body) =>
      _data(_api.post('$_entity/documents/$document/privilege', body: body));

  Future<Json> liftPaper(int document, Json body) =>
      _data(_api.post('$_entity/documents/$document/privilege-lift', body: body));
}

/// Every place on file: `GET /legal/jurisdictions`.
Future<List<Json>> placesOnFile(ApiClient api) async =>
    rowsOf((await api.get('/legal/jurisdictions'))['data']);
