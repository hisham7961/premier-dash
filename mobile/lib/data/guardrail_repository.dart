/// What the guardrails hold back, what a person answers to it, and the policies that say so.
///
/// Writing one changes nothing: it is agreed to, and then put in force. Each of the three asks for the
/// password again.
library;

import '../core/api_client.dart';
import '../models/guardrails.dart';
import '../models/papers.dart';

class GuardrailRepository {
  const GuardrailRepository(this._api);

  final ApiClient _api;

  static const _at = '/legal/guardrails';

  static final _words = Expando<Future<GuardrailWords>>();

  /// The words the server writes its reasons in. They change only with the server, so they are asked
  /// for once, however many parts of a page are written in them.
  Future<GuardrailWords> words() => _words[_api] ??= _askForWords();

  Future<GuardrailWords> _askForWords() async {
    try {
      return GuardrailWords(await _api.get('/legal/guardrail-vocabulary'));
    } catch (_) {
      _words[_api] = null;
      rethrow;
    }
  }

  /// What would happen to each operation of one legal entity if it were tried now.
  Future<Json> standing(int entityId) => _api.get('/legal/entities/$entityId/guardrails');

  /// Every operation that waits for a person, the oldest first.
  Future<Json> holds() => _api.get('$_at/holds');

  Future<Json> policies() => _api.get('$_at/policies');

  Future<Json> policy(int id) => _api.get('$_at/policies/$id');

  /// What a version would have done over the last so many days. It writes nothing anywhere.
  Future<Json> tryVersion(int version, int days) =>
      _api.get('$_at/versions/$version/dry-run', query: {'days': days});

  /// What a policy can be about, for whoever writes one.
  Future<Json> form() => _api.get('$_at/policy-form');

  /// The same for words nobody has proposed yet.
  Future<Json> tryWords(Json words) => _api.post('$_at/dry-run', body: words);

  Future<Json> write(Json words) => _api.post('$_at/policies', body: words);

  /// Proposes the next words of a policy there is.
  Future<Json> revise(int id, Json words) => _api.post('$_at/policies/$id/versions', body: words);

  /// Proposes what an earlier version said.
  Future<Json> goBack(int id, {required Object? version, String? note}) =>
      _api.post('$_at/policies/$id/rollback', body: {'version_number': version, 'note': ?note});

  /// Proposes that it stops applying.
  Future<Json> end(int id, {required String reason}) =>
      _api.post('$_at/policies/$id/ending', body: {'reason': reason});

  /// Puts words somebody agreed to in force, or takes the policy out of it where they say so.
  Future<Json> putInForce(int version) => _api.post('$_at/versions/$version/activation');

  Future<Json> decisions(int entityId, {Map<String, String> filters = const {}, int page = 1}) =>
      _api.get('$_at/decisions', query: {...filters, 'entity': entityId, 'page': page});

  Future<Json> decision(int id) => _api.get('$_at/decisions/$id');

  Future<Json> override(int id, {required String reason, required int hours}) =>
      _api.post('$_at/decisions/$id/override', body: {'reason': reason, 'hours': hours});

  Future<Json> correct(int id, {required String reason, required int hours}) =>
      _api.post('$_at/decisions/$id/correction', body: {'reason': reason, 'hours': hours});

  Future<Json> releaseInAnEmergency(int id, {required String reason, required int hours}) =>
      _api.post('$_at/decisions/$id/emergency-release', body: {'reason': reason, 'hours': hours});

  Future<Json> askMorePeople(int id) => _api.post('$_at/decisions/$id/escalation');

  Future<Json> takeBack(int release, {required String reason}) =>
      _api.post('$_at/releases/$release/revocation', body: {'reason': reason});
}
