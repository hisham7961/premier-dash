/// What the server answers about the staff of an office, in the shape of `StaffAnswer` and with every state
/// a page has to be able to say.
library;

final _layla = {
  'kind': 'employee',
  'id': 12,
  'name': 'Layla',
  'name_ar': 'ليلى',
  'title': 'Accountant',
  'title_ar': 'محاسبة',
  'look': {'cast': 'w01'},
};

final _omar = {
  'kind': 'employee',
  'id': 13,
  'name': 'Omar',
  'name_ar': 'عمر',
  'title': 'Reviewer of accounts',
  'title_ar': 'مراجع حسابات',
  'look': <String, Object>{},
};

final _huda = {
  'kind': 'person',
  'id': 7,
  'name': 'هدى سالم',
  'name_ar': 'هدى سالم',
  'title': null,
  'title_ar': null,
};

final _finance = {'id': 4, 'name': 'Finance', 'name_ar': 'المالية'};
final _treasury = {'id': 5, 'name': 'Treasury', 'name_ar': 'الخزينة'};

final employeeRow = <String, dynamic>{
  ..._layla,
  'kind': 'dedicated',
  'employee_id': 30,
  'role': 'accountant',
  'specialist': null,
  'officer': null,
  'assistant_of': null,
  'department': _finance,
  'manager': {..._huda, 'reaches_the_office': true},
  'reviewer': _omar,
  'responsible': {..._huda, 'reaches_the_office': true},
  'level': 2,
  'at_once': 1,
  'state': 'active',
  'state_reason': null,
  'state_reason_ar': null,
  'state_at': '2026-12-01T08:00:00+00:00',
  'held_back': <Object>[],
  'version': 3,
  'from_on': '2026-12-01',
  'until_on': null,
  'lock_version': 5,
  'may': ['rename', 'place', 'write', 'limited', 'suspended', 'retired'],
};

final employeesAnswer = <String, dynamic>{
  'data': [
    employeeRow,
    {
      ...employeeRow,
      ..._omar,
      'kind': 'shared',
      'state': 'limited',
      'state_reason': 'Only for closing the month',
      'state_reason_ar': 'لإقفال الشهر فقط',
      'held_back': [
        {'code': 'budget_spent', 'en': 'Its budget is spent.', 'ar': 'استُهلكت ميزانيته.'},
      ],
      'level': null,
    },
  ],
  'meta': {'total': 2, 'current_page': 1, 'last_page': 1, 'per_page': 25},
};

final _version = {
  'id': 9,
  'number': 3,
  'state': 'approved',
  'state_reason': null,
  'terms': {
    'duties': [
      {'en': 'Compares the books with the bank', 'ar': 'يقارن الدفاتر بالبنك'},
    ],
    'level': 2,
    'limits': {'at_once': 1},
    'budget': {'run': null, 'day': '2.50', 'month': null, 'currency': 'USD'},
  },
  'missing': <Object>[],
  'trial': {'passed': true, 'covers': <String>[], 'at': '2026-11-30T08:00:00+00:00', 'why': null},
};

final wholeEmployee = <String, dynamic>{
  ...employeeRow,
  'about': 'Looks after the books of the shops.',
  'about_ar': 'تعتني بدفاتر المتاجر.',
  'in_force': _version,
  'open_version': {
    ..._version,
    'number': 4,
    'state': 'draft',
    'missing': [
      {
        'code': 'name_a_skill',
        'en': 'Name at least one skill.',
        'ar': 'اذكر مهارة واحدة على الأقل.',
      },
    ],
    'trial': {'passed': null, 'covers': <String>[], 'at': null, 'why': null},
  },
  'skills': [
    {
      'key': 'compare_books',
      'name': 'Compare the books',
      'name_ar': 'مقارنة الدفاتر',
      'version': 1,
      'ready': true,
      'why': null,
      'missing': <String>[],
    },
    {
      'key': 'read_bank',
      'name': 'Read the bank',
      'name_ar': 'قراءة البنك',
      'version': 1,
      'ready': false,
      'why': 'no_bank',
      'missing': ['bank'],
    },
  ],
  'leads': [_finance],
  'manages': <Object>[],
  'reviews': [_omar],
  'open_orders': 2,
  'next_turn': '2026-12-26T05:00:00+00:00',
};

