/// The pages of the compliance registers, controls and tools on a handset, opened and read.
///
/// One set of screens draws every area from what the server declares, so each test is about one
/// thing a reader could be misled by, and not about one area. The web's
/// `pages/legal/compliancePages.test.mjs` asks the same of the same answers.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/compliance.dart' show rowsOf;
import 'package:premier_dashboard/models/json.dart' show mapOf;
import 'package:premier_dashboard/ui/screens/legal/compliance_links.dart';
import 'package:premier_dashboard/ui/screens/legal/compliance_record_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/compliance_requirement_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/compliance_run_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'compliance_answers.dart';
import 'compliance_pages.dart';
import 'legal_screen.dart';

const _area = '$of/compliance-modules/licences_permits';

// ─── The pages ───

final _entry = about((desk) => ComplianceEntryScreen(desk: desk, id: 5));
final _asked = about((desk) => ComplianceRequirementScreen(desk: desk, id: 2));
final _run = about((desk) => ComplianceRunScreen(desk: desk, id: 1, title: 'Monthly permit check'));

// ─── What the server says to them ───

Map<String, Object> _landing({List<Json>? modules, Json? due, List<Json> asked = const []}) => {
  '/legal/compliance-modules': areas(modules ?? [area()]),
  '$of/compliance-due-items': due ?? dueItems(),
  '$of/compliance-requirements': requirements(asked),
};

/// An area's page, its registers answered from [entries].
Map<String, Object> _areaAnswers({
  List<Json>? registers,
  List<Json> rows = const [],
  List<Json> held = const [],
  List<Json>? entries,
  Json? due,
}) => {
  ...choices,
  _area: areaPage(
    registers:
        registers ??
        [
          permits(entries: const {'live': 1}),
        ],
    rows: rows,
    held: held,
  ),
  '$of/compliance-due-items': due ?? dueItems(),
  '$of/compliance-requirements': requirements(rows),
  '$of/compliance-records': records(entries ?? [permit()]),
};

