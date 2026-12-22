/// What the center looks at without anybody asking.
library;

import '../core/api_client.dart';
import '../models/papers.dart';

class LooksRepository {
  const LooksRepository(this._api);

  final ApiClient _api;

  /// Every subject watched for one entity, with the last look at each.
  Future<Json> subjects(int entity) =>
      _api.get('/legal/monitoring/subjects', query: {'entity': '$entity'});

  /// The looks at one subject, the latest first, fifty at a time.
  Future<Json> looks(int entity, String subject) =>
      _api.get('/legal/monitoring/runs', query: {'entity': '$entity', 'subject': subject});
}
