import '../../models/json.dart';
import '../../models/papers.dart' show Json;
import 'enterprise_desk.dart';

/// What is improved and what it is worth, and money that seems to be missing. What is done is sent with the state
/// that was read.
class ImprovementsRepository {
  const ImprovementsRepository(this._desk);

  final EnterpriseDesk _desk;

  Future<Json> one(int id) => _one('improvements/$id');

  /// What somebody chooses from: people, figures, causes, and the other open ones.
  Future<Json> choices() => _one('improvements/choices');

  /// The new one, or the one there is for the same cause and the same thing.
  Future<Json> begin(Json said) async =>
      mapOf(mapOf(await _desk.post('improvements', said))['data']);

  /// One step of the road, by the address it has under the improvement.
  Future<void> act(Json one, String step, [Json said = const {}]) =>
      _desk.post('improvements/${one['id']}/$step', {...said, 'lock_version': one['lock_version']});

  Future<Json> leak(int id) => _one('leaks/$id');

  /// The one improvement that follows it. [kind] is `leak`, or `case` for a difference of the money.
  Future<Json> follow(String kind, int id) async => mapOf(
    mapOf(await _desk.post('leaks/follow', {'kind': kind, 'id': id, 'area': 'treasury'}))['data'],
  );

  Future<void> letGo(Json leak, Json said) =>
      _desk.post('leaks/${leak['id']}/accept', {...said, 'lock_version': leak['lock_version']});

  Future<Json> _one(String path) async => mapOf((await _desk.read(path))['data']);
}
