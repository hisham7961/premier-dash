/// Which AI employee stands behind something of the law, the strategy or the assistant, over all offices of the reader.
library;

import '../../core/api_client.dart';
import '../../models/json.dart' show listOf, mapOf;
import 'workforce_desk.dart';

List<Map<String, dynamic>> _rows(Object? data) => [for (final one in listOf(data)) mapOf(one)];

/// Whoever works on one record, one task, or stands as that specialist or officer: `{id, name, to, office, work}`.
Future<List<Map<String, dynamic>>> whoWorksOn(
  ApiClient api,
  String kind,
  Object which, {
  int? company,
}) async => _rows(
  (await WorkforceDesk.ofMine(api)
      .read('who-works-on', {'kind': kind, 'which': '$which', 'company': ?company}))['data'],
);

/// For a list of tasks, those an employee has in hand: `{task, who, office_id, work}`. A hundred at a time.
Future<List<Map<String, dynamic>>> workBehind(ApiClient api, List<int> tasks) async => _rows(
  (await WorkforceDesk.ofMine(api)
      .read('work-behind', {'tasks': tasks.take(100).toList()}))['data'],
);
