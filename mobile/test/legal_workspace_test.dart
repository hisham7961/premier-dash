/// The legal assistant of one entity on a handset: an answer over what it stands on, and a review by
/// the executives step by step.
///
/// What has to hold is what holds on the web: an amount that was worked out says so, a step the
/// reader may not have keeps its place and says so, what waits for approval is not told as done, what
/// nothing could establish is said to be not established, and an assistant that cannot be asked says
/// why.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/screens/legal/executive_review_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/paper_pieces.dart' show Desk;
import 'package:premier_dashboard/ui/screens/legal/workspace_screen.dart';

import 'layout_fit.dart';
import 'legal_company.dart' show ReadingARecord;
import 'legal_screen.dart';

const _entity = '/legal/entities/1';

Json _said(String en) => {'en': en, 'ar': '$en بالعربية'};
Json _word(String code, String en) => {'code': code, ..._said(en)};

// ─── A review by the executives ───

Json _figure(
  String label,
  Json amount,
  String basis, {
  String engine = 'Books in Odoo',
  String version = '3',
}) => {
  'key': 'invented',
  'label': _said(label),
  'about': null,
  'on': null,
  'kind': 'money',
  'amount': amount,
  'basis': _said(basis),
  'engine': {..._word('invented', engine), 'version': version},
  'company': null,
};

Json _head(String title, String role, Json state) => {
  'step': 'invented',
  'title': _said(title),
  'role': {'key': 'invented', ..._said(role)},
  'state': state,
  'why': null,
  'withheld': false,
};

Json _taxes([Json over = const {}]) => {
  ..._head('Tax', 'AI Tax Advisor', _word('done', 'Done')),
  'finished_at': '2026-12-22T08:01:00Z',
  'engine': {..._word('tax_position', 'Tax position'), 'version': '4'},
  'basis': _word('mixed', 'Partly on record, partly worked out'),
  'figures': const <Json>[],
  'findings': const <Json>[],
  'findings_not_listed': 0,
  'rule_versions': const <Json>[],
  'made': const <Json>[],
  'words': null,
  ...over,
};

Json _review([Json over = const {}]) => {
  'id': 3,
  'legal_entity_id': 1,
  'state': _word('finished', 'Finished'),
  'is_over': true,
  'cause': _word('asked', 'Somebody asked for it'),
  'why': null,
  'asked_by': 'Second reader',
  'is_mine': false,
  'period': {'from': '2026-01-01', 'to': '2026-12-22'},
  'days_ahead': 90,
  'with_words': false,
  'asked_at': '2026-12-22T08:00:00Z',
  'finished_at': '2026-12-22T08:02:00Z',
  'conclusion': {
    'withheld': false,
    ..._word('action_needed', 'There is something to do'),
    'about': _said('What is open is listed below.'),
    'because': const <Json>[],
    'open': const <Json>[],
  },
  'steps': [_taxes()],
  'statement': _said('A review aid.'),
  ...over,
};

