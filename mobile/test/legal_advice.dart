/// What the server says of advisers from outside, of what they are asked and of the rooms their
/// papers can be put in. Every name here is made up.
library;

import 'dart:ui' show Locale;

import 'package:flutter/services.dart' show SystemChannels;
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';

import 'legal_screen.dart';

typedef Json = Map<String, dynamic>;

/// The words of a key, for what a test looks for on the screen or presses.
String en(String key, [Json? args]) => const Strings(Locale('en'))(key, args);
String ar(String key, [Json? args]) => const Strings(Locale('ar'))(key, args);

/// The English words for this many of something.
String enCount(String key, int count) => const Strings(Locale('en')).plural(key, count);

Json named(String name, String nameAr) => {'name': name, 'name_ar': nameAr};
Json worded(String text, String textAr) => {'text': text, 'text_ar': textAr};
Json option(String key, String name, String nameAr) => {'key': key, ...named(name, nameAr)};

/// Digests, as long as a real one and easy to tell apart.
final firstVersion = '1a' * 32;
final laterVersion = '2b' * 32;

final choices = {
  'roles': [option('external_lawyer', 'External lawyer', 'محامٍ خارجي')],
  'disciplines': [
    {
      ...option('law', 'Law', 'القانون'),
      'usual_areas': ['documents', 'cases'],
    },
    {
      ...option('tax', 'Tax', 'الضرائب'),
      'usual_areas': ['tax', 'filings'],
    },
  ],
  'areas': [
    option('documents', 'Documents and letters', 'المستندات والمراسلات'),
    option('cases', 'Cases and risks', 'القضايا والمخاطر'),
    option('tax', 'Taxes', 'الضرائب المستحقة'),
    option('filings', 'Returns', 'الإقرارات'),
  ],
  'categories': [option('accounting', 'The accounts', 'الحسابات')],
};

const whatAVerdictIs =
    'A verdict is an opinion. It settles nothing, files nothing and changes no record here.';

// ─── What an adviser is asked ───

/// What was given to an adviser: a letter, until told otherwise.
Json given([Json over = const {}]) => {
  'id': 21,
  'kind': 'letter',
  'kind_label': named('A letter', 'رسالة'),
  'subject_id': 12,
  'page': null,
  'title': 'The bank asks for the renewed licence',
  'title_ar': 'البنك يطلب الرخصة المجددة',
  'to': '/legal/correspondence/12?entity=1',
  'purpose': 'To draft the reply.',
  'copies': false,
  'from': '2026-12-20T08:00:00Z',
  'until': '2026-12-31T20:59:59Z',
  'state': 'standing',
  'state_label': named('Open to the adviser', 'متاح للمستشار'),
  'because': null,
  'given_by': 'Reem Example',
  'given_at': '2026-12-20T08:00:00Z',
  'ended_at': null,
  'ended_by': null,
  'ended_because': null,
  ...over,
};

/// `GET …/engagements/{engagement}/assignments`.
Json assigned([List<Json> rows = const []]) => {
  'data': rows,
  'meta': {
    'choices': {
      'kinds': [
        {...option('letter', 'A letter', 'رسالة'), 'area': 'documents'},
        {...option('case', 'A case', 'قضية'), 'area': 'cases'},
      ],
      'pages': [
        {...option('law', 'The law in force', 'القانون الساري'), 'area': 'rules'},
      ],
    },
    'may_be_given': ['documents'],
    'may_allow_copies': true,
  },
};

/// A question about one record, waiting for its answer.
Json review([Json over = const {}]) => {
  'id': 7,
  'engagement_id': 4,
  'state': 'open',
  'state_label': named('Waits for an answer', 'بانتظار الجواب'),
  'subject': {
    'kind': 'filing',
    'kind_label': named('A return', 'إقرار'),
    'id': 31,
    'title': 'Value added tax of the third quarter',
    'title_ar': 'ضريبة القيمة المضافة للربع الثالث',
    'gone': false,
    'period': '2026-Q3',
    'due_on': '2026-10-28',
    'version': 2,
  },
  'question': 'Is the tax on the two imports treated as it should be?',
  'wanted_by': '2026-12-28',
  'asked_by': 'Reem Example',
  'asked_at': '2026-12-20T08:00:00Z',
  'adviser': {'id': 1, 'name': 'Reader'},
  'needs_a_signature': false,
  'verdict': null,
  'verdict_label': null,
  'remarks': null,
  'answered_at': null,
  'signed_as': null,
  'vouched': null,
  'signed_before_vouching': null,
  'versions': {
    'asked': firstVersion,
    'answered': null,
    'now': firstVersion,
    'moved_since_asked': false,
    'moved_since_answered': false,
  },
  'given_outside': null,
  'taken_back_because': null,
  'may_answer': true,
  'cannot_answer': const <Json>[],
  'has_a_file': false,
  ...over,
};

