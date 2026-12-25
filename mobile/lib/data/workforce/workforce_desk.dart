import '../../core/api_client.dart';
import '../../models/json.dart';
import '../../models/records.dart' show SearchAnswer;
import '../center_desk.dart';

/// Where a page of the AI Workforce Center asks from: one office, one person over all their offices, or
/// the installation.
///
/// ```dart
/// class OrdersRepository {
///   const OrdersRepository(this._desk);
///   final WorkforceDesk _desk;
///   Future<Json> list(Map<String, String> filters, int page) =>
///       _desk.read('orders', {...filters, 'page': page});
///   Future<Json> close(int id, int seen) => _desk.post('orders/$id/close', {'lock_version': seen});
/// }
/// ```
class WorkforceDesk extends CenterDesk {
  const WorkforceDesk.ofOffice(this.api, int this.office, {this.view = const {}}) : _isMine = false;

  /// What is the reader's own, whichever office it is in.
  const WorkforceDesk.ofMine(this.api, {this.view = const {}}) : office = null, _isMine = true;

  const WorkforceDesk.ofTheCenter(this.api) : office = null, view = const {}, _isMine = false;

  @override
  final ApiClient api;

  /// The office behind whose door it asks, or null.
  final int? office;
  final bool _isMine;

  /// What the page is narrowed to, as its parameters.
  final Map<String, String> view;

  @override
  String at(String path) => switch (office) {
    final id? => '/workforce/offices/$id/$path',
    null when _isMine => '/workforce/mine/$path',
    null => '/workforce/center/$path',
  };

  @override
  Map<String, dynamic> asking([Map<String, dynamic>? more]) => {...view, ...?more};
}

/// What belongs to the center itself: whether it is on, and the offices somebody may know of.
class WorkforceCenterRepository {
  const WorkforceCenterRepository(this._api);

  final ApiClient _api;

  WorkforceDesk get _center => WorkforceDesk.ofTheCenter(_api);

  /// `{on, may, offices}`: a company without an office is among them, and each says why it is closed.
  Future<Map<String, dynamic>> offices() async => mapOf((await _center.read('offices'))['data']);

  Future<void> turnCenter({required bool on, String? reason}) =>
      _center.put('switch', {'on': on, 'reason': ?reason});

  /// An office for one company, or for several with a name in both languages.
  Future<void> open(List<int> companies, {String? name, String? nameAr}) =>
      _center.post('offices', {'legal_entities': companies, 'name_en': ?name, 'name_ar': ?nameAr});

  /// `on`, `off`, `paused` or `stopped`.
  Future<void> turnOffice(int id, String state, {String? reason}) =>
      WorkforceDesk.ofOffice(_api, id).put('state', {'state': state, 'reason': ?reason});
}

/// What the frame asks of the office in view.
class OfficeViewRepository {
  const OfficeViewRepository(this._desk);

  final WorkforceDesk _desk;

  /// What its pages can be narrowed to: `{department: [{value, name, name_ar}], role: […]}`.
  Future<Map<String, dynamic>> choices() async => mapOf((await _desk.read('choices'))['data']);

  Future<SearchAnswer> search(String term) async =>
      SearchAnswer.from(await _desk.read('search', {'q': term}));

  /// The views this reader kept: `{id, name, page, view}`.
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
