/// Letting a colleague back in who lost their phone and their recovery codes: whoever lets them in,
/// and the colleague, who has a link and no session.
///
/// A link and the word it is exchanged for travel in the body of a request and in no address.
library;

import '../core/api_client.dart';
import '../models/json.dart';
import '../models/papers.dart';

/// The side of whoever may recover accounts.
class RecoveriesRepository {
  const RecoveriesRepository(this._api);

  final ApiClient _api;

  static const _all = '/admin/recoveries';

  Future<Json> list({int page = 1}) => _api.get(_all, query: {'page': page});

  Future<Json> one(int id) async => mapOf((await _api.get('$_all/$id'))['data']);

  /// Whose account it can be: by [words] of their name, or the one with this [id].
  Future<List<Json>> people({String? words, int? id}) async =>
      rowsOf((await _api.get('$_all/people', query: {'q': ?words, 'id': ?id}))['data']);

  /// Answers with the link in `meta`, once, where nobody else has to agree, and with the number that is
  /// told beside it where they choose a new password.
  Future<Json> open(Json body) => _api.post(_all, body: body);
  Future<Json> makeLink(int id) => _api.post('$_all/$id/link', body: const {});

  /// [digest] is of what was on the page when somebody answered.
  Future<Json> agree(int id, Object? digest) => _answer(id, 'approval', {'seen_digest': digest});
  Future<Json> decline(int id, Object? digest) => _answer(id, 'refusal', {'seen_digest': digest});
  Future<Json> withdraw(int id) => _answer(id, 'withdrawal', const {});

  Future<void> setTerms(Json body) => _api.put('$_all/terms', body: body);

  Future<Json> _answer(int id, String what, Json body) async =>
      mapOf((await _api.post('$_all/$id/$what', body: body))['data']);
}

/// The side of the person whose account it is.
class RecoveryRepository {
  const RecoveryRepository(this._api);

  final ApiClient _api;

  Future<Json> look(String link) => _post('look', {'token': link});

  /// Uses the link up. The answer has the word of the session that goes on from there.
  ///
  /// A new password is written [again], and takes the [number] they were told beside the link.
  Future<Json> begin(String link, String password, {String? again, String? number}) =>
      _post('begin', {
        'token': link,
        'password': password,
        'password_confirmation': ?again,
        'spoken_number': ?number,
      });

  Future<Json> enrolment(String session) => _post('enrolment', {'session': session});

  /// The new recovery codes are in this answer and in no other.
  Future<Json> finish(String session, String code) =>
      _api.post('/auth/recovery/finish', body: {'session': session, 'code': code});

  /// "I did not ask for this." Shown to be theirs with what they sign in with.
  Future<Json> stop({
    required String name,
    required String password,
    String? code,
    String? recoveryCode,
  }) => _api.post(
    '/auth/recovery/contest',
    // Called as on the sign-in page, whose limit reads it by this name.
    body: {'email': name, 'password': password, 'code': ?code, 'recovery_code': ?recoveryCode},
  );

  Future<Json> _post(String what, Json body) async =>
      mapOf((await _api.post('/auth/recovery/$what', body: body))['data']);
}