/// The same about a version of a rule, which is accepted by putting a name under it.
Json reviewOfARule([Json over = const {}]) => review({
  'subject': {
    'kind': 'rule_version',
    'kind_label': named('A rule', 'قاعدة'),
    'id': 12,
    'title': 'Example filing rule',
    'title_ar': 'قاعدة إيداع للمثال',
    'gone': false,
    'version': '2026.01',
  },
  'needs_a_signature': true,
  ...over,
});

/// One question as its page asks for it. [signsAs] is the licence a signature would name today, and
/// [cannotSign] why there is none.
Json oneReview(Json review, {Json? signsAs, List<Json> cannotSign = const []}) => {
  'data': review,
  'meta': {
    'verdicts': worded(whatAVerdictIs, 'الرأي لا يحسم شيئاً ولا يقدّم شيئاً ولا يغيّر سجلاً هنا.'),
    'signs_as': signsAs,
    'cannot_sign': cannotSign,
  },
};

const licence = {
  'body': 'Example Bar Association',
  'body_ar': 'جمعية المحامين للمثال',
  'number': 'EX-104',
  'valid_until': '2027-05-31',
};

/// Something an adviser asked the business for.
Json request([Json over = const {}]) => {
  'id': 21,
  'engagement_id': 4,
  'kind': 'missing_data',
  'kind_label': named('Something is missing', 'شيء ناقص'),
  'title': 'The customs papers of July',
  'detail': 'Two of the three declarations are not among the documents.',
  'about': null,
  'needed_on': '2026-12-27',
  'state': 'open',
  'state_label': named('Waits for an answer', 'بانتظار الجواب'),
  'asked_by': 'Reader',
  'asked_at': '2026-12-21T08:00:00Z',
  'asked_of': 'Reem Example',
  'answer': null,
  'answered_by': null,
  'answered_at': null,
  'document': null,
  'closed_at': null,
  'taken_back_because': null,
  'may_close': true,
  ...over,
};

/// Where an adviser starts: `GET /legal/portal/entities/1`.
Json start({
  Json? terms,
  List<Json> reviews = const [],
  List<Json> requests = const [],
  Json more = const {},
}) => {
  'data': {
    ...(terms ?? engagement()),
    'assigned': const <Json>[],
    'reviews': reviews,
    'requests': requests,
    'contacts': [
      {'id': 9, 'name': 'Reem Example'},
    ],
    'signs_as': null,
    'cannot_sign': const <Json>[],
    ...more,
  },
  'meta': {
    'verdicts': worded(whatAVerdictIs, 'الرأي لا يحسم شيئاً ولا يقدّم شيئاً ولا يغيّر سجلاً هنا.'),
    'may_mark': false,
    'request_kinds': [
      option('missing_data', 'Something is missing', 'شيء ناقص'),
      option('task', 'Something has to be done', 'عمل مطلوب'),
    ],
    'accepted_extensions': ['pdf'],
    'max_bytes': 1048576,
    'choices': choices,
  },
};

// ─── The side of whoever looks after advisers ───

const looksAfterAdvisers = ['legal.view', 'legal.manage_advisors'];

/// `GET /legal/advisors`.
Json advisers([List<Json> people = const []]) => {
  'data': people,
  'meta': {'choices': choices, 'invitation_days': 7, 'today': '2026-12-22'},
};

