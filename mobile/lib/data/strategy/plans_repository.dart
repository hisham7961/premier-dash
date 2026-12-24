import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// The plans of a company with how far they have come, the analyses they stand on, and how sound it is.
class PlansRepository {
  const PlansRepository(this._desk);

  final StrategyDesk _desk;

  Future<Json> _data(String path, [Json? asked]) async =>
      mapOf((await _desk.read(path, asked))['data']);

  Future<List<Json>> _rows(String path, [Json? asked]) async =>
      rowsOf((await _desk.read(path, asked))['data']);

  /// What a list holds under `q` is `words` to the server.
  Future<Json> plans(Map<String, String> filters, int page) => _desk.read('plans', {
    for (final MapEntry(:key, :value) in filters.entries) key == 'q' ? 'words' : key: value,
    'page': page,
  });

  /// The version in force, or the newest, where no [version] is named.
  Future<Json> plan(int id, {int? version}) => _data('plans/$id', {'version': ?version});

  /// Two to four plans beside one another.
  Future<Json> compared(List<int> plans) => _data('plan-comparison', {'plans': plans});

  /// What the forms choose from: figures with their spans, people, places.
  Future<Json> material() => _data('plan-material');

  /// Has a draft made from a question, and gives the plan it became.
  Future<Json> ask(Json question) async =>
      mapOf((await _desk.post('plans/from-question', question))['data']);

  /// What [to] says that [from] does not.
  Future<Json> difference(int id, {required int from, required int to}) =>
      _data('plans/$id/difference', {'from': from, 'to': to});

  /// Exactly what was read: a version that has changed since is refused.
  Future<Json> approve(int id, Object? version, {required String digest}) =>
      _onVersion(id, version, 'approve', {'digest': digest});

  Future<Json> refuse(int id, Object? version, {required String digest, required String note}) =>
      _onVersion(id, version, 'refuse', {'digest': digest, 'note': note});

  Future<Json> withdraw(int id, Object? version) => _onVersion(id, version, 'withdraw');

  Future<Json> submit(int id, Object? version, {required Object? revision}) =>
      _onVersion(id, version, 'submit', {'revision': revision});

  Future<Json> leave(int id, Object? version) => _onVersion(id, version, 'leave');

  Future<Json> _onVersion(int id, Object? version, String how, [Json? body]) async =>
      mapOf((await _desk.post('plans/$id/versions/$version/$how', body))['data']);

  /// Begins a draft that says what [version] says.
  Future<Json> draft(int id, Object? version) async =>
      mapOf((await _desk.post('plans/$id/versions', {'on_version': version}))['data']);

  Future<Json> end(int id, String because) async =>
      mapOf((await _desk.post('plans/$id/end', {'because': because}))['data']);

  /// The plan in the words of a model, kept nowhere. Null where none could be written.
  Future<Json?> words(int id, Object? version, String language) async => mapOrNull(
    mapOf(
      (await _desk.post('plans/$id/words', {'language': language, 'version': version}))['data'],
    )['words'],
  );

  Future<Json> scorecard(int id, Object? version) =>
      _data('plans/$id/scorecard', {'version': version});

  Future<Json> roadmap(int id, Object? version) => _data('plans/$id/roadmap', {'version': version});

  /// What a key result or an assumption rests on.
  Future<Json> evidence(int id, Object? version, Object? key) =>
      _data('plans/$id/evidence', {'version': version, 'key': key});

  Future<void> noteStep(int id, Json step) => _desk.post('plans/$id/steps', step);

  Future<void> noteCount(int id, Json count) => _desk.post('plans/$id/readings', count);

  Future<List<Json>> tasks(int id) => _rows('plans/$id/tasks');

  Future<void> giveTask(int id, Json task) => _desk.post('plans/$id/tasks', task);

  Future<List<Json>> reviews(int id) => _rows('plans/$id/reviews');

  Future<void> look(int id) => _desk.post('plans/$id/reviews');

  Future<void> setAside(int id, Object? review, String because) =>
      _desk.post('plans/$id/reviews/$review/set-aside', {'because': because});

  Future<Json> links(int id) => _data('plans/$id/links');

  Future<void> takeOff(int id, Object? link) => _desk.delete('plans/$id/links/$link');

  /// For every plan in force.
  Future<List<Json>> objectives() => _rows('objectives');

  Future<List<Json>> initiatives() => _rows('initiatives');

  Future<Json> analyses(Map<String, String> filters, int page) =>
      _desk.read('analyses', {...filters, 'page': page});

  Future<Json> analysis(int id) => _data('analyses/$id');

  /// `live` or `ended`.
  Future<void> setAnalysis(int id, String state) => _desk.patch('analyses/$id', {'state': state});

  /// Looks at the figures. What they could not say comes with the answer and is kept nowhere.
  Future<List<Json>> lookAtFigures(int id) async =>
      rowsOf(mapOf((await _desk.post('analyses/$id/look'))['data'])['not_known']);

  Future<void> addPoint(int id, Json point) => _desk.post('analyses/$id/items', point);

  /// Keeps a point, or leaves it out with the reason.
  Future<void> decide(int id, Object? point, String decision, {String? because}) =>
      _desk.post('analyses/$id/items/$point/decision', {'decision': decision, 'because': ?because});

  Future<Json> pointEvidence(int id, Object? point) => _data('analyses/$id/items/$point/evidence');

  Future<List<Json>> history(int id) => _rows('analyses/$id/history');

  Future<Json> health() => _data('strategic-health');
}
