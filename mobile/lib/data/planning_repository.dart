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

  /// The places side by side, by the rules in force on [on], or today where no day is given. What
  /// people looked up keeps the day it was looked up on.
  Future<Json> comparison(int id, {String? on}) =>
      _data(_api.get('$_studies/$id/comparison', query: {'as_of': ?on}));

  /// What to find out or do next about each place by the rules in force on [on], and what the
  /// company's own file leaves open, with what is said of either beside them.
  Future<Json> advice(int id, {String? on}) =>
      _api.get('$_studies/$id/recommendations', query: {'as_of': ?on});

  /// What a study can ask about: places, countries, activities and currencies.
  Future<Json> choices() => _data(_api.get('/legal/expansion-choices'));

  /// What can be written down about a place, by subject, and in what shape.
  Future<Json> subjects() => _data(_api.get('/legal/expansion-dimensions'));

  /// A new study, or a new version of the one [body] names.
  Future<Json> save(Json body) => _data(_api.post(_studies, body: body));

  Future<void> record(int place, String subject, Json body) =>
      _api.put('/legal/jurisdictions/$place/research/$subject', body: body);
}

/// A decision tried against the rules before anybody takes it.
class ScenarioRepository {
  const ScenarioRepository(this._api);

  final ApiClient _api;

  static const _scenarios = '/legal/simulations';

  /// The reader's own, then those a colleague shares.
  Future<List<Json>> all() => _rows(_api.get(_scenarios));

  /// The kinds of decision, what each has to be told, and the words an answer is grouped by.
  Future<Json> kinds() => _api.get('/legal/simulation-types');

  /// The codes the rules of these places use on a day, by the question each answers.
  Future<Json> codes(String day, List<int> places) => _data(
    _api.get('/legal/simulation-vocabulary', query: {'as_of': day, 'jurisdiction_ids': places}),
  );

  /// `{id, scenario, answer, problems}`, worked out under the rules of the day it was asked for.
  ///
  /// One that cannot be answered as it stands is still a page: what was asked, and why not.
  Future<Json> outcome(int id) async {
    try {
      final read = await _api.get('$_scenarios/$id/outcome');

      return {'id': id, 'scenario': mapOf(read['meta'])['scenario'], 'answer': read['data']};
    } on ApiException catch (cause) {
      final scenario = mapOf(cause.payload['data'])['scenario'];
      if (scenario == null) rethrow;

      return {'id': id, 'scenario': scenario, 'problems': cause.payload['problems']};
    }
  }

  /// This reader's own runs of one, the latest first.
  Future<Json> runs(int id) => _api.get('$_scenarios/$id/runs');

  /// What one of them said, worked out again from what was kept then. `{id, scenario, answer, run,
  /// places, reproduced, problems}`, the last where that can no longer be done.
  Future<Json> run(int id, int run) async {
    final [scenario, kept] = await Future.wait([
      _data(_api.get('$_scenarios/$id')),
      _kept('$_scenarios/$id/runs/$run'),
    ]);

    return {'id': id, 'scenario': scenario, ...kept};
  }

  Future<Json> _kept(String path) async {
    try {
      final read = await _api.get(path);
      final about = mapOf(read['meta']);

      return {
        'answer': read['data'],
        'run': about['run'],
        'places': about['places'],
        'reproduced': about['reproduced_exactly'],
      };
    } on ApiException catch (cause) {
      final run = mapOf(cause.payload['data'])['run'];
      if (run == null) rethrow;

      return {'run': run, 'problems': cause.payload['problems']};
    }
  }

  /// Two to five of them, line by line.
  Future<Json> sideBySide(List<int> ids) =>
      _data(_api.get('$_scenarios/comparison', query: {'ids': ids}));

  /// What the finance simulator can move, for a scenario that starts from the books.
  Future<List<Json>> levers() => _rows(_api.get('/analytics/what-if/levers'));

  /// Under the author's own names: one that is used already is written over unless [body] is new.
  Future<Json> save(Json body) => _data(_api.post(_scenarios, body: body));

  Future<void> remove(int id) => _api.delete('$_scenarios/$id');

  Future<void> ask(int id) => _api.post('$_scenarios/$id/approval');

  Future<void> adopt(int id, Object? approval) =>
      _api.post('$_scenarios/$id/adoption', body: {'approval_id': approval});
}
