/// What people and AI employees write to each other, the meetings of an office with their minutes, and the
/// assistant of whoever reads. What is said to an employee goes through the one conversation of the app.
library;

import '../../core/api_client.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import 'orders_repository.dart';
import 'workforce_desk.dart';

class TalkRepository {
  const TalkRepository(this._desk);

  final WorkforceDesk _desk;

  int? get office => _desk.office;
  OrdersRepository get work => OrdersRepository(_desk);

  // ─── Messages ───

  /// `box`, `kind` and what it is about (`order`, `project`, `department`, `meeting`, `employee`).
  Future<Json> messages(Map<String, String> narrowed, int page, {int? most}) async => byPages(
    await _desk.read('messages', {...narrowed, if (page > 1) 'page': page, 'per_page': ?most}),
    page,
  );

  /// `{id, thread, may}`. Opening it is what reads it: whatever of it lay unread in this inbox is marked, and
  /// one that could not be is marked when it is opened again.
  Future<Json> thread(int id) async {
    final told = mapOf((await _desk.read('messages/$id'))['data']);
    for (final one in rowsOf(told['thread'])) {
      final mine = mapOrNull(one['in_your_inbox']);
      if (mine != null && mine['read_at'] == null) _read(one['id'] as int).ignore();
    }

    return told;
  }

  Future<void> _read(int id) => _desk.post('messages/$id/read');

  Future<void> write(Json message) => _desk.post('messages', message);

  // ─── Meetings ───

  /// `state` is `coming`, `past` or one state.
  Future<Json> meetings(Map<String, String> narrowed, int page) async => byPages(
    await _desk.read('meetings', {
      for (final MapEntry(:key, :value) in narrowed.entries) key == 'q' ? 'words' : key: value,
      if (page > 1) 'page': page,
    }),
    page,
  );

  /// Those that run in this moment. Of one that is not open to the reader it says no more than that it runs.
  Future<List<Json>> now() async => rowsOf((await _desk.read('meetings/now'))['data']);

  Future<Json> meeting(int id) async => mapOf((await _desk.read('meetings/$id'))['data']);

  Future<Json> call(Json meeting) async => mapOf((await _desk.post('meetings', meeting))['data']);

  /// Something done in a meeting: `join`, `leave`, `open`, `end`, `items` and the others of its `may`.
  Future<void> act(int id, String act, [Json body = const {}]) =>
      _desk.post('meetings/$id/$act', body);

  // ─── The talk with an employee, and the assistant of the reader ───

  /// `{who, context, doing, held_up, done, has_more, cost, may, why_not}`.
  Future<Json> talkWith(int deployment) async =>
      mapOf((await _desk.read('employees/$deployment/talk'))['data']);

  Future<Json> assistant() async => mapOf((await _desk.read('assistant'))['data']);
  Future<void> askForAssistant() => _desk.post('assistant');

  /// The whole list of what it may use. What is not in it is taken away.
  Future<void> allow(List<String> permissions) =>
      _desk.put('assistant', {'permissions': permissions});

  // ─── What can be pointed to ───

  /// Work, meetings and, with [results], results by their words, as `(kind, id, title)`. A source that fails
  /// leaves out its own kind; where all of them do, the search did.
  Future<List<(String, int, String)>> records(String words, {required bool results}) async {
    ApiException? failed;
    Future<List<(String, int, String)>> from(
      String kind,
      String path,
      (Object?, Object?) Function(Json row) named, [
      Json more = const {},
    ]) async {
      try {
        final found = await _desk.read(path, {'words': words, 'per_page': 8, ...more});

        return [
          for (final row in rowsOf(found['data']))
            if (named(row) case (final int id, final String title)) (kind, id, title),
        ];
      } on ApiException catch (cause) {
        failed = cause;

        return const [];
      }
    }

    final found = await Future.wait([
      if (results) from('result', 'results', (row) => (row['id'], row['title'])),
      from('order', 'tasks', (row) => (row['order_id'], row['title']), {'part': 'all'}),
      from('meeting', 'meetings', (row) => (row['id'], row['subject'])),
    ]);
    if (failed case final cause? when found.every((some) => some.isEmpty)) throw cause;

    return [for (final some in found) ...some];
  }
}
