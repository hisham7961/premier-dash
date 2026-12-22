/// Plans held against the law before anybody acts on them: where to open next, and what a change in
/// the business would bring with it.
///
/// The server keeps the question and works out the answer each time one is opened. Nothing here
/// converts, adds or ranks anything.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';

Future<Json> _data(Future<Json> answer) async => mapOf((await answer)['data']);
Future<List<Json>> _rows(Future<Json> answer) async => rowsOf((await answer)['data']);

/// Studies of where to open next, and what was found out about each place.
class ExpansionRepository {
  const ExpansionRepository(this._api);

  final ApiClient _api;

  static const _studies = '/legal/expansion-studies';

  /// The latest version of each study this reader may open.
  Future<List<Json>> studies() => _rows(_api.get(_studies));

  Future<Json> study(int id) => _data(_api.get('$_studies/$id'));

  /// The places side by side, from what is on file today.
  Future<Json> comparison(int id) => _data(_api.get('$_studies/$id/comparison'));

  /// What is on file about the company itself that the study turns on.
  Future<Json> advice(int id) => _data(_api.get('$_studies/$id/recommendations'));

  /// What a study can ask about: places, countries, activities and currencies.
  Future<Json> choices() => _data(_api.get('/legal/expansion-choices'));

  /// What can be written down about a place, by subject, and in what shape.
  Future<Json> subjects() => _data(_api.get('/legal/expansion-dimensions'));

  /// A new study, or a new version of the one [body] names.
  Future<Json> save(Json body) => _data(_api.post(_studies, body: body));

  Future<void> record(int place, String subject, Json body) =>
      _api.put('/legal/jurisdictions/$place/research/$subject', body: body);
}
