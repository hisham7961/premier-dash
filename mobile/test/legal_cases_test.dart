/// The case file on a handset, and one case opened and worked on.
///
/// What has to hold: the day to answer by comes first and is never guessed, a matter is whole from
/// any step of it, nobody without the right learns that there are privileged papers, and what a
/// corrected draft no longer is goes with the correction.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/duties.dart' show daysBetween, howFar;
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/screens/legal/form_asks.dart' show today;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_matters.dart';
import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

const _papers = '$casesPath/3/privileged-documents';

Future<LegalScreen> _file(
  WidgetTester tester, {
  Object? answer,
  Map<String, Object> more = const {},
  List<String> permissions = worksOnThem,
  String locale = 'en',
  double textScale = 1,
}) => openLegalScreen(
  tester,
  LegalModule.cases,
  answers: {
    casesPath: answer ?? caseFile([caseRow()]),
    ...more,
  },
  permissions: permissions,
  locale: locale,
  textScale: textScale,
);

/// Opens the one case of the file by pressing its row.
Future<LegalScreen> _case(
  WidgetTester tester,
  Object answer, {
  Map<String, Object> more = const {},
  List<String> permissions = worksOnThem,
  String locale = 'en',
  double textScale = 1,
}) async {
  final page = await _file(
    tester,
    more: {'$casesPath/3': answer, ...aroundCase(3), ...more},
    permissions: permissions,
    locale: locale,
    textScale: textScale,
  );
  await page.tap(locale == 'ar' ? 'استئناف رفض خصم 15%' : 'Appeal against the refusal');

  return page;
}

/// What the form of a case offers to choose between.
final Map<String, Object> _choices = {
  '/legal/jurisdictions': {
    'data': [
      {'id': 2, 'name': 'Kuwait', 'name_ar': 'الكويت', 'parent_id': null},
    ],
  },
  risksPath: register([riskRow()]),
  '/legal/tasks/people': {
    'data': [
      {'id': 5, 'name': 'Second reader'},
    ],
  },
};

/// How far off a day is, in the words of the page.
String _far(String day) => howFar(const Strings(Locale('en')), daysBetween(today(), day));

