import '../../core/api_client.dart';
import '../../models/papers.dart';
import '../../models/json.dart';
import 'strategy_desk.dart';

/// Who the company is: its profile and its versions, the statements it is made of, and the registers of
/// brands, of what is sold and of addresses.
class KnowRepository {
  const KnowRepository(this._desk);

  final StrategyDesk _desk;

  Future<Json> _one(String path, [Json? asked]) async =>
      mapOf((await _desk.read(path, asked))['data']);

  /// The names of every code, and what this reader may do: `may: {profile, assets}`.
  Future<Json> choices() => _one('profile/choices');

  Future<Json> profile() => _one('profile');

  /// What the next version would change, sealed as it was shown.
  Future<Json> draft() => _one('profile/draft');

  Future<Json> versions(int page) => _desk.read('profile/versions', {'page': page});

  Future<Json> version(int number, {int? against}) =>
      _one('profile/versions/$number', {'against': ?against});

  /// `data` and `meta.purpose`: without one the server chooses.
  Future<Json> questions({String? purpose}) =>
      _desk.read('profile/questions', {'purpose': ?purpose});

  /// One page of the statements, or of a register: `facts`, `brands`, `offers`, `assets`.
  Future<Json> list(String register, Map<String, String> filters, int page) =>
      _desk.read(register, {...filters, 'page': page});

  Future<Json> one(String register, int id) => _one('$register/$id');

  /// The papers a statement can rest on.
  Future<List<Json>> papers() async => rowsOf((await _desk.read('papers'))['data']);

  /// What a statement of the profile rests on, of a version where one is named: `{rows, withheld}`.
  Future<Json> evidence(Object? section, Json statement, {int? version}) =>
      _one('profile/evidence', {
        'section': section,
        'key': statement['key'],
        'market': ?statement['market'],
        'version': ?version,
      });

  /// Reads the records of the company again: `{new, known, turned_down, could_not}`.
  Future<Json> look() async => mapOf((await _desk.post('profile/look'))['data']);

  /// Says of each whether it is so, and gives how many were decided. What the server did not take is a
  /// refusal where it took none, and is in [refused] where it took the others.
  Future<({List<Object?> done, List<Json> refused})> decide(
    String register,
    List<int> ids, {
    required bool isSo,
    bool? isPublic,
    String? because,
  }) async {
    final marked = {if (isSo) 'is_public': ?isPublic};
    final answer = mapOf(
      (await _desk.post('$register/decisions', {
        ...register == 'facts'
            ? {
                'decisions': [
                  for (final id in ids) {'id': id, 'is_so': isSo, ...marked},
                ],
              }
            : {'what': isSo ? 'confirm' : 'refuse', 'ids': ids, ...marked},
        'because': ?because,
      }))['data'],
    );

    return _settled(answer);
  }

  /// Takes a row of a register out of use or back into it: `archive` or `restore`.
  Future<void> keep(String register, int id, String what, {String? because}) async => _settled(
    mapOf(
      (await _desk.post('$register/decisions', {
        'what': what,
        'ids': [id],
        'because': ?because,
      }))['data'],
    ),
  );

  static ({List<Object?> done, List<Json> refused}) _settled(Json answer) {
    final done = listOf(answer['done']);
    final refused = [for (final one in rowsOf(answer['refused'])) ...rowsOf(one['details'])];
    if (done.isEmpty && refused.isNotEmpty) {
      throw ApiException(
        status: 422,
        code: 'not_taken',
        message: '${refused.first['en']}',
        payload: {'refusals': refused},
      );
    }

    return (done: done, refused: refused);
  }

  /// A statement in words: `{section, value, …}`. Gives the statement as it then stands.
  Future<Json> say(Json body) async => mapOf((await _desk.post('facts', body))['data']);

  /// That nobody knows it is an answer of its own.
  Future<Json> nobodyKnows(Object? section, Object? key) =>
      say({'section': section, 'key': key, 'is_unknown': true});

  Future<void> setPublic(int fact, {required bool isPublic}) =>
      _desk.put('facts/$fact/public', {'is_public': isPublic});

  Future<Json> askAbout(int fact, {required String text, String? until}) =>
      _desk.post('facts/$fact/ask', {'text': text, 'target_on': ?until});

  Future<void> withdraw(int fact, String because) =>
      _desk.post('facts/$fact/withdraw', {'because': because});

  /// Of what was shown, by its seal.
  Future<void> makeVersion(Object? seal, {String? note}) =>
      _desk.post('profile/versions', {'seal': seal, 'note': ?note});

  /// Has the page of an address read now. It arrives some moments later.
  Future<void> lookAt(int asset) => _desk.post('assets/$asset/look');
}
