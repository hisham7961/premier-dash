import '../../models/json.dart';
import '../../models/papers.dart' show Json;
import 'enterprise_desk.dart';

/// What people of a company write about its advertising: what was tried, and what each creative is about.
/// Nothing of it reaches a platform.
class AdvertisingRepository {
  const AdvertisingRepository(this._desk);

  final EnterpriseDesk _desk;

  Future<Json> experiments(Map<String, String> narrowed, int page) =>
      _desk.read('experiments', {...narrowed, 'page': '$page'});

  Future<Json> experiment(int id) async => mapOf((await _desk.read('experiments/$id'))['data']);

  Future<void> write(Json plan) => _desk.post('experiments', plan);

  Future<void> change(Json one, Json plan) => _desk.put('experiments/${one['id']}', {
    ...plan,
    'language': one['language'],
    'lock_version': one['lock_version'],
  });

  /// [step] is `begin`, `end`, `read` or `board`.
  Future<void> step(Json one, String step, [Json more = const {}]) =>
      _desk.post('experiments/${one['id']}/$step', {'lock_version': one['lock_version'], ...more});

  Future<Json> themes(Map<String, String> narrowed, int page) =>
      _desk.read('creative-themes', {...narrowed, 'page': '$page'});

  /// The creatives of one account. An empty [theme] takes away what was said.
  Future<void> say(({Object? source, List<Object?> keys}) its, String theme) => _desk.put(
    'creative-themes',
    {'source': its.source, 'creatives': its.keys, 'theme': theme.isEmpty ? null : theme},
  );
}
