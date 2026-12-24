import '../../core/api_client.dart';
import '../../models/json.dart';
import '../../models/records.dart' show SearchAnswer;

/// Where a page of the strategic center asks from: one company, several beside one another, or the
/// installation, with what the page is narrowed to.
///
/// Every repository of the center is made of one and asks through it, so no request leaves without
/// the view it belongs to. It is what was in view when it was made: another view makes another desk,
/// and an answer to this one is never drawn under that.
///
/// ```dart
/// class BrandsRepository {
///   const BrandsRepository(this._desk);
///   final StrategyDesk _desk;
///   Future<Json> list({int page = 1}) => _desk.read('brands', {'page': page});
///   Future<Json> confirm(int id) => _desk.post('brands/$id/confirm');
/// }
/// ```
class StrategyDesk {
  const StrategyDesk.ofCompany(this.api, int this.company, {this.view = const {}})
    : companies = const [];

  const StrategyDesk.ofGroup(this.api, this.companies, {this.view = const {}}) : company = null;

  const StrategyDesk.ofTheCenter(this.api) : company = null, companies = const [], view = const {};

  final ApiClient api;

  /// The one company read, or null.
  final int? company;

  /// Several of them, by number. Empty where one is read, or none.
  final List<int> companies;

  /// What the page is narrowed to, as its parameters.
  final Map<String, String> view;

  bool get isOfAGroup => companies.isNotEmpty;

  /// The address of [path] at this desk.
  String at(String path) => switch (company) {
    final id? => '/strategy/companies/$id/$path',
    null when isOfAGroup => '/strategy/group/$path',
    null => '/strategy/center/$path',
  };

  /// What a request says beside its address.
  Map<String, dynamic> asking([Map<String, dynamic>? more]) => {
    ...view,
    if (isOfAGroup) 'entities': companies.join(','),
    ...?more,
  };

  Future<Map<String, dynamic>> read(String path, [Map<String, dynamic>? more]) =>
      api.get(at(path), query: asking(more));

  /// The address of something done at this desk. The server reads which companies it is about out of
  /// the address and never out of what is sent.
  String _doing(String path) =>
      isOfAGroup ? '${at(path)}?entities=${companies.join(',')}' : at(path);

  Future<Map<String, dynamic>> post(String path, [Map<String, dynamic>? body]) =>
      api.post(_doing(path), body: body ?? const {});

  Future<Map<String, dynamic>> put(String path, [Map<String, dynamic>? body]) =>
      api.put(_doing(path), body: body ?? const {});

  Future<Map<String, dynamic>> patch(String path, [Map<String, dynamic>? body]) =>
      api.patch(_doing(path), body: body ?? const {});

  Future<Map<String, dynamic>> delete(String path, [Map<String, dynamic>? body]) =>
      api.delete(_doing(path), body: body);

  @override
  String toString() => '${at('')}?${asking()}';
}

/// What belongs to the center itself: whether it is on, for whom, and what somebody may choose in it.
class StrategyCenterRepository {
  const StrategyCenterRepository(this._api);

  final ApiClient _api;

  StrategyDesk get _center => StrategyDesk.ofTheCenter(_api);

  static Map<String, dynamic> _data(Map<String, dynamic> answer) => mapOf(answer['data']);

  /// Whether the center is on, and the companies this reader can choose between in it.
  Future<Map<String, dynamic>> companies() async => _data(await _center.read('companies'));

  /// The switch of the center and of each company, with who turned it and why.
  Future<Map<String, dynamic>> switches() async => _data(await _center.read('switch'));

  /// Every permission of the center in words: `{key, name, name_ar, does, does_ar, is_sensitive}`.
  Future<List<Map<String, dynamic>>> permissions() async => [
    for (final row in listOf(_data(await _center.read('settings'))['permissions'])) mapOf(row),
  ];

  Future<void> turnCenter({required bool on, String? reason}) =>
      _center.put('switch', {'on': on, 'reason': ?reason});

  Future<void> turnCompany(int id, {required bool on, String? reason}) =>
      _center.put('companies/$id/switch', {'on': on, 'reason': ?reason});
}

/// What every page of the center asks of the company in view beside its own question.
class StrategyViewRepository {
  const StrategyViewRepository(this._desk);

  final StrategyDesk _desk;

  /// What the profile of the company names that its center can be narrowed to.
  Future<Map<String, dynamic>> choices() async => mapOf((await _desk.read('choices'))['data']);

  Future<SearchAnswer> search(String term) async =>
      SearchAnswer.from(await _desk.read('search', {'q': term}));

  /// The views this reader kept: `{id, name, page, view}`, a page by its id and what it is narrowed to.
  Future<List<Map<String, dynamic>>> views() async => [
    for (final row in listOf((await _desk.read('views'))['data'])) mapOf(row),
  ];

  Future<void> keep({
    required String name,
    required String page,
    required Map<String, String> view,
  }) => _desk.post('views', {'name': name, 'page': page, 'view': view});

  Future<void> drop(int id) => _desk.delete('views/$id');
}
