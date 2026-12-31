import '../../models/json.dart';
import '../../models/papers.dart' show Json;
import 'enterprise_desk.dart';

/// One matter of the alerts with everybody who saw it, one request that waits, and the weights behind the scores of the tower.
class TowerRepository {
  const TowerRepository(this._desk);

  final EnterpriseDesk _desk;

  /// [alert] is its key as an address has it: `guard.incident-3`.
  Future<Json> alert(String alert) async =>
      mapOf((await _desk.read('tower/alerts/$alert'))['data']);

  /// `take`, `put-off`, `wake` or `close`.
  Future<void> act(String alert, String act, [Json said = const {}]) =>
      _desk.post('tower/alerts/$alert/$act', said);

  /// One request of the center: `data` is the request itself, `waiting` holds it as a line that waits for an answer, and
  /// nothing once it has one.
  Future<Json> request(int request) async => mapOf(await _desk.read('tower/requests/$request'));

  /// Where the requests of this company are read and answered.
  String get requests => '/enterprise/companies/${_desk.companies.single}/tower/requests';

  /// They are kept where all scores of a company are, so they are read there.
  Future<List<Json>> weights() async => [
    for (final one in listOf(
      mapOf(
        await _desk.api.get('/strategy/companies/${_desk.companies.single}/score-models'),
      )['data'],
    ).map(mapOf))
      if ('${one['key']}'.startsWith('tower.')) one,
  ];
}