Future<LegalScreen> _reviewed(
  WidgetTester tester,
  Json review, {
  String locale = 'en',
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openLegalScreen(
  tester,
  LegalModule.workspace,
  page: (auth, filters) => ExecutiveReviewScreen(
    desk: Desk(
      auth: auth,
      filters: filters,
      entity: (legalEntities()['data'] as List).first as Json,
    ),
    id: 3,
  ),
  answers: {
    '$_entity/executive-reviews/3': {'data': review},
  },
  locale: locale,
  textScale: textScale,
  brightness: brightness,
);

// ─── An answer about the entity ───

const _mayAsk = ['legal.view', 'ai.use'];

Map<String, Object> _asking([Map<String, Object> over = const {}]) => {
  '$_entity/memory': {'data': <Json>[], 'meta': <String, dynamic>{}},
  '/ai/status': {
    'data': {'ready': true, 'blockers': <String>[]},
  },
  '/ai/capabilities': {'data': <String, dynamic>{}},
  ...over,
};

/// The conversation with one answer in it, which rests on this reading.
Future<LegalScreen> _answered(WidgetTester tester, Json reading) async {
  final page = await openLegalScreen(
    tester,
    LegalModule.workspace,
    permissions: _mayAsk,
    page: (auth, filters) => WorkspaceScreen(auth: auth, filters: filters, conversation: 7),
    answers: _asking({
      '/ai/conversations/7': {
        'data': {
          'id': 7,
          'title': 'What is open?',
          'attachments': <Json>[],
          'messages': [
            {'id': 11, 'role': 'user', 'state': 'answered', 'content': 'What is open?'},
            {
              'id': 12,
              'role': 'assistant',
              'state': 'answered',
              'content': null,
              'blocks': [
                {'type': 'paragraph', 'text': 'One return is open.'},
              ],
              'sources': [
                {
                  'kind': 'legal_obligation',
                  'record_id': 4,
                  'label': 'Yearly return 2026',
                  'href': '/legal/status/4?entity=1',
                  'legal_entity_id': 1,
                },
              ],
              'legal': {
                'draft': true,
                'standing': mapOf(reading['grounding'])['state'],
                'withdrawn': false,
                'unsettled': 0,
                'readings': [reading],
                'readings_left_out': 0,
                'entities': [
                  {
                    'id': 1,
                    'name': 'First Trading Company W.L.L.',
                    'name_ar': 'شركة الأولى للتجارة ذ.م.م',
                  },
                ],
              },
              'answered_by': {'agent': 'legal', 'label': 'Legal', 'label_ar': 'القانوني'},
              'tool_calls': 1,
            },
          ],
        },
        'meta': {'withheld': 0},
      },
    }),
  );
  await page.tap('What this answer stands on');

  return page;
}

/// Opens a step of a review, and in it what it rests on.
Future<void> _openStep(WidgetTester tester, String name) async {
  for (final what in [find.text(name), find.byType(ExpansionTile).first]) {
    await tester.ensureVisible(what);
    await tester.pumpAndSettle();
    await tester.tap(what);
    await tester.pumpAndSettle();
  }
}

void main() {
  testWidgets(
    'a step says who took it, where each figure was read, which was worked out and what waits',
    (tester) async {
      final page = await _reviewed(
        tester,
        _review({
          'steps': [
            _taxes({
              'figures': [
                _figure('Tax posted, net', money('1250.500'), 'On record'),
                _figure(
                  'Tax on sales by the approved rules',
                  estimate('1300.250', basis: 'The approved rate on recorded sales.'),
                  'Worked out',
                  engine: 'Approved tax rules',
                  version: 'rules:9f2c',
                ),
                _figure(
                  'Still to pay',
                  unavailable('nothing_recorded', 'Nobody has recorded what was paid.'),
                  'Not known',
                ),
              ],
              'rule_versions': [
                {'id': 5, ..._said('Example return (2026-1)'), 'href': '/legal/rules/versions/5'},
              ],
              'made': [
                {
                  'kind': _word('approval', 'Request for approval'),
                  'id': 9,
                  'new': true,
                  'due_on': '2026-12-31',
                  'obligation_id': 3,
                  'rule_version_id': 5,
                  'title': _said('File the yearly return'),
                  'state': _word('pending', 'Waiting'),
                  'href': '/legal/approvals?request=9',
                },
              ],
            }),
          ],
        }),
      );

      await _openStep(tester, 'Tax');
      page.inOrder(['What it rests on: ', '3 figures', '1 of them not available', '1 rule']);
      page.inOrder([
        'Review of ',
        'There is something to do',
        'Step by step',
        '1',
        'Tax',
        'AI Tax Advisor',
        'Done',
        'From: Tax position, version 4',
      ]);
      page.inOrder(['Tax posted, net', '1,250.500 KWD', 'From: Books in Odoo, version 3']);
      page.inOrder([
        'Tax on sales by the approved rules',
        '1,300.250 KWD',
        'Estimate',
        'From: Approved tax rules',
        'Worked out',
      ]);
      page.inOrder(['Still to pay', 'Not available', 'Not known']);
      page.inOrder(['The approved rate on recorded sales.', 'Nobody has recorded what was paid.']);
      page.inOrder(['Rules it rests on', 'Example return (2026-1)']);
      page.inOrder([
        'Work and requests',
        'File the yearly return',
        'Waiting',
        'Request for approval',
        'By 31 Dec 2026',
        'Under: Example return (2026-1)',
        'Opened by this review',
      ]);
      // A mark made from the rules, which says nothing to anybody.
      expect(page.says('rules:9f2c'), isFalse);
    },
  );

  testWidgets(
    'a step that may not be shown keeps its place and says so, and so does the conclusion',
    (tester) async {
      final page = await _reviewed(
        tester,
        _review({
          'conclusion': {
            'withheld': true,
            'code': null,
            ..._said('The conclusion rests on a step that cannot be shown to you.'),
            'about': null,
            'because': const <Json>[],
            'open': const <Json>[],
          },
          'steps': [
            _taxes(),
            {
              ..._head('Cash', 'AI CFO', _word('done', 'Done')),
              'withheld': true,
              'withheld_because': _said(
                'This covers something you no longer have access to, so it cannot be shown.',
              ),
            },
          ],
        }),
      );

      page.inOrder([
        'The conclusion rests on a step that cannot be shown to you.',
        'Tax',
        'Cash',
        'AI CFO',
        'This covers something you no longer have access to',
      ]);
      expect(page.says('There is something to do'), isFalse);
      expect(page.says('Nothing open was found'), isFalse);
    },
  );

  testWidgets('a review under way says so, and names the steps still to come', (tester) async {
    final page = await _reviewed(
      tester,
      _review({
        'state': _word('running', 'At work'),
        'is_over': false,
        'finished_at': null,
        'conclusion': null,
        'steps': [_taxes(), _head('Risk', 'AI Risk Analyst', _word('waiting', 'Not reached yet'))],
      }),
    );

    page.inOrder(['It is under way', 'Tax', 'Risk', 'Not reached yet', 'AI Risk Analyst']);
  });

  for (final brightness in Brightness.values) {
    testWidgets('in Arabic a review is whole at large type, in the ${brightness.name} theme', (
      tester,
    ) async {
      final page = await _reviewed(
        tester,
        _review({
          'steps': [
            _taxes({
              'figures': [
                _figure('Tax posted, net', money('-1250.500'), 'On record'),
                _figure('Still to pay', estimate('1300.250'), 'Worked out'),
              ],
            }),
          ],
        }),
        locale: 'ar',
        textScale: 1.5,
        brightness: brightness,
      );

      // A step opens with a press, and what it rests on with another.
      await _openStep(tester, 'Tax بالعربية');
      page.inOrder(['مراجعة', 'خطوة بخطوة', 'Tax بالعربية', 'تقدير']);
      expect(page.driftingFigures(), isEmpty);
      expect(clippedIn(tester, find.byType(ExecutiveReviewScreen)), isEmpty);
    });
  }

  testWidgets('an answer names the specialist, its sources and the seven things it stands on', (
    tester,
  ) async {
    final page = await _answered(tester, {
      'tool': 'legal_obligations',
      'title': _said('Obligations'),
      'grounding': {'state': 'grounded', 'reason': null},
      'evidence_total': 3,
      'disclosure': {
        'evidence': [
          {
            'kind': 'legal_obligation',
            'id': 4,
            'label': 'Yearly return 2026',
            'href': '/legal/status/4?entity=1',
            'legal_entity_id': 1,
          },
        ],
        'source_version': {
          'rule': 'example_return',
          'title': 'Example return',
          'title_ar': 'الإقرار المثال',
          'version_id': 5,
          'version_label': '2026-1',
          'href': '/legal/rules/versions/5',
          'status': 'in_force',
          'in_force_from': '2026-01-15',
          'in_force_to': null,
          'sources': <String>[],
        },
        'assumptions': [_said('The year is the calendar year.')],
        'applicability_basis': _said('It is registered in Kuwait.'),
        'freshness': {'law_as_of': '2026-11-30', 'data_as_of': '2026-12-21'},
        'uncertainty': _said('The return may still change.'),
        'missing_prerequisite': _said('The audited accounts.'),
        'complete': true,
      },
    });

    page.inOrder([
      'One return is open.',
      'Stated from approved rules',
      'Draft by the assistant, not reviewed',
      'First Trading Company W.L.L.',
      'What this answer stands on',
      'Obligations',
      'Evidence',
      'Yearly return 2026',
      'and 2 more',
      'Law relied on',
      'Example return, version 2026-1',
      'In force since 15 Jan 2026',
      'Taken as given',
      'The year is the calendar year.',
      'Why it applies',
      'It is registered in Kuwait.',
      'How recent it is',
      'The law as of 30 Nov 2026',
      'The records as of 21 Dec 2026',
      'What stays uncertain',
      'The return may still change.',
      'What is missing',
      'The audited accounts.',
      'Yearly return 2026',
      'Answered by: Legal',
    ]);
  });

  testWidgets('what nothing could establish is said to be not established', (tester) async {
    final page = await _answered(tester, {
      'tool': 'legal_law',
      'title': _said('The rules in force'),
      'grounding': {'state': 'uncertain', 'reason': null},
      'evidence_total': 0,
      'disclosure': {
        'evidence': <Json>[],
        'source_version': null,
        'assumptions': <Json>[],
        'applicability_basis': null,
        'freshness': null,
        'uncertainty': null,
        'missing_prerequisite': null,
        'complete': false,
      },
    });

    page.inOrder([
      'Not certain',
      'Evidence',
      'No record was read',
      'Law relied on',
      'Not established',
      'Taken as given',
      'Nothing',
      'Why it applies',
      'Not established',
      'How recent it is',
      'Not established',
      'What stays uncertain',
      'Not established',
      'What is missing',
      'Nothing',
    ]);
    expect(page.says('Stated from approved rules'), isFalse);
  });

  testWidgets('an assistant that cannot be asked says why, and takes no question', (tester) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.workspace,
      permissions: _mayAsk,
      answers: _asking({
        '/ai/status': {
          'data': {
            'ready': false,
            'blockers': ['No model is approved for use yet.'],
          },
        },
      }),
    );

    page.inOrder([
      'The assistant is not switched on yet',
      'No model is approved for use yet.',
      'Ask about First Trading Company W.L.L.',
    ]);
    // What nothing can be written into is not there, and what can be read without it is.
    expect(find.byType(TextField), findsNothing);
    page.inOrder(['What can be read without it', 'Reviews', 'Legal history']);
  });

  testWidgets('what can be asked at once stands over the box one writes in', (tester) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.workspace,
      permissions: _mayAsk,
      answers: _asking({
        '/ai/capabilities': {
          'data': {
            'ask_about': {
              'kinds': ['legal_entity'],
              'intents': {
                'legal_entity': ['standing', 'due'],
              },
              'labels': {'standing': 'Where does it stand?', 'due': 'What tax is due?'},
            },
          },
        },
      }),
    );

    page.inOrder([
      'Ask about First Trading Company W.L.L.',
      'It reads what is on record for this entity',
      'Where does it stand?',
      'What tax is due?',
      'Your question',
      'Nothing has been asked about this entity yet.',
    ]);
    expect(tester.widget<TextField>(find.byType(TextField)).enabled, isNot(isFalse));
  });

  testWidgets('whoever may not ask the assistant starts on the reviews', (tester) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.workspace,
      answers: {
        '$_entity/executive-reviews': {
          'data': <Json>[],
          'meta': {
            'total': 0,
            'current_page': 1,
            'per_page': 20,
            'last_page': 1,
            'days_ahead': {'usual': 90, 'least': 7, 'most': 365},
            'may_have_words': false,
          },
        },
      },
    );

    expect(page.says('No review yet'), isTrue);
    expect(find.byType(TextField), findsNothing);
  });
}