final _missing = {
  'type': 'storage',
  'label': 'Storage permit',
  'label_ar': 'تصريح تخزين',
  'jurisdiction': {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'},
  'state': 'missing',
  'because': null,
  'because_label': null,
  'because_label_ar': null,
  'requirement_id': 2,
  'records': <Json>[],
  'lacking': <int>[],
};

final _expired = permit(
  values: const {'ends_on': '2026-12-07'},
  over: const {
    'standing': 'expired',
    'standing_label': 'Expired',
    'standing_label_ar': 'منتهٍ',
    'days_left': -15,
    'missing': ['permit_number'],
    'findings': [
      {
        'key': 'example',
        'en': 'The certificate names another address.',
        'ar': 'تذكر الشهادة عنواناً آخر.',
      },
    ],
  },
);

final _askedOfThem = [
  requirement(over: const {'due_on': '2027-01-31'}),
  requirement(
    status: 'met',
    over: const {'id': 3, 'title': 'Renew the storage permit', 'title_ar': 'تجديد تصريح التخزين'},
  ),
  requirement(
    asks: 'contract',
    status: 'blocked',
    over: const {
      'id': 4,
      'title': 'Tell the client of an incident',
      'title_ar': 'إبلاغ العميل بالحادث',
      'status_reason': 'The client has not said whom to tell.',
      'status_reason_ar': 'لم يحدد العميل من يُبلَّغ.',
    },
  ),
  requirement(
    asks: 'guidance',
    status: 'not_applicable',
    over: const {'id': 5, 'title': 'Follow the example guide', 'title_ar': 'اتباع الدليل التجريبي'},
  ),
];

/// Workflows

final _workflowWords = {
  'recurrences': wordList([('monthly', 'Every month', 'كل شهر')]),
  'run_states': wordList([('running', 'Under way', 'جارٍ'), ('stopped', 'Stopped', 'متوقف')]),
  'step_states': wordList([
    ('waiting', 'Not its turn yet', 'لم يحن دورها'),
    ('current', 'Now', 'الآن'),
    ('awaiting_approval', 'Waiting for approval', 'بانتظار الاعتماد'),
    ('done', 'Done', 'تمّت'),
  ]),
};

Json _step(int position, String title, String arabic, String state, [Json over = const {}]) => {
  'id': position,
  'position': position,
  'title': title,
  'title_ar': arabic,
  'detail': null,
  'state': state,
  'due_on': null,
  'due_offset_days': 3,
  'evidence_wanted': null,
  'needs_approval': false,
  'evidence': <Json>[],
  'note': null,
  'carried_out_by': null,
  'carried_out_at': null,
  ...over,
};

/// The duty a run is for: the same one falls due every quarter.
const _duty = {
  'subject': 'obligation',
  'id': 9,
  'module': null,
  'title': 'Quarterly return',
  'title_ar': 'الإقرار الربعي',
  'period_start': '2026-10-01',
  'period_end': '2026-12-31',
  'withheld': false,
};

final _workflows = {
  'data': [
    {
      'id': 2,
      'module': 'licences_permits',
      'title': 'Monthly permit check',
      'title_ar': 'فحص التصاريح الشهري',
      'purpose': null,
      'status': 'active',
      'recurrence': 'monthly',
      'starts_on': '2026-12-01',
      'owner': {'id': 1, 'name': 'Example Reviewer'},
      'steps': [_step(1, 'Read the list', 'قراءة القائمة', 'waiting')],
      'running': 1,
      'runs': [
        {
          'id': 1,
          'state': 'running',
          'state_label': 'Under way',
          'state_label_ar': 'جارٍ',
          'started_on': '2026-12-01',
          'about': _duty,
          'done': 1,
          'of': 3,
          'now': {
            'title': 'Ask for the renewals',
            'title_ar': 'طلب التجديد',
            'owner': 'Example Reviewer',
            'due_on': '2027-01-05',
            'overdue': false,
          },
        },
      ],
    },
  ],
  'meta': {'words': _workflowWords},
};

final _runAnswer = {
  'data': {
    'id': 1,
    'state': 'running',
    'started_on': '2026-12-01',
    'about': _duty,
    'stopped_because': null,
    'steps': [
      _step(1, 'Read the list', 'قراءة القائمة', 'done', const {
        'carried_out_by': 'Example Reviewer',
        'carried_out_at': '2026-12-02T09:00:00+00:00',
        'note': 'Two permits end soon.',
      }),
      _step(2, 'Ask for the renewals', 'طلب التجديد', 'awaiting_approval', const {
        'due_on': '2027-01-05',
        'needs_approval': true,
      }),
      _step(3, 'File the answers', 'حفظ الردود', 'waiting', const {
        'evidence_wanted': 'The new permits',
      }),
    ],
  },
  'meta': {'words': _workflowWords},
};

/// Names compared with lists

final _screeningWords = {
  'outcomes': wordList([
    ('blocked', 'Nothing was compared', 'لم تجرِ مقارنة'),
    ('completed', 'Compared', 'جرت المقارنة'),
  ]),
  'subject_kinds': wordList([('counterparty', 'Customer or supplier', 'عميل أو مورد')]),
  'adjudications': wordList([
    ('pending', 'To decide', 'بانتظار القرار'),
    ('confirmed', 'The same one', 'هو نفسه'),
    ('dismissed', 'Somebody else', 'شخص آخر'),
  ]),
};

Json _comparison([Json over = const {}]) => {
  'id': 1,
  'subject_kind': 'counterparty',
  'subject_label': 'Example Traders',
  'outcome': 'blocked',
  'because': 'No list is on file.',
  'because_ar': 'لا توجد قائمة.',
  'list': null,
  'potential_matches': null,
  'matches': <Json>[],
  'ran_at': '2026-12-20T09:00:00Z',
  ...over,
};

Json _comparisons(List<Json> runs, {required Json position, List<Json> lists = const []}) => {
  'data': runs,
  'meta': {
    'position': position,
    'lists': lists,
    'on_file': 2,
    'likeness_from': '0.45',
    'words': _screeningWords,
  },
};

final _neverCompared = _comparisons(
  [_comparison()],
  position: {
    ...unavailable('no_activity', 'No comparison reached a list.', 'لم تصل أي مقارنة إلى قائمة.'),
    'meta': {'runs_that_searched_a_dated_list': 0, 'runs_that_reached_no_usable_list': 1},
  },
);

const _exampleList = {
  'id': 1,
  'list_key': 'example',
  'publisher': 'Example Authority',
  'publisher_ar': 'الجهة التجريبية',
  'published_on': '2026-12-01',
  'names': 12,
  'usable': true,
  'because': null,
  'because_ar': null,
};

final _compared = _comparisons(
  [
    _comparison({
      'outcome': 'completed',
      'because': null,
      'because_ar': null,
      'list': _exampleList,
      'potential_matches': 1,
      'matches': [
        {
          'id': 9,
          'reference': 'EX-9',
          'name_on_list': 'Exemple Trading',
          'likeness': '0.7142',
          'adjudication': 'pending',
        },
      ],
    }),
  ],
  position: const {
    'state': 'ok',
    'value': 1,
    'meta': {'runs_that_searched_a_dated_list': 1, 'runs_that_reached_no_usable_list': 0},
  },
  lists: const [_exampleList],
);

final _screening = area(
  over: const {
    'key': 'sanctions_screening',
    'label': 'Sanctions screening',
    'label_ar': 'فحص قوائم العقوبات',
    'panels': ['screening'],
    'record_kinds': <String>[],
  },
);
final _workflowTool = tool('compliance_workflows', 'Workflows', 'مسارات العمل', ['workflows']);
final _costTool = tool('legal_cost_forecast', 'Legal costs', 'التكاليف القانونية', ['cost']);

/// What legal work cost: nothing recorded yet, which is not nought.
final _costs = {
  '$of/legal-costs': {
    'data': {
      'currency': 'KWD',
      'window': {'from': '2026-01-01', 'to': '2026-12-22'},
      'incurred': unavailable('no_activity', 'No cost was recorded.', 'لم تُسجَّل أي تكلفة.'),
      'committed': money('1250.5'),
      'forecast': unavailable(
        'insufficient_history',
        'Two recorded months are too few.',
        'شهران مسجلان لا يكفيان.',
      ),
    },
    'meta': {'horizon_months': 6},
  },
  '$of/legal-cost-entries': {
    'data': [
      {
        'id': 1,
        'category': 'counsel',
        'state': 'committed',
        'amount': '1250.500',
        'currency': 'KWD',
        'on_date': '2026-12-01',
        'reference': 'INV-9',
        'description': 'Advice on a lease',
        'description_ar': 'استشارة بشأن عقد إيجار',
        'obligation': null,
        'legal_case': {'withheld': true},
      },
    ],
    'meta': {
      'total': 1,
      'categories': wordList([('counsel', 'Outside counsel', 'محامون خارجيون')]),
      'states': wordList([('committed', 'Owed', 'مستحق')]),
    },
  },
};

/// The same page where enough months are behind it to say something of the ones ahead.
final _costsAhead = {
  ..._costs,
  '$of/legal-costs': {
    'data': {
      ...(_costs['$of/legal-costs']!['data']! as Json),
      'forecast': {
        ...estimate('7500.000'),
        'meta': {
          'method': 'naive',
          'methods_considered': [
            {
              'method': 'linear_trend',
              'label': 'Straight-line trend',
              'label_ar': 'الاتجاه الخطي',
              'accuracy': {
                'mae': null,
                'reason': 'Too few months to hold any back.',
                'reason_ar': 'الأشهر أقل من أن يُحجز بعضها للاختبار.',
              },
            },
            {
              'method': 'naive',
              'label': 'Last value repeated',
              'label_ar': 'تكرار آخر قيمة',
              'accuracy': {'mae': '20.0000', 'mape': '10.71'},
            },
          ],
        },
      },
    },
    'meta': {'horizon_months': 6},
  },
};

void main() {
  group('the front page of a workspace', () {
    testWidgets('leads with the dates that passed, and counts each kind of asker apart', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        answers: _landing(
          modules: [
            area(
              requirements: const {'unknown': 1, 'met': 1},
              entries: const {'live': 2, 'expired': 1},
            ),
          ],
          due: dueItems(
            [
              dueItem(),
              dueItem(const {
                'key': 'record:6:ends_on',
                'subject_id': 6,
                'title': 'Lease',
                'due_on': '2027-01-10',
                'overdue': false,
              }),
            ],
            const {'withheld': 2, 'not_confirmed': 1},
          ),
          asked: _askedOfThem,
        ),
      );

      inOrder(page, const ['Dates already passed', 'What applies', 'What is asked of this']);
      expect(page.lines[page.lines.indexOf('Dates already passed') + 1], '1');
      expect(page.says('1 more falls due within 90 days.'), isTrue);
      expect(
        page.says('1 entry read from a document is not confirmed, so its date is not counted.'),
        isTrue,
      );
      expect(page.says('2 more are in areas you may not open.'), isTrue);

      expect(page.says('1 of 2 met, Not assessed: 1'), isTrue, reason: 'unknown is not a pass');
      expect(page.says('0 of 1 met, Blocked: 1'), isTrue, reason: 'nor is something in the way');
      expect(page.lines, contains('Does not apply: 1'), reason: 'and that is not owed at all');
      expect(page.says('of 4 met') || page.says('of 3 met'), isFalse, reason: 'never one figure');
      expect(
        page.asked.map((one) => one.query['workspace']),
        everyElement(anyOf(isNull, 'controls')),
      );
    });

    testWidgets('an area nobody looked into is not known, and the reason is said once', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.technology,
        answers: _landing(
          modules: [
            area(over: const {'key': 'hosting', 'label': 'Hosting', 'applicability': undecided}),
            area(over: const {'key': 'privacy', 'label': 'Privacy', 'applicability': undecided}),
          ],
        ),
      );

      inOrder(page, const ['Not known', 'Nothing on record decides this yet.', 'Hosting']);
      expect(page.times('Nothing on record decides this yet.'), 1);
      expect(page.says('That is not the same as owing nothing.'), isTrue);
      expect(page.asked.last.query['workspace'], 'technology');
    });

    testWidgets('an area the reader may not open is named, says why, and leads nowhere', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        answers: _landing(
          modules: [
            area(),
            closedArea(const {'key': 'banking_kyc', 'label': 'Banking, KYC and KYB'}),
            {..._costTool, 'permitted': false, 'applicability': null, 'standing': null},
          ],
        ),
      );

      expect(
        page.lines,
        contains('Banking, KYC and KYB. You do not have the permission this needs.'),
      );
      expect(leads(tester, 'Banking, KYC and KYB'), isFalse);
      expect(page.times('You do not have the permission this needs.'), 2, reason: 'a tool as well');
      expect(leads(tester, 'Legal costs'), isFalse);
      expect(leads(tester, 'Licences and permits'), isTrue);
    });

    testWidgets('a planned company is told what would apply, and is not asked for it', (
      tester,
    ) async {
      final planned = legalEntities(const [
        {'kind': 'planned', 'status': 'draft', 'company_links': <Object>[]},
      ]);
      final front = await openLegalScreen(
        tester,
        LegalModule.controls,
        answers: _landing(),
        entities: planned,
      );

      expect(front.lines, contains('Would apply'));
      expect(front.says('This company does not exist yet, so nothing is asked of it.'), isTrue);

      final one = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('licences_permits'),
        answers: _areaAnswers(),
        entities: planned,
        permissions: writer,
      );
      expect(one.lines, contains('Would apply'));
      expect(one.lines, isNot(contains('Check the approved rules again')));
    });
  });

  group('one area', () {
    testWidgets('sets what is required beside what is held, and says what is wrong with an entry', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('licences_permits'),
        answers: _areaAnswers(
          registers: [
            permits(entries: const {'live': 1, 'expired': 1}),
          ],
          rows: [requirement()],
          held: [_missing],
          entries: [_expired],
        ),
      );

      inOrder(page, const ['Storage permit', 'Missing', 'Nothing on file']);
      expect(leads(tester, 'Storage permit'), isTrue, reason: 'to the requirement behind it');
      expect(page.says('The certificate names another address.'), isTrue);
      expect(page.says('Still missing: Permit number.'), isTrue);
      expect(page.lines, contains('Expired'));
      expect(
        page.says('Example Gazette, Article 4'),
        isTrue,
        reason: 'a duty of law says where it is written',
      );
    });

    testWidgets('a long register is searched on the server, and what ended is asked for apart', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('licences_permits'),
        answers: {
          ..._areaAnswers(
            registers: [
              permits(entries: const {'live': 40}),
            ],
          ),
          '$of/compliance-records': (Asked asked) => switch (asked.query) {
            {'search': _} => records(const []),
            {'include_ended': _} => records(
              [
                permit(),
                permit(
                  over: const {
                    'id': 4,
                    'label': 'Trade licence 2025',
                    'standing': 'ended',
                    'standing_label': 'Ended',
                  },
                ),
              ],
              const {'ended': 1},
            ),
            _ => records([permit()], const {'total': 40, 'ended': 1}),
          },
        },
      );

      expect(page.says('Trade licence 2025'), isFalse);
      await page.tap('Show 1 that ended');
      expect(page.says('Trade licence 2025'), isTrue);
      expect(page.lines, contains('Ended'));

      await page.enter('Search this register', ' lease ');
      expect(page.asked.last.query, containsPair('search', 'lease'));
      expect(page.says('Nothing here matches.'), isTrue, reason: 'not that nothing is on file');
    });

    testWidgets('a form says what is needed first, and puts a refusal beside its field', (
      tester,
    ) async {
      Object answer = refusal(const [
        ('invalid', 'fields.ends_on', 'It ends before it starts.', 'ينتهي قبل أن يبدأ.'),
        ('limit', null, 'The register is closed for this year.', 'السجل مغلق لهذه السنة.'),
      ]);
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('licences_permits'),
        permissions: writer,
        answers: {..._areaAnswers(), 'POST $of/compliance-records': (Asked _) => answer},
      );

      await page.tap('Add');
      expect(
        page.says(
          'It can be saved now, and is called incomplete until these are filled in: '
          'Permit number and Expires on.',
        ),
        isTrue,
      );
      await page.tap('Save');
      expect(page.times('This is needed.'), 2, reason: 'its name and its type');
      expect(writesOf(page), isEmpty);

      await page.enter('Name in English', 'Storage permit 2027');
      await page.choose('Type', 'Storage permit');
      await page.tap('Save');
      expect(page.times('It ends before it starts.'), 1);
      expect(page.times('The register is closed for this year.'), 1);
      expect(writesOf(page).single.body, {
        'kind': 'permit',
        'label': 'Storage permit 2027',
        'label_ar': null,
        'jurisdiction_id': null,
        'owner_user_id': null,
        'legal_document_id': null,
        'fields': {
          'permit_type': 'storage',
          'permit_number': null,
          'starts_on': null,
          'ends_on': null,
        },
      });

      answer = {
        'data': permit(over: const {'id': 8}),
      };
      final before = page.asked.where((one) => one.path == _area).length;
      await page.tap('Save');
      expect(page.says('It ends before it starts.'), isFalse);
      expect(page.says('Name in English'), isFalse, reason: 'the form is put away');
      expect(
        page.asked.where((one) => one.path == _area).length,
        before + 1,
        reason: 'and the page asks again',
      );
    });

    testWidgets('somebody who may only read is offered nothing to write', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('licences_permits'),
        answers: _areaAnswers(rows: [requirement()]),
      );

      expect(page.says('Trade licence 2026'), isTrue);
      for (final written in const ['Add', 'Actions', 'Check the approved rules again']) {
        expect(page.lines, isNot(contains(written)));
      }
    });

    testWidgets('an approved rule not worked through yet is work outstanding, not an empty page', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('licences_permits'),
        permissions: writer,
        answers: {
          ..._areaAnswers(),
          'POST $of/compliance-requirements/derivation': {
            'data': {'added': 1, 'changed': 0, 'retired': 0},
          },
        },
      );

      expect(page.says('what it asks for has not been listed yet'), isTrue);
      await page.tap('Check the approved rules again');
      expect(writesOf(page).single.path, endsWith('/compliance-requirements/derivation'));
    });

    testWidgets('an area that is not there says so, and does not ask to try again', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('licences_permits'),
        answers: {..._areaAnswers(), _area: 404},
      );

      expect(page.says('It may have been removed, or the link may be old.'), isTrue);
      expect(page.says('Something went wrong') || page.says('Try again'), isFalse);
    });

    testWidgets('an area the server refuses shows a refusal and none of its words', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('licences_permits'),
        answers: {..._areaAnswers(), _area: 403},
      );

      expect(page.says('Trade licence') || page.says('Permit number'), isFalse);
      expect(
        page.asked.map((one) => one.path),
        isNot(contains('$of/compliance-records')),
        reason: 'and what is in it is not asked for',
      );
    });
  });

  group('one entry', () {
    testWidgets('says what is wrong first, and offers only what the server allows', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: _entry,
        permissions: writer,
        answers: {
          '$of/compliance-records/5': recordPage(
            over: const {
              'standing': 'incomplete',
              'standing_label': 'Incomplete',
              'missing': ['permit_number'],
              'reference': null,
            },
          ),
          'PATCH $of/compliance-records/5/status': {'data': permit()},
        },
      );

      inOrder(page, const ['Incomplete', 'Still missing: Permit number.', 'What it says']);
      await page.tap('Actions');
      expect(page.lines, contains('Edit'));
      expect(page.lines, isNot(contains('Record a new version')));
      expect(page.lines, isNot(contains('Ask for a decision')));

      await page.tap('Mark as No longer used');
      expect(writesOf(page).single.body, {'status': 'retired'});
    });

    testWidgets('a document is attached to the entry with what it shows', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: _entry,
        permissions: writer,
        answers: {
          ...choices,
          '$of/compliance-records/5': recordPage(),
          'POST $of/compliance-records/5/evidence': {'data': <String, dynamic>{}},
        },
      );

      await page.tap('Evidence');
      await page.tap('Add');
      expect(page.lines, contains('Attach a document'));
      await page.tap('Document');
      await page.tap('Hosting agreement');
      await page.enter('What it shows', 'The permit as it hangs on the wall.');
      await page.tap('Save');

      final sent = writesOf(page).single;
      expect(sent.path, '$of/compliance-records/5/evidence');
      expect(sent.body, {'legal_document_id': 7, 'note': 'The permit as it hangs on the wall.'});
    });

    testWidgets('a withheld value says so, and a form cannot write over it', (tester) async {
      final answer = recordPage(
        definition: permits(over: const {'names_people': true, 'holds_personal_data': true}),
        over: const {
          'names_people': true,
          'label': 'Workforce document',
          'retain_until': '2027-12-31',
          'reference': null,
        },
      );
      rowsOf((answer['data'] as Json)['fields'])[1].addAll({'value': '•••', 'withheld': true});
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: _entry,
        permissions: const ['legal.view', 'legal.manage_obligations'],
        answers: {
          ...choices,
          '$of/compliance-records/5': answer,
          'PATCH $of/compliance-records/5': {'data': permit()},
        },
      );

      expect(page.lines[page.lines.indexOf('Permit number') + 1], 'Withheld');
      expect(page.says('•••'), isFalse);

      await page.tap('Edit');
      await page.tap('Save');
      final sent = (writesOf(page).single.body! as Json)['fields'] as Json;
      expect(sent, isNot(contains('permit_number')));
      expect(sent, containsPair('permit_type', 'trade_licence'));
    });

    testWidgets('a notice is drafted and approved here, and nothing on the page delivers one', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: _entry,
        permissions: writer,
        answers: {
          ...choices,
          '$of/compliance-records/5': recordPage(
            notices: noticeWords,
            over: {
              'notices': [
                notice(const {
                  'state': 'approved',
                  'state_label': 'Approved',
                  'approval': {
                    'id': 8,
                    'requested_by': 'Test reader',
                    'requested_at': '2026-12-02T09:00:00Z',
                    'decided_by': 'Example Reviewer',
                    'decided_at': '2026-12-03T09:00:00Z',
                    'note': null,
                  },
                }),
              ],
            },
          ),
        },
      );

      expect(page.says('Nothing is delivered from here.'), isTrue);
      expect(page.says('A laptop was lost.'), isTrue);
      expect(page.says('Approved by Example Reviewer'), isTrue);
      expect(page.lines, contains('Record that it was given'));

      await page.tap('Actions');
      expect(
        page.lines.where(
          (line) => RegExp('send|deliver|email', caseSensitive: false).hasMatch(line),
        ),
        ['Nothing is delivered from here.'],
      );
    });

    testWidgets('an entry of another entity is not here, and the page says so', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: _entry,
        permissions: writer,
        answers: const {'$of/compliance-records/5': 404},
      );

      expect(page.says('This entry is not here'), isTrue);
      expect(page.lines, isNot(contains('Actions')));
    });
  });

  group('one requirement', () {
    testWidgets('says who asks and where it is written, and no document changes its status', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: _asked,
        permissions: writer,
        answers: {
          '$of/compliance-requirements/2': requirementPage(
            over: const {'due_on': '2027-01-31', 'due_is_set_by_law': true},
          ),
        },
      );

      inOrder(page, const ['Hold a storage permit', 'Law', 'Not assessed', 'Set by law']);
      expect(page.says('Example Gazette, version 2026.01, Article 4'), isTrue);
      expect(page.says('Nobody has assessed it yet, so nobody can say whether it is met.'), isTrue);
      expect(page.lines, contains('No document is attached.'));
      await page.tap('Evidence');
      expect(page.says('A document changes no status. An assessment does.'), isTrue);

      await page.tap('Actions');
      expect(page.lines, contains('Mark as blocked'));
      expect(
        page.lines,
        isNot(contains('It does not apply')),
        reason: 'a duty of law is not set aside by hand',
      );
    });

    testWidgets('calling it met without a document is refused beside the documents', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: _asked,
        permissions: writer,
        answers: {
          ...choices,
          '$of/compliance-requirements/2': requirementPage(),
          'POST $of/compliance-requirements/2/assessments': refusal(const [
            (
              'required:document_ids',
              'document_ids',
              'A document is needed to call it met.',
              'يلزم مستند لاعتباره مستوفى.',
            ),
          ]),
        },
      );

      await page.tap('Record an assessment');
      await page.choose('Is it met?', 'Met');
      await page.choose('Day it was looked at', 'Take this day');
      await page.enter('What was looked at and what was found', 'The certificate on the wall.');
      await page.tap('Save');

      expect(writesOf(page).single.body, {
        'outcome': 'met',
        'assessed_on': matches(RegExp(r'^\d{4}-\d\d-\d\d$')),
        'note': 'The certificate on the wall.',
        'document_ids': <Object>[],
        'next_review_on': null,
      });
      inOrder(page, const [
        'Documents it was judged by',
        'A document is needed to call it met.',
        'Next review',
      ]);
      expect(page.times('A document is needed to call it met.'), 1, reason: 'and nowhere else');

      await page.tap('Documents it was judged by');
      expect(page.lines, contains('Hosting agreement'));
      expect(
        page.says('first draft'),
        isFalse,
        reason: 'a copy that was replaced proves nothing about today',
      );
    });

    testWidgets('what stops a duty is asked for, and sent with the word that it is blocked', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: _asked,
        permissions: writer,
        answers: {
          '$of/compliance-requirements/2': requirementPage(),
          'PATCH $of/compliance-requirements/2': const {'data': <String, Object?>{}},
        },
      );

      await page.tap('Actions');
      await page.tap('Mark as blocked');
      await page.enter('What stops it', 'The client has not said whom to tell.');
      await page.tap('Save');

      expect(writesOf(page).single.body, {
        'status': 'blocked',
        'status_reason': 'The client has not said whom to tell.',
      });
    });

    testWidgets('one that is blocked says what stops it, and is not taken for a failure', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: _asked,
        answers: {
          '$of/compliance-requirements/2': requirementPage(
            asks: 'contract',
            status: 'blocked',
            over: const {
              'status_reason': 'The client has not said whom to tell.',
              'status_reason_ar': 'لم يحدد العميل من يُبلَّغ.',
            },
          ),
        },
      );

      inOrder(page, const ['Contract', 'Blocked', 'The client has not said whom to tell.']);
      expect(page.lines, isNot(contains('Not met')));
      expect(page.lines, isNot(contains('Actions')), reason: 'and a reader changes nothing');
    });

    testWidgets('one nobody can say applies still says when it is looked at again', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: _asked,
        answers: {
          '$of/compliance-requirements/2': requirementPage(
            applicability: 'undecided',
            over: const {'next_review_on': '2027-02-14'},
          ),
        },
      );

      expect(page.says('To be looked at again on 14 Feb 2027.'), isTrue);
    });
  });

  group('names compared with lists', () {
    testWidgets('a comparison that reached no list is not a clear result', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('sanctions_screening'),
        permissions: writer,
        answers: panelOf(_screening, {
          '$of/sanctions-runs': _neverCompared,
          'POST $of/sanctions-runs': {
            'data': [
              _comparison(const {'id': 2}),
            ],
          },
        }),
      );

      expect(page.says('1 reached no usable list, so nothing was compared.'), isTrue);
      expect(page.says('Finding no similar name on a list does not clear anybody.'), isTrue);
      expect(page.says('No list is on file, so no name can be compared.'), isTrue);
      expect(page.lines.expand((line) => line.split('\n')), contains('Not compared'));
      expect(
        page.lines[page.lines.indexOf('Similar names waiting for a person') + 1],
        isNot('0'),
        reason: 'nothing compared is not nothing found',
      );

      await page.tap('Compare the 2 names on file');
      expect(writesOf(page).single.body, {'everybody_on_file': true});
      expect(page.says('No list could be used, so nothing was compared.'), isTrue);
      expect(
        page.lines.where((line) => RegExp('no match|is clear|cleared').hasMatch(line)),
        isEmpty,
      );
    });

    testWidgets('a similar name waits for a person, who has to say how they know', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('sanctions_screening'),
        permissions: writer,
        answers: panelOf(_screening, {
          '$of/sanctions-runs': _compared,
          'PATCH $of/sanctions-matches/9': {'data': <String, Object>{}},
        }),
      );

      inOrder(page, const [
        'Similar names waiting for a person',
        '71%',
        'Similar names to decide',
        'Customer or supplier',
        'Exemple Trading, EX-9',
      ]);
      await page.tap('Decide');
      expect(page.says('Spelling alone decides nothing.'), isTrue);
      await page.choose('Decision', 'Somebody else');
      await page.tap('Save');
      expect(writesOf(page), isEmpty, reason: 'not without a reason');

      await page.enter('How you know', 'Another registration number.');
      await page.tap('Save');
      expect(writesOf(page).single.body, {
        'adjudication': 'dismissed',
        'reason': 'Another registration number.',
      });

      final reader = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('sanctions_screening'),
        permissions: const ['legal.view', 'legal.view_sensitive_parties'],
        answers: panelOf(_screening, {'$of/sanctions-runs': _compared}),
      );
      expect(reader.lines, isNot(contains('Decide')));
    });
  });

  group('the likenesses', () {
    Future<LegalScreen> open(WidgetTester tester, Json answer) => openLegalScreen(
      tester,
      LegalModule.controls,
      page: areaOf('sanctions_screening'),
      permissions: writer,
      answers: panelOf(_screening, {'$of/sanctions-runs': answer}),
    );

    testWidgets('of more pairs than are drawn every one says how alike it is', (tester) async {
      final run = rowsOf(_compared['data']).single;
      final page = await open(tester, {
        ..._compared,
        'data': [
          for (final (at, likeness) in const ['0.91', '0.85', '0.77', '0.66', '0.58'].indexed)
            {
              ...run,
              'id': at + 1,
              'subject_label': 'Example Traders ${at + 1}',
              'matches': [
                {...rowsOf(run['matches']).single, 'id': at + 1, 'likeness': likeness},
              ],
            },
        ],
      });

      expect(page.says('66%'), isTrue);
      expect(page.lines.any((line) => line.contains('Likeness: 58%')), isTrue);
      expect(page.lines.any((line) => line.contains('Likeness: 66%')), isFalse);
    });

    testWidgets('a party an older comparison confirmed is counted where no decision is shown', (
      tester,
    ) async {
      final page = await open(tester, {
        ..._neverCompared,
        'meta': {...mapOf(_neverCompared['meta']), 'decisions': <Json>[], 'listed': 1},
      });

      expect(page.says('1 party is confirmed to be on a list.'), isTrue);
    });
  });

  group('the tools', () {
    testWidgets('a workflow is drawn up step by step, and sent as one', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('compliance_workflows'),
        permissions: writer,
        answers: panelOf(_workflowTool, {
          '/legal/compliance-modules': areas([area()]),
          '$of/compliance-workflows': {
            'data': <Json>[],
            'meta': {'words': _workflowWords},
          },
          'POST $of/compliance-workflows': {'data': <String, Object>{}},
        }),
      );

      await page.tap('Add');
      await page.enter('Name in English', 'Monthly permit check');
      await page.choose('Area it belongs to', 'Licences and permits');
      for (final (name, days) in const [('Ask for renewals', '5'), ('Read the list', '')]) {
        await page.tap('Add a step');
        await page.enter('The step in English', name);
        if (days.isNotEmpty) await page.enter('Due, in days after the start', days);
        await page.tap('Apply');
      }
      expect(page.lines, containsAll(['1. Ask for renewals', '2. Read the list']));
      expect(page.lines, contains('5 days after the start'));

      await tester.tap(find.byTooltip('Move up'));
      await page.settle();
      await page.tap('Save');

      final sent = writesOf(page).single.body! as Json;
      expect(sent['module_key'], 'licences_permits');
      expect(rowsOf(sent['steps']).map((step) => (step['title'], step['due_offset_days'])), [
        ('Read the list', null),
        ('Ask for renewals', 5),
      ]);
    });

    testWidgets('a workflow is started for one duty and says which one it is for', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('compliance_workflows'),
        permissions: writer,
        answers: panelOf(_workflowTool, {
          '$of/compliance-workflows': _workflows,
          '/legal/obligations': {
            'data': [
              {
                ..._duty,
                'title': {'en': 'Quarterly return', 'ar': 'الإقرار الربعي'},
                'due_on': '2027-01-28',
              },
              // No rule describes it, so it is called what somebody called it, and has a day alone.
              {
                'id': 10,
                'title': {'en': 'Renew the lease', 'ar': 'تجديد عقد الإيجار'},
                'rule_title': null,
                'period_start': null,
                'period_end': null,
                'due_on': '2027-01-31',
              },
            ],
          },
          '$of/compliance-records': {'data': <Json>[]},
          'POST $of/compliance-workflows/2/runs': _runAnswer,
        }),
      );
      expect(page.says('For Quarterly return, 1 Oct 2026 – 31 Dec 2026'), isTrue);

      await page.tap('Actions');
      await page.tap('Start it');
      await page.choose('The duty it is for', 'Renew the lease, 31 Jan 2027');
      await page.choose('The duty it is for', 'Quarterly return, 1 Oct 2026 – 31 Dec 2026');
      expect(page.says('Left empty, it counts from today.'), isTrue);
      await page.tap('Start it');

      final sent = writesOf(page).single.body! as Json;
      expect(sent, {'legal_obligation_id': 9, 'started_on': null});
    });

    testWidgets(
      'each of several runs says the day its step is due, and not only how far off it is',
      (tester) async {
        final workflow = rowsOf(_workflows['data']).single;
        final run = rowsOf(workflow['runs']).single;
        final page = await openLegalScreen(
          tester,
          LegalModule.controls,
          page: areaOf('compliance_workflows'),
          permissions: writer,
          answers: panelOf(_workflowTool, {
            '$of/compliance-workflows': {
              ..._workflows,
              'data': [
                {
                  ...workflow,
                  'running': 2,
                  'runs': [
                    run,
                    {
                      ...run,
                      'id': 2,
                      'now': {...mapOf(run['now']), 'due_on': '2027-02-19'},
                    },
                  ],
                },
              ],
            },
          }),
        );

        expect(page.says('Due 19 Feb 2027'), isTrue);
      },
    );

    testWidgets('a run about something in a closed area says so and names nothing', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: _run,
        answers: {
          '$of/compliance-workflows/runs/1': {
            ..._runAnswer,
            'data': {
              ...mapOf(_runAnswer['data']),
              'about': {..._duty, 'title': '•••', 'title_ar': '•••', 'withheld': true},
            },
          },
        },
      );

      expect(page.lines, contains('For something in an area you may not open'));
      expect(page.says('•••'), isFalse);
    });

    testWidgets('a step waiting for approval says so, and later steps wait for it', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: _run,
        permissions: writer,
        answers: {'$of/compliance-workflows/runs/1': _runAnswer},
      );

      // The step whose turn it is leads, and what was done before it follows with its word.
      inOrder(page, const [
        'Waiting for approval',
        'Ask for the renewals',
        '1. Read the list',
        'Done',
      ]);
      expect(page.says('Asks for: The new permits'), isTrue);
      expect(page.lines, contains('Open the approvals'));
      expect(page.lines, isNot(contains('Mark it done')), reason: 'nobody skips the approval');
    });

    testWidgets('a cost nobody recorded is not nought, and the three figures stand apart', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('legal_cost_forecast'),
        permissions: const ['legal.view', 'legal.view_financial_exposure'],
        answers: panelOf(_costTool, _costs),
      );

      expect(page.says('No cost was recorded.'), isTrue);
      expect(page.says('Two recorded months are too few.'), isTrue);
      expect(page.says('0.000'), isFalse);
      expect(page.says('are not added together'), isTrue);
      expect(page.says('a case whose title is withheld'), isTrue);
      expect(page.says('Methods considered'), isFalse, reason: 'nothing was estimated');
    });

    testWidgets('an estimate says which methods were tried and how wrong each has been', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.controls,
        page: areaOf('legal_cost_forecast'),
        permissions: const ['legal.view', 'legal.view_financial_exposure'],
        answers: panelOf(_costTool, _costsAhead),
      );

      await page.tap('Methods considered');
      inOrder(page, ['Average error', 'Last value repeated', 'Used', 'Straight-line trend']);
      expect(page.says('20.000'), isTrue);
      expect(page.says('Too few months to hold any back.'), isTrue);
    });
  });

  group('an address the server gave', () {
    /// The page [address] opens, on its own as an alert opens it.
    Future<LegalScreen> open(WidgetTester tester, String address, Map<String, Object> answers) =>
        openLegalScreen(
          tester,
          LegalModule.controls,
          page: (auth, filters) =>
              complianceAt(Uri.parse(address), auth: auth, filters: filters) ??
              Text('no page for $address', textDirection: TextDirection.ltr),
          answers: answers,
        );

    testWidgets('opens on what it is about, with the name of its entity', (tester) async {
      final record = await open(tester, '/legal/controls/licences_permits/records/5?entity=1', {
        '$of/compliance-records/5': recordPage(),
      });
      expect(record.says('Trade licence 2026'), isTrue);
      expect(record.says('First Trading Company W.L.L.'), isTrue);

      final asked = await open(tester, '/legal/technology/privacy/requirements/2?entity=1', {
        '$of/compliance-requirements/2': requirementPage(),
      });
      expect(asked.says('Hold a storage permit'), isTrue);

      final one = await open(tester, '/legal/controls/licences_permits?entity=1', _areaAnswers());
      expect(one.says('Trade licence 2026'), isTrue);
    });

    testWidgets('that names none of these pages opens nothing', (tester) async {
      for (final other in const [
        '/legal/controls?entity=1',
        '/legal/audit/licences_permits?entity=1',
        '/legal/controls/licences_permits/records/5',
        '/legal/controls/licences_permits/records/five?entity=1',
        '/legal/controls/licences_permits/notes/5?entity=1',
        '/invoices/controls/licences_permits',
      ]) {
        final page = await open(tester, other, const {});
        expect(page.lines, ['no page for $other']);
        expect(page.asked, isEmpty);
      }
    });
  });

  group('in both languages', () {
    /// Every page of the center this file is about, over answers that fill it.
    final pages = <String, (PageOf?, Map<String, Object>)>{
      'the front page': (
        null,
        _landing(
          modules: [
            area(
              requirements: const {'unknown': 2, 'not_met': 1},
              entries: const {'live': 12, 'expired': 3, 'expiring': 11},
            ),
            area(over: const {'key': 'privacy', 'applicability': undecided}),
            closedArea(const {'key': 'banking_kyc'}),
            _workflowTool,
          ],
          due: dueItems([dueItem()], const {'withheld': 2, 'not_confirmed': 3}),
          asked: _askedOfThem,
        ),
      ),
      'an area': (
        areaOf('licences_permits'),
        _areaAnswers(
          rows: _askedOfThem,
          held: [_missing],
          entries: [_expired, permit()],
          due: dueItems([dueItem()]),
        ),
      ),
      'an entry': (
        _entry,
        {
          '$of/compliance-records/5': recordPage(
            notices: noticeWords,
            over: {
              ..._expired,
              'notices': [notice()],
            },
          ),
        },
      ),
      'a requirement': (
        _asked,
        {
          '$of/compliance-requirements/2': requirementPage(
            over: const {'due_on': '2027-01-31', 'due_is_set_by_law': true},
          ),
        },
      ),
      'screening': (
        areaOf('sanctions_screening'),
        panelOf(_screening, {'$of/sanctions-runs': _compared}),
      ),
      'workflows': (
        areaOf('compliance_workflows'),
        panelOf(_workflowTool, {'$of/compliance-workflows': _workflows}),
      ),
      'a run': (_run, {'$of/compliance-workflows/runs/1': _runAnswer}),
      'costs': (areaOf('legal_cost_forecast'), panelOf(_costTool, _costs)),
      'costs ahead': (areaOf('legal_cost_forecast'), panelOf(_costTool, _costsAhead)),
    };

    /// Names, numbers and what somebody typed, which stay as they were written.
    final written = RegExp(
      r'Example (Reviewer|Authority|Traders|Hosting Ltd|Association)|Test reader|Exemple Trading|'
      r'A laptop was lost\.|Two permits end soon\.|The new permits|Monthly permit check|'
      r'Article 4|TL-7|EX-9|INV-9|KWD|First Trading',
    );

    for (final MapEntry(key: name, value: (page, answers)) in pages.entries) {
      readsInBothLanguages(name, page, answers, names: written);
    }
  });
}
