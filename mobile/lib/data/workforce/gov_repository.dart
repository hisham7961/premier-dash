/// What governs an office: the approvals that are waited for, its rules and lent permissions, what was put to
/// rest, and the trail of all of it.
library;

import '../../models/json.dart';
import 'workforce_desk.dart';

class GovRepository {
  const GovRepository(this._desk);

  final WorkforceDesk _desk;

  static Future<Map<String, dynamic>> _data(Future<Map<String, dynamic>> answer) async =>
      mapOf((await answer)['data']);

  Future<Map<String, dynamic>> approvals(Map<String, String> narrowed, int page) =>
      _desk.read('approvals', {...narrowed, 'page': page});

  /// Every request that waits for whoever asks, on one page.
  Future<Map<String, dynamic>> mine() => _desk.read('approvals', {'for': 'me', 'per_page': 100});

  Future<Map<String, dynamic>> approval(int id) => _data(_desk.read('approvals/$id'));

  /// A yes and a no are given to what was read: its fingerprint goes with them. The server asks for the
  /// password, which the app then asks for by itself.
  Future<void> answer(Map<String, dynamic> request, {required bool yes, String? note}) =>
      _desk.post('approvals/${request['id']}/${yes ? 'approve' : 'refuse'}', {
        'digest': request['digest'],
        'note': ?note,
      });

  Future<void> withdraw(int approval, String? why) =>
      _desk.post('approvals/$approval/withdraw', {'why': why});

  Future<Map<String, dynamic>> governance() => _data(_desk.read('governance'));

  Future<Map<String, dynamic>> choices() => _data(_desk.read('governance/choices'));

  Future<void> setPolicy(Map<String, dynamic> policy) => _desk.post('governance/policies', policy);

  Future<void> endPolicy(int policy, String why) =>
      _desk.post('governance/policies/$policy/end', {'why': why});

  Future<void> askGrant(int deployment, Map<String, dynamic> grant) =>
      _desk.post('governance/employees/$deployment/grants', grant);

  /// Taking an asked one back, or one that is in force.
  Future<void> endGrant(int grant, String why, {required bool isInForce}) =>
      _desk.post('governance/grants/$grant/${isInForce ? 'take-back' : 'withdraw'}', {'why': why});

  Future<Map<String, dynamic>> emergency() => _data(_desk.read('emergency'));

  Future<Map<String, dynamic>> targets() => _data(_desk.read('emergency/targets'));

  /// What would stand still, before anybody puts it to rest.
  Future<Map<String, dynamic>> foreseen(String scope, String kind, int? target) =>
      _data(_desk.read('emergency/foreseen', {'scope': scope, 'kind': kind, 'target': ?target}));

  /// Puts it to rest, and gives what the server says of it now: asked for, and not at rest yet.
  Future<Map<String, dynamic>> rest(Map<String, dynamic> asked) async =>
      mapOf((await _desk.post('emergency', asked))['data']);

  Future<void> lift(int hold, String? why) => _desk.post('emergency/$hold/lift', {'why': why});

  Future<void> turn(Map<String, dynamic> asked) => _desk.put('emergency/switches', asked);

  Future<Map<String, dynamic>> trail(Map<String, String> narrowed, int page) =>
      _desk.read('trail', {...narrowed, 'page': page});
}
