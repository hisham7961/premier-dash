import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// The opportunities of one company, the feasibility papers on them, and what came of them.
class ChancesRepository {
  const ChancesRepository(this._desk);

  final StrategyDesk _desk;

  static const _at = 'opportunities';

  Future<Json> _one(String path, [Json? asked]) async =>
      mapOf((await _desk.read('$_at$path', asked))['data']);

  static Json _asked(Map<String, String> filters) => {
    for (final MapEntry(:key, :value) in filters.entries) key == 'q' ? 'words' : key: value,
  };

  /// `{types, stages, look, withheld}`: what they are narrowed by, and when the center looked last. It
  /// comes with every list, and a list can only be opened narrowed once its choices are known.
  Future<Json> around() async => mapOf((await _desk.read(_at, const {'per_page': 1}))['meta']);

  Future<Json> list(Map<String, String> filters, int page) =>
      _desk.read(_at, {..._asked(filters), 'page': page});

  /// The first of each stage, for every stage.
  Future<Json> board(Map<String, String> filters) => _desk.read('$_at/board', _asked(filters));

  Future<Json> lessons(int page) => _desk.read('$_at/lessons', {'page': page});

  /// It is looked with the next turn of the server.
  Future<void> lookNow() => _desk.post('$_at/looks');

  /// What a form chooses from. Only for whoever may prepare.
  Future<Json> choices() => _one('/choices');

  Future<void> begin(Json chance) => _desk.post(_at, chance);

  Future<Json> chance(int id) => _one('/$id');

  /// Every word on one names the [revision] that was read: somebody who was faster is not written over.
  Future<void> plan(int id, int revision, Json plan) =>
      _desk.patch('$_at/$id', {...plan, 'revision': revision});

  Future<void> move(int id, int revision, Json move) =>
      _desk.post('$_at/$id/moves', {...move, 'revision': revision});

  /// This one closes and points to [into], which goes on.
  Future<void> join(int id, int revision, {required int into, required String because}) =>
      _desk.post('$_at/$id/join', {'into': into, 'because': because, 'revision': revision});

  /// `approve` or `refuse`, bound to the digest of what was read. The server asks for the password.
  Future<void> answer(int id, int move, String answer, {required Object? digest, Object? note}) =>
      _desk.post('$_at/$id/moves/$move/$answer', {'digest': digest, 'note': ?note});

  Future<void> withdraw(int id, int move) => _desk.post('$_at/$id/moves/$move/withdraw');

  /// What is kept for the company and goes by these words. Only for whoever may prepare.
  Future<List<Json>> evidence(String words) async =>
      rowsOf((await _desk.read('$_at/evidence', {'words': words}))['data']);

  Future<void> addEvidence(int id, Json evidence) => _desk.post('$_at/$id/evidence', evidence);

  Future<void> giveTask(int id, Json task) => _desk.post('$_at/$id/tasks', task);

  Future<Json> followUp(int id) => _one('/$id/follow-up');

  Future<void> counted(int id, Json reading) => _desk.post('$_at/$id/readings', reading);

  Future<void> review(int id, int revision, Json review) =>
      _desk.post('$_at/$id/reviews', {...review, 'revision': revision});

  // ─── Papers ───

  Future<Json> papers(Map<String, String> filters, int page) =>
      _desk.read('$_at/papers', {..._asked(filters), 'page': page});

  /// The newest version, or the one that is named.
  Future<Json> paper(int id, [int? version]) =>
      _one('/papers/$id${version == null ? '' : '/versions/$version'}');

  /// One version as a file, made by the server in the language of the reader.
  Future<Json> makeFile(int paper, int version, String format) async => mapOf(
    (await _desk.post('$_at/papers/$paper/versions/$version/export', {'format': format}))['data'],
  );
}
