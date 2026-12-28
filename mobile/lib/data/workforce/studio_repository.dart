/// Employees as they are written down: whom to begin with, the ten steps of a version, what it would do, and
/// the templates of an office.
///
/// What is missing, what comes next and what somebody may do are the server's answers. A step is saved with
/// the number its employee was read under, and an answer of 409 says that somebody else saved meanwhile.
library;

import '../../models/json.dart';
import '../../models/papers.dart';
import 'workforce_desk.dart';

/// What can be chosen while somebody is written down: the words of the server, and who and what the office has.
class StudioWords {
  const StudioWords(
    this.choices, {
    this.people = const [],
    this.employees = const [],
    this.skills = const [],
  });

  final Json choices;

  /// Those that can be named to answer, to manage and to review. Empty for whoever only reads.
  final List<Json> people;
  final List<Json> employees;
  final List<Json> skills;

  /// The departments that are open here. A closed one can be opened from the step that asks for it.
  List<Json> get departments => [
    for (final one in rowsOf(choices['departments']))
      if (one['open'] == true) one,
  ];
}

class StudioRepository {
  const StudioRepository(this._desk);

  final WorkforceDesk _desk;

  /// The office it speaks for, for what stands beside the studio.
  WorkforceDesk get desk => _desk;

  static Future<Json> _data(Future<Json> answer) async => mapOf((await answer)['data']);

  /// `{stages, held, templates, proposals, may}`.
  Future<Json> studio() => _data(_desk.read('studio'));
  Future<Json> proposals() => _data(_desk.read('studio/proposals'));
  Future<void> putAside(String key, String because) =>
      _desk.post('studio/proposals/put-aside', {'key': key, 'because': because});
  Future<void> renew(String key) => _desk.post('studio/proposals/renew', {'key': key});
  Future<void> takeBack(int answer) => _desk.post('studio/proposals/answers/$answer/take-back');

  /// Who approves the employees of law, of audit and of finance.
  Future<Json> approvers() => _data(_desk.read('studio/approvers'));
  Future<List<Json>> approverCandidates() async =>
      rowsOf((await _desk.read('studio/approvers/candidates'))['data']);
  Future<void> nameApprover(String field, int user, String because) =>
      _desk.post('studio/approvers', {'field': field, 'user_id': user, 'because': because});
  Future<void> endApprover(int id) => _desk.post('studio/approvers/$id/end');

  Future<List<Json>> roles() async =>
      rowsOf(mapOf((await _desk.read('studio/roles'))['data'])['roles']);

  /// Shared employees that could be taken in here.
  Future<List<Json>> pool() async => rowsOf((await _desk.read('employees/pool'))['data']);
  Future<List<Json>> employees() async =>
      rowsOf((await _desk.read('employees', {'per_page': 100}))['data']);
  Future<Json> employee(int id) => _data(_desk.read('deployments/$id'));
  Future<List<Json>> people() async => rowsOf((await _desk.read('people/candidates'))['data']);

  /// What somebody begun with [from] would be. Nobody is made by asking.
  Future<Json> beginning(Json from) => _data(_desk.read('studio/beginning', from));

  /// Makes the draft: here and nowhere else somebody comes into being. The answer holds `open_version`.
  Future<Json> make(Json said) => _data(_desk.post('employees', said));

  /// Whoever only reads is told no names to choose from.
  Future<StudioWords> words({required bool writes}) async {
    final choices = _data(_desk.read('studio/choices'));
    if (!writes) return StudioWords(await choices);
    final [people, staff, library] = await Future.wait([
      this.people(),
      employees(),
      _data(_desk.read('skills')).then((answer) => rowsOf(answer['skills'])),
    ]);

    return StudioWords(await choices, people: people, employees: staff, skills: library);
  }

  /// Opens a department of the catalogue and answers with its number, or null where it is not told.
  Future<int?> openDepartment(String key) async {
    await _desk.post('departments', {
      'keys': [key],
    });
    final choices = await _data(_desk.read('studio/choices'));

    return rowsOf(choices['departments']).where((one) => one['key'] == key).firstOrNull?['id']
        as int?;
  }

  Future<Json> builder(int version) => _data(_desk.read('versions/$version/builder'));
  Future<Json> preview(int version) => _data(_desk.read('versions/$version/preview'));
  Future<Json> compare(int version, {int? beside}) =>
      _data(_desk.read('versions/$version/compare', {'with': ?beside}));
  Future<List<Json>> versions(int deployment) async =>
      rowsOf((await _desk.read('deployments/$deployment/versions'))['data']);

  /// Saves one step. It can be of the employee, of its place and of the version: each goes to its own address,
  /// one after the other, and each under the number the one before answered with.
  Future<void> save(Json told, {Json? words, Json? place, Json? terms}) async {
    final employee = mapOf(told['employee']);
    final deployment = 'deployments/${idOf(employee['id'])}';
    var seen = idOf(employee['lock_version']);
    Future<void> put(String to, Json body) async {
      final answer = await _desk.put(to, {'lock_version': seen, ...body});
      seen = idOf(mapOf(answer['data'])['lock_version'] ?? seen);
    }

    if (words != null) await put(deployment, words);
    if (place != null) await put('$deployment/place', place);
    if (terms != null) {
      await put('versions/${idOf(mapOf(told['version'])['id'])}', {'terms': terms});
    }
  }

  /// A later version of somebody at work, which goes on as it is until the new one is approved.
  Future<int> newVersion(int deployment, int seen, {Json? terms}) async => idOf(
    (await _data(
      _desk.post('deployments/$deployment/versions', {
        'lock_version': seen,
        'terms': terms ?? const <String, Object?>{},
      }),
    ))['id'],
  );

  /// Takes a version on, `{to, of}` as the server named it: handed in, approved, refused, set to work.
  Future<void> move(Json told, {required String to, required Object? of, String? reason}) {
    final (employee, version) = (mapOf(told['employee']), mapOf(told['version']));
    final seen = {'lock_version': idOf(employee['lock_version'])};
    final body = {'to': to, ...seen, 'reason': ?reason};
    if (of == 'employee') return _desk.post('deployments/${idOf(employee['id'])}/moves', body);
    final id = idOf(version['id']);

    return to == 'approved'
        ? _desk.post('versions/$id/approve', {'digest': version['digest'], ...seen})
        : _desk.post('versions/$id/moves', body);
  }

  Future<void> discard(int version, int seen) =>
      _desk.delete('versions/$version', {'lock_version': seen});

  Future<List<Json>> templates({bool isClosed = false}) async =>
      rowsOf((await _desk.read('studio/templates', {if (isClosed) 'closed': 1}))['data']);
  Future<Json> template(int id) => _data(_desk.read('studio/templates/$id'));
  Future<int> makeTemplate(Json said) async =>
      idOf((await _data(_desk.post('studio/templates', said)))['id']);
  Future<void> changeTemplate(int id, int seen, Json said) =>
      _desk.put('studio/templates/$id', {'lock_version': seen, ...said});

  /// `close` or `reopen`.
  Future<void> turnTemplate(int id, int seen, String way) =>
      _desk.post('studio/templates/$id/$way', {'lock_version': seen});
}
