import '../../models/json.dart';
import '../../models/papers.dart';
import 'strategy_desk.dart';

/// How the public web is read, for all companies together: the ways to it, the lists, the sites and the
/// pages that were read.
class WebSourcesRepository {
  const WebSourcesRepository(this._desk);

  final StrategyDesk _desk;

  Future<Json> _one(String path) async => mapOf((await _desk.read(path))['data']);

  /// `{is_allowed_here, is_paused, may_manage, adapters, services, lists, known_lists, counts}`.
  Future<Json> sources() => _one('sources');

  /// `data` and `meta`, which also names the kinds a site can be of and the reasons it is closed for.
  Future<Json> sites(Map<String, String> filters, int page) =>
      _desk.read('sources/sites', {...filters, 'page': page});

  Future<Json> site(int id) => _one('sources/sites/$id');

  Future<Json> page(int id) => _one('sources/pages/$id');

  /// Nothing is read or searched for anybody until it goes on.
  Future<void> pause({required bool isPaused}) => _desk.put('sources/pause', {'paused': isPaused});

  /// Asks for the password, as every change of a way does.
  Future<void> turnWay(Object? way, {required bool isOn}) =>
      _desk.put('sources/adapters/$way', {'is_on': isOn});

  Future<void> forgetKey(Object? way) =>
      _desk.put('sources/adapters/$way', {'secret': null, 'is_on': false});

  Future<void> lookAtTheBrowser() => _desk.post('sources/browser/look');

  /// Takes over a list that is offered, as it is offered.
  Future<void> takeList(Json list) => _desk.post('sources/lists', list);

  Future<void> turnList(int id, {required bool isOn}) =>
      _desk.put('sources/lists/$id', {'is_on': isOn});

  Future<void> removeList(int id) => _desk.delete('sources/lists/$id');

  /// `open`, `paused` or `excluded`, the last two with a reason.
  Future<void> stand(int site, String standing, {String? because}) =>
      _desk.put('sources/sites/$site/standing', {'standing': standing, 'because': ?because});

  /// Closes a site nothing was ever read of as well.
  Future<void> close(String host, {required String because, required bool withSubdomains}) =>
      _desk.post('sources/sites', {
        'host': host,
        'because': because,
        'with_subdomains': withSubdomains,
        'standing': 'excluded',
      });

  /// Has the words of its facts put into the reader's language, beside the original.
  Future<void> translate(int page, String language) =>
      _desk.post('sources/pages/$page/translation', {'language': language});
}
