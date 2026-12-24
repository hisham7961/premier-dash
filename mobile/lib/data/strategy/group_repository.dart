import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// Several companies beside one another. Every answer names in its `scope` who is in it, who is not and
/// why, and what it never does, so the pages are handed the whole of it.
class GroupRepository {
  const GroupRepository(this._desk);

  final StrategyDesk _desk;

  /// As many options as a record can hold are offered, and a page of the list has fifty.
  static const _pages = 4;

  Future<Json> overview() => _desk.read('overview');

  /// Where they meet, and whose profile says nothing.
  Future<Json> ground() => _desk.read('ground');

  /// The same days for all of them, `{from, to}`. None of them asks for the twelve last whole months.
  Future<Json> performance(Map<String, String> days) => _desk.read('performance', days);

  Future<Json> regions(Map<String, String> days) => _desk.read('regions', days);

  Future<Json> ahead({required String figure, required String months}) =>
      _desk.read('ahead', {'figure': figure, 'months': months});

  /// What finished reports of a group add up: the only sums over companies there are.
  Future<Json> reports() => _desk.read('reports');

  /// Has a file made of what is in view. It is kept with the other exports and fetched by its link.
  Future<Json> export(String format) async =>
      mapOf((await _desk.post('export', {'format': format}))['data']);

  /// One page of what they ask capital for, its rows under `data` as in any list, and beside them the
  /// `weights` an order begins with.
  Future<Json> capital(int page) async {
    final answer = await _desk.read('capital', {'page': '$page'});
    final data = mapOf(answer['data']);

    return {...answer, 'data': data['options'] ?? const [], 'weights': data['weights']};
  }

  /// All of those that can be chosen in a form.
  Future<List<Json>> options() async {
    final first = await capital(1);
    final last = mapOf(first['meta'])['last_page'];
    final more = await Future.wait([
      for (var page = 2; page <= (last is int ? last : 1) && page <= _pages; page++) capital(page),
    ]);

    return [
      for (final answer in [first, ...more]) ...rowsOf(answer['data']),
    ];
  }

  /// The options in an order by `{currency, available?, weights?}`. It writes nothing down.
  Future<Json> laid(Json by) => _desk.post('capital/laid', by);

  /// `{option_id, other_option_id, kind, because, language}`.
  Future<void> tie(Json sent) => _desk.post('capital/ties', sent);

  Future<void> untie(Object? id, String because) =>
      _desk.delete('capital/ties/$id', {'because': because});

  /// `kind`, and `set_aside` for those that were put away as well.
  Future<Json> records(Map<String, String> filters, int page) =>
      _desk.read('records', {...filters, 'page': '$page'});

  Future<Json> record(int id) => _desk.read('records/$id');

  /// Every state it was in, newest first.
  Future<List<Json>> versions(int id) async =>
      rowsOf((await _desk.read('records/$id/versions'))['data']);

  /// Writes down a `selection` or a `comparison`. [sent] carries a `request_key`, so that sending it
  /// again after a lost answer writes it once.
  Future<Json> keep(String kind, Json sent) async =>
      mapOf((await _desk.post('records/$kind', sent))['data']);

  /// The record goes back with the version somebody read.
  Future<void> change(Json one, Json sent) =>
      _desk.put('records/${one['id']}', {...sent, 'version': one['version']});

  Future<void> step(Json one, String to, {String? because, String? despite}) => _desk.post(
    'records/${one['id']}/state',
    {'to': to, 'version': one['version'], 'because': ?because, 'despite': ?despite},
  );
}

/// What one company would use capital for.
class CapitalOptionsRepository {
  const CapitalOptionsRepository(this._desk);

  final StrategyDesk _desk;

  /// `open`, which is a draft or asked for, or one state by itself.
  Future<Json> all(String state, int page) =>
      _desk.read('capital-options', {'state': state, 'page': '$page'});

  Future<Json> one(int id) async => mapOf((await _desk.read('capital-options/$id'))['data']);

  /// Notes how far it came. It pays, reserves and moves nothing.
  Future<void> step(Json one, String to, {String? because}) => _desk.post(
    'capital-options/${one['id']}/state',
    {'to': to, 'version': one['version'], 'because': ?because},
  );
}
