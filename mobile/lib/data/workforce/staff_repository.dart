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

  /// `{nodes, departments, empty, may, former}`: who works for whom, and the places nobody has.
  Future<Map<String, dynamic>> organisation() => _data(_desk.read('organisation'));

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

  Future<void> place(int id, int seen, Map<String, dynamic> place, {String? reason}) =>
      _desk.put('deployments/$id/place', {...place, 'lock_version': seen, 'reason': ?reason});

  /// Another title, the lead of its department, another level: [to] holds only what is changed. A level is
  /// written as a draft of new terms and holds once that was tested and approved.
  Future<Map<String, dynamic>> wouldPromote(int id, Map<String, dynamic> to) => _data(
    _desk.read('deployments/$id/moves', {
      'to': 'promotion',
      for (final MapEntry(:key, :value) in to.entries) key: value == true ? 1 : value,
    }),
  );

  Future<void> promote(int id, int seen, Map<String, dynamic> to, {required String reason}) =>
      _desk.post('deployments/$id/promotion', {...to, 'lock_version': seen, 'reason': reason});

  /// Gives on what an employee or, with [isPerson], a colleague has in hand, answers for and was to review.
  /// [to] and [reviews] are `d13` or `u7`, and [orders] names the only pieces that go. What stayed comes back as `{order, why}`.
  Future<List<Map<String, dynamic>>> handOver(
    int id, {
    bool isPerson = false,
    String? to,
    String? reviews,
    int? answers,
    required String done,
    String? open,
    List<int>? orders,
  }) async => [
    for (final one in listOf(
      (await _data(
        _desk.post('${isPerson ? 'people' : 'deployments'}/$id/hand-over', {
          'to': ?to,
          'reviews': ?reviews,
          'answers': ?answers,
          'done': done,
          'open': ?open,
          'orders': ?orders,
        }),
      ))['left'],
    ))
      mapOf(one),
  ];

  /// What the center of an officer says of its mandate, its pause and its runs, company by company.
  Future<Map<String, dynamic>> officer(int id) => _data(_desk.read('deployments/$id/officer'));

  /// How good the work of an employee was, or null where that is not open to the reader.
  Future<Map<String, dynamic>?> performance(int id) async {
    try {
      return await _data(_desk.read('performance/$id'));
    } on ApiException catch (cause) {
      if (cause.isForbidden || cause.status == 404) return null;
      rethrow;
    }
  }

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

  /// Somebody by their account, whether they have a part here or only reach the office:
  /// `{who, colleague, answers_for, manages, manages_people, reviews, departments, assistants, in_hand,
  /// answered_for, to_review, open_orders, may_approve, may}`.
  Future<Map<String, dynamic>> person(int user) => _data(_desk.read('colleagues/$user'));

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
