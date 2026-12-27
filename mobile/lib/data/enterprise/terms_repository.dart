import '../../models/json.dart';
import '../../models/papers.dart';
import 'enterprise_desk.dart';

/// What the contracts of a company promise in numbers. A draft is sent back with the version that was read.
class TermsRepository {
  const TermsRepository(this._desk);

  final EnterpriseDesk _desk;

  /// The terms in `data`, and in `meta` the contracts they can be read from and whether the reader keeps them.
  Future<Json> all() => _desk.read('terms');

  Future<Json> term(int id) => _one('terms/$id');

  /// What the form of each kind asks for, field by field.
  Future<Json> choices() => _one('terms/choices');

  /// `suppliers` or `sources` by a part of the name.
  Future<List<Json>> partners(String which, String words) async =>
      rowsOf((await _one('terms/partners', {'search': words}))[which]);

  Future<List<Json>> articles({String? words, List<Object?>? ids}) async =>
      rowsOf((await _desk.read('terms/articles', {'search': ?words, 'ids[]': ?ids}))['data']);

  /// A contract sentence by sentence.
  Future<Json> paper(Object id) => _one('terms/papers/$id');

  /// What was found, in numbers.
  Future<Json> read(Object paper) async =>
      mapOf((await _desk.post('terms/papers/$paper/read', const {}))['data']);

  Future<void> write(Object paper, Json said) => _desk.post('terms/papers/$paper/write', said);

  Future<void> change(Json term, Json said) =>
      _desk.put('terms/${term['id']}', {...said, 'version': term['version']});

  /// `ask` or `drop`, of the draft as it was read.
  Future<void> move(Json term, String what) =>
      _desk.post('terms/${term['id']}/$what', {'version': term['version']});

  Future<void> takeUp(Json term) => _desk.post('terms/${term['id']}/take-up', const {});

  Future<void> end(Json term, Json said) => _desk.post('terms/${term['id']}/end', said);

  Future<void> credit(Json term, Json said) => _desk.post('terms/${term['id']}/credits', said);

  Future<void> takeBack(Json term, Json credit) =>
      _desk.post('terms/${term['id']}/credits/${credit['id']}/take-back', const {});

  Future<Json> _one(String path, [Json? more]) async =>
      mapOf((await _desk.read(path, more))['data']);
}