void main() {
  // ─── The file ───

  testWidgets('the file leads with the day to answer by, and says when it has passed', (
    tester,
  ) async {
    final late = caseRow({
      'id': 4,
      'type': 'claim',
      'title': 'Claim by a contractor',
      'action_deadline': '2026-12-19',
      'is_overdue': true,
    });
    final page = await _file(tester, answer: caseFile([late, caseRow()]));

    expect(
      page.reads([
        'Next deadline',
        _far('2027-01-03'),
        '3 Jan 2027',
        'Appeal against the refusal',
        'Appeal: Lodged',
      ]),
      isTrue,
    );
    expect(
      page.reads([
        'Past their deadline',
        _far('2026-12-19'),
        '19 Dec 2026',
        'Claim by a contractor',
      ]),
      isTrue,
    );
    expect(page.reads(['The case file', 'Appeal against the refusal']), isTrue);
    expect(page.says('Those past their deadline are shown on their own.'), isTrue);
    expect(page.times('Claim by a contractor'), 1);
    expect(page.says('Deadline that has passed'), isFalse);
    expect(page.says('Passed'), isFalse);
  });

  testWidgets('an open case with no day on record is not one with nothing due', (tester) async {
    final page = await _file(
      tester,
      answer: caseFile(
        [
          caseRow({'action_deadline': null}),
        ],
        {'open': 1, 'overdue': 0, 'no_deadline': 1},
      ),
    );

    expect(page.says('No open case has a deadline recorded'), isTrue);
    expect(page.says('Open, no deadline recorded: 1'), isTrue);
    expect(page.says('No deadline recorded'), isTrue);
  });

  testWidgets('a case the assistant proposed says that, and the stage it is at as well', (
    tester,
  ) async {
    final page = await _file(
      tester,
      answer: caseFile([
        caseRow({'is_proposal': true}),
      ]),
    );

    expect(page.says('Proposed by the assistant'), isTrue);
    expect(page.lines, contains('Lodged'));
  });

  testWidgets('what is chosen in the filters never changes what has to be answered first', (
    tester,
  ) async {
    final page = await _file(
      tester,
      answer: (Asked asked) => asked.query['overdue'] == null
          ? caseFile([caseRow()])
          : caseFile([
              caseRow({'id': 4, 'title': 'Another matter', 'action_deadline': '2026-12-01'}),
            ]),
    );
    await page.tap('Show all 1');

    expect(page.last(casesPath).query, containsPair('overdue', '1'));
    expect(page.says('Another matter'), isTrue);
    expect(page.reads(['Next deadline', _far('2027-01-03'), '3 Jan 2027']), isTrue);
  });

  // ─── One case ───

  testWidgets('a matter is whole from any step of it, with the penalty in its place', (
    tester,
  ) async {
    final page = await _case(tester, oneCase());

    expect(page.reads(['Violation', 'Notice of the late return', 'Decided, 23 Oct 2026']), isTrue);
    expect(page.reads(['Penalty', 'The return went in late', '4,500.000']), isTrue);
    expect(page.reads(['Objection', 'Objection to the amount']), isTrue);
    expect(page.says('Appeal, This case'), isTrue);
    // The violation and the penalty share a number, and only one of them is what is contested.
    expect(page.times('The case contests its penalty'), 1);
  });

  testWidgets('a step opens what it stands for', (tester) async {
    final page = await _case(
      tester,
      oneCase(),
      more: {'$risksPath/1': oneRisk(), ...aroundRisk(1)},
    );
    await page.tap('The return went in late');

    expect(page.says('The return and the ledger differ.'), isTrue);
  });

  testWidgets('a case that is gone is said to be gone, whatever else is asked beside it', (
    tester,
  ) async {
    final page = await _case(tester, 404);

    expect(page.says('This case is not here'), isTrue);
  });

  testWidgets('nobody without the right learns that there are privileged papers', (tester) async {
    final page = await _case(tester, oneCase());

    expect(page.says('Privileged'), isFalse);
    expect(page.asked.any((one) => one.path == _papers), isFalse);
  });

  testWidgets('a paper is marked with the reason and the case it belongs to', (tester) async {
    Object? sent;
    var marked = <Json>[];
    final page = await _case(
      tester,
      oneCase(),
      permissions: const [...worksOnThem, 'legal.view_privileged', 'legal.manage_documents'],
      more: {
        _papers: (Asked _) => {'data': marked},
        '/legal/entities/1/documents': {
          'data': [
            {'id': 8, 'title': "Counsel's advice", 'title_ar': 'رأي المستشار'},
          ],
        },
        'POST /legal/entities/1/documents/8/privilege': (Asked asked) {
          sent = asked.body;
          marked = [
            {
              'id': 8,
              'title': "Counsel's advice",
              'title_ar': 'رأي المستشار',
              'privilege_reason': 'Written for this appeal.',
              'privileged_by': 'Second reader',
              'privileged_at': '2026-12-22T16:52:52+00:00',
            },
            {
              'id': 9,
              'title': 'Advice for the bank',
              'title_ar': 'رأي للبنك',
              'is_redacted_copy': true,
              'privilege_reason': 'Written for this appeal.',
              'privileged_by': 'Second reader',
              'privileged_at': '2026-12-22T16:52:52+00:00',
            },
          ];

          return {
            'data': {'id': 8, 'redacted_copies_marked': 1},
          };
        },
      },
    );
    expect(page.says('No document is marked as privileged for this case.'), isTrue);

    await page.tap('Mark a document as privileged');
    await page.tap('Document');
    await page.tap("Counsel's advice");
    await page.enter('Why it is privileged', 'Written for this appeal.');
    await page.tap('Mark it');

    expect(sent, {'reason': 'Written for this appeal.', 'legal_case_id': 3});
    expect(page.says('Written for this appeal.'), isTrue);
    // The copies made from it went with it, and each is named as one.
    expect(page.says('Redacted copies marked with it: 1'), isTrue);
    expect(page.lines.where((line) => line == 'A redacted copy'), hasLength(1));
  });

  testWidgets('a stage asks for the day it needs, and sends only what it asked for', (
    tester,
  ) async {
    Object? sent;
    final page = await _case(
      tester,
      oneCase({
        'may_move_to': ['hearing_set', 'decided'],
      }),
      more: {
        'POST $casesPath/3/stage': (Asked asked) {
          sent = asked.body;

          return oneCase();
        },
      },
    );
    await page.tap('Record what happened next');
    await page.tap('The case is now');
    await page.tap('Hearing set');
    await page.tap('Record it');

    // A hearing without its day is refused here, before anything is sent.
    expect(sent, isNull);
    expect(page.says('This is needed first.'), isTrue);
    expect(page.says('What was decided'), isFalse);
  });

  testWidgets('a case that moves on sends its stage and the last day it keeps, and nothing else', (
    tester,
  ) async {
    Object? sent;
    final page = await _case(
      tester,
      oneCase({
        'may_move_to': ['under_review', 'decided'],
        'action_deadline': '2027-01-12',
      }),
      more: {
        'POST $casesPath/3/stage': (Asked asked) {
          sent = asked.body;

          return oneCase({'stage': 'under_review'});
        },
      },
    );
    await page.tap('Record what happened next');
    await page.tap('The case is now');
    await page.tap('Under review');
    await page.tap('Record it');

    expect(sent, {'stage': 'under_review', 'action_deadline': '2027-01-12'});
  });

  testWidgets('the next step against a decision opens knowing what it contests', (tester) async {
    Object? sent;
    final page = await _case(
      tester,
      oneCase({
        'stage': 'decided',
        'is_closed': true,
        'decision_on': '2026-12-20',
        'decision_summary': 'The refusal was upheld.',
        'decision_summary_ar': 'أُيِّد الرفض.',
        'may_move_to': <String>[],
      }),
      more: {
        ..._choices,
        casesPath: caseFile([caseRow()]),
        'POST $casesPath': (Asked asked) {
          sent = asked.body;

          return (201, oneCase());
        },
      },
    );
    expect(page.reads(['Decided on 20 Dec 2026', 'The refusal was upheld.']), isTrue);

    await page.tap('Appeal this decision');
    await page.enter('Title, in English', 'Second appeal');
    await page.enter('Title, in Arabic', 'استئناف ثانٍ');
    await page.enter('What it is about, in English', 'The receipt was not read.');
    await page.enter('What it is about, in Arabic', 'لم يُقرأ الإيصال.');
    await page.tap('Where it is heard');
    await page.tap('Between the parties');
    await page.tap('Open it');

    expect(
      sent,
      allOf(
        containsPair('type', 'appeal'),
        containsPair('posture', 'brought_by_us'),
        containsPair('contests_case_id', 3),
        containsPair('counterparty', 'Example Tax Authority'),
      ),
    );
  });

  testWidgets('a corrected draft is sent whole, without what it no longer is', (tester) async {
    Object? sent;
    final page = await _case(
      tester,
      oneCase({'type': 'objection', 'stage': 'draft', 'forum_name': 'Example Court'}),
      more: {
        ..._choices,
        casesPath: caseFile([caseRow()]),
        'PATCH $casesPath/3': (Asked asked) {
          sent = asked.body;

          return oneCase();
        },
      },
    );
    await page.tap('Correct the draft');
    await page.tap('Objection');
    await page.tap('Claim');
    await page.tap('The court, the country and the reference');
    await page.tap('A court');
    await page.tap('Between the parties');
    await page.enter('Reference', '');
    await page.tap('Save');

    expect(
      sent,
      allOf(
        // The server reads a draft whole, so what was not touched is sent as it stood.
        containsPair('title', 'Appeal against the refusal'),
        containsPair('description_ar', 'رُفض الاعتراض على 25%.'),
        containsPair('type', 'claim'),
        containsPair('contests_case_id', null),
        containsPair('forum_name', null),
        containsPair('reference', null),
      ),
    );
  });

  testWidgets('a reader without the names or the money is told which is withheld', (tester) async {
    final masked = {'title': null, 'title_ar': null, 'counterparty': null, 'masked': true};
    final page = await _case(
      tester,
      oneCase({
        ...masked,
        'description': null,
        'description_ar': null,
        'chain': {
          'risks': <Json>[],
          'whole': [
            {'step': 'penalty', 'id': 1, ...masked, 'penalty': null, 'exposure_withheld': true},
            {...caseRow(masked), 'step': 'case', 'is_this': true},
          ],
        },
      }),
      permissions: const ['legal.view'],
    );

    expect(page.says('Example Tax Authority'), isFalse);
    expect(page.says('Title withheld'), isTrue);
    expect(page.reads(['Penalty', 'Title withheld', 'Withheld']), isTrue);
    expect(page.says('Record what happened next'), isFalse);
  });

  testWidgets('in Arabic nothing is left in English and no figure drifts', (tester) async {
    final page = await _case(
      tester,
      oneCase({'reference': null, 'counterparty': null}),
      locale: 'ar',
    );

    expect(page.driftingFigures(), isEmpty);
    expect(page.says('استئناف'), isTrue);
    expect(
      page.lines.where((line) => RegExp('[a-z]{3,}').hasMatch(line)),
      // Names, which are names in either language.
      everyElement(anyOf(contains('First Trading'), contains('Example Tax Authority'))),
    );
  });

  testWidgets('nothing is cut short for somebody who reads in large type', (tester) async {
    for (final locale in ['en', 'ar']) {
      final page = await _case(tester, oneCase(), locale: locale, textScale: 1.5);
      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty, reason: locale);
      expect(page.driftingFigures(), isEmpty);
    }
  });
}
