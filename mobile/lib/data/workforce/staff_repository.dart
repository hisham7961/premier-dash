/// The staff of an office: its departments, its employees and its colleagues, and what is done about them.
///
/// Who may do what, what stands in the way of a move and what it would change are the server's answers. A
/// record is changed with the number it was read under (`lock_version`).
library;

import '../../core/api_client.dart' show ApiException;
import '../../models/json.dart';
import 'workforce_desk.dart';

class StaffRepository {
  const StaffRepository(this._desk);

  final WorkforceDesk _desk;

  static Future<Map<String, dynamic>> _data(Future<Map<String, dynamic>> answer) async =>
      mapOf((await answer)['data']);

  /// `{may, departments, could_open}`. A closed department is among them.
  Future<Map<String, dynamic>> departments() => _data(_desk.read('departments'));

  /// Departments of the catalogue by their keys.
  Future<void> openDepartments(List<String> keys) => _desk.post('departments', {'keys': keys});

  Future<void> addDepartment({String? name, String? nameAr, int? under}) =>
      _desk.post('departments', {'name_en': name, 'name_ar': nameAr, 'parent_id': under});

  /// [change] holds only what is changed, by its name on the server.
  Future<void> changeDepartment(int id, int seen, Map<String, dynamic> change) =>
      _desk.put('departments/$id', {...change, 'lock_version': seen});

  /// [to] takes in whoever works there and what stands under it.
  Future<void> closeDepartment(int id, int seen, {int? to}) =>
      _desk.post('departments/$id/close', {'lock_version': seen, 'to_department_id': to});

  Future<void> reopenDepartment(int id, int seen) =>
      _desk.post('departments/$id/reopen', {'lock_version': seen});

  /// One page of the employees, `{data, meta}`, narrowed by `q`, `department`, `role`, `kind` and `state`.
  Future<Map<String, dynamic>> employees(Map<String, String> filters, int page) =>
      _desk.read('employees', {
        for (final MapEntry(:key, :value) in filters.entries) key: key == 'state' ? [value] : value,
        'page': page,
      });

  /// Everything one page about an employee needs from the registry.
  Future<Map<String, dynamic>> employee(int id) => _data(_desk.read('deployments/$id'));

  Future<void> rename(int id, int seen, Map<String, dynamic> words) =>
      _desk.put('deployments/$id', {...words, 'lock_version': seen});

  /// What a move would change, what stands in its way and what it asks for. Nothing is changed by asking.
  /// [to] is a state, `place` or `transfer`.
  Future<Map<String, dynamic>> wouldChange(int id, String to, {int? office, int? successor}) =>
      _data(
        _desk.read('deployments/$id/moves', {
          'to': to,
          'office_id': ?office,
          'successor_deployment_id': ?successor,
        }),
      );

  /// The same for its place: department, manager, reviewer, who answers for it and its days.
  Future<Map<String, dynamic>> wouldPlace(int id, Map<String, dynamic> place) => _data(
    // Nobody and no day are said as well: leaving them out would mean that they stay as they are.
    _desk.read('deployments/$id/foreseen', {
      for (final MapEntry(:key, :value) in place.entries) key: value ?? '',
    }),
  );

  Future<void> move(int id, int seen, String to, {String? reason, int? successor}) => _desk.post(
    'deployments/$id/moves',
    {'lock_version': seen, 'to': to, 'reason': ?reason, 'successor_deployment_id': ?successor},
  );

  Future<void> place(int id, int seen, Map<String, dynamic> place) =>
      _desk.put('deployments/$id/place', {...place, 'lock_version': seen});

  /// It ends here and begins as a draft in the other office. Its records stay where they were made.
  Future<Map<String, dynamic>> transfer(
    int id,
    int seen, {
    required int office,
    required String reason,
    int? successor,
  }) => _data(
    _desk.post('deployments/$id/transfer', {
      'lock_version': seen,
      'office_id': office,
      'reason': reason,
      'successor_deployment_id': ?successor,
    }),
  );

  /// `{may, people}`: those who are here, or those who were.
  Future<Map<String, dynamic>> people({bool isFormer = false, int? department}) =>
      _data(_desk.read('people', {if (isFormer) 'former': 1, 'department': ?department}));

  /// One colleague with everything that would have to be handed over.
  Future<Map<String, dynamic>> colleague(int id) => _data(_desk.read('people/$id'));

  /// The colleague a link means, by their account: `/workforce/people/7` is the person 7, and their
  /// membership here has a number of its own. Null where they are no colleague of this office.
  Future<Map<String, dynamic>?> colleagueOf(int user) async {
    for (final isFormer in const [false, true]) {
      final all = listOf((await people(isFormer: isFormer))['people']).map(mapOf);
      final theirs = all.where((one) => mapOf(one['person'])['id'] == user).lastOrNull;
      if (theirs != null) return colleague(idOf(theirs['id']));
    }

    return null;
  }

  /// Whoever reaches this office: `{kind, id, name, is_a_colleague, may_review}`. The list is for whoever
  /// keeps the staff. Somebody who only appoints chooses among the colleagues, of whom nobody says here
  /// whether they may review: the server decides that when the change is read.
  Future<List<Map<String, dynamic>>> candidates() async {
    try {
      return [
        for (final one in listOf((await _desk.read('people/candidates'))['data'])) mapOf(one),
      ];
    } on ApiException catch (cause) {
      if (!cause.isForbidden) rethrow;

      return [
        for (final one in listOf((await people())['people']))
          {...mapOf(mapOf(one)['person']), 'is_a_colleague': true},
      ];
    }
  }

  Future<void> takeIn(int user, Map<String, dynamic> place) =>
      _desk.post('people', {...place, 'user_id': user});

  Future<void> changeColleague(int id, int seen, Map<String, dynamic> change) =>
      _desk.put('people/$id', {...change, 'lock_version': seen});

  /// Said by themselves and by nobody else.
  Future<void> stand(int id, String standing, {String? until}) =>
      _desk.put('people/$id/standing', {'standing': standing, 'until': until});

  Future<void> leave(int id, int seen, {int? successor}) =>
      _desk.post('people/$id/leave', {'lock_version': seen, 'successor_user_id': successor});
}
