/// What goes on in an office, what comes again, what was heard of, and how the running of it stands.
library;

import '../../models/json.dart';
import '../../models/papers.dart';
import '../last_answers.dart';
import 'orders_repository.dart' show OrdersRepository, byPages;
import 'workforce_desk.dart';

class OpsRepository {
  const OpsRepository(this._desk, this._last);

  final WorkforceDesk _desk;

  /// What each page was told last, for as long as the server is out of reach.
  final LastAnswers _last;

  OrdersRepository get work => OrdersRepository(_desk);

  Future<Json> _told(String path, [Map<String, Object?> asked = const {}]) =>
      _last.ask('${_desk.office} $path $asked', () => _desk.read(path, asked));

  // ─── The tower and the day ───

  /// `{data: {counts, clock, not_counted, cost_today, next, books_read, models, switches}, meta: {as_of, clock}}`.
  Future<Json> tower() => _told('tower');

  /// The first [pages] of all offices of the reader, each with the numbers of its own tower:
  /// `{data: {clock, offices: [{id, held, counts, why, cost_today, cost_why, …}]}, meta: {current_page, last_page, as_of}}`.
  /// An office that is not counted has a `why` and no `counts`.
  Future<Json> beside({int pages = 1}) async {
    final told = await Future.wait([
      for (var page = 1; page <= pages; page++)
        _last.ask(
          'mine tower $page',
          () => WorkforceDesk.ofMine(_desk.api).read('tower', {if (page > 1) 'page': page}),
        ),
    ]);
    // An office that moved from one page to the next while they were asked for is one card and not two.
    final seen = <Object?>{};

    return {
      ...told.first,
      'data': {
        ...mapOf(told.first['data']),
        'offices': [
          for (final page in told)
            for (final office in rowsOf(mapOf(page['data'])['offices']))
              if (seen.add(office['id'])) office,
        ],
      },
    };
  }

  /// The rows one number was counted from, by the same query: `count` is `work.stuck`.
  Future<Json> behind(String count, {int page = 1, int? most}) async =>
      byPages(await _told('tower/$count', {if (page > 1) 'page': page, 'per_page': ?most}), page);

  /// One day of the office, today where none is named.
  Future<Json> day([String? on]) => _told('day', {'on': ?on});

  // ─── What comes again ───

  Future<Json> schedules(Map<String, String> narrowed, int page) async =>
      byPages(await _told('schedules', {...narrowed, if (page > 1) 'page': page}), page);

  /// All that stand here, whatever page they are on: for whoever must know whether one of the same does.
  Future<Json> everySchedule() async {
    final first = await schedules(const {}, 1);
    final pages = (mapOf(first['meta'])['pages'] as num? ?? 1).toInt();
    final others = await Future.wait([
      for (var page = 2; page <= pages; page++) schedules(const {}, page),
    ]);

    return {
      ...first,
      'data': [
        for (final one in [first, ...others]) ...listOf(one['data']),
      ],
    };
  }

  /// `{…, before: [its last times]}`.
  Future<Json> schedule(int id) async => LastAnswers.recordOf(await _told('schedules/$id'));

  Future<Json> coming(int days) => _told('schedules/coming', {'days': days});

  Future<Json> heard(Map<String, String> narrowed, int page) async =>
      byPages(await _told('heard', {...narrowed, if (page > 1) 'page': page}), page);

  /// Who can be given a schedule, and in `meta.may` whether this reader may give them work at all.
  Future<Json> whom() => _desk.read('schedules/whom');

  /// What would fit who is at work here, and which of it stands already.
  Future<List<Json>> fits() async => rowsOf((await _desk.read('schedules/fits'))['data']);

  /// The next times a rhythm would have, `[{at, there}]`. Asking keeps nothing.
  Future<List<Json>> when(Json rhythm) async => rowsOf(
    (await _desk.read('schedules/when', {
      for (final MapEntry(:key, :value) in rhythm.entries) key: ?value,
    }))['data'],
  );

  Future<void> add(Json schedule) => _desk.post('schedules', schedule);

  /// What is another now, with `seen`: 409 where somebody changed it since.
  Future<void> change(int id, Json changed) => _desk.patch('schedules/$id', changed);

  /// `turn-on`, `pause`, `go-on` or `end`.
  Future<void> act(int id, String act, Json said) => _desk.post('schedules/$id/$act', said);

  Future<void> keepQuiet(String? from, String? until) =>
      _desk.put('schedules/quiet-hours', {'from': from, 'until': until});

  // ─── How the running stands ───

  Future<Json> health() => _told('health');

  /// The same over all offices, in numbers alone, for whoever administers the installation.
  Future<Json> running() =>
      _last.ask('running', () => WorkforceDesk.ofTheCenter(_desk.api).read('running'));
}
