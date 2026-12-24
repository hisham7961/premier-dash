import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// The war room, what waits for somebody, the questions of a company with what became of them, and the
/// requests for a yes. A sentence arrives as `{key, text, text_ar}`, a list as `{data, meta}`.
class BoardRepository {
  const BoardRepository(this._desk);

  final StrategyDesk _desk;

  Future<Json> _one(String path, [Json? asked]) async =>
      mapOf((await _desk.read(path, asked))['data']);

  Future<Json> _list(String path, Map<String, String> filters, int page) =>
      _desk.read(path, {...filters, 'page': page});

  // ─── What waits ───

  /// Everything open to the reader unless [filters] say whose. What nobody holds is in no list of "mine".
  Future<Json> inbox(Map<String, String> filters, int page) =>
      _list('inbox', {'whose': 'all', ...filters}, page);

  /// That it was seen, put off until a day, or taken up again: `{put_off_until, note}`.
  Future<void> mark(Json entry, Json said) =>
      _desk.put('inbox/marks', {'kind': entry['kind'], 'record_id': entry['record_id'], ...said});

  /// Makes it a question of the kind [as]. The same thing twice is one.
  Future<Json> bring(Json entry, Json said) => _desk.post('inbox/decisions', {
    'kind': entry['kind'],
    'record_id': entry['record_id'],
    ...said,
  });

  /// One of its `answers`, at the address of the piece it belongs to. The desk knows whose company it is.
  Future<void> answer(Json act) =>
      _desk.post('${act['address']}'.replaceFirst(RegExp(r'^.*?/strategy/companies/\d+/'), ''));

  // ─── Requests for a yes ───

  Future<Json> requests(Map<String, String> filters, int page) => _list('requests', filters, page);

  Future<Json> request(int id) => _one('requests/$id');

  /// `approve` or `refuse`, bound to what was read: with its [digest].
  Future<void> answerRequest(int id, String how, {required String digest, Json said = const {}}) =>
      _desk.post('requests/$id/$how', {...said, 'seen_digest': digest});

  Future<void> withdrawRequest(int id, Json said) => _desk.post('requests/$id/withdraw', said);

  // ─── Questions ───

  /// What there is to choose from: `{kinds, goals, criteria, levers, measures, currency, may_see_money}`.
  Future<Json> material() => _one('board-material');

  /// Who may hold a question or answer for it.
  Future<List<Json>> people() async => rowsOf((await _desk.read('decisions/people'))['data']);

  Future<Json> decisions(Map<String, String> filters, int page) =>
      _list('decisions', filters, page);

  Future<Json> decision(int id) => _one('decisions/$id');

  Future<Json> ask(Json said) => _desk.post('decisions', said);

  /// Who has it, by when, how grave and why.
  Future<void> change(int id, Json said) => _desk.patch('decisions/$id', said);

  /// What is chosen, with the [revision] that was read. Refused where somebody wrote on it since.
  Future<void> write(int id, int revision, Json said) =>
      _desk.put('decisions/$id/version', {...said, 'revision': revision});

  /// `submit`, `withdraw`, `begin`, `resume`, `close`, `defer` or `reopen`.
  Future<void> turn(int id, String how, [Json said = const {}]) =>
      _desk.post('decisions/$id/$how', said);

  /// Calls the board. Answers with the meeting, or with the one that waits already.
  Future<Json> convoke(int id) => _desk.post('decisions/$id/sessions');

  Future<Json> differences(int id, {required String from, required String to}) =>
      _one('decisions/$id/differences', {'from': from, 'to': to});

  /// Whether what the board rested on says the same today. It reads the books and the law again.
  Future<Json> changes(int id) => _one('decisions/$id/changes');

  /// `{rows, withheld}`.
  Future<Json> evidence(int id) => _one('decisions/$id/evidence');

  Future<void> giveWork(int id, Json said) => _desk.post('decisions/$id/tasks', said);

  Future<void> tellOutcome(int id, [Json said = const {}]) =>
      _desk.post('decisions/$id/outcome', said);

  Future<void> writeLesson(int id, Json said) => _desk.post('decisions/$id/lessons', said);

  // ─── Meetings ───

  Future<Json> sessions(Map<String, String> filters, int page) =>
      _list('board-sessions', filters, page);

  Future<Json> session(int id) => _one('board-sessions/$id');

  /// `wrong`, `irrelevant`, `useful` or `incomplete`, one a person.
  Future<void> judge(int session, Json said) => _desk.put('board-sessions/$session/mark', said);

  Future<void> takeJudgingBack(int session) => _desk.delete('board-sessions/$session/mark');

  /// Has a model put it into words, one [voice] of it or the whole.
  Future<void> putIntoWords(int session, {required String? voice, required String language}) =>
      _desk.post('board-sessions/$session/words', {'voice': voice, 'language': language});

  Future<void> settle(int session, Json said) => _desk.post('board-sessions/$session/tasks', said);

  // ─── What came of it ───

  Future<Json> accountability() => _one('accountability');

  /// `approved` or `retired`.
  Future<void> reviewLesson(int id, String state, Json said) =>
      _desk.put('lessons/$id', {...said, 'state': state});

  /// Whether recommendations of its kind are told as less sure.
  Future<void> calibrate(int id, {required bool isTaken, Json said = const {}}) =>
      _desk.put('calibrations/$id', {...said, 'is_taken': isTaken});

  /// What the research found in some days as a file: `{id, download_url, some_are_withheld}`.
  Future<Json> report(Json said) async =>
      mapOf((await _desk.post('research-report', said))['data']);
}
