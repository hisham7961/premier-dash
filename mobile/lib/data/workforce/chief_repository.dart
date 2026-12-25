/// The Chief of Staff of an office: what a request would become, and the projects that came of requests.
library;

import '../../models/json.dart';
import '../../models/papers.dart';
import 'orders_repository.dart' show byPages;
import 'workforce_desk.dart';

class ChiefRepository {
  const ChiefRepository(this._desk);

  final WorkforceDesk _desk;

  static Future<Json> _data(Future<Json> answer) async => mapOf((await answer)['data']);

  /// The ways of working: `{data, meta: {may}}`.
  Future<Json> ways() => _desk.read('playbooks');

  /// The plan a request would become. Nothing of it is kept.
  Future<Json> ask(String request, Json known) =>
      _data(_desk.post('ask', {'request': request, if (known.isNotEmpty) 'known': known}));

  /// Keeps a request as a project: `{data, meta: {stood_there}}`.
  Future<Json> keep(Json request) => _desk.post('projects', request);

  Future<Json> projects(Map<String, String> narrowed, int page) async => byPages(
    await _desk.read('projects', {
      'state': narrowed['state'] ?? 'open',
      'who': ?narrowed['who'],
      'search': ?narrowed['q'],
      if (page > 1) 'page': page,
    }),
    page,
  );

  /// `{project, result}`. The project is told also where its result cannot be read now.
  Future<Json> project(int id) async {
    final project = await _data(_desk.read('projects/$id'));
    final result = mapOrNull(project['result']);
    final isOpen = result != null && result['is_closed_to_you'] != true;

    return {
      'project': project,
      'result': isOpen
          ? await _data(_desk.read('results/${result['id']}'))
                .then<Json?>((one) => one, onError: (Object _) => null)
          : null,
    };
  }

  Future<Json> version(int id, int number) => _data(_desk.read('projects/$id/plans/$number'));

  /// Something done about a project, with what was [seen] of it.
  Future<void> act(int id, String act, Object? seen, [Json body = const {}]) =>
      _desk.post('projects/$id/$act', {...body, 'seen': seen});
}
