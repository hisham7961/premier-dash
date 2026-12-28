import '../../models/json.dart';
import '../../models/papers.dart' show Json;
import 'enterprise_desk.dart';

/// What contradicts, what changed at a source and which source is believed. An answer is sent with the state that
/// was read, and refused where it changed since.
class TrustRepository {
  const TrustRepository(this._desk);

  final EnterpriseDesk _desk;

  Future<Json> conflicts(Map<String, String> narrowed, int page) =>
      _desk.read('trust/conflicts', {...narrowed, 'page': '$page'});

  /// One of them, with whether this reader may answer it.
  Future<Json> conflict(int id) async {
    final told = await _desk.read('trust/conflicts/$id');

    return {...mapOf(told['data']), 'may_decide': mapOf(told['meta'])['may_decide'] == true};
  }

  Future<void> decide(Json conflict, String believed, String why) => _desk.post(
    'trust/conflicts/${conflict['id']}/decide',
    {'believed': believed, 'why': why, 'lock': conflict['lock']},
  );

  Future<Json> drifts() => _desk.read('trust/drifts');

  Future<void> looked(Object? drift, String why) =>
      _desk.post('trust/drifts/$drift/look', {'why': why});

  Future<Json> authorities() => _desk.read('trust/authorities');

  Future<Json> targets() => _desk.read('trust/targets');

  /// What the figures of a month are and would be. Nothing is kept.
  Future<Json> preview(Json asked) async =>
      mapOf(mapOf(await _desk.post('trust/authorities/preview', asked))['data']);

  Future<void> propose(Json asked) => _desk.post('trust/authorities', asked);

  Future<void> expect(Json asked) => _desk.post('trust/targets', asked);
}
