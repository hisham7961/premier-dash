/// The pages of an adviser from outside: where they start, what they are asked and what they ask.
///
/// What has to hold: they are shown what one business opened to them and nothing of another; an
/// engagement that is over says so, and is neither an empty page nor a failure; an answer is about
/// the version that was read; and nobody puts a name under anything without a licence on record.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/data/file_source.dart' show ChosenFile;
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/screens/legal/choosing.dart' show AskSheet;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/portal_pieces.dart'
    show LeftUntil, WishRow, leftUntil;
import 'package:premier_dashboard/ui/screens/legal/portal_screen.dart';

import 'layout_fit.dart';
import 'legal_advice.dart';
import 'legal_papers.dart' show Reading, fileHere, handsOver;
import 'legal_screen.dart';

const _portal = '/legal/portal/entities/1';
const _review = '$_portal/reviews/7';

Future<LegalScreen> _start(
  WidgetTester tester, {
  List<Json>? engagements,
  Map<String, Object> answers = const {},
  String locale = 'en',
  double textScale = 1,
  String page = '/legal/portal',
}) => openLegalScreen(
  tester,
  LegalModule.documents,
  page: (auth, filters) => PortalScreen.pageAt(page, auth: auth, filters: filters),
  engagements: engagements ?? [engagement()],
  answers: {_portal: start(), ...answers},
  locale: locale,
  textScale: textScale,
);

/// Opens the question that waits.
Future<LegalScreen> _question(
  WidgetTester tester,
  Json asked, {
  Json? signsAs,
  List<Json> cannotSign = const [],
  Map<String, Object> answers = const {},
}) async {
  final page = await _start(
    tester,
    answers: {
      _portal: start(reviews: [asked]),
      _review: oneReview(asked, signsAs: signsAs, cannotSign: cannotSign),
      ...answers,
    },
  );
  await page.tap('${(asked['subject'] as Map)['title']}');

  return page;
}

final _ended = engagement({
  'state': 'revoked',
  'state_label': named('Ended early', 'أُنهي مبكراً'),
  'ended_at': '2026-06-30T09:00:00Z',
});

