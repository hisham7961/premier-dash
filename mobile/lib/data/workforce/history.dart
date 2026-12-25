/// What was done to an employee in an office, the latest first, a page at a time.
library;

import '../../models/json.dart';
import '../../models/papers.dart';
import 'workforce_desk.dart';

/// Those that come before [earlier], and whether there are more still.
Future<({List<Json> events, bool more})> historyOf(
  WorkforceDesk desk,
  int deployment, {
  Object? earlier,
}) async {
  final answer = await desk.read('deployments/$deployment/history', {'before': ?earlier});

  return (events: rowsOf(answer['data']), more: mapOf(answer['meta'])['more'] == true);
}