Json adviser([Json over = const {}]) => {
  'id': 41,
  'name': 'Salem Example',
  'signs_in_as': 'salem@adviser.test',
  'role': option('external_lawyer', 'External lawyer', 'محامٍ خارجي'),
  'active': true,
  'invitation': null,
  'engagements': const <Json>[],
  'may_sign_in': const <Json>[],
  'vouched': true,
  ...over,
};

/// `GET /legal/advisors/41`: what [adviser] says and whose word the account rests on. [cannotVouch]
/// is why the reader cannot confirm it.
Json oneAdviser({
  List<Json> given = const [],
  Json? ended,
  List<Json> linked = const [],
  List<Json> cannotVouch = const [],
}) => {
  'data': adviser({
    'standings': const <Json>[],
    'vouching': {'given': given, 'ended': ended, 'linked': linked},
  }),
  'meta': {
    'choices': choices,
    'standing_note': worded('Nobody asked a register.', 'لم يُسأل أي سجل.'),
    'vouching_note': worded('A signature rests on it.', 'يقوم التوقيع عليه.'),
    'cannot_vouch': cannotVouch,
  },
};

/// `GET /legal/entities/1/engagements`.
Json engagedHere([List<Json> rows = const [], Json meta = const {}]) => {
  'data': rows,
  'meta': {
    'waiting': const <Json>[],
    'choices': choices,
    'needs_a_second_person': true,
    'today': '2026-12-22',
    'latest_end': '2027-12-22',
    'notes': const <String, Object?>{},
    ...meta,
  },
};

const whatARoomCannotDo =
    'Whoever opens a document can photograph it. A room shows who opened what, and cannot call back '
    'what was seen.';

/// A room with one paper that was agreed to and no link to it.
Json room([Json over = const {}]) => {
  'data': {
    'id': 3,
    'name': 'Licences for the bank',
    'recipient': 'Example Bank',
    'purpose': 'Opening an account in the name of the company.',
    'from': '2026-12-20',
    'until': '2027-01-20',
    'zone': 'Asia/Kuwait',
    'zone_label': named('Kuwait Time', 'توقيت الكويت'),
    'state': 'open',
    'state_label': named('Open', 'مفتوحة'),
    'released_at': '2026-12-20T09:00:00Z',
    'waiting': null,
    'made_by': 'Reem Example',
    'made_at': '2026-12-19T09:00:00Z',
    'documents': [
      {
        'id': 11,
        'document_id': 1,
        'title': 'Trade licence',
        'title_ar': 'الرخصة التجارية',
        'version': 1,
        'allows': 'view',
        'allows_label': named('Read on the screen', 'القراءة على الشاشة'),
        'download_limit': null,
        'downloads': 0,
        'released': true,
        'in_the_way': const <Json>[],
        'added_by': 'Reem Example',
        'added_at': '2026-12-19T09:10:00Z',
      },
    ],
    'links': const <Json>[],
    ...over,
  },
  'meta': {
    'limits': worded(whatARoomCannotDo, 'من يفتح مستنداً يستطيع تصويره، ولا يُسترد ما رآه أحد.'),
    'today': '2026-12-22',
    'latest_end': '2027-06-20',
    'zone': 'Asia/Kuwait',
    'zone_label': named('Kuwait Time', 'توقيت الكويت'),
    'agrees_alone': false,
    'most_downloads': 100,
    'can_be_shared': ['pdf'],
    'choices': {
      'allows': [option('view', 'Read on the screen', 'القراءة على الشاشة')],
    },
  },
};

extension Asking on LegalScreen {
  /// What was sent the last time this was asked for.
  Object? sent(String method, String path) =>
      asked.lastWhere((one) => one.method == method && one.path == path).body;

  bool didAsk(String path) => asked.any((one) => one.path == path);
}

/// Reads what was put on the clipboard of the phone the test runs on.
String? Function() watchClipboard(WidgetTester tester) {
  String? held;
  final messenger = tester.binding.defaultBinaryMessenger;
  messenger.setMockMethodCallHandler(SystemChannels.platform, (call) async {
    if (call.method == 'Clipboard.setData') held = '${(call.arguments as Map)['text']}';

    return null;
  });
  addTearDown(() => messenger.setMockMethodCallHandler(SystemChannels.platform, null));

  return () => held;
}
