import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// How a company stands in public: its sites, its channels, the pages of others that name it, the score that
/// is worked out of them, and what is advised. Nothing here publishes, sends or schedules anything.
class PresenceRepository {
  const PresenceRepository(this._desk);

  final StrategyDesk _desk;

  static Json? _asked(Map<String, Object?> said) => said.isEmpty ? null : said;

  /// A list as `CenterList` asks for it. What somebody typed is called `words` by the server, and the number
  /// of its last page `pages`. What the keys in a row are called stands beside the list, for the rows of that
  /// page alone, so it goes with each of them.
  Future<Json> _list(
    String path,
    Map<String, String> filters,
    int page, [
    Json more = const {},
  ]) async {
    final answer = await _desk.read('presence/$path', {
      for (final MapEntry(key: name, :value) in filters.entries)
        name == 'q' ? 'words' : name: value,
      ...more,
      'page': page,
    });
    final meta = mapOf(answer['meta']);

    return {
      ...answer,
      if (meta['called'] != null)
        'data': [
          for (final row in rowsOf(answer['data'])) {...row, 'called': meta['called']},
        ],
      'meta': {...meta, 'current_page': meta['page'] ?? page, 'last_page': meta['pages'] ?? 1},
    };
  }

  /// The answer with what the keys in it are called (`meta.called`).
  Future<Json> _whole(String path, [Json? asked]) => _desk.read('presence/$path', asked);

  Future<Json> home() async => mapOf((await _desk.read('presence'))['data']);

  Future<Json> site(int id) async => mapOf((await _whole('sites/$id'))['data']);

  Future<Json> pages(int site, Map<String, String> filters) =>
      _whole('sites/$site/pages', _asked(filters));

  /// A site or a channel, of ours or of a competitor. It is done in the background.
  Future<void> look(int place) => _desk.post('presence/places/$place/look');

  /// Asked for none, the server gives what is open. `all` is a state of its own.
  Future<Json> findings(Map<String, String> filters, int page, {int? site}) =>
      _list('findings', filters, page, {'place': ?site});

  Future<Json> finding(int id) async => mapOf((await _whole('findings/$id'))['data']);

  Future<void> decideFinding(int id, String decision, {String? because}) =>
      _desk.post('presence/findings/$id/decision', {'decision': decision, 'because': ?because});

  Future<Json> channels() => _whole('channels');

  Future<Json> channel(int id) => _whole('channels/$id');

  Future<Json> posts(int channel, Map<String, String> filters, int page) =>
      _list('channels/$channel/posts', filters, page);

  Future<Json> exports(int channel, int page) => _list('channels/$channel/exports', const {}, page);

  Future<Json> mentions(Map<String, String> filters, int page) => _list('mentions', filters, page);

  Future<Json> mention(int id) => _whole('mentions/$id');

  Future<void> nameAPage(String address) => _desk.post('presence/mentions', {'address': address});

  Future<void> decideMention(int id, String state, {String? because}) =>
      _desk.post('presence/mentions/$id/decision', {'state': state, 'because': ?because});

  Future<void> suggestCompany(int mention, String name) =>
      _desk.post('presence/mentions/$mention/party', {'name': name});

  Future<Json> score(int days) async => mapOf((await _whole('score', {'days': days}))['data']);

  Future<Json> advice(Map<String, String> filters, int page) => _list('advice', filters, page);

  Future<Json> oneAdvice(int id) => _whole('advice/$id');

  Future<void> moveAdvice(int id, String state, {String? because}) =>
      _desk.post('presence/advice/$id/state', {'state': state, 'because': ?because});

  Future<void> keepDraft(int advice, {required String text, required String language}) =>
      _desk.put('presence/advice/$advice/draft', {'text': text, 'language': language});

  Future<void> wordDraft(int advice, String language) =>
      _desk.post('presence/advice/$advice/draft/wording', {'language': language});

  /// Who a task can be given to.
  Future<List<Json>> people(int advice) async =>
      rowsOf((await _whole('advice/$advice/people'))['data']);

  Future<void> openTask(int advice, Json said) => _desk.post('presence/advice/$advice/task', said);

  /// [of] is `findings`, `mentions` or `advice`.
  Future<void> keepLaw(String of, int id, String? link) =>
      _desk.put('presence/$of/$id/law-link', {'link': link});

  /// [of] is `finding`, `mention` or `score`.
  Future<Json> evidence(String of, int id) async =>
      mapOf((await _whole('evidence', {'of': of, 'id': id}))['data']);
}
