/// An invented office for the tests of the phone, as `GET now` tells it: a house, and people seated in it at the
/// places it really has, each in a state of the projection.
library;

import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/office/plan.dart';

const _women = [
  ('Layla', 'ليلى'),
  ('Huda', 'هدى'),
  ('Amal', 'أمل'),
  ('Salma', 'سلمى'),
  ('Noor', 'نور'),
  ('Rana', 'رنا'),
];
const _men = [
  ('Omar', 'عمر'),
  ('Karim', 'كريم'),
  ('Yusuf', 'يوسف'),
  ('Tariq', 'طارق'),
  ('Sami', 'سامي'),
  ('Majed', 'ماجد'),
];
const _families = [
  ('Haddad', 'حداد'),
  ('Saleh', 'صالح'),
  ('Nasser', 'ناصر'),
  ('Aziz', 'عزيز'),
  ('Rahman', 'رحمن'),
];

const roomNames = <String, String>{
  'Strategy': 'الاستراتيجية',
  'Finance': 'المالية',
  'Law': 'القانونية',
  'Marketing': 'التسويق',
  'Operations': 'العمليات',
  'Chief of Staff': 'رئيس الديوان',
  'Reception': 'الاستقبال',
  'Meeting room': 'غرفة الاجتماعات',
  'Commerce': 'التجارة',
  'Products': 'المنتجات',
  'Audit': 'التدقيق',
  'People': 'الموارد البشرية',
  'Head of Commerce': 'مدير التجارة',
  'Data': 'البيانات',
  'Specialists': 'المختصون',
  'Ground floor': 'الطابق الأرضي',
  'First floor': 'الطابق الأول',
  'Growth': 'النمو',
  'Finance and law': 'المالية والقانون',
  'Technology': 'التقنية',
  'Executive floor': 'طابق الإدارة', //
};

typedef State = ({String state, String posture, bool isAtWork, String en, String ar});
const states = <State>[
  (state: 'working', posture: 'works_at_desk', isAtWork: true, en: 'Working', ar: 'يعمل'),
  (
    state: 'working',
    posture: 'reads_at_desk',
    isAtWork: true,
    en: 'Reads the sources',
    ar: 'يقرأ المصادر',
  ),
  (
    state: 'waiting_approval',
    posture: 'waits_at_desk',
    isAtWork: false,
    en: 'Waits for an approval',
    ar: 'ينتظر موافقة',
  ),
  (state: 'working', posture: 'works_at_desk', isAtWork: true, en: 'Working', ar: 'يعمل'),
  (state: 'available', posture: 'sits_at_desk', isAtWork: false, en: 'Available', ar: 'متاح'),
  (state: 'failed', posture: 'stands_by', isAtWork: false, en: 'Did not succeed', ar: 'لم ينجح'),
  (
    state: 'reviewing',
    posture: 'reviews_standing',
    isAtWork: true,
    en: 'Reviews a result',
    ar: 'يراجع نتيجة',
  ),
  (state: 'paused', posture: 'sits_at_desk', isAtWork: false, en: 'Paused', ar: 'متوقف مؤقتًا'),
  (state: 'done', posture: 'sits_at_desk', isAtWork: false, en: 'Done', ar: 'أنجز'),
];

const marks = {
  'working': 'busy',
  'waiting_approval': 'waits',
  'failed': 'failed',
  'reviewing': 'review',
  'paused': 'stopped',
  'done': 'done', //
};

Map<String, dynamic> figureAt(int n, SeatPlan seat, {State? as, bool meets = false}) {
  final its = as ?? states[n % states.length];
  final isWoman = n.isEven;
  final (en, ar) = (isWoman ? _women : _men)[(n ~/ 2) % 6];
  final (familyEn, familyAr) = _families[n % 5];
  final isAi = n % 7 != 6;
  return {
    'id': '${isAi ? 'd' : 'u'}${n + 1}',
    'being': isAi ? 'ai' : 'human',
    'name': '$en $familyEn',
    'name_ar': '$ar $familyAr',
    'title': 'Accountant',
    'title_ar': 'محاسب',
    'role': 'accountant',
    'department': {'id': 1, 'key': 'finance', 'name': 'Finance', 'name_ar': 'المالية'},
    'look': {'cast': '${isWoman ? 'w' : 'm'}0${(n ~/ 2) % 7 + 1}'},
    'to': null,
    'state': meets ? 'meeting' : its.state,
    'mark': meets ? 'busy' : marks[its.state] ?? 'none',
    'posture': meets ? 'sits_in_meeting' : its.posture,
    'room': seat.room,
    'seat': seat.id,
    'desk': {'floor': seat.floor, 'room': seat.room, 'seat': seat.id},
    'is_at_work': meets || its.isAtWork,
    'said': meets ? {'en': 'In a meeting', 'ar': 'في اجتماع'} : {'en': its.en, 'ar': its.ar},
    'why': its.state == 'waiting_approval' && !meets
        ? {'en': 'Finance decides on it.', 'ar': 'تبت فيه المالية.'}
        : null,
    'since': '2026-12-25T08:00:00Z',
    'last_heard': null,
    'is_withheld': false,
    'doing': its.isAtWork && !meets
        ? {
            'order': 100 + n,
            'title': 'مراجعة كشف الحساب',
            'stage': 'running',
            'step': {'en': 'Read the books', 'ar': 'قراءة الدفاتر'},
            'steps_done': 3,
            'steps_known': 5,
            'steps_said': {'en': '3 of 5 steps', 'ar': '3 من 5 خطوات'},
            'to': null,
          }
        : null,
    'meeting': meets ? 5 : null,
    'waiting': 0,
    'elsewhere': null,
    'may': ['talk', 'give_work', 'pause'],
  };
}