/// What a move would change, as `deployments/{d}/moves` answers it.
Map<String, dynamic> wouldChange({
  required String to,
  bool needsReason = false,
  int orders = 0,
  ({String code, String en, String ar})? problem,
}) => {
  'to': to,
  'problems': [?problem?.code],
  'details': [
    if (problem != null) {'code': problem.code, 'en': problem.en, 'ar': problem.ar},
  ],
  'open_orders': orders,
  'changes': [
    if (to == 'place')
      {'what': 'department', 'from': _finance, 'to': _treasury}
    else
      {'what': 'state', 'from': 'active', 'to': to == 'transfer' ? 'retired' : to},
    {
      'what': 'desk',
      'from': {
        'seat': 3,
        'room': 2,
        'floor': 1,
        'label': 'Finance room',
        'label_ar': 'غرفة المالية',
      },
      'to': null,
    },
  ],
  'needs': {
    'permissions': ['workforce.appoint'],
    'held': true,
    'reason': needsReason,
    'handover': orders > 0,
    'approval': to == 'transfer',
  },
};

final departmentsAnswer = <String, dynamic>{
  'data': {
    'may': ['open'],
    'departments': [
      {
        ..._finance,
        'key': 'finance',
        'under': null,
        'position': 1,
        'lead': _layla,
        'manager': _huda,
        'employees': 2,
        'people': 1,
        'closed_at': null,
        'lock_version': 3,
        'may': ['change', 'close'],
      },
      {
        ..._treasury,
        'key': null,
        'under': 4,
        'position': 2,
        'lead': null,
        'manager': null,
        'employees': 0,
        'people': 0,
        'closed_at': null,
        'lock_version': 1,
        'may': ['change', 'close'],
      },
      {
        'id': 6,
        'name': 'Archive',
        'name_ar': 'الأرشيف',
        'key': null,
        'under': null,
        'position': 3,
        'lead': null,
        'manager': null,
        'employees': 0,
        'people': 0,
        'closed_at': '2026-11-01T08:00:00+00:00',
        'lock_version': 2,
        'may': ['reopen'],
      },
    ],
    'could_open': [
      {'key': 'marketing', 'name': 'Marketing', 'name_ar': 'التسويق', 'fits': true, 'roles': 4},
      {'key': 'legal', 'name': 'Legal', 'name_ar': 'القانونية', 'fits': null, 'roles': 1},
    ],
  },
};

final _colleague = <String, dynamic>{
  'id': 3,
  'person': _huda,
  'part': 'manager',
  'title': 'Head of accounts',
  'title_ar': 'رئيسة الحسابات',
  'look': <String, Object>{},
  'department': _finance,
  'manager': null,
  'standing': 'busy',
  'standing_until': '2026-12-26T05:00:00+00:00',
  'standing_at': '2026-12-25T05:00:00+00:00',
  'from_on': '2026-11-01',
  'until_on': null,
  'here': true,
  'reaches_the_office': true,
  'lock_version': 2,
  'may': ['stand', 'change', 'leave'],
};

final peopleAnswer = <String, dynamic>{
  'data': {
    'may': ['take_in'],
    'people': [_colleague],
  },
};

/// Their part in the office, as the list tells it, with [over].
Map<String, dynamic> colleagueRow([Map<String, Object?> over = const {}]) => {
  ..._colleague,
  ...over,
};

/// `GET colleagues/{user}`: one person with everything that rests with them.
Map<String, dynamic> wholePerson({
  Map<String, Object?> over = const {},
  Map<String, Object?> part = const {},
}) => {
  'data': {
    'who': {..._huda, 'title': 'Head of accounts', 'title_ar': 'رئيسة الحسابات'},
    'is_you': false,
    'colleague': colleagueRow(part),
    'reaches_the_office': true,
    'is_an_owner': false,
    'answers_for': [_layla],
    'manages': [_layla],
    'reviews': <Object>[],
    'manages_people': <Object>[],
    'departments': [_finance],
    'assistants': <Object>[],
    'in_hand': 0,
    'answered_for': 0,
    'to_review': 0,
    'open_orders': 1,
    'may': <String>[],
    'may_approve': <Object>[],
    ...over,
  },
};

