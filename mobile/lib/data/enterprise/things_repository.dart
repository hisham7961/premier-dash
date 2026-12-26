import '../../models/json.dart';
import '../../models/papers.dart' show Json, rowsOf;
import 'enterprise_desk.dart';

/// Which things are one: the open questions of a company, their answers, and what a thing is made of. What is
/// answered is sent with the state that was read, and refused where it changed since.
class ThingsRepository {
  const ThingsRepository(this._desk);

  final EnterpriseDesk _desk;

  Future<Json> matches(Map<String, String> narrowed, int page) =>
      _desk.read('matches', {...narrowed, 'page': '$page'});

  Future<Json> match(int id) async => mapOf((await _desk.read('matches/$id'))['data']);

  Future<Json> thing(int id) async => mapOf((await _desk.read('things/$id'))['data']);

  /// Those of a kind that go by these words.
  Future<List<Json>> find(String kind, String words) async =>
      rowsOf((await _desk.read('things', {'kind': kind, 'search': words}))['data']);

  Future<void> look() => _desk.post('matches/look');

  Future<void> answer(Json match, String why, {required bool yes}) => _desk.post(
    'matches/${match['id']}/${yes ? 'confirm' : 'reject'}',
    {'why': why, 'lock_version': match['lock_version']},
  );

  Future<void> answerAll(List<Json> matches, String why, {required bool yes}) =>
      _desk.post('matches/several', {
        'why': why,
        'yes': yes,
        'matches': [
          for (final one in matches) {'id': one['id'], 'lock_version': one['lock_version']},
        ],
      });

  Future<void> another(Json match, int thing, String why) => _desk.post(
    'matches/${match['id']}/another',
    {'why': why, 'lock_version': match['lock_version'], 'thing': thing},
  );

  Future<void> split(Json thing, List<int> parts, String why) => _desk.post(
    'things/${thing['id']}/split',
    {'why': why, 'lock_version': thing['lock_version'], 'parts': parts},
  );

  Future<void> join(Json thing, Json other, String why) =>
      _desk.post('things/${thing['id']}/join', {
        'why': why,
        'lock_version': thing['lock_version'],
        'with': other['id'],
        'with_lock_version': other['lock_version'],
      });

  Future<void> undo(Json change, String why) => _desk.post('things/changes/${change['id']}/undo', {
    'why': why,
    'lock_version': change['lock_version'],
  });
}
