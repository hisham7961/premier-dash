import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// The markets of one company, what is known of them, papers on going into one, gaps, and who could help.
class MarketsRepository {
  const MarketsRepository(this._desk);

  final StrategyDesk _desk;

  Future<Json> _one(String path) async => mapOf((await _desk.read(path))['data']);

  /// These lists count their pages as `page` and `pages`; the lists of the phone read `current_page`.
  Future<Json> _list(String path, Json asked) async {
    final answer = await _desk.read(path, asked);
    final meta = mapOf(answer['meta']);

    return {
      ...answer,
      'meta': {...meta, 'current_page': meta['page'], 'last_page': meta['pages']},
    };
  }

  static Json _asked(
    Map<String, String> filters,
    int page, [
    Map<String, String> named = const {},
  ]) => {
    for (final MapEntry(:key, :value) in filters.entries)
      key == 'q' ? 'words' : named[key] ?? key: value,
    'page': page,
  };

  /// Every list a form or a filter chooses from, with the offers and the markets of the company.
  Future<Json> choices() => _one('markets/choices');

  Future<Json> markets(Map<String, String> filters, int page) =>
      _list('markets', _asked(filters, page));

  Future<Json> market(int id) => _one('markets/$id');

  /// `followed`, or `set_aside` with why.
  Future<void> decide(int market, String decision, {Object? because}) =>
      _desk.post('markets/$market/decision', {'decision': decision, 'because': ?because});

  Future<Json> readOfficial(int market) async =>
      mapOf((await _desk.post('markets/$market/reading'))['data']);

  /// What was written down in words. Numbers come with the market.
  Future<Json> words(int market, Map<String, String> filters, int page) =>
      _list('markets/$market/facts', {..._asked(filters, page), 'in_words': 1});

  Future<void> enterFact(int market, Json fact) => _desk.post('markets/$market/facts', fact);

  Future<Json> evidence(int market, int fact) => _one('markets/$market/facts/$fact/evidence');

  /// One measure over its years, a line for each source.
  Future<Json> series(int market, String measure) async =>
      mapOf((await _desk.read('markets/$market/series', {'measure': measure}))['data']);

  /// `data`, one for each offer, and `meta` with what the company could take on.
  Future<Json> offers(int market) => _desk.read('markets/$market/offers');

  /// What the warehouse holds of one offer, by the companies whose books it is in.
  Future<Json> stock(int market, Object? offer) async => mapOf(
    listOf(
      (await _desk.read('markets/$market/stock', {
        'offers': ['$offer'],
      }))['data'],
    ).firstOrNull,
  );

  /// At most twelve beside one another. [among] names them; otherwise the followed ones come first.
  Future<Json> comparison(Map<String, String> filters, {List<String> among = const []}) =>
      _desk.read('market-comparison', {...filters, if (among.isNotEmpty) 'markets': among});

  Future<Json> entries(Map<String, String> filters, int page) =>
      _list('market-entries', _asked(filters, page));

  Future<Json> entry(int id) => _one('market-entries/$id');

  Future<Json> version(int entry, int version) => _one('market-entries/$entry/versions/$version');

  /// `ready`, `draft` or `set_aside`, on the version somebody read. 409 where a newer one was written.
  Future<void> decideEntry(int entry, String decision, {required int onVersion, Object? because}) =>
      _desk.post('market-entries/$entry/decision', {
        'decision': decision,
        'on_version': onVersion,
        'because': ?because,
      });

  Future<void> giveTask(int entry, String ask, {String? detail, String? until}) => _desk.post(
    'market-entries/$entry/tasks',
    {'ask': ask, 'detail': ?detail, 'target_on': ?until},
  );

  /// `of` is the market: the frame has a filter of its own by the name of `market`.
  Future<Json> gaps(Map<String, String> filters, int page) =>
      _list('market-gaps', _asked(filters, page, const {'of': 'market'}));

  Future<Json> gap(int id) => _one('market-gaps/$id');

  Future<Json> enterGap(Json gap) async => mapOf((await _desk.post('market-gaps', gap))['data']);

  /// `confirmed`, or `set_aside` with why.
  Future<void> decideGap(int gap, String decision, {Object? because}) =>
      _desk.post('market-gaps/$gap/decision', {'decision': decision, 'because': ?because});

  /// `works_in` is the country they work in.
  Future<Json> partners(Map<String, String> filters, int page) =>
      _list('partners', _asked(filters, page, const {'works_in': 'country'}));

  Future<Json> partner(int id) => _one('partners/$id');

  /// The papers of the company that an answer about one can rest on. Their text is not in them.
  Future<Json> brought(int page) => _list('papers', {'page': page});

  /// `confirm`, or `reject` and `exclude` with why.
  Future<void> decidePartner(int partner, String decision, {Object? because}) =>
      _desk.post('partners/$partner/decision', {'decision': decision, 'because': ?because});

  Future<void> answerCheck(int partner, Object? point, Json answer) =>
      _desk.put('partners/$partner/checks/$point', answer);

  /// Papers, public pages and references of the law that may prove something.
  Future<Json> papers(Map<String, String> filters, int page) =>
      _list('market-papers', _asked(filters, page));
}
