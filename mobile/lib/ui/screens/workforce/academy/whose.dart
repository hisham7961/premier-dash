/// For whom something of the academy is: everybody in the office, a department, a role, or one employee. It is
/// asked the same way wherever it is asked, and only what was chosen is sent.
library;

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/form_asks.dart' show Choice;
import 'academy_words.dart';

/// What the forms offer: the words of every choice, and whom something can be for.
typedef Offered = ({List<Json> roles, List<Json> departments, List<Json> employees});

/// What there is to choose from now, and whom the record [one] is for already, whether or not they are among it.
Offered offeredFor(
  Json choices,
  ({List<Json> departments, List<Json> employees}) whom, [
  Json? one,
]) {
  List<Json> joined(List<Json> all, String of, String key) =>
      switch (mapOrNull(mapOf(one?['for'])[of])) {
        final its? when !all.any((other) => '${other[key]}' == '${its[key]}') => [...all, its],
        _ => all,
      };

  return (
    roles: joined(rowsOf(choices['roles']), 'role', 'key'),
    departments: joined(whom.departments, 'department', 'id'),
    employees: joined(whom.employees, 'employee', 'id'),
  );
}

const _boxes = {'department': 'department_id', 'role': 'role', 'employee': 'deployment_id'};

List<FormAsk> whoseAsks(Strings strings, Offered offered, Json answers) {
  String word(String key) => academySay(strings, 'whose.$key');
  final its = <String, List<Choice>>{
    'department': [
      for (final one in offered.departments) ('${one['id']}', ownWords(strings, one) ?? '', null),
    ],
    'role': [for (final one in offered.roles) ('${one['key']}', namedWord(strings, one), null)],
    'employee': [
      for (final one in offered.employees)
        ('${one['id']}', ownWords(strings, one) ?? '', ownWords(strings, one, 'title')),
    ],
  };
  final chosen = '${answers['whose']}';

  return [
    FormAsk.choice('whose', word('label'), [
      ('all', word('all'), null),
      for (final MapEntry(:key, :value) in its.entries)
        if (value.isNotEmpty) (key, word(key), null),
    ], required: true),
    if (its[chosen] case final choices? when choices.isNotEmpty)
      FormAsk.choice(_boxes[chosen]!, word(chosen), choices, required: true),
  ];
}

/// The answers of [whoseAsks] as they travel.
Json whoseIs(Json answers) => switch (answers['whose']) {
  'department' => {'department_id': idOf(answers['department_id'])},
  'role' => {'role': answers['role']},
  'employee' => {'deployment_id': idOf(answers['deployment_id'])},
  _ => const {},
};

/// For whom [one] is, as [whoseAsks] holds it.
Json whoseOf(Json? one) {
  final its = mapOf(one?['for']);

  return switch (its) {
    {'department': final Map<dynamic, dynamic> department} => {
      'whose': 'department',
      'department_id': '${department['id']}',
    },
    {'role': final Map<dynamic, dynamic> role} => {'whose': 'role', 'role': '${role['key']}'},
    {'employee': final Map<dynamic, dynamic> employee} => {
      'whose': 'employee',
      'deployment_id': '${employee['id']}',
    },
    _ => const {'whose': 'all'},
  };
}

/// Which box each problem of the server is about, for whom it is.
const whoseBoxes = {
  'for_one_of_them': 'whose',
  'department_not_here': 'department_id',
  'role_not_known': 'role',
  'employee_not_here': 'deployment_id',
};
