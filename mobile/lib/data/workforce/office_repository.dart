/// The picture of an office, whoever is in it, its rooms and how somebody looks there.
library;

import '../../models/json.dart';
import '../../models/papers.dart' show Json, rowsOf;
import 'workforce_desk.dart';

class OfficeRepository {
  const OfficeRepository(this._desk);

  final WorkforceDesk _desk;

  /// The whole picture, as it stands now.
  Future<Json> now() async => mapOf((await _desk.read('now'))['data']);

  /// What is another since the picture with these two signs.
  Future<Json> after(int seq, String? known) async =>
      mapOf((await _desk.read('events', {'after': '$seq', 'known': ?known}))['data']);

  /// Everything about one who is seen: `d12` an employee, `u7` a colleague.
  Future<Json> figure(String id) async => mapOf((await _desk.read('figures/$id'))['data']);

  Future<void> callOff(int order, int seen, String why) =>
      _desk.post('orders/$order/cancel', {'seen': seen, 'why': why});

  /// The houses of all offices the reader may open, however many pages they fill.
  Future<List<Json>> houses() async {
    final mine = WorkforceDesk.ofMine(_desk.api);
    final first = await mine.read('houses');
    final last = (mapOf(first['meta'])['last_page'] as num?)?.toInt() ?? 1;
    final rest = await Future.wait([
      for (var page = 2; page <= last; page++) mine.read('houses', {'page': '$page'}),
    ]);
    return [
      for (final answer in [first, ...rest]) ...rowsOf(answer['data']),
    ];
  }

  /// The house itself, who sits where in it, and what of it the reader may change.
  Future<Json> layout() async => mapOf((await _desk.read('layout'))['data']);

  /// Another desk for somebody: a free one, or with null whichever the office chooses. Gives the house after it.
  Future<Json> seat(String who, String? seat) async =>
      mapOf((await _desk.put('layout/seats', {'who': who, 'seat': seat}))['data']);

  /// Two change places.
  Future<Json> exchange(String who, String other) async =>
      mapOf((await _desk.post('layout/seats/exchange', {'who': who, 'with': other}))['data']);

  /// One page of the versions of the house, `{data, meta}`, the newest first.
  Future<Json> versions(int page) => _desk.read('layout/versions', {'page': '$page'});

  /// What lies between two versions.
  Future<Json> compared(int from, int to) async =>
      mapOf((await _desk.read('layout/compare', {'from': '$from', 'to': '$to'}))['data']);

  Future<Json> employeeLook(int deployment, int seen, Json look) async => mapOf(
    (await _desk.put('deployments/$deployment/look', {'lock_version': seen, 'look': look}))['data'],
  );

  Future<Json> employee(int deployment) async =>
      mapOf((await _desk.read('deployments/$deployment'))['data']);

  /// How the reader looks in every office they are a colleague of. At a desk of `mine`.
  Future<Json> myLook() async => mapOf((await _desk.read('look'))['data']);
  Future<Json> wear(Json look) async => mapOf((await _desk.put('look', {'look': look}))['data']);
}
