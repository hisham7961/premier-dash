/// The work of an office: its board and lists, one piece of it with its attempts and results, giving work, and
/// what waits for the reader over all their offices.
library;

import '../../core/api_client.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import 'workforce_desk.dart';

/// An answer that is read page by page, with its pages named as every list of this app reads them.
Json byPages(Json answer, int page) {
  final meta = mapOf(answer['meta']);

  return {
    ...answer,
    'meta': {...meta, 'current_page': meta['page'] ?? page, 'last_page': meta['pages'] ?? 1},
  };
}

class OrdersRepository {
  const OrdersRepository(this._desk);

  final WorkforceDesk _desk;

  int? get office => _desk.office;

  /// `{data: {yours, parts}, meta: {may, as_of}}`.
  Future<Json> board() => _desk.read('tasks/board');

  /// All work, whichever center it stands in. `q` are the words it is searched for.
  Future<Json> tasks(Map<String, String> narrowed, int page) async => byPages(
    await _desk.read('tasks', {
      for (final MapEntry(:key, :value) in narrowed.entries) key == 'q' ? 'words' : key: value,
      if (page > 1) 'page': page,
    }),
    page,
  );

  /// Orders of this office alone, as `who`, `stage` and `words` narrow them.
  Future<Json> orders(Map<String, dynamic> narrowed) => _desk.read('orders', narrowed);

  /// One piece of work with its attempts, the steps of the last one, and its results:
  /// `{order, runs, asks, run, results, withheld}`.
  Future<Json> order(int id) async {
    final (order, runs, results) = await (
      _desk.read('orders/$id'),
      _desk.read('orders/$id/runs'),
      _desk.read('results', {'order': id, 'per_page': 50}),
    ).wait;
    final attempts = rowsOf(runs['data']);
    final last = attempts.isEmpty
        ? null
        : mapOrNull((await _desk.read('orders/$id/runs/${attempts.first['id']}'))['data']);

    return {
      'order': mapOf(order['data']),
      'runs': attempts,
      'asks': mapOrNull(mapOf(runs['meta'])['asks']),
      'run': last,
      'results': rowsOf(results['data']),
      'withheld': mapOf(results['meta'])['withheld'] ?? 0,
    };
  }

  /// Something done about a piece of work, with what was [seen] of it.
  Future<void> act(int id, String act, Object? seen, [Json body = const {}]) =>
      _desk.post('orders/$id/$act', {...body, 'seen': seen});

  /// Whoever work can be given to. `held` says why somebody cannot have any now.
  Future<List<Json>> whom() async => rowsOf((await _desk.read('whom'))['data']);

  /// The kinds of work somebody can do, or all of the office.
  Future<List<Json>> methods([String? to]) async =>
      rowsOf((await _desk.read('methods', {'to': ?to}))['data']);

  Future<List<Json>> departments() async =>
      rowsOf(mapOf((await _desk.read('choices'))['data'])['department']);

  /// `{data: order, meta: {stood_there}}`. The same `key` sent twice is one piece of work.
  Future<Json> give(Json order) => _desk.post('orders', order);

  Future<Json> results(Map<String, String> narrowed, int page) async => byPages(
    await _desk.read('results', {
      for (final MapEntry(:key, :value) in narrowed.entries) key == 'q' ? 'words' : key: value,
      if (page > 1) 'page': page,
    }),
    page,
  );

  Future<Json> result(int id) async => mapOf((await _desk.read('results/$id'))['data']);

  /// Makes a file of a result, with the rights of whoever asks and in their language. The way to it.
  Future<String> file(int id, {required String format, String? table}) async {
    final made = mapOf(
      (await _desk.post('results/$id/files', {'format': format, 'table': ?table}))['data'],
    );
    final token = Uri.tryParse('${made['download_url'] ?? ''}')?.pathSegments.lastOrNull;
    if (token == null || token.isEmpty) {
      throw ApiException(status: 503, code: 'no_file', message: 'The file was not made.');
    }

    return '/exports/download/$token';
  }

  /// How a piece of work stood its checks and who looked at it: `{order, results, before, outcomes, may}`.
  Future<Json> quality(int id) async => mapOf((await _desk.read('orders/$id/quality'))['data']);
  Future<void> askForALook(int result) => _desk.post('quality/results/$result/look');
  Future<void> sayOutcome(int id, Json said) => _desk.post('orders/$id/outcome', said);
}

/// What waits for the reader over all their offices, and doing it in the office a piece of work belongs to,
/// whichever is in view.
class MyWorkRepository {
  const MyWorkRepository(this._mine);

  final WorkforceDesk _mine;

  /// `[{what, label, label_ar, total, orders}]`, the most pressing first.
  Future<List<Json>> groups(int most) async =>
      rowsOf(mapOf((await _mine.read('orders', {'most': most}))['data'])['groups']);

  /// The work of one of the reader's offices.
  OrdersRepository of(int office) => OrdersRepository(WorkforceDesk.ofOffice(_mine.api, office));

  Future<void> act(int office, int id, String act, Object? seen, [Json body = const {}]) =>
      of(office).act(id, act, seen, body);

  /// Papers of the companies by their words, for whoever may see those.
  Future<List<Json>> papers(String words) async =>
      rowsOf((await _mine.api.get('/legal/documents', query: {'q': words, 'per_page': 8}))['data']);
}
