import '../../models/json.dart';
import '../../models/papers.dart' show Json;
import 'enterprise_desk.dart';

/// What a company hangs on, its plans for the day something is gone, and how things are done there. What is
/// changed is sent with the state that was read.
class KeepRepository {
  const KeepRepository(this._desk);

  final EnterpriseDesk _desk;

  /// `data` with the things and what ties them, `meta` with what this reader may do.
  Future<Json> things() => _desk.read('continuity/things');

  Future<void> look() => _desk.post('continuity/look', const {});

  Future<void> decide({
    required bool isYes,
    List<Json> things = const [],
    List<Json> ties = const [],
  }) => _desk.post('continuity/decide', {
    'is_yes': isYes,
    'things': [for (final one in things) _known(one)],
    'ties': [for (final one in ties) _known(one)],
  });

  static Json _known(Json one) => {'id': one['id'], 'lock_version': one['lock_version']};

  Future<void> add(Json said) => _desk.post('continuity/things', said);

  Future<void> change(Json thing, Json said) => _desk.put('continuity/things/${thing['id']}', {
    ...said,
    'lock_version': thing['lock_version'],
  });

  Future<void> tie(Json thing, Json said) =>
      _desk.post('continuity/ties', {...said, 'thing': thing['id']});

  Future<void> risk(Json thing, Json said) =>
      _desk.post('continuity/things/${thing['id']}/risk', said);

  Future<Json> plans() => _desk.read('continuity/plans');

  Future<Json> plan(int id) => _one('continuity/plans/$id');

  /// Who can answer for something and which papers can be named.
  Future<Json> choices() => _one('continuity/choices');

  Future<void> begin(Json said) => _desk.post('continuity/plans', said);

  /// Another version, or a change of the [draft] there is.
  Future<void> write(Json plan, Json said, {Json? draft}) =>
      _version('continuity/plans/${plan['id']}', said, draft);

  Future<void> ask(Json plan, Json draft, Json said) => _desk.post(
    'continuity/plans/${plan['id']}/approval',
    {...said, 'lock_version': draft['lock_version']},
  );

  Future<void> tried(Json plan, Json said) =>
      _desk.post('continuity/plans/${plan['id']}/exercises', said);

  Future<void> decideOn(Json exercise, String decision) =>
      _desk.post('continuity/exercises/${exercise['id']}/decision', {'decision': decision});

  Future<void> handTo(Json plan, Json said) =>
      _desk.put('continuity/plans/${plan['id']}/owner', said);

  Future<void> end(Json plan, Json said) => _desk.post('continuity/plans/${plan['id']}/end', said);

  /// With what held on [day], or what holds today.
  Future<Json> procedure(int id, {String? day}) => _one('procedures/$id', {'on_day': ?day});

  Future<Json> procedureChoices() => _one('procedures/choices');

  /// The new one, with its number.
  Future<Json> beginProcedure(Json said) async =>
      mapOf(mapOf(await _desk.post('procedures', said))['data']);

  Future<void> writeProcedure(Json procedure, Json said, {Json? draft}) =>
      _version('procedures/${procedure['id']}', said, draft);

  Future<void> askProcedure(Json procedure, Json draft, Json said) => _desk.post(
    'procedures/${procedure['id']}/approval',
    {...said, 'lock_version': draft['lock_version']},
  );

  Future<void> about(Json procedure, Json said) =>
      _desk.put('procedures/${procedure['id']}/about', said);

  Future<void> endProcedure(Json procedure, Json said) =>
      _desk.post('procedures/${procedure['id']}/end', said);

  Future<Json> _one(String path, [Json? asked]) async =>
      mapOf((await _desk.read(path, asked))['data']);

  Future<void> _version(String at, Json said, Json? draft) => draft == null
      ? _desk.post('$at/versions', said)
      : _desk.put('$at/draft', {...said, 'lock_version': draft['lock_version']});
}