void main() {
  // ─── Where they start ───

  testWidgets('it starts with what waits for them, and says what is open and what is not', (
    tester,
  ) async {
    final page = await _start(
      tester,
      answers: {
        _portal: start(reviews: [review()]),
      },
    );

    // The question leads: how far its day is, what it is about, who asked, what an answer settles, and the way to it.
    expect(
      page.reads([
        en('legal.portal.wants.title'),
        leftUntil(const Strings(Locale('en')), '2026-12-28')!.text,
        'Value added tax of the third quarter',
        'A return',
        'Is the tax on the two imports treated as it should be?',
        'Asked by Reem Example',
        'Wanted by 28 Dec 2026',
        whatAVerdictIs,
        en('legal.portal.wants.act'),
      ]),
      isTrue,
    );
    expect(page.says('Value added tax of the third quarter'), isTrue);
    // One part of the center was opened, and every other one is said to be closed.
    expect(page.lines, contains(en('legal.modules.correspondence')));
    expect(page.lines, isNot(contains(en('legal.modules.risks'))));
    // What may be opened to them is folded, and the fold counts both sides of it.
    await page.tap(en('legal.portal.scope'));
    expect(page.reads([en('legal.adviser.opens'), 'Documents and letters']), isTrue);
    expect(page.reads([en('legal.adviser.staysClosed'), 'Cases and risks']), isTrue);
    expect(page.reads([en('legal.portal.contacts'), en('legal.portal.contactsNote')]), isTrue);
    expect(page.says('Reem Example'), isTrue);
  });

  testWidgets('they start at what was assigned to them, and are told when it is nothing', (
    tester,
  ) async {
    var page = await _start(tester);
    expect(page.says(en('legal.portal.assigned.nothing')), isTrue);

    page = await _start(
      tester,
      answers: {
        _portal: start(
          more: {
            'assigned': [given()],
          },
        ),
      },
    );
    expect(
      page.reads([en('legal.portal.assigned.title'), en('legal.portal.assigned.body')]),
      isTrue,
    );
    expect(page.says('The bank asks for the renewed licence'), isTrue);
    expect(page.says('To draft the reply.'), isTrue);
    expect(page.says('Reem Example on'), isFalse, reason: 'who gave it is for the business');
  });

  testWidgets('a report handed over as a file is taken from its row, where a copy may be', (
    tester,
  ) async {
    Json report(int id, {required bool copies}) => {
      ...given(),
      'id': id,
      'kind': 'report',
      'kind_label': named('A report', 'تقرير'),
      'subject_id': 40 + id,
      'copies': copies,
      'to': null,
    };
    final page = await _start(
      tester,
      answers: {
        _portal: start(
          more: {
            'assigned': [report(1, copies: true), report(2, copies: false)],
          },
        ),
        '$_portal/reports/41/file': const <String, dynamic>{},
      },
    );

    expect(page.times(en('legal.portal.papers.take')), 1);
    await page.tap(en('legal.portal.papers.take'));
    expect(page.asked.map((one) => one.path), contains('$_portal/reports/41/file'));
  });

  testWidgets('a page about the whole entity is offered where it was given by its name', (
    tester,
  ) async {
    final parts = {
      'areas': ['tax', 'rules', 'cases', 'reports'],
    };
    var page = await _start(
      tester,
      engagements: [
        engagement({...parts, 'pages': const <String>[]}),
      ],
    );
    for (final name in const ['taxPosition', 'thresholds', 'rules']) {
      expect(page.lines, isNot(contains(en('legal.modules.$name'))), reason: name);
    }
    expect(page.lines, isNot(contains(en('legal.portal.tabs.reports'))));
    expect(page.lines, contains(en('legal.modules.risks')));

    page = await _start(
      tester,
      engagements: [
        engagement({
          ...parts,
          'pages': ['tax_thresholds', 'report:requirements'],
        }),
      ],
    );
    expect(page.lines, contains(en('legal.modules.thresholds')));
    expect(page.lines, contains(en('legal.portal.tabs.reports')));
    expect(page.lines, isNot(contains(en('legal.modules.taxPosition'))));
  });

  testWidgets('a kind of which nothing was assigned says so, and asks for nothing', (tester) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.thresholds,
      engagements: [
        engagement({
          'areas': ['tax'],
          'pages': const <String>[],
        }),
      ],
      answers: const {},
    );

    expect(page.says(en('legal.portal.assigned.none')), isTrue);
    expect(page.asked, isEmpty);
  });

  testWidgets(
    'a room that was assigned says what cannot be prevented, and hands over what may go',
    (tester) async {
      Json paper(int id, String title, {int? left, bool opens = true}) => {
        'id': id,
        'title': title,
        'title_ar': null,
        'version': 1,
        'issued_on': null,
        'downloads_left': left,
        'opens': opens,
      };
      Future<LegalScreen> enter({required bool takes, List<Json>? papers}) => _start(
        tester,
        page: '/legal/portal/rooms/3?entity=1',
        answers: {
          '$_portal/rooms/3': {
            'data': {
              'name': 'Papers for a loan',
              'shared_by': named('First Trading', 'الأولى للتجارة'),
              'purpose': 'To consider a loan',
              'closes_at': '2027-01-20T20:59:59Z',
              'may_take_copies': takes,
              'documents':
                  papers ?? [paper(11, 'Trade licence', left: 2), paper(12, 'Bank statement')],
            },
            'meta': {
              'limits': worded('Whoever opens a paper can photograph it.', 'يمكن تصويره.'),
              'recorded': worded('Every opening is recorded.', 'يُسجَّل كل فتح.'),
            },
          },
        },
      );

      // What cannot be prevented stands over the papers, and each paper says what may be done with it.
      var page = await enter(takes: true);
      expect(
        page.reads([
          en('legal.portal.room.before'),
          'Whoever opens a paper can photograph it.',
          'Every opening is recorded.',
          en('legal.portal.tabs.papers'),
          'Trade licence',
          'Version 1',
          '2 copies left',
          en('legal.portal.papers.take'),
          'Bank statement',
          'Version 1',
          en('legal.portal.room.inABrowser'),
        ]),
        isTrue,
      );
      expect(page.times(en('legal.portal.papers.take')), 1);
      expect(page.times(en('legal.portal.room.inABrowser')), 1);

      // Where none may be taken, that they are read on the web holds for all of them and is said once, over them.
      page = await enter(takes: false);
      expect(
        page.reads([
          'Whoever opens a paper can photograph it.',
          'Every opening is recorded.',
          en('legal.portal.tabs.papers'),
          en('legal.portal.room.allInABrowser'),
          'Trade licence',
          'Version 1',
          '2 copies left',
          'Bank statement',
          'Version 1',
        ]),
        isTrue,
      );
      expect(page.times(en('legal.portal.papers.take')), 0);
      expect(page.times(en('legal.portal.room.allInABrowser')), 1);
      expect(page.times(en('legal.portal.room.inABrowser')), 0);

      // One that cannot be opened now says so and offers nothing; one whose copies are gone is still read on the web.
      page = await enter(
        takes: true,
        papers: [
          paper(11, 'Trade licence', left: 2, opens: false),
          paper(12, 'Bank statement', left: 0),
        ],
      );
      expect(
        page.reads([
          'Trade licence',
          'Version 1',
          '2 copies left',
          en('legal.portal.room.shut'),
          'Bank statement',
          'Version 1',
          en('legal.portal.room.noneLeft'),
          en('legal.portal.room.inABrowser'),
        ]),
        isTrue,
      );
      expect(page.times(en('legal.portal.papers.take')), 0);

      // A room with nothing in it says that, under the name of what would stand there.
      page = await enter(takes: true, papers: const []);
      expect(page.reads([en('legal.portal.tabs.papers'), en('legal.portal.room.empty')]), isTrue);
    },
  );

  testWidgets(
    'a question they cannot answer any more is no step of theirs, and is not called settled',
    (tester) async {
      final shut = review({
        'id': 8,
        'may_answer': false,
        'state_label': named('Waiting for the adviser', 'بانتظار المستشار'),
        'subject': {
          'kind': 'letter',
          'kind_label': named('A letter', 'رسالة'),
          'id': 12,
          'title': 'A letter that is gone',
          'title_ar': null,
          'gone': false,
        },
      });
      var page = await _start(
        tester,
        answers: {
          _portal: start(reviews: [shut, review()]),
        },
      );
      // The one they can answer leads, though the other was wanted first; that one says where it stands and its day.
      final lead = page.lines.indexOf(en('legal.portal.wants.title'));
      expect(page.lines[lead + 2], contains('Value added tax of the third quarter'));
      expect(
        page.reads([
          en('legal.portal.wants.then'),
          'A letter that is gone',
          'Waiting for the adviser',
          'A letter, wanted by 28 Dec',
        ]),
        isTrue,
      );
      page = await _start(
        tester,
        answers: {
          _portal: start(reviews: [shut]),
        },
      );
      expect(page.says(en('legal.portal.wants.act')), isFalse);
      expect(page.reads([en('legal.portal.tabs.reviews'), 'A letter that is gone']), isTrue);

      page = await _start(
        tester,
        page: '/legal/portal/reviews',
        answers: {
          '$_portal/reviews': {
            'data': [shut],
            'meta': const <String, dynamic>{},
          },
        },
      );
      expect(page.says(en('legal.portal.reviews.noneOpen')), isFalse);
      expect(page.says(en('legal.portal.reviews.settled')), isFalse);
      expect(
        page.reads([
          en('legal.portal.tabs.reviews'),
          'A letter that is gone',
          'Waiting for the adviser',
        ]),
        isTrue,
      );
      expect(page.lines, contains(en('legal.portal.lead.nothing')));
    },
  );

  testWidgets('a page given on other terms than the rest says them', (tester) async {
    final page = await _start(
      tester,
      engagements: [
        engagement({
          'areas': ['tax'],
          'pages': ['tax_thresholds'],
        }),
      ],
      answers: {
        _portal: start(
          more: {
            'assigned': [
              given(),
              given({'id': 22, 'title': 'The reply of the bank', 'purpose': 'To read it.'}),
              given({
                'id': 23,
                'kind': 'register',
                'kind_label': named('A page about the whole entity', 'صفحة عن الكيان كله'),
                'page': 'tax_thresholds',
                'title': 'Thresholds',
                'to': '${LegalModule.thresholds.address}?entity=1',
                'purpose': 'To see how near it is.',
                'until': '2026-12-25T20:59:59Z',
              }),
            ],
          },
        ),
      },
    );

    expect(page.lines.where((line) => line.contains('until 25 Dec')), hasLength(1));
    expect(page.says('To see how near it is.'), isTrue);
  });

  testWidgets('what was asked for can be asked though the list of it did not come', (tester) async {
    final page = await _start(
      tester,
      page: '/legal/portal/requests',
      answers: {'$_portal/requests': 503},
    );
    await page.tap(en('legal.portal.ask.title'));

    expect(find.byType(AskSheet), findsOneWidget);
  });

  testWidgets(
    'an engagement that stands is never said to have ended while its page is not read yet',
    (tester) async {
      final page = await _start(
        tester,
        answers: {
          _portal: {'data': const <String, dynamic>{}},
        },
      );

      expect(page.says('First Trading Company W.L.L.'), isTrue);
      expect(page.lines, isNot(contains(en('legal.portal.closed.title'))));
      expect(page.lines, isNot(contains(en('legal.portal.closed.kept'))));
      expect(page.says(en('legal.portal.closed.ended', {'date': '|'}).split('|').first), isFalse);
    },
  );

  testWidgets('an engagement for one day alone says its day once it is over', (tester) async {
    final page = await _start(
      tester,
      engagements: [
        {..._ended, 'state': 'revoked', 'from': '2026-06-30', 'until': '2026-06-30'},
      ],
    );

    expect(page.says('From 30 Jun 2026 until 30 Jun 2026'), isTrue);
  });

  testWidgets('nothing waiting is said, and is not an empty page', (tester) async {
    final page = await _start(tester);

    expect(page.says(en('legal.portal.lead.nothing')), isTrue);
    expect(page.says(en('legal.portal.requests.noneOpen')), isTrue);
  });

  testWidgets('an engagement that opens nothing today says why, by name, and asks for nothing', (
    tester,
  ) async {
    for (final (state, why, day) in const [
      ('revoked', 'revoked', '30 Jun 2026'),
      ('ended', 'ended', '31 Dec 2026'),
      ('not_begun', 'notBegun', '1 Jan 2026'),
    ]) {
      final page = await _start(
        tester,
        engagements: [
          {..._ended, 'state': state},
        ],
      );

      expect(page.says('First Trading Company W.L.L.'), isTrue, reason: state);
      expect(page.says(en('legal.portal.closed.title')), isTrue, reason: state);
      final sentence = en('legal.portal.closed.$why', {'date': '|'}).split('|').first;
      expect(
        page.lines.where((line) => line.startsWith(sentence) && line.contains(day)),
        isNotEmpty,
        reason: state,
      );
      expect(page.asked, isEmpty, reason: state);
    }
  });

  testWidgets('one that ends while they are signed in is said to have ended, not to have failed', (
    tester,
  ) async {
    var refused = false;
    final page = await _start(
      tester,
      answers: {
        '/auth/me': (Asked _) => signedIn(engagements: [refused ? _ended : engagement()]),
        _portal: (Asked _) {
          refused = true;

          return (
            403,
            {'error': 'engagement_revoked', 'message': 'This engagement was ended early.'},
          );
        },
      },
    );

    expect(page.says(en('legal.portal.closed.title')), isTrue);
    expect(page.says(en('legal.portal.closed.kept')), isTrue);
    expect(page.lines, isNot(contains(en('legal.modules.correspondence'))));
  });

  testWidgets('somebody with no engagement yet is told so', (tester) async {
    final page = await _start(tester, engagements: const []);

    expect(page.says(en('legal.portal.nothingYet')), isTrue);
    expect(page.asked, isEmpty);
  });

  testWidgets('what one business opened to them is not open in the next', (tester) async {
    final second = engagement({
      'id': 5,
      'areas': ['cases'],
      'entity': {
        'id': 2,
        'name': 'Second Trading Company W.L.L.',
        'name_ar': 'شركة الثانية للتجارة ذ.م.م',
      },
    });
    final page = await _start(
      tester,
      engagements: [engagement(), second],
      answers: {'/legal/portal/entities/2': start(terms: second)},
    );
    expect(page.lines, contains(en('legal.modules.correspondence')));

    await page.tap(en('legal.portal.which'));
    await page.tap('Second Trading Company W.L.L.');

    expect(page.didAsk('/legal/portal/entities/2'), isTrue);
    expect(page.lines, contains(en('legal.modules.risks')));
    expect(page.lines, isNot(contains(en('legal.modules.correspondence'))));
  });

  testWidgets('a list says whose it is to whoever is engaged by more than one', (tester) async {
    final second = engagement({
      'id': 5,
      'entity': {
        'id': 2,
        'name': 'Second Trading Company W.L.L.',
        'name_ar': 'شركة الثانية للتجارة ذ.م.م',
      },
    });

    for (final list in const ['reviews', 'requests', 'notes', 'documents', 'activity']) {
      final part = switch (list) {
        'documents' => 'papers',
        'activity' => 'log',
        _ => list,
      };
      for (final (engagements, times) in [
        ([engagement()], 0),
        ([engagement(), second], 1),
      ]) {
        final page = await _start(
          tester,
          page: '/legal/portal/$part',
          engagements: engagements,
          answers: {
            '$_portal/$list': {'data': const <Json>[], 'meta': const <String, dynamic>{}},
          },
        );
        expect(page.times('First Trading Company W.L.L.'), times, reason: '$part $times');
      }
    }
  });

  testWidgets('a report they were given says what it came to, and is taken along where it may be', (
    tester,
  ) async {
    const about = 'What expires or falls due over the next year.';
    const columns = [
      {'key': 'due_on', 'type': 'date', 'label': 'Date', 'label_ar': 'التاريخ'},
      {'key': 'days_left', 'type': 'number', 'label': 'Days left', 'label_ar': 'الأيام المتبقية'},
      {'key': 'event', 'type': 'text', 'label': 'What happens', 'label_ar': 'ما يحدث'},
      {'key': 'title', 'type': 'text', 'label': 'Entry', 'label_ar': 'القيد'},
      {'key': 'module', 'type': 'text', 'label': 'Area', 'label_ar': 'المجال'},
    ];
    Json report(String key, String name) => {
      'key': key,
      'label': name,
      'label_ar': name,
      'about': about,
      'about_ar': about,
      'columns': columns,
      'statuses': const <Json>[],
    };
    List<Object?> line(String title, int left, String area) => [
      '2027-03-01',
      left,
      {'en': 'Expires on', 'ar': 'ينتهي في'},
      {'en': title, 'ar': title},
      {'en': area, 'ar': area},
    ];
    const contracts = 'Contract management';
    Future<LegalScreen> open({required bool takes}) => _start(
      tester,
      page: '/legal/portal/reports?report=dates',
      engagements: [
        engagement({
          'areas': ['reports'],
          'pages': ['report:registers', 'report:dates'],
          'pages_to_take': [if (takes) 'report:dates'],
          'permissions': ['legal.view', 'reports.export'],
        }),
      ],
      answers: {
        '/legal/jurisdictions': {'data': const <Json>[]},
        '/legal/entities/1/compliance-reports': {
          'data': {
            'reports': [report('registers', 'Registers'), report('dates', 'Dates to meet')],
            'saved': const <Json>[],
          },
          'meta': {
            'formats': ['csv', 'pdf'],
            'may_package': false,
          },
        },
        '/legal/entities/1/compliance-reports/dates': {
          'data': {
            'dataset': 'dates',
            'columns': columns,
            'rows': [
              line('Office lease', -3, contracts),
              line('Hosting agreement', 60, contracts),
              line('Trade licence', 60, 'Licences and permits'),
              line('Cleaning agreement', 60, contracts),
            ],
          },
          'meta': {'total': 6, 'undated': 2, 'withheld': 0},
        },
      },
    );

    var page = await open(takes: true);
    expect(page.reads(['Dates to meet', en('filters.title'), '6 lines', about]), isTrue);
    // What was read is counted by its day, and what was not read yet is said beside it.
    expect(
      page.reads([
        '${en('legal.portal.reports.behind')} 1',
        '${en('legal.portal.reports.ahead')} 3',
        '${en('legal.portal.reports.further')} 2',
        'First Trading Company W.L.L.',
        en('legal.portal.reports.take'),
        en('legal.portal.reports.takeNote'),
        'CSV',
        'PDF',
        'Office lease',
      ]),
      isTrue,
    );
    // The piece says what they are, and whoever hears a button alone is told the whole of it.
    for (final format in ['CSV', 'PDF']) {
      expect(
        find.bySemanticsLabel(en('legal.compliance.report.take', {'format': format})),
        findsOneWidget,
      );
    }
    // What most of the lines share stands under them, and only the one that differs says its own.
    expect(page.reads(['Hosting agreement', 'Expires on 1 Mar']), isTrue);
    expect(page.lines.where((one) => one.contains('licences and permits')), hasLength(1));
    expect(page.times(en('legal.adviser.assign.unless', {'what': 'contract management'})), 1);
    expect(
      page.says(const Strings(Locale('en')).plural('legal.compliance.report.undated', 2)),
      isTrue,
    );

    page = await open(takes: false);
    expect(page.lines, isNot(contains(en('legal.portal.reports.take'))));
    expect(page.says(en('legal.compliance.report.take', {'format': 'CSV'})), isFalse);
    expect(page.lines, isNot(contains('CSV')));
    expect(
      page.reads([
        'First Trading Company W.L.L.',
        en('legal.adviser.assign.toRead'),
        'Office lease',
      ]),
      isTrue,
    );
  });

  testWidgets('a line of a report says what its last test came to before it is opened', (
    tester,
  ) async {
    const columns = [
      {'key': 'title', 'type': 'text', 'label': 'Control', 'label_ar': 'الضابط'},
      {'key': 'result', 'type': 'text', 'label': 'Result', 'label_ar': 'النتيجة'},
    ];
    const about = 'What is checked here, and what it came to.';
    final page = await _start(
      tester,
      page: '/legal/portal/reports?report=controls',
      engagements: [
        engagement({
          'areas': ['reports'],
          'pages': ['report:controls'],
        }),
      ],
      answers: {
        '/legal/jurisdictions': {'data': const <Json>[]},
        '/legal/entities/1/compliance-reports': {
          'data': {
            'reports': [
              {
                'key': 'controls',
                'label': 'Controls',
                'label_ar': 'الضوابط',
                'about': about,
                'about_ar': about,
                'columns': columns,
                'statuses': const <Json>[],
              },
            ],
            'saved': const <Json>[],
          },
          'meta': {'formats': const <String>[], 'may_package': false},
        },
        '/legal/entities/1/compliance-reports/controls': {
          'data': {
            'dataset': 'controls',
            'columns': columns,
            'rows': [
              [
                {'en': 'Two people release a payment', 'ar': 'يصرف الدفعة شخصان'},
                {'en': 'Did not work', 'ar': 'لم ينجح'},
              ],
            ],
          },
          'meta': {'total': 1, 'undated': 0, 'withheld': 0},
        },
      },
    );

    expect(page.reads(['Two people release a payment', 'Did not work']), isTrue);
  });

  // ─── What they are asked ───

  testWidgets('an answer goes with the version that was read, and settles nothing', (tester) async {
    final page = await _question(
      tester,
      review(),
      answers: {
        'POST $_review/verdict': {'data': <String, Object?>{}},
      },
    );
    expect(page.says('Is the tax on the two imports treated as it should be?'), isTrue);
    expect(page.says(whatAVerdictIs), isTrue);

    await page.tap(en('legal.portal.review.answer'));
    await page.tap(en('legal.portal.review.verdicts'));
    await page.tap(en('legal.portal.review.verdict.queried'));
    await page.enter(en('legal.portal.review.remarks'), 'The July declarations are missing.');
    await page.tap(en('legal.portal.review.send'));

    expect(page.sent('POST', '$_review/verdict'), {
      'verdict': 'queried',
      'remarks': 'The July declarations are missing.',
      'seen': firstVersion,
    });
  });

  testWidgets('a record that changed after the question says so before it is answered', (
    tester,
  ) async {
    final page = await _question(
      tester,
      review({
        'versions': {
          'asked': firstVersion,
          'answered': null,
          'now': laterVersion,
          'moved_since_asked': true,
          'moved_since_answered': false,
        },
      }),
    );

    expect(page.says(en('legal.portal.review.movedAsked')), isTrue);
    // It can still be answered: about what it says now.
    expect(page.lines, contains(en('legal.portal.review.answer')));
  });

  testWidgets('nobody signs without a licence on record, and they are told what is missing', (
    tester,
  ) async {
    const why = 'No professional standing of yours is on record here for this field.';
    final page = await _question(
      tester,
      reviewOfARule(),
      cannotSign: [worded(why, 'لا صفة مهنية مسجَّلة لك هنا في هذا المجال.')],
    );

    expect(page.says(why), isTrue);
    expect(page.lines, isNot(contains(en('legal.portal.review.sign.rule_version'))));

    // An opinion is still theirs to give, and accepting is not one of the ways to give it.
    await page.tap(en('legal.portal.review.answer'));
    await page.tap(en('legal.portal.review.verdicts'));
    expect(page.lines, contains(en('legal.portal.review.verdict.queried')));
    expect(page.lines, isNot(contains(en('legal.portal.review.verdict.accepted'))));
  });

  testWidgets('where they start says what they sign on, and what a signature still waits for', (
    tester,
  ) async {
    const waits = 'Somebody at the business first has to confirm that this account is yours alone.';
    var page = await _start(tester);
    expect(page.reads([en('legal.portal.sign.title'), en('legal.portal.sign.none')]), isTrue);

    page = await _start(
      tester,
      answers: {
        _portal: start(
          more: {
            'signs_as': licence,
            'cannot_sign': [worded(waits, 'على أحد في المنشأة أن يؤكد أولاً أن الحساب لك وحدك.')],
          },
        ),
      },
    );
    expect(page.says(en('legal.portal.sign.none')), isFalse);
    // The part is named, then that they cannot sign yet, on which licence they would, what that means, and what it waits for.
    expect(
      page.reads([
        en('legal.portal.sign.title'),
        en('legal.portal.cannotSign'),
        'Example Bar Association',
        en('legal.portal.sign.body'),
        waits,
      ]),
      isTrue,
    );
  });

  testWidgets(
    'a signature says on whose word the account is theirs, or that nobody was asked then',
    (tester) async {
      const before = 'Signed before it was asked who confirms the account.';
      final signed = {
        'state': 'answered',
        'state_label': named('Answered', 'أُجيب عنه'),
        'verdict': 'accepted',
        'verdict_label': named('Signed off', 'وُقّع عليه'),
        'answered_at': '2026-12-21T08:00:00Z',
        'signed_as': 'Example Bar Association',
        'may_answer': false,
      };
      var page = await _question(
        tester,
        reviewOfARule({
          ...signed,
          'vouched': {'by': 'Hana Example', 'at': '2026-12-20T08:00:00Z'},
        }),
      );
      expect(
        page.lines,
        contains(en('legal.adviser.vouchedBy', {'who': 'Hana Example', 'date': '20 Dec 2026'})),
      );

      page = await _question(
        tester,
        reviewOfARule({
          ...signed,
          'signed_before_vouching': worded(before, 'وُقّع قبل أن يُسأل من يؤكد الحساب.'),
        }),
      );
      expect(page.says(before), isTrue);
    },
  );

  testWidgets('a signature names the licence it rests on, and is given on the version shown', (
    tester,
  ) async {
    final page = await _question(
      tester,
      reviewOfARule(),
      signsAs: licence,
      answers: {
        'POST $_review/rule-signature': {'data': <String, Object?>{}},
      },
    );

    await page.tap(en('legal.portal.review.sign.rule_version'));
    expect(page.says('Example Bar Association'), isTrue);
    expect(page.says('EX-104'), isTrue);
    await page.tap(en('legal.portal.review.signIt'));

    expect(page.sent('POST', '$_review/rule-signature'), {'remarks': null, 'seen': firstVersion});
  });

  testWidgets('a version that came after the question is not signed by answering it', (
    tester,
  ) async {
    final page = await _question(
      tester,
      reviewOfARule({
        'versions': {
          'asked': firstVersion,
          'answered': null,
          'now': laterVersion,
          'moved_since_asked': true,
          'moved_since_answered': false,
        },
      }),
      signsAs: licence,
    );

    expect(page.says(en('legal.portal.review.movedAskedSigned')), isTrue);
    expect(page.lines, isNot(contains(en('legal.portal.review.sign.rule_version'))));
  });

  testWidgets('a question whose engagement is over says why, and offers no way to answer it', (
    tester,
  ) async {
    const why = 'The engagement this was asked under has ended.';
    final page = await _question(
      tester,
      review({
        'may_answer': false,
        'cannot_answer': [worded(why, 'انتهى التكليف الذي سُئلت عن هذا بموجبه.')],
      }),
    );

    expect(page.reads([en('legal.portal.review.closed'), why]), isTrue);
    expect(page.lines, isNot(contains(en('legal.portal.review.answer'))));
    expect(page.lines, isNot(contains(en('legal.portal.reviews.yours'))));
  });

  testWidgets('one that was taken back with its engagement says so in place of an answer', (
    tester,
  ) async {
    const why = 'Taken back because the engagement that stands now does not open this record.';
    final page = await _question(
      tester,
      review({
        'state': 'withdrawn',
        'state_label': named('No longer asked', 'لم يعد مطلوباً'),
        'taken_back_because': worded(why, 'سُحب لأن التكليف الساري الآن لا يفتح هذا السجل.'),
        'may_answer': false,
      }),
    );

    expect(page.says(why), isTrue);
    expect(page.says('No longer asked'), isTrue);
  });

  // ─── What they ask, and what passes between them and the business ───

  testWidgets('they ask for what is missing, of somebody they are named', (tester) async {
    final page = await _start(
      tester,
      answers: {
        'POST $_portal/requests': (201, {'data': request()}),
      },
    );

    await page.tap(en('legal.portal.ask.title'));
    await page.tap(en('legal.portal.ask.kind'));
    await page.tap('Something is missing');
    await page.enter(en('legal.portal.ask.what'), 'The customs papers of July');
    await page.tap(en('legal.portal.ask.act'));

    expect(
      page.sent('POST', '$_portal/requests'),
      allOf(
        containsPair('kind', 'missing_data'),
        containsPair('title', 'The customs papers of July'),
      ),
    );
  });

  testWidgets('how far the day is stands under what was asked, however long its name is', (
    tester,
  ) async {
    const long = 'The signed count of everything that lay in both stores at the end of the month';
    // The first of them leads the page, so the rows begin with the second.
    final asked = [
      request({'id': 20, 'title': 'It leads'}),
      request(),
      request({'id': 22, 'title': long}),
    ];
    await _start(
      tester,
      page: '/legal/portal/requests',
      answers: {
        _portal: start(requests: asked),
        '$_portal/requests': {'data': asked, 'meta': <String, Object?>{}},
      },
    );

    for (final title in const ['The customs papers of July', long]) {
      final name = find.textContaining(title).last;
      final row = find.ancestor(of: name, matching: find.byType(WishRow));
      final days = find.descendant(of: row, matching: find.byType(LeftUntil));

      expect(tester.getTopLeft(days).dy, greaterThan(tester.getBottomLeft(name).dy));
      expect(tester.getTopLeft(days).dx, tester.getTopLeft(name).dx);
    }
  });

  testWidgets('what they wait for stands by its day, the one needed first above', (tester) async {
    final asked = [
      request({'id': 20, 'title': 'Needed last', 'needed_on': '2027-01-05'}),
      request({'id': 21, 'title': 'Needed first', 'needed_on': '2027-01-03'}),
      request({'id': 22, 'title': 'Needed then', 'needed_on': '2027-01-04'}),
    ];
    final page = await _start(
      tester,
      page: '/legal/portal/requests',
      answers: {
        _portal: start(requests: asked),
        '$_portal/requests': {'data': asked, 'meta': <String, Object?>{}},
      },
    );

    expect(
      [
        for (final line in page.lines)
          if (line.startsWith('Needed ') && !line.startsWith('Needed by')) line,
      ],
      const ['Needed first', 'Needed then', 'Needed last'],
    );
  });

  testWidgets('what was recorded shortly after midnight is of the new day', (tester) async {
    final page = await _start(
      tester,
      page: '/legal/portal/log',
      answers: {
        '$_portal/activity': {
          'data': [
            // 00:14 on the 22nd by the clock of the business, and 23:41 on the evening before.
            for (final (at, moment) in const [
              '2026-12-21T21:14:00Z',
              '2026-12-21T20:41:00Z',
            ].indexed)
              {
                'id': 90 - at,
                'action': 'legal.document.downloaded',
                'by': 'Reader',
                'at': moment,
                'area': null,
                'area_label': null,
                'why': null,
              },
          ],
          'meta': {'total': 2, 'per_page': 50, 'current_page': 1, 'last_page': 1},
        },
      },
    );

    final done = en('admin.audit.actions.legal.document.downloaded');
    expect(page.reads(['22 Dec', done, '00:14', '21 Dec', done, '23:41']), isTrue);
  });

  testWidgets('what was answered is closed by whoever asked for it', (tester) async {
    final answered = request({
      'state': 'answered',
      'state_label': named('Answered', 'رُدَّ عليه'),
      'answer': 'They came with the last shipment.',
      'answered_by': 'Reem Example',
      'answered_at': '2026-12-21T10:00:00Z',
    });
    final page = await _start(
      tester,
      answers: {
        _portal: start(requests: [answered]),
        '$_portal/requests': {
          'data': [answered],
          'meta': <String, Object?>{},
        },
        'POST $_portal/requests/21/closure': {'data': <String, Object?>{}},
      },
    );

    await page.tap('The customs papers of July');
    expect(page.says('They came with the last shipment.'), isTrue);
    await page.tap(en('legal.portal.requests.close'));

    expect(page.sent('POST', '$_portal/requests/21/closure'), isEmpty);
  });

  testWidgets('a paper they bring goes to the business, and one it had already is not kept twice', (
    tester,
  ) async {
    final scan = fileHere('declaration.pdf');
    final files = handsOver(ChosenFile(path: scan.path, name: 'declaration.pdf', bytes: 17));
    final page = await _start(
      tester,
      answers: {
        '$_portal/documents': {
          'data': const <Json>[],
          'meta': {
            'accepted_extensions': ['pdf', 'png'],
            'max_bytes': 1048576,
          },
        },
        'POST $_portal/documents': {
          'data': <String, Object?>{'id': 51},
          'meta': {'was_here_already': true},
        },
      },
    );
    await page.tap(en('legal.portal.tabs.papers'));

    await page.tap(en('legal.portal.papers.bring'));
    await page.tap(en('legal.document.upload.files'));
    expect(files.offered, ['pdf', 'png']);
    await page.enter(en('legal.portal.papers.name'), 'Customs declaration of July');
    await page.send(en('legal.portal.papers.bring'));

    expect(page.sent('POST', '$_portal/documents'), {
      'file': 'declaration.pdf',
      'title': 'Customs declaration of July',
    });
    expect(page.says(en('legal.portal.papers.again')), isTrue);
  });

  testWidgets('a note is marked privileged only by whoever may read what is marked', (
    tester,
  ) async {
    for (final may in [false, true]) {
      final page = await _start(
        tester,
        answers: {
          '$_portal/notes': {
            'data': const <Json>[],
            'meta': {'may_mark': may},
          },
          'POST $_portal/notes': {'data': <String, Object?>{}},
        },
      );
      await page.tap(en('legal.portal.tabs.notes'));
      await page.tap(en('legal.adviser.note.write'));
      await page.enter(en('legal.adviser.note.body'), 'Read the lease again before it is renewed.');

      expect(page.says(en('legal.adviser.note.privileged')), may);
      if (may) await page.tap(en('legal.adviser.note.privileged'));
      await page.tap(en('legal.adviser.note.add'));

      expect(page.sent('POST', '$_portal/notes'), {
        'body': 'Read the lease again before it is renewed.',
        'privileged': may,
      });
    }
  });

  testWidgets('a paper they may not copy is named and offers no copy', (tester) async {
    final page = await _start(
      tester,
      answers: {
        '$_portal/documents': {
          'data': [
            {
              'id': 51,
              'title': 'Customs declaration of July',
              'title_ar': 'البيان الجمركي لشهر يوليو',
              'classification_label': {'en': 'Customs paper', 'ar': 'مستند جمركي'},
              'brought_by_you': false,
              'at': '2026-12-21T08:00:00Z',
              'has_file': true,
              'may_download': false,
            },
          ],
          'meta': <String, Object?>{},
        },
      },
    );
    await page.tap(en('legal.portal.tabs.papers'));

    expect(page.says('Customs declaration of July'), isTrue);
    expect(page.says(en('legal.portal.papers.noCopies')), isTrue);
    expect(page.lines, isNot(contains(en('legal.portal.papers.take'))));
  });

  testWidgets('what is theirs to do, or was done by them, is said to them as theirs', (
    tester,
  ) async {
    final answered = review({
      'id': 6,
      'state': 'answered',
      'verdict': 'reviewed',
      'verdict_label': named('Read, with nothing against it', 'قُرئ ولا مأخذ عليه'),
      'answered_at': '2026-12-21T08:00:00Z',
      'may_answer': false,
    });
    final page = await _start(
      tester,
      answers: {
        _portal: start(reviews: [review()]),
        '$_portal/reviews': {
          'data': [review(), answered],
          'meta': {'verdicts': worded(whatAVerdictIs, '')},
        },
      },
    );
    // The business reads that it waits for the adviser, and the adviser that it waits for them.
    expect(page.lines, contains(en('legal.portal.wants.title')));
    expect(page.says('Waits for an answer'), isFalse);
    // And the period has the name it has on every other page.
    // The harness reads a line as a person reads it, so a space that will not break reads as a space.
    expect(page.says('A return, version 2, Q3 2026'), isTrue);

    await page.tap(en('legal.portal.tabs.reviews'));

    final sentence = en('legal.portal.reviews.answered', {'date': '|'}).split('|').first;
    expect(page.lines.where((line) => line.startsWith(sentence)), hasLength(1));
    expect(page.says('Answered by'), isFalse);
  });

  testWidgets('a note is laid out in the language it was written in, whatever the page is in', (
    tester,
  ) async {
    const body = 'The customs papers are still missing.\nWe look for them this week.';
    final page = await _start(
      tester,
      locale: 'ar',
      answers: {
        '$_portal/notes': {
          'data': [
            {
              'id': 3,
              'body': body,
              'by_the_adviser': false,
              'written_by': 'Reem Example',
              'written_at': '2026-12-21T08:00:00Z',
              'privileged': false,
              'mine': false,
            },
          ],
          'meta': {'may_mark': false},
        },
      },
    );
    await page.tap(ar('legal.portal.tabs.notes'));

    expect(tester.widget<Text>(find.text(body)).textDirection, TextDirection.ltr);
    // Whose eyes it is for is said to the adviser, and not about them.
    expect(page.says(ar('legal.portal.notesBody')), isTrue);
  });

  testWidgets('every step of theirs has a name in the log', (tester) async {
    final page = await _start(
      tester,
      answers: {
        '$_portal/activity': {
          'data': [
            for (final (at, action) in const [
              'advisor.request_opened',
              'advisor.assigned',
              'advisor.assignment_ended',
              'legal.document.words_read',
              'legal.task.opened',
              'legal.document.recorded',
              'legal.document.downloaded',
              'legal.guardrail.held',
            ].indexed)
              {
                'id': 90 - at,
                'action': action,
                'by': 'Reader',
                'at': '2026-12-21T08:00:00Z',
                'area': null,
                'area_label': null,
                'why': null,
              },
          ],
          'meta': {'total': 8, 'per_page': 50, 'current_page': 1, 'last_page': 1},
        },
      },
    );
    await page.tap(en('legal.portal.tabs.log'));

    expect(page.lines, contains(en('admin.audit.actions.legal.task.opened')));
    expect(page.says(en('legal.adviser.log.other')), isFalse);
  });

  testWidgets(
    'the days of the log say how many lines they hold, and that older ones are not drawn',
    (tester) async {
      final page = await _start(
        tester,
        page: '/legal/portal/log',
        answers: {
          '$_portal/activity': {
            'data': [
              for (var at = 0; at < 14; at++)
                {
                  'id': 90 - at,
                  'action': 'legal.document.downloaded',
                  'by': at < 12 ? 'Reader' : 'Owner',
                  'at': at < 12 ? '2026-12-21T08:00:00Z' : '2026-12-20T08:00:00Z',
                  'area': null,
                  'area_label': null,
                  'why': null,
                },
            ],
            'meta': {'total': 46, 'per_page': 14, 'current_page': 1, 'last_page': 4},
          },
        },
      );

      expect(page.says(en('legal.timeline.cut', {'shown': '14', 'total': '46'})), isTrue);
      expect(page.lines, contains('12'), reason: 'more dots than there is room for are counted');
      expect(
        page.times(en('admin.audit.actions.legal.document.downloaded')),
        2,
        reason: 'what was done again and again on one day stands once, with how often',
      );
      expect(page.says('12 times'), isTrue);
    },
  );

  // ─── In both languages, and in large type ───

  testWidgets('nothing is cut short in large type, and no figure drifts in Arabic', (tester) async {
    for (final locale in ['en', 'ar']) {
      final page = await _start(
        tester,
        answers: {
          _portal: start(reviews: [review()], requests: [request()]),
        },
        locale: locale,
        textScale: 1.5,
      );

      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty, reason: locale);
      expect(page.driftingFigures(), isEmpty, reason: locale);
    }
  });

  testWidgets('an engagement that is over reads in Arabic as well', (tester) async {
    final page = await _start(tester, engagements: [_ended], locale: 'ar');

    expect(page.says(ar('legal.portal.closed.title')), isTrue);
    expect(page.says('شركة الأولى للتجارة'), isTrue);
    expect(page.says(ar('legal.portal.closed.kept')), isTrue);
  });
}
