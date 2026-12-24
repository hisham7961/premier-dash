/// How the compliance pages read an answer and send a form, by the cases the web's
/// `lib/compliance.test.mjs` is held to: one entry must not be written in two ways by two clients.
library;

import 'package:flutter/widgets.dart' show Locale;
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/compliance.dart';
import 'package:premier_dashboard/models/compliance_forms.dart';
import 'package:premier_dashboard/models/sources.dart' show plainNumber;

import 'compliance_answers.dart' as answers;

const en = Strings(Locale('en'));
const ar = Strings(Locale('ar'));

String plain(String text) => text.replaceAll(RegExp('[\u2066-\u2069]'), '');

/// A question as a form declares it, for what a test says nothing about.
Question asks(
  String key,
  String type, {
  bool required = false,
  bool Function(Answers answers)? when,
}) => Question(key, type, key, required: required, when: when);

void main() {
  test('a comma that groups thousands is dropped, and a doubtful one is sent as typed', () {
    const read = {
      '1,250.5': '1250.5',
      '1٬250٫5': '1250.5',
      '۱۲۵': '125',
      '١٢٬٣٤٥٫٦٧٨': '12345.678',
      '1,250,000': '1250000',
      '-3,000': '-3000',
      '5': '5',
      '': '',
    };
    read.forEach((typed, figure) {
      expect(figureTyped(typed), figure, reason: typed);
      expect(plainNumber(typed), figure, reason: typed);
    });

    // A hundred and a half to one person, a thousand and five without its comma: the server is
    // asked, and refuses.
    for (final doubtful in const ['100,5', '1,250,5', '12,34,567']) {
      expect(figureTyped(doubtful), doubtful);
      expect(plainNumber(doubtful), doubtful);
    }
  });

  test('a form sends what each type of field holds, and an emptied field as none', () {
    final questions = [
      asks('note', 'text'),
      asks('emptied', 'text'),
      asks('seats', 'number'),
      asks('cross_border', 'yes_no'),
      asks('unsaid', 'yes_no'),
      asks('premium', 'amount'),
      asks('no_premium', 'amount'),
      asks('owner', 'person'),
      asks('documents', 'documents'),
      asks('places', 'places'),
      asks('found_at', 'moment'),
      asks('on', 'date'),
    ];

    expect(
      formPayload(questions, {
        'note': '  Kept  ',
        'emptied': ' ',
        'seats': '1,200',
        'cross_border': 'no',
        'unsaid': '',
        'premium': {'amount': '1,250.5', 'currency': 'KWD'},
        'no_premium': {'amount': '', 'currency': 'KWD'},
        'owner': '3',
        'documents': ['7', '9'],
        'places': ['KW'],
        'found_at': '2026-12-01T10:30',
        'on': '2026-12-01',
      }),
      {
        'note': 'Kept',
        'emptied': null,
        'seats': 1200,
        'cross_border': false,
        'unsaid': null,
        'premium': {'amount': '1250.5', 'currency': 'KWD'},
        'no_premium': null,
        'owner': 3,
        'documents': [7, 9],
        'places': ['KW'],
        'found_at': '2026-12-01T10:30:00+03:00',
        'on': '2026-12-01',
      },
    );
  });

  test('a moment is typed and sent in the time of the business', () {
    final questions = [asks('found_at', 'moment')];
    final held = formValues(questions, starting({'found_at': '2026-06-01T06:00:00Z'}));

    expect(held, {'found_at': '2026-06-01T09:00'});
    expect(formPayload(questions, held), {'found_at': '2026-06-01T09:00:00+03:00'});
  });

  test('a withheld value is left out of a form, so that saving cannot write the mask over it', () {
    final questions = [asks('name', 'text'), asks('role', 'text'), asks('scope', 'places')];
    final values = formValues(questions, const [
      {'key': 'name', 'value': '•••', 'withheld': true},
      {'key': 'role', 'value': 'Processor', 'withheld': false},
      {
        'key': 'scope',
        'value': [
          {'code': 'KW', 'name': 'Kuwait'},
        ],
        'withheld': false,
      },
    ]);

    expect(values, {
      'role': 'Processor',
      'scope': ['KW'],
    });
    expect(formPayload(questions, values), {
      'role': 'Processor',
      'scope': ['KW'],
    });
  });

  test('nothing chosen and nothing typed is no answer to a question that needs one', () {
    final questions = [
      asks('documents', 'documents', required: true),
      asks('steps', 'steps', required: true),
      asks('title', 'text', required: true),
      asks('note', 'note'),
      asks('severity', 'choice', required: true, when: (given) => given['title'] == 'A'),
    ];

    expect(
      leftEmpty(questions, {
        'documents': <String>[],
        'steps': <Json>[],
        'title': ' ',
        'note': '',
        'severity': '',
      }),
      {'documents', 'steps', 'title'},
      reason: 'and what is not asked yet is not missing',
    );
    expect(
      leftEmpty(questions, {
        'documents': ['7'],
        'steps': [
          {'title': 'Check'},
        ],
        'title': 'B',
        'note': '',
        'severity': '',
      }),
      isEmpty,
    );
  });

  test('a refusal stands beside the question it is about, and its first sentence is kept', () {
    final refused = ApiException(
      status: 422,
      code: 'unprocessable',
      message: '',
      payload: answers.refusal(const [
        ('required:document_ids', 'document_ids', 'A document is needed.', 'المستند مطلوب.'),
        ('invalid', 'fields.ends_on', 'It ends before it starts.', 'ينتهي قبل أن يبدأ.'),
        ('unknown:document_ids', 'document_ids', 'Another sentence.', 'جملة أخرى.'),
        ('entity_not_formed_yet', null, 'It does not exist yet.', 'لم تتأسس بعد.'),
      ]).$2,
    );

    expect(besideQuestions(en, refused, const {'document_ids', 'ends_on'}), {
      'document_ids': 'A document is needed.',
      'ends_on': 'It ends before it starts.',
    });
    expect(besideQuestions(ar, refused, const {'ends_on'}), {'ends_on': 'ينتهي قبل أن يبدأ.'});
    expect(besideQuestions(en, null, const {'ends_on'}), isEmpty);
  });

  test('an entry about a person goes by what tells it apart, and a withheld name says so', () {
    final kind = answers.permits(over: const {'names_people': true});
    final entry = answers.permit(over: const {'names_people': true, 'label': 'Workforce document'});

    expect(plain(entryName(en, kind, entry)), 'Trade licence', reason: 'its number is beside it');

    (entry['fields'] as List)[1]['withheld'] = true;
    expect(plain(entryName(en, kind, entry)), 'Trade licence, Name withheld');
    expect(
      plain(entryName(ar, answers.permits(), answers.permit())),
      'الرخصة التجارية 2026',
      reason: 'and any other goes by its title',
    );
  });

  test('nothing being asked has three reasons, and none of them is that all is well', () {
    Json area(String state, List<String> evidence) => {
      'applicability': {'state': state, 'evidence': evidence},
    };
    final undecided = area('unknown', const []);
    final byRule = area('applicable', const ['rule_version:12']);
    final byFact = area('applicable', const ['fact:director']);

    expect(whyNothingAsked([undecided, byFact]), 'none');
    expect(whyNothingAsked([undecided, byRule]), 'notDrawnUp');
    expect(whyNothingAsked([byRule], planned: true), 'notFormed');
    expect(appliesKey('applicable', planned: true), 'legal.compliance.applies.wouldApply');
    expect(appliesKey('unknown', planned: true), 'legal.compliance.applies.unknown');
  });

  test('nobody types a duty of law in, and each kind of thing that asks wants its own proof', () {
    final questions = requirementQuestions(en, answers.askingWords);
    List<String> required(String source) => [
      for (final question in questions)
        if (question.required && (question.when?.call({'source_class': source}) ?? true))
          question.key,
    ];

    expect(questions.first.options.map((one) => one['value']), isNot(contains('statute')));
    expect(required('contract'), [
      'source_class',
      'title',
      'counterparty',
      'agreement_document_id',
    ]);
    expect(required('platform_rule'), [
      'source_class',
      'title',
      'platform',
      'document_reference',
      'document_retrieved_on',
    ]);
    expect(required('internal_policy'), [
      'source_class',
      'title',
      'approved_by_name',
      'approved_on',
    ]);
    expect(required('guidance'), ['source_class', 'title', 'issuer']);
  });

  test('a duty of law keeps its words and the day the law set, whoever edits it', () {
    List<String> asked(Json over) => [
      for (final question in requirementEdits(en, {
        'origin': 'entered',
        'due_is_set_by_law': false,
        ...over,
      }))
        question.key,
    ];

    expect(asked(const {}), [
      'title',
      'title_ar',
      'detail',
      'owner_user_id',
      'due_on',
      'next_review_on',
    ]);
    expect(asked(const {'origin': 'derived', 'due_is_set_by_law': true}), [
      'detail',
      'owner_user_id',
      'next_review_on',
    ]);
  });

  test('an entry is sent in two halves, and one about a person has no title to put a name in', () {
    final kind = answers.permits(over: const {'names_people': true, 'holds_personal_data': true});
    final questions = entryQuestions(en, kind);

    expect(questions.map((question) => question.key), isNot(contains('label')));
    expect(questions.firstWhere((question) => question.key == 'retain_until').required, isTrue);
    expect(
      entryPayload(const {
        'label': 'A',
        'permit_type': 'storage',
        'owner_user_id': 3,
        'ends_on': null,
      }),
      {
        'label': 'A',
        'owner_user_id': 3,
        'fields': {'permit_type': 'storage', 'ends_on': null},
      },
    );
  });

  test('a step travels with what it needs, and an amount goes back to its two columns', () {
    expect(
      workflowPayload(const {
        'title': 'A',
        'module_key': 'privacy',
        'steps': [
          {'id': 4, 'title': 'Check', 'title_ar': null, 'due_offset_days': 5, 'position': 1},
        ],
      }),
      {
        'title': 'A',
        'module_key': 'privacy',
        'steps': [
          {
            'title': 'Check',
            'title_ar': null,
            'due_offset_days': 5,
            'evidence_wanted': null,
            'needs_approval': false,
          },
        ],
      },
    );
    expect(
      costPayload(const {
        'category': 'other',
        'amount': {'amount': '100', 'currency': 'KWD'},
      }),
      {'category': 'other', 'amount': '100', 'currency': 'KWD'},
    );
    expect(costPayload(const {'category': 'other', 'amount': null}), {
      'category': 'other',
      'amount': null,
      'currency': null,
    });
  });

  test('what each kind of asker wants is counted apart, and what nobody assessed is not met', () {
    final rows = [
      answers.requirement(),
      answers.requirement(status: 'met', over: const {'id': 3}),
      answers.requirement(status: 'not_applicable', over: const {'id': 4}),
      answers.requirement(status: 'met', over: const {'id': 5, 'retired_at': '2026-12-01'}),
      answers.requirement(asks: 'contract', status: 'blocked', over: const {'id': 6}),
    ];
    final groups = SourceGroup.of(rows, answers.askingWords);

    expect(groups.map((group) => group.source['value']), ['statute', 'contract']);
    expect(
      (groups.first.met, groups.first.owed, groups.first.ended),
      (1, 2, 1),
      reason: 'one was never looked at, one does not apply and one is no longer asked',
    );
    expect((groups.last.met, groups.last.owed), (0, 1), reason: 'blocked is still asked for');
  });

  test('facts put together twice keep their order beside words that run the other way', () {
    final listed = together(ar, ['Example list', '1 يناير 2026']);

    // The whole of it is isolated words, so isolating it once more would leave nothing to say
    // which way it runs, and the date would jump ahead of the name.
    expect(kept(listed), listed);
    expect(plain(together(ar, [listed, '10:30'])), 'Example list، 1 يناير 2026، 10:30');
  });

  test('a day is counted from today where the business is, not where the server or phone is', () {
    // Eleven at night in London is already the next day in Kuwait.
    final now = DateTime.utc(2026, 12, 21, 22);

    expect(daysUntil('2026-12-22', now: now), 0);
    expect(daysUntil('2026-12-21', now: now), -1);
    expect(daysUntil('2027-01-01', now: now), 10);
  });
}
