import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// What a company looks for outside, what was found, what is left out and what is followed. A kind, a state
/// or a reason arrives as `{code, en, ar}`, and a list as `{data, meta}`.
class LookRepository {
  const LookRepository(this._desk);

  final StrategyDesk _desk;

  Future<Json> _one(String path) async => mapOf((await _desk.read(path))['data']);

  Future<Json> _list(String path, Map<String, String> filters, int page) =>
      _desk.read(path, {...filters, 'page': page});

  // ─── Research ───

  /// `{readiness, is_exploratory, kinds, public_words, ways, limits}`.
  Future<Json> research() => _one('research');

  /// What would be sent and read for [asked]. Nothing leaves for it.
  Future<Json> plan(Json asked) async => mapOf((await _desk.post('research/plan', asked))['data']);

  /// Begins it, or answers with the one of today that asked the same (`meta.is_new`).
  Future<Json> begin(Json asked) => _desk.post('research/runs', asked);

  Future<Json> runs(Map<String, String> filters, int page) => _list('research/runs', filters, page);

  Future<Json> run(int id) => _one('research/runs/$id');

  /// `again` or `stop`.
  Future<void> turnRun(int id, String how) => _desk.post('research/runs/$id/$how');

  /// Every search that left for the company, with its words.
  Future<Json> searches(int page) => _list('research/searches', const {}, page);

  // ─── What was found ───

  Future<Json> finds(Map<String, String> filters, int page) => _list('finds', filters, page);

  Future<Json> find(int id) => _one('finds/$id');

  /// `confirm`, `exclude` or `reject`, the last two with a reason.
  Future<void> decide(int find, String how, [Json said = const {}]) =>
      _desk.post('finds/$find/$how', said);

  /// `{party_id, because}`: who stays when the two become one.
  Future<void> join(int find, Json said) => _desk.post('finds/$find/same-as', said);

  /// `{evidence_id, right?, because}`.
  Future<void> correct(int find, Json said) => _desk.post('finds/$find/corrections', said);

  Future<void> followFind(int find) => _desk.post('finds/$find/watch');

  /// Works the fit of all of them out again.
  Future<void> matchAgain() => _desk.post('finds/match-again');

  // ─── What is left out ───

  /// The whole answer: `{in_force, lifted, kinds}`, a page of them.
  /// With `total` in the `meta`, and only what the profile leaves out comes on the first page alone.
  Future<Json> exclusions([int page = 1]) => _desk.read('exclusions', {'page': page});

  Future<void> leaveOut(Json said) => _desk.post('exclusions', said);

  Future<void> letIn(int exclusion) => _desk.post('exclusions/$exclusion/lift');

  // ─── What is followed ───

  /// `data`, and in `meta` every choice of the forms.
  Future<Json> watchlists() => _desk.read('watchlists');

  /// The whole answer, for the choices in its `meta`.
  Future<Json> watchlist(int id) => _desk.read('watchlists/$id');

  Future<Json> makeList(Json said) async => mapOf((await _desk.post('watchlists', said))['data']);

  /// With the `version` that was read. Refused where somebody changed it since.
  Future<void> changeList(int id, Json said) => _desk.put('watchlists/$id', said);

  /// `watched`, `paused` with a reason, or `stopped`.
  Future<void> turnList(int id, String state, {String? because}) =>
      _desk.post('watchlists/$id/state', {'state': state, 'because': ?because});

  Future<void> follow(int list, Json said) => _desk.post('watchlists/$list/items', said);

  /// The whole answer, for the choices in its `meta`.
  Future<Json> watched(int id) => _desk.read('watched/$id');

  Future<void> changeWatched(int id, Json said) => _desk.put('watched/$id', said);

  /// `watched`, `snoozed` with `until`, `paused` with `because`, or `stopped`.
  Future<void> turnWatched(int id, String state, [Json said = const {}]) =>
      _desk.post('watched/$id/state', {...said, 'state': state});

  /// Has it visited in a moment.
  Future<void> lookNow(int id) => _desk.post('watched/$id/look');

  Future<Json> changes(Map<String, String> filters, int page) =>
      _list('watch-changes', filters, page);

  /// Every change of one watched thing, fifty at a time and the latest first.
  Future<List<Json>> history(int item, int page) async => rowsOf(
    (await _desk.read('watch-changes', {'item_id': item, 'per_page': 50, 'page': page}))['data'],
  );

  /// What a change rests on, as `{rows, withheld}`.
  Future<Json> evidenceOf(int change) async =>
      mapOf((await _one('watch-changes/$change'))['evidence']);

  /// `{stands, cost, items}`, what needs attention first.
  Future<Json> coverage() => _one('coverage');
}