/// `GET deployments/{d}/history`.
final historyOfLayla = <String, dynamic>{
  'data': [
    {
      'seq': 9,
      'type': 'deployment.placed',
      'at': '2026-12-20T09:00:00+00:00',
      'about': null,
      'facts': <String, Object>{},
      'who': {..._huda, 'being': 'human'},
      'said': 'Its work was right for a quarter.',
      'level': null,
      'department': _finance,
      'department_from': _treasury,
    },
  ],
  'meta': {'more': false},
};

/// `GET deployments/{d}/officer`, an officer of two companies, of which one is closed to the reader.
final officerOfLayla = <String, dynamic>{
  'data': {
    'officer': 'legal',
    'companies': [
      {
        'company': {'id': 1, 'name': 'First Trading', 'name_ar': 'الأولى للتجارة'},
        'why': null,
        'to': '/legal/officer?entity=1',
        'state': 'rests_until_due',
        'mandate': {
          'given_by': 'هدى',
          'since': '2026-11-01',
          'until': null,
          'next_at': '2026-12-26T04:00:00+00:00',
          'may': <String>[],
        },
        'pause': {'until': '2026-12-28'},
        'waiting': 1,
        'runs': [
          {
            'id': 5,
            'at': '2026-12-20T04:00:00+00:00',
            'state': 'finished',
            'name': null,
            'name_ar': null,
            'to': '/legal/officer/runs/5',
          },
        ],
      },
      {
        'company': {'id': 2, 'name': 'Second Retail', 'name_ar': 'الثانية للتجزئة'},
        'why': 'not_permitted',
      },
    ],
  },
};

/// `GET performance/{d}`: a share, a count too small for one, and nothing at all.
final performanceOfLayla = <String, dynamic>{
  'data': {
    'measures': [
      for (final (name, nameAr, share, n, all, en, ar) in const [
        ('Accuracy', 'الدقة', '98.4', 246, 250, 'Checked', 'خضع للفحص'),
        (
          'Done again',
          'أُعيد عمله',
          null,
          2,
          9,
          'Too few to give a share.',
          'أقل من أن تُعطى نسبة.',
        ),
        ('Forecasts', 'التوقعات', null, null, null, 'Nothing was forecast.', 'لم يُتوقع شيء.'),
      ])
        {
          'key': name,
          'name': name,
          'name_ar': nameAr,
          'share': share,
          'numerator': n,
          'denominator': all,
          'state': {'code': 'verified', 'en': en, 'ar': ar},
          'why': null,
        },
    ],
  },
};

final candidatesAnswer = <String, dynamic>{
  'data': [
    {..._huda, 'is_a_colleague': true, 'may_review': true},
    {
      'kind': 'person',
      'id': 8,
      'name': 'سامي',
      'name_ar': 'سامي',
      'title': null,
      'title_ar': null,
      'is_a_colleague': false,
      'may_review': false,
    },
  ],
};

/// `GET organisation`: Huda over Layla over Omar, a department nobody leads, and somebody who has left.
final organisationAnswer = <String, dynamic>{
  'data': {
    'may': ['staff'],
    'nodes': [
      {
        ..._node('u7', 'human', 'Huda', 'هدى', under: null),
        'title': 'Finance Manager',
        'title_ar': 'مديرة المالية',
      },
      _node('d12', 'ai', 'Layla', 'ليلى', under: 'u7'),
      _node('d13', 'ai', 'Omar', 'عمر', under: 'd12'),
    ],
    'departments': <Object>[],
    'empty': [
      {'what': 'nobody_leads', 'department': _treasury, 'who': null},
    ],
    'former': {
      'total': 1,
      'people': <Object>[],
      'employees': [
        {
          ..._node('d9', 'ai', 'Rami', 'رامي', under: null),
          'state': 'retired',
          'until_on': '2026-12-01',
        },
      ],
    },
  },
};

Map<String, dynamic> _node(
  String id,
  String being,
  String name,
  String nameAr, {
  required String? under,
}) => {
  'id': id,
  'being': being,
  'name': name,
  'name_ar': nameAr,
  'title': null,
  'title_ar': null,
  'department': 'Finance',
  'department_ar': 'المالية',
  'department_id': 4,
  'look': const <String, Object>{},
  'state': being == 'ai' ? 'active' : null,
  'to': '/workforce/${being == 'ai' ? 'employees' : 'people'}/${id.substring(1)}',
  'under': under,
  'line': under == null ? 'to_the_top' : 'named',
};
