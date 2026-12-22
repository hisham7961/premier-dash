/// What the guardrails hold back, and what a person answers to it.
///
/// A policy is written, put in force and ended on the web. Nothing here asks for any of the three.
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
