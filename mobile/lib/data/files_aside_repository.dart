/// The files a malware scan found something in: what the scanner is doing, what it found, and what a
/// person decided about each.
library;

import '../core/api_client.dart';
import '../models/papers.dart';

class FilesAsideRepository {
  const FilesAsideRepository(this._api);

  final ApiClient _api;

  static const _all = '/admin/files';

  Future<Json> list({int page = 1}) => _api.get(_all, query: {'page': page});

  /// [decision] is `kept` or `destroyed`. The password is asked for by the client underneath.
  Future<Json> decide(int id, String decision, Object? reason) =>
      _api.post('$_all/$id/decision', body: {'decision': decision, 'reason': reason});
}
