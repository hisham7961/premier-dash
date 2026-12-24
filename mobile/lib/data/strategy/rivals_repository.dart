import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// Who competes with a company, what they offer beside what it offers, what changed at them, what may follow
/// and what was done about it.
class RivalsRepository {
  const RivalsRepository(this._desk);

  final StrategyDesk _desk;

  Future<Json> _one(String path, [Json? asked]) async =>
      mapOf((await _desk.read(path, asked))['data']);

  /// A list as `CenterList` asks for it. What somebody typed is called `words` by the server.
  Future<Json> _list(String path, Map<String, String> filters, int page, [Json more = const {}]) =>
      _desk.read(path, {
        for (final MapEntry(key: name, :value) in filters.entries)
          name == 'q' ? 'words' : name: value,
        ...more,
        'page': page,
      });

  /// `meta` says what the company does not know of itself yet (`readiness.gaps`).
  Future<Json> rivals(Map<String, String> filters, int page) => _list('rivals', filters, page);

  Future<Json> rival(int id) => _one('rivals/$id');

  /// Those that stand among several products, services and plans, `offers` for what is on offer now.
  Future<Json> items(int rival, Map<String, String> filters, int page, {bool isOnOffer = false}) =>
      _list('rivals/$rival/items', filters, page, {if (isOnOffer) 'offers': 1});

  /// One of them with every reading of its price, the oldest first.
  Future<Json> item(int rival, int id) => _one('rivals/$rival/items/$id');

  /// [side] is one side of them only.
  Future<Json> sightings(int rival, Map<String, String> filters, int page, {String? side}) =>
      _list('rivals/$rival/sightings', filters, page, {'dimension': ?side ?? filters['dimension']});

  /// `{rows, withheld}` of an `item`, a `price`, a `sighting` or a `change`.
  Future<Json> evidence(int rival, String of, Object? id) =>
      _one('rivals/$rival/evidence', {'of': of, 'id': id});

  Future<Json> name(Json said) async => mapOf((await _desk.post('rivals', said))['data']);

  Future<Json> say(int rival, Json said) async =>
      mapOf((await _desk.patch('rivals/$rival', said))['data']);

  /// `confirm`, `exclude`, `reject` or `merge`. The answer is the record that stands afterwards, which after
  /// joining two is the other one.
  Future<Json> decide(int rival, String decision, {String? because, int? into}) async => mapOf(
    (await _desk.post('rivals/$rival/decision', {
      'decision': decision,
      'because': ?because,
      'into': ?into,
    }))['data'],
  );

  /// Has their pages read now. Answers with what is said of that.
  Future<Json> readNow(int rival) async =>
      mapOf((await _desk.post('rivals/$rival/reading'))['data']);

  Future<void> follow(int rival, Json page) => _desk.post('rivals/$rival/pages', page);

  Future<void> leave(int rival, int page) => _desk.delete('rivals/$rival/pages/$page');

  /// `data {rows, rivals}` and `meta`, which names what can be chosen. What is not chosen is left to the
  /// server, which takes no empty list.
  Future<Json> beside({
    List<String> offers = const [],
    List<String> rivals = const [],
    String price = 'list',
  }) => _desk.read('rival-comparisons', _chosen(offers, rivals, price));

  /// The prices of theirs for one offer of ours over [months], each as it was recorded.
  Future<Json> series(
    String offer,
    List<String> rivals, {
    String price = 'list',
    int months = 24,
  }) => _one('rival-comparisons/series', {
    ..._chosen([offer], rivals, price),
    'months': months,
  });

  static Json _chosen(List<String> offers, List<String> rivals, String price) => {
    for (final (at, key) in offers.indexed) 'offers[$at]': key,
    for (final (at, id) in rivals.indexed) 'rivals[$at]': id,
    'price': price,
  };

  Future<Json> matches(Map<String, String> filters, int page) =>
      _list('rival-matches', filters, page);

  /// `exact`, `substitute` or `refused`, the last with why.
  Future<void> judge({
    required Object? offer,
    required Object? item,
    required String verdict,
    String? because,
  }) => _desk.put('rival-matches', {
    'offer': offer,
    'item': item,
    'verdict': verdict,
    'because': ?because,
  });

  Future<Json> changes(Map<String, String> filters, int page, {int? rival}) =>
      _list('rival-changes', filters, page, {'rival': ?rival});

  Future<Json> outlooks(Map<String, String> filters, int page, {int? rival}) =>
      _list('rival-outlooks', filters, page, {'rival': ?rival});

  /// What a `change` or an `outlook` may come to for the company: `data`, and in `meta` whether some of its
  /// figures are not this reader's. [suppose] is a case of one's own in place of the usual ones.
  Future<Json> effect(String of, int id, {RivalCase? suppose}) => _desk.read(
    'rival-${of}s/$id/effect',
    suppose == null
        ? null
        : {
            'suppose[0][volume]': 0,
            'suppose[1][volume]': suppose.volume,
            'suppose[1][price]': suppose.price,
          },
  );

  /// Has somebody look at it again, as a task.
  Future<void> watch(int outlook, {String? until}) =>
      _desk.post('rival-outlooks/$outlook/watch', {'until': ?until});

  Future<Json> answers(Map<String, String> filters, int page) =>
      _list('rival-responses', filters, page);

  Future<Json> answer(int id) => _one('rival-responses/$id');

  /// Writes down what somebody chose to do about a `change` or an `outlook`, with the case it was weighed by.
  Future<Json> choose(String of, int id, Json said, {RivalCase? suppose}) async => mapOf(
    (await _desk.post('rival-responses', {
      of: id,
      ...said,
      if (suppose != null)
        'suppose': [
          {'volume': 0, 'price': 0},
          {'volume': suppose.volume, 'price': suppose.price},
        ],
    }))['data'],
  );

  /// `carried_out`, `looked_at` or `dropped`.
  Future<void> move(int answer, String to, Json said) =>
      _desk.patch('rival-responses/$answer', {'state': to, ...said});
}

/// How far our sales and our own price are supposed to move, in percent.
typedef RivalCase = ({int volume, int price});