/// [layout] with [many] people in it: the meeting room first where [meets] is given, then the desks of every floor
/// in turn. The counts are reckoned as the server reckons them.
Map<String, dynamic> peopled(
  Map<String, dynamic> layout,
  Furniture furniture, {
  required int many,
  int meets = 5,
  String? floor,
}) {
  final named = {
    ...layout,
    'floors': [
      for (final one in listOf(layout['floors']))
        {
          ...mapOf(one),
          'label_ar': roomNames[mapOf(one)['label']] ?? mapOf(one)['label'],
          'rooms': [
            for (final room in listOf(mapOf(one)['rooms']))
              {...mapOf(room), 'label_ar': roomNames[mapOf(room)['label']] ?? mapOf(room)['label']},
          ],
        },
    ],
  };
  final house = HousePlan(named, furniture);
  final seats = [
    for (final floor in house.floors) [...floor.seats.where((seat) => seat.kind == 'work')],
  ];
  final board = [
    for (final seat in house.floors.first.seats)
      if (seat.kind == 'meet' && seat.room == '${house.floors.first.id}.m') seat,
  ];
  final places = <(SeatPlan, bool)>[for (final seat in board.take(meets)) (seat, true)];
  for (var n = 0; places.length < many && seats.any((row) => n < row.length); n++) {
    for (final row in seats) {
      if (n < row.length && places.length < many && (floor == null || row[n].floor == floor)) {
        places.add((row[n], false));
      }
    }
  }
  if (floor != null) {
    // More than have a desk there: they sit and stand wherever else one can.
    final taken = {for (final (seat, _) in places) seat.id};
    for (final seat in house.floors.firstWhere((one) => one.id == floor).seats) {
      if (places.length < many &&
          !taken.contains(seat.id) &&
          !const {'lift', 'entry'}.contains(seat.kind)) {
        places.add((seat, true));
      }
    }
  }
  final figures = [
    for (final (n, (seat, meets)) in places.indexed) figureAt(n, seat, meets: meets),
    // And whoever is left has no place of their own and stands in a room.
    if (floor != null)
      for (var n = places.length; n < many; n++)
        {...figureAt(n, places[n - places.length].$1), 'seat': null},
  ];
  Map<String, dynamic> count(String key) {
    final all = <String, dynamic>{};
    for (final one in figures) {
      final of = mapOf(
        all.putIfAbsent('${mapOf(one['desk'])[key]}', () => {'at_work': 0, 'of': 0}),
      );
      of['of'] = (of['of'] as int) + 1;
      if (one['is_at_work'] == true) of['at_work'] = (of['at_work'] as int) + 1;
    }
    return all;
  }

  return {
    'data': {
      'seq': 40,
      'office_id': 21,
      'as_of': '2026-12-25T08:24:00Z',
      'poll_after': 5,
      'known': 'k1', //
      'office': {
        'id': 21,
        'kind': 'company',
        'name': 'Rosalie Trading',
        'name_ar': 'روزالي للتجارة',
        'state': 'on', //
        'zone': 'Asia/Dubai', 'holds': <Object>[], 'may': ['arrange', 'meet'],
      },
      'layout': named,
      'figures': figures,
      'gatherings': [
        if (board.isNotEmpty && meets > 0)
          {
            'id': 'm5',
            'meeting': 5,
            'room': board.first.room,
            'speaking': null,
            'since': '2026-12-25T08:10:00Z', //
            'figures': [
              for (final one in figures)
                if (one['meeting'] != null) one['id'],
            ],
            'who': [
              for (final one in figures)
                if (one['meeting'] != null) one['id'],
            ],
            'subject': 'هامش الربع', 'to': null,
          },
      ],
      'counts': {
        'employees': figures.where((one) => one['being'] == 'ai').length,
        'people': figures.where((one) => one['being'] != 'ai').length,
        'at_work': figures.where((one) => one['is_at_work'] == true).length,
        'states': <String, dynamic>{},
        'rooms': count('room'),
        'floors': count('floor'),
        'pieces': <String, dynamic>{},
      },
      'why': null,
    },
  };
}
