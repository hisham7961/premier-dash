import '../../models/json.dart';
import '../../models/papers.dart' show Json, rowsOf;
import 'enterprise_desk.dart';

/// What happened at the sources of a company, what follows of each kind, and what providers told by themselves.
class HubRepository {
  const HubRepository(this._desk);

  final EnterpriseDesk _desk;

  Future<Json> events(Map<String, String> narrowed, int page) =>
      _desk.read('events', {...narrowed, 'page': '$page'});

  Future<Json> event(int id) async => mapOf((await _desk.read('events/$id'))['data']);

  /// What would come of playing these again, before anybody is asked why.
  Future<Json> foresee(List<int> events) async =>
      mapOf((await _desk.post('events/foresee', {'events': events}))['data']);

  Future<void> again(List<int> events, String why, String? hearer) =>
      _desk.post('events/again', {'events': events, 'why': why, 'hearer': hearer});

  Future<Json> follows() => _desk.read('event-follows');

  /// Null in [follows] goes back to what is usual.
  Future<void> choose(String type, List<String>? follows, [String? from]) =>
      _desk.put('event-follows/$type', {'follows': follows, if (follows != null) 'from': from});

  Future<Json> doors() => _desk.read('hooks');

  Future<void> move(Json hook, String state) => _desk.put('hooks/${hook['id']}/state', {
    'state': state,
    'lock_version': hook['lock_version'],
  });

  Future<Json> messages(Map<String, String> narrowed, int page) =>
      _desk.read('messages', {...narrowed, 'page': '$page'});

  Future<void> workOffAgain(Json message, String why) =>
      _desk.post('messages/${message['id']}/again', {'why': why});

  static List<int> numbersOf(Iterable<Json> events) => [for (final one in events) idOf(one['id'])];

  static List<Json> hearersOf(Json from) => rowsOf(from['hearers']);
}
