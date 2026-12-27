import '../../models/json.dart';
import '../../models/papers.dart' show Json, rowsOf;
import 'enterprise_desk.dart';

/// Connectors written here: what is being written, what waits for a yes and what is in force. They are written on a wide
/// screen; here they are read, and stopped, shared or put back by whoever may.
class BuilderRepository {
  const BuilderRepository(this._desk);

  final EnterpriseDesk _desk;

  /// Every version, and those being written where this reader may see them.
  Future<Json> all() async {
    final versions = await _desk.read('builder/versions');
    final writing = mapOf(versions['meta'])['sees_writing'] == true
        ? await _desk.read('builder/proposals')
        : const <String, dynamic>{};

    return {...versions, 'writing': rowsOf(writing['data'])};
  }

  Future<Json> version(int id) async => mapOf((await _desk.read('builder/versions/$id'))['data']);

  Future<void> withdraw(int id) => _desk.delete('builder/versions/$id/request');

  Future<void> goBack(int id) => _desk.post('builder/versions/$id/back', const {});

  Future<void> stop(int id) => _desk.post('builder/versions/$id/stop', const {});

  Future<void> share(int id) => _desk.put('builder/versions/$id/share', const {});

  Future<void> keep(int id) => _desk.delete('builder/versions/$id/share');
}
