/// The closing of a company's books for one period, as the server keeps it.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';
import 'file_source.dart';

class ClosingRepository {
  const ClosingRepository(this._api);

  final ApiClient _api;

  static const _base = '/legal/closing';

  Future<Json> _data(Future<Json> answer) async => mapOf((await answer)['data']);

  /// Says only that it was done, so that the page behind it reads the period again.
  Future<bool> _done(Future<Json> answer) async {
    await answer;

    return true;
  }

  /// The periods, and what is said about all of them.
  Future<Json> periods() => _api.get('$_base/periods');

  /// What a period can be, and the kinds of file one takes.
  Future<Json> catalogue() => _api.get('$_base/catalogue');

  Future<Json> open(Json body) => _data(_api.post('$_base/periods', body: body));

  Future<Json> period(int id) => _data(_api.get('$_base/periods/$id'));

  // ─── The work ───

  Future<bool> complete(int id, String step, Json body) =>
      _done(_api.put('$_base/periods/$id/checklist/$step', body: body));

  Future<bool> undo(int id, String step) =>
      _done(_api.delete('$_base/periods/$id/checklist/$step'));

  /// The colleagues who could be asked for something this period needs.
  Future<List<Json>> peopleToAsk(int id) async =>
      rowsOf((await _api.get('$_base/periods/$id/missing-data/people'))['data']);

  Future<bool> askFor(int id, Json body) =>
      _done(_api.post('$_base/periods/$id/missing-data', body: body));

  Future<bool> settle(int question, Json body) =>
      _done(_api.post('$_base/missing-data/$question', body: body));

  /// Whether the period waits for what an adviser asked for. It is answered on the page of their
  /// engagement.
  Future<bool> awaitRequest(int id, int request) =>
      _done(_api.put('$_base/periods/$id/adviser-requests/$request'));

  Future<bool> awaitNoLonger(int id, int request) =>
      _done(_api.delete('$_base/periods/$id/adviser-requests/$request'));

  Future<bool> explain(int id, String check, Json body) =>
      _done(_api.put('$_base/periods/$id/findings/$check/explanation', body: body));

  Future<bool> withdrawExplanation(int id, String check) =>
      _done(_api.delete('$_base/periods/$id/findings/$check/explanation'));

  // ─── The figures ───

  Future<Json> bankAndCash(int id) => _data(_api.get('$_base/periods/$id/bank-and-cash'));

  Future<Json> tax(int id) => _data(_api.get('$_base/periods/$id/tax'));

  Future<Json> taxWorkingPaper(int id) => _data(_api.get('$_base/periods/$id/tax-working-paper'));

  // ─── The documents ───

  Future<List<Json>> documents(int id) async =>
      rowsOf((await _api.get('$_base/periods/$id/documents'))['data']);

  Future<bool> attach(int id, ChosenFile file, String? step) async {
    await _api.upload(
      '$_base/periods/$id/documents',
      field: 'file',
      filePath: file.path,
      filename: file.name,
      fields: fieldsOf({'item_key': step}),
    );
    await file.forget();

    return true;
  }

  Future<bool> detach(int document) => _done(_api.delete('$_base/documents/$document'));

  String documentFile(int document) => '$_base/documents/$document/download';

  // ─── Signing ───

  /// Asks for the review or for the final approval.
  Future<bool> ask(int id, String stage) => _done(_api.post('$_base/periods/$id/$stage'));

  /// A review and a first approval, which are decided on the period.
  Future<bool> decide(int id, String stage, Json body) =>
      _done(_api.post('$_base/periods/$id/$stage/decision', body: body));

  /// What two people decide, which is decided where every request is: the second of two approvals,
  /// opening the period again, and closing it without something.
  Future<bool> answer(int request, Json body, {required bool agrees}) =>
      _done(_api.post('/legal/approvals/$request/${agrees ? 'approval' : 'refusal'}', body: body));

  Future<bool> takeBack(int request, String reason) =>
      _done(_api.post('/legal/approvals/$request/taking-back', body: {'reason': reason}));

  Future<bool> askException(int id, Json body) =>
      _done(_api.post('$_base/periods/$id/exceptions', body: body));

  Future<bool> reopen(int id, String reason) =>
      _done(_api.post('$_base/periods/$id/reopening', body: {'reason': reason}));

  Future<List<Json>> reviewers(int id) async =>
      rowsOf((await _api.get('$_base/periods/$id/reviewers'))['data']);

  Future<bool> nameReviewer(int id, int? person) =>
      _done(_api.put('$_base/periods/$id/reviewer', body: {'reviewer_id': person}));

  // ─── The file for an auditor ───

  Future<Json> packages(int id) => _data(_api.get('$_base/periods/$id/packages'));

  /// Of the period as it stands, or of a [version] of it that was approved.
  Future<bool> makePackage(int id, String kind, {int? version}) =>
      _done(_api.post('$_base/periods/$id/packages', body: {'kind': kind, 'version': ?version}));

  String packageFile(int package) => '$_base/packages/$package/download';

  // ─── What was done before ───

  Future<Json> history(int id) => _api.get('$_base/periods/$id/history');

  /// One approved version, with what it was signed on.
  Future<Json> version(int id, int number) =>
      _data(_api.get('$_base/periods/$id/versions/$number'));

  // ─── Who may do which part ───

  Future<Json> people() => _api.get('$_base/authority');
}
