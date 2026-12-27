import '../../models/json.dart';
import '../../models/papers.dart' show Json, rowsOf;
import 'enterprise_desk.dart';

/// What is agreed on how work runs in a company, and what somebody thinks is behind something. A second person
/// approves what is proposed here; nothing is judged by it before.
class AgreedWorkRepository {
  const AgreedWorkRepository(this._desk);

  final EnterpriseDesk _desk;

  /// What the page needs at once: the processes with what is agreed, their targets and the thoughts on them.
  Future<Json> all() async {
    final (agreed, thoughts) = await (
      _desk.read('operations/agreements'),
      _desk.read('operations/hypotheses'),
    ).wait;

    return {...mapOf(agreed['data']), 'thoughts': rowsOf(thoughts['data'])};
  }

  Future<void> propose(Json said) => _desk.post('operations/processes', said);

  Future<void> end(Json version) => _desk.post('operations/processes/${version['id']}/end');

  Future<void> aim(Json said) => _desk.post('operations/targets', said);

  Future<void> endAim(Json target) => _desk.post('operations/targets/${target['id']}/end');

  Future<void> except(Json target, Json said) =>
      _desk.post('operations/targets/${target['id']}/exceptions', said);

  Future<void> exceptNoMore(Json exception) =>
      _desk.post('operations/exceptions/${exception['id']}/end');

  Future<void> think(Json said) => _desk.post('operations/hypotheses', said);

  /// [what] is `evidence`, `result` or `drop`. It is said of the thought as it was read.
  Future<void> about(Json thought, String what, [Json said = const {}]) => _desk.post(
    'operations/hypotheses/${thought['id']}/$what',
    {...said, 'lock_version': thought['lock_version']},
  );
}
