import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// The control tower, the briefs of a company, how one person is told of them, and their own meetings.
class OfficeRepository {
  const OfficeRepository(this._desk);

  final StrategyDesk _desk;

  Future<Json> _data(String path, [Json? ask]) async =>
      mapOf((await _desk.read('office/$path', ask))['data']);

  Future<Json> _done(String path, [Json? body]) async =>
      mapOf((await _desk.post('office/$path', body))['data']);

  /// Kept for some minutes. [again] works it out from what is there now.
  Future<Json> tower(int days, {bool again = false}) =>
      _data('tower', {'days': days, if (again) 'again': 1});

  /// The towers of the companies in view, some on each page: `data` and `meta`.
  Future<Json> towers(int days, int page) =>
      _desk.read('office/tower', {'days': days, 'page': page});

  Future<Json> today() => _data('today');

  Future<Json> briefs(Map<String, String> filters, int page) =>
      _desk.read('office/briefs', {...filters, 'page': page});

  Future<Json> brief(int id) => _data('briefs/$id');

  /// Asks for one to be written: `{kind, slot, from, to}`. A worker writes it.
  Future<Json> write(String kind, Object? on) => _done('briefs', {'kind': kind, 'on': ?on});

  /// What became of one that was asked for: `meta.asked`, and the brief once it is there.
  Future<Json> written(Object? kind, Object? slot) =>
      _desk.read('office/briefs', {'kind': kind, 'slot': slot, 'per_page': 1});

  Future<void> takeOn(Object? brief) => _done('briefs/$brief/acknowledge');

  Future<void> giveTask(Object? brief, Json body) => _done('briefs/$brief/tasks', body);

  Future<void> bringDecision(Object? brief, Json body) => _done('briefs/$brief/decisions', body);

  /// `{text, language, written_at}`, kept nowhere.
  Future<Json> words(Object? brief, String language) =>
      _done('briefs/$brief/words', {'language': language});

  /// The brief as one of the reader's own reports: `{id, format, status, download_url}`.
  Future<Json> file(Object? brief, String format) =>
      _done('briefs/$brief/report', {'format': format});

  /// Who may stand in or be given work.
  Future<List<Json>> people() async => rowsOf((await _desk.read('office/people'))['data']);

  Future<Json> settings() => _data('settings');

  /// Keeps what is named here. What is not named stays as it is.
  Future<void> set(Json changed) => _desk.put('office/settings', changed);

  Future<Json> sent(int page) => _desk.read('office/sent', {'page': page});

  Future<List<Json>> meetings() async => rowsOf((await _desk.read('office/meetings'))['data']);

  /// Over the latest daily brief.
  Future<Json> meet(String language) => _done('meetings', {'language': language});

  Future<Json> meeting(int id) => _data('meetings/$id');

  Future<void> layBeside(int meeting, int report) =>
      _done('meetings/$meeting/reports', {'export_id': report});

  /// Which conversation of the reader's belongs to the meeting. The assistant keeps the conversation itself.
  Future<void> keepConversation(int meeting, int conversation) =>
      _desk.put('office/meetings/$meeting/conversation', {'conversation_id': conversation});

  Future<void> end(int meeting) => _done('meetings/$meeting/end');
}

/// What presses in the towers of the companies a dashboard is about.
Future<Json> pressingAt(StrategyDesk center, List<int> companies) async =>
    mapOf((await center.read('pressing', {'companies': companies}))['data']);
