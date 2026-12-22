/// Every date the center has on record, read from the record that holds it.
library;

import '../core/api_client.dart';
import '../models/papers.dart';

class DatesRepository {
  const DatesRepository(this._api);

  final ApiClient _api;

  /// Naming no days asks for those the server answers for unasked.
  Future<Json> dates({
    String? from,
    String? to,
    String? entity,
    String? kind,
    bool settledToo = false,
    Map<String, String> view = const {},
  }) => _api.get(
    '/legal/calendar',
    query: {
      ...view,
      'from': ?from,
      'to': ?to,
      'entity': ?entity,
      if (kind != null) 'kinds': [kind],
      if (settledToo) 'with_settled': '1',
    },
  );
}
