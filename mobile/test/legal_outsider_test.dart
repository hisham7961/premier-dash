/// What an adviser from outside meets in the app and in the pages they share with whoever works
/// here.
///
/// The server opens a list of addresses to them and writes down every other one they tried. So these
/// pages ask for nothing that is not on the list, which `openLegalScreen` holds every test here to,
/// and they offer no way that ends in a refusal.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/kit/bar.dart' show PlaceKey;
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/legal/document_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/jurisdiction_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_links.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/portal_screen.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';

import 'legal_advice.dart';
import 'legal_company.dart' show companyOf, recordOf, sectionOf;
import 'legal_duties.dart' show dutyRow, statusReport;
import 'legal_papers.dart' show Reading, aroundPapers, paper, paperRow, papers, place;
import 'legal_screen.dart';
import 'reader_pages.dart';

const _papers = '/legal/entities/1/documents';
const _reports = '/legal/entities/1/compliance-reports';
const _start = '/legal/portal/entities/1';

/// Where links lead under [engagements]. They are pressed by their address.
Future<(LegalScreen, Future<void> Function()? Function(String link))> _links(
  WidgetTester tester,
  List<Json> engagements, {
  Map<String, Object> answers = const {},
}) async {
  late Future<void> Function()? Function(String link) open;
  final page = await openLegalScreen(
    tester,
    LegalModule.documents,
    page: (auth, filters) => Builder(
      builder: (context) {
        open = (link) => legalLink(context, link, auth: auth, filters: filters);

        return const Scaffold(body: SizedBox.shrink());
      },
    ),
    engagements: engagements,
    answers: answers,
  );

  return (page, open);
}

final _ended = engagement({
  'state': 'revoked',
  'state_label': named('Ended early', 'أُنهي مبكراً'),
  'ended_at': '2026-06-30T09:00:00Z',
});

void main() {
  testWidgets('the app opens on what they are engaged for and offers nothing of the business', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.documents,
      page: (auth, filters) =>
          ShellScreen(auth: auth, filters: filters, settings: SettingsController()),
      // The accounts were opened to them, for the pages about tax. The app's own finance page is
      // not among what an engagement opens.
      engagements: [
        engagement({
          'permissions': ['legal.view', 'finance.view', 'finance.view_tax'],
        }),
      ],
      answers: {_start: start()},
      size: const Size(390, 1400),
    );

    expect(page.says(en('legal.portal.title')), isTrue);
    expect(find.byType(PlaceKey), findsNWidgets(2));

    await tester.tap(find.byIcon(Signs.more));
    await page.settle();
    // Everything that can be pressed in the map, whatever it is drawn as: a block, a row or a word.
    final map = find.byType(BottomSheet);
    final offered = [
      for (final press
          in find
              .descendant(of: map, matching: find.byWidgetPredicate((one) => one is InkResponse))
              .evaluate())
        if ((press.widget as InkResponse).onTap != null)
          tester
              .widgetList<Text>(
                find.descendant(of: find.byWidget(press.widget), matching: find.byType(Text)),
              )
              .map((text) => text.data)
              .join(' '),
    ];
    // The one without a word is the cross that closes the map.
    expect(find.descendant(of: map, matching: find.byIcon(Signs.close)), findsOneWidget);
    expect(offered, ['', en('nav.notifications'), en('app.settings')]);
    // Nothing is found by its name either: the field looks through pages and records that are not theirs.
    expect(find.descendant(of: map, matching: find.byType(EditableText)), findsNothing);
  });

  testWidgets('an engagement that ends while a page of it is open leads back to where they start', (
    tester,
  ) async {
    var over = false;
    Object unlessOver(Object answer) => over
        ? (403, {'error': 'engagement_revoked', 'message': 'This engagement was ended early.'})
        : answer;
    final page = await openLegalScreen(
      tester,
      LegalModule.documents,
      page: (auth, filters) =>
          ShellScreen(auth: auth, filters: filters, settings: SettingsController()),
      engagements: [engagement()],
      answers: {
        ...aroundPapers,
        '/auth/me': (Asked _) => signedIn(engagements: [over ? _ended : engagement()]),
        _start: (Asked _) => unlessOver(start()),
        _papers: (Asked _) => unlessOver(papers([paperRow()])),
        '$_papers/1': (Asked _) => unlessOver(paper()),
      },
    );
    // The register's. Their own list further down has the same name.
    await tester.tap(find.text(en('legal.modules.documents')).first);
    await page.settle();
    expect(page.says('Trade licence'), isTrue);

    over = true;
    await page.tap('Trade licence');

    expect(page.didAsk('$_papers/1'), isTrue);
    expect(find.byType(DocumentScreen), findsNothing);
    expect(page.says(en('legal.portal.closed.title')), isTrue);
    expect(page.says('30 Jun 2026'), isTrue);
    // What it opened is offered no longer, and nothing it had shown is left standing.
    expect(page.lines, isNot(contains(en('legal.modules.documents'))));
    expect(page.says('Trade licence'), isFalse);
  });

  testWidgets(
    'a refusal is told once the engagements were read again, and one reading does for all',
    (tester) async {
      late AuthController session;
      var opens = ['documents', 'cases'];
      Object me(Asked _) => signedIn(
        engagements: [
          engagement({'areas': opens}),
        ],
      );
      final page = await openLegalScreen(
        tester,
        LegalModule.documents,
        page: (auth, _) {
          session = auth;

          return const SizedBox.shrink();
        },
        engagements: [engagement()],
        answers: {
          '/auth/me': me,
          for (final part in const ['documents', 'risks', 'cases'])
            '/legal/entities/1/$part': (
              403,
              {'error': 'outside_engagement', 'message': 'Not part of it.'},
            ),
        },
      );
      expect(session.user!.engagedIn('cases'), isTrue);

      opens = ['documents'];
      page.asked.clear();
      final told = Future.wait([
        for (final part in const ['documents', 'risks', 'cases'])
          session.api
              .get('/legal/entities/1/$part')
              .then((_) => true, onError: (_) => session.user!.engagedIn('cases')),
      ]);
      await page.settle();

      // Each of them heard that it was refused when the session knew of it, and not before.
      expect(await told, [false, false, false]);
      expect(page.asked.where((one) => one.path == '/auth/me'), hasLength(1));
    },
  );

  testWidgets('a refusal is told where the engagements cannot be read again either', (
    tester,
  ) async {
    late AuthController session;
    var shut = false;
    final page = await openLegalScreen(
      tester,
      LegalModule.documents,
      page: (auth, _) {
        session = auth;

        return const SizedBox.shrink();
      },
      engagements: [engagement()],
      answers: {
        '/auth/me': (Asked _) => shut ? 403 : signedIn(engagements: [engagement()]),
        _papers: 403,
      },
    );

    shut = true;
    final told = session.api.get(_papers).then((_) => 'read', onError: (_) => 'refused');
    await page.settle();

    expect(await told, 'refused');
    // That is no answer to what they are engaged for, so nothing is taken from them here.
    expect(session.user!.engagement!['state'], 'standing');
  });

  testWidgets('a page that is not part of their engagement says so and asks for nothing', (
    tester,
  ) async {
    for (final module in LegalModule.values) {
      if (serverPages[module.page]!['engaged_for'] == 'documents') continue;
      final page = await openLegalScreen(
        tester,
        module,
        engagements: [engagement()],
        // The page is looked at and not the keys: with every one of them it stays closed.
        answers: {
          '/auth/me': signedIn(
            engagements: [
              engagement({
                'permissions': ['*'],
              }),
            ],
          ),
        },
      );

      expect(page.says(en('legal.portal.notPart')), isTrue, reason: module.name);
      expect(page.asked, isEmpty, reason: module.name);
    }
  });

  testWidgets('a paper of the register is taken away through their own pages', (tester) async {
    const file = '$_start/documents/1/download';
    const refused = 'This engagement does not let files be taken away.';
    final page = await openLegalScreen(
      tester,
      LegalModule.documents,
      engagements: [
        engagement({
          'copies': true,
          'permissions': ['legal.view', 'legal.view_sensitive_parties', 'reports.export'],
        }),
      ],
      answers: {
        ...aroundPapers,
        _papers: papers([paperRow()]),
        '$_papers/1': paper(),
        file: (
          403,
          {
            'error': 'no_copies',
            'message': refused,
            'message_ar': 'لا يتيح هذا التكليف أخذ الملفات.',
          },
        ),
      },
    );

    await page.tap('Trade licence');
    await page.tap('Download');

    expect(page.didAsk(file), isTrue);
    // Why it was refused is said in the server's own words: it can end while the page is open.
    expect(page.says(refused), isTrue);
  });

  testWidgets('the law on record stands where what governs did not come, and that is asked again', (
    tester,
  ) async {
    var times = 0;
    final page = await openLegalScreen(
      tester,
      LegalModule.rules,
      engagements: [
        engagement({
          'areas': ['rules'],
        }),
      ],
      entities: legalEntities([
        {'jurisdiction': place},
      ]),
      answers: {
        '/legal/rules/in-force': (Asked _) => (times += 1) < 3
            ? 500
            : {
                'data': {
                  'on': '2026-12-22',
                  'governing': [
                    {
                      'rule': {
                        'id': 7,
                        'title': 'Example filing rule',
                        'title_ar': 'قاعدة إيداع للمثال',
                      },
                      'version_id': 71,
                      'version_label': '2026.01',
                      'effective_from': '2026-01-01',
                      'effective_to': null,
                    },
                  ],
                  'ambiguous': const <Json>[],
                },
              },
        '/legal/packs': {
          'data': [
            {
              'id': 3,
              'title': 'Example taxes',
              'title_ar': 'ضرائب للمثال',
              'jurisdiction': place,
              'standing': {'code': 'in_force', 'en': 'In force', 'ar': 'سارية'},
            },
          ],
        },
      },
    );

    expect(page.says('Example taxes'), isTrue);
    expect(page.says('No rule governs'), isFalse);
    expect(page.says('Example filing rule'), isFalse);

    await page.tap('Try again');
    expect(page.says('Example filing rule'), isTrue);
    expect(page.says('Example taxes'), isTrue);
  });

  testWidgets('the law in force is read where the business is, and not what is being prepared', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.rules,
      engagements: [
        engagement({
          'areas': ['rules'],
        }),
      ],
      entities: legalEntities([
        {'jurisdiction': place},
      ]),
      answers: {
        '/legal/rules/in-force': {
          'data': {
            'on': '2026-12-22',
            'governing': [
              {
                'rule': {'id': 7, 'title': 'Example filing rule', 'title_ar': 'قاعدة إيداع للمثال'},
                'version_id': 71,
                'version_label': '2026.01',
                'effective_from': '2026-01-01',
                'effective_to': null,
              },
            ],
            'ambiguous': const <Json>[],
          },
        },
        '/legal/packs': {
          'data': [
            {
              'id': 3,
              'title': 'Example taxes',
              'title_ar': 'ضرائب للمثال',
              'jurisdiction': place,
              'standing': {'code': 'in_force', 'en': 'In force', 'ar': 'سارية'},
            },
          ],
        },
      },
    );

    expect(page.last('/legal/rules/in-force').query['jurisdiction_id'], '1');
    expect(page.says('Example filing rule'), isTrue);

    // A subject is named, and its own page, where law is prepared, is not theirs to open.
    await page.tap('Example taxes');
    expect(page.didAsk('/legal/packs/3'), isFalse);
    expect(page.says(en('legal.law.whatWaits')), isFalse);
  });

  testWidgets('what the registers hold is asked as a report, where the engagement opens that', (
    tester,
  ) async {
    const columns = [
      {'key': 'title', 'type': 'text', 'label': 'Requirement', 'label_ar': 'المتطلب'},
      {'key': 'due_on', 'type': 'date', 'label': 'Due on', 'label_ar': 'تاريخ الاستحقاق'},
    ];
    final opened = engagement({
      'areas': ['reports'],
    });
    Future<LegalScreen> open(Json terms, {List<String> off = const []}) => openLegalScreen(
      tester,
      LegalModule.documents,
      page: (auth, filters) => PortalScreen(auth: auth, filters: filters),
      engagements: [terms],
      answers: {
        if (off.isNotEmpty)
          '/auth/me': {
            'data': {
              ...signedIn(engagements: [terms])['data'] as Json,
              'legal_parts_off': off,
            },
          },
        _start: start(terms: terms),
        // The places a report can be narrowed to, which are open to every adviser.
        '/legal/jurisdictions': {'data': const <Json>[]},
        _reports: {
          'data': {
            'reports': [
              {
                'key': 'requirements',
                'label': 'Requirements',
                'label_ar': 'المتطلبات',
                'columns': columns,
                'statuses': const <Json>[],
                'counts_documents': true,
              },
            ],
            'saved': const <Json>[],
          },
          'meta': {
            'formats': ['csv'],
            'documents': const <Json>[],
            'entities': const <Json>[],
            'may_package': false,
          },
        },
        '$_reports/requirements': {
          'data': {
            'dataset': 'requirements',
            'columns': columns,
            'rows': [
              [
                {'en': 'Hold a storage permit', 'ar': 'حيازة تصريح تخزين'},
                '2027-01-31',
              ],
            ],
          },
          'meta': {'total': 1},
        },
      },
    );

    final page = await open(opened);
    await page.tap(en('legal.portal.tabs.reports'));
    expect(page.says('Hold a storage permit'), isTrue);
    // Its areas are a list of the business, and this engagement lets no file be taken.
    expect(page.didAsk('/legal/compliance-modules'), isFalse);
    expect(page.says(en('legal.compliance.report.take', {'format': 'CSV'})), isFalse);
    expect(page.lines, isNot(contains('CSV')));
    expect(page.says(en('legal.portal.reports.take')), isFalse);
    expect(page.says(en('legal.adviser.assign.toRead')), isTrue);

    // Neither where it was not opened, nor where both parts they belong to are turned off.
    for (final (terms, off) in [
      (engagement(), const <String>[]),
      (opened, const ['controls', 'technology']),
    ]) {
      final closed = await open(terms, off: off);
      expect(closed.says(en('legal.portal.lead.nothing')), isTrue, reason: '$off');
      expect(closed.lines, isNot(contains(en('legal.portal.tabs.reports'))), reason: '$off');
    }
  });

  testWidgets('a place and an entity are read without the parts no engagement opens', (
    tester,
  ) async {
    final law = await openLegalScreen(
      tester,
      LegalModule.rules,
      page: (auth, filters) => JurisdictionScreen(auth: auth, filters: filters, id: 1),
      engagements: [
        engagement({
          'areas': ['rules'],
        }),
      ],
      answers: {
        '/legal/jurisdictions/1': {'data': place},
        '/legal/jurisdictions/1/coverage': {
          'data': {
            'summary': {'in_force': 1, 'of': 14},
            'support': {'code': 'approved', 'name': 'Rules approved', 'name_ar': 'قواعد معتمدة'},
            'topics': const <Json>[],
          },
        },
        '/legal/rules/in-force': {
          'data': {'on': '2026-12-22', 'governing': const <Json>[], 'ambiguous': const <Json>[]},
        },
        '/legal/jurisdictions/1/exchange-rates': {
          'data': [
            {
              'id': 7,
              'state': {'code': 'approved', 'en': 'In use', 'ar': 'مستخدم'},
              'rates': [
                {
                  'said': {'en': '100 USD = 30.75 KWD', 'ar': '100 USD = 30.75 KWD'},
                },
              ],
              'text': {'source_version_id': 31, 'source_id': 21, 'name': 'Example rates'},
            },
          ],
          'meta': {'total': 1, 'page': 1, 'per_page': 20, 'pages': 1},
        },
      },
    );

    // Its law is there to read, and the exchange rates its authority publishes. What a company may be
    // formed as there, what a model drafted from its texts and what a search of the web brought up are
    // neither asked for nor named.
    expect(law.says(en('legal.place.bySubject')), isTrue);
    expect(law.says(en('legal.place.noRuleNow')), isTrue);
    await law.tap(en('legal.place.rates.title'));
    expect(law.says('100 USD = 30.75 KWD'), isTrue);
    expect(law.says(en('legal.place.rates.record')), isFalse);
    expect(law.didAsk('/legal/jurisdictions/1/forms-of-company'), isFalse);
    expect(law.didAsk('/legal/jurisdictions/1/rule-research'), isFalse);
    expect(law.didAsk('/legal/jurisdictions/1/source-searches'), isFalse);

    const formed = {'entity_form': 'Example form'};
    final entity = await openLegalScreen(
      tester,
      LegalModule.entities,
      engagements: [
        engagement({
          'areas': ['corporate'],
        }),
      ],
      entities: legalEntities([companyOf(formed)]),
      answers: recordOf(
        company: formed,
        sections: [sectionOf('identity', 'Who the company is', 'unknown')],
      ),
    );
    await entity.tap('Who the company is');

    expect(entity.says('Example form'), isTrue);
    expect(entity.didAsk('/legal/entities/1/form-of-company'), isFalse);
    expect(entity.says(en('legal.record.particulars.formAsks')), isFalse);
  });

  testWidgets('a link opens where their engagement reaches and is drawn as words elsewhere', (
    tester,
  ) async {
    final (_, open) = await _links(tester, [
      engagement({
        'areas': ['documents', 'rules'],
      }),
      engagement({
        'id': 5,
        'areas': ['cases'],
        'entity': {'id': 2, 'name': 'Second Trading', 'name_ar': 'الثانية للتجارة'},
      }),
    ]);

    for (final address in const [
      '/legal/portal?entity=1',
      '/legal/portal/reviews/7?entity=1',
      '/legal/portal/reports?entity=1',
      '/legal/documents/5?entity=1',
      '/legal/jurisdictions/1',
      // What one business opened is not open in the next, either way round.
      '/legal/cases/5?entity=2',
    ]) {
      expect(open(address), isNotNull, reason: address);
    }
    for (final address in const [
      '/legal/cases/5?entity=1',
      '/legal/documents/5?entity=2',
      // Reading a paper is not being given its words to make another of.
      '/legal/documents/5/redacted-copy?entity=1',
      '/legal/advisors/1/engagements/4',
      '/legal/data-room/3?entity=1',
      '/legal/entities/1/access',
      '/legal/rules/packs/3',
      '/legal/approvals?entity=1',
    ]) {
      expect(open(address), isNull, reason: address);
    }
  });

  testWidgets(
    'whoever is engaged for a company’s record reads it, and is led to no way to write it',
    (tester) async {
      final (_, open) = await _links(tester, [
        engagement({
          'areas': ['corporate'],
        }),
      ]);

      expect(open('/legal/entities/1'), isNotNull);
      for (final address in const [
        '/legal/entities/1/from-file',
        '/legal/entities/1/from-file/duties',
        '/legal/entities/1/access',
        '/legal/onboarding',
        '/legal/onboarding/1/ownership',
      ]) {
        expect(open(address), isNull, reason: address);
      }
    },
  );

  testWidgets('a link about a business that never engaged them opens nothing of another', (
    tester,
  ) async {
    final (page, open) = await _links(tester, [engagement()]);

    open('/legal/documents/5?entity=9')!();
    await page.settle();

    expect(page.says(en('legal.frame.outOfReach')), isTrue);
    expect(page.asked.where((one) => one.path.contains('/documents')), isEmpty);
  });

  testWidgets(
    'a link to one record opens where that record was given to them, business by business',
    (tester) async {
      final (_, open) = await _links(tester, [
        engagement({
          'areas': ['obligations', 'filings', 'documents', 'rules', 'tax'],
          'pages': ['compliance_standing', 'tax_position'],
          'open_records': {
            'obligation': [7],
            'document': [5],
            'rule_version': [3],
            'data_room': [2],
          },
        }),
        engagement({
          'id': 5,
          'areas': ['obligations', 'rules'],
          'pages': ['law'],
          'open_records': <String, Object>{},
          'entity': {'id': 2, 'name': 'Second Trading', 'name_ar': 'الثانية للتجارة'},
        }),
      ]);

      for (final address in const [
        '/legal/status/7?entity=1',
        '/legal/documents/5?entity=1',
        '/legal/rules/versions/3?entity=1',
        '/legal/portal/rooms/2?entity=1',
        // A working is a part of the tax position, and the law holds every rule of it.
        '/legal/tax-position/workings/9?entity=1',
        '/legal/rules/versions/8?entity=2',
        '/legal/sources/4?entity=2',
      ]) {
        expect(open(address), isNotNull, reason: address);
      }
      for (final address in const [
        '/legal/status/8?entity=1',
        '/legal/filings/7?entity=1',
        '/legal/documents/6?entity=1',
        '/legal/rules/versions/8?entity=1',
        '/legal/sources/4?entity=1',
        '/legal/portal/rooms/3?entity=1',
        '/legal/status/7?entity=2',
      ]) {
        expect(open(address), isNull, reason: address);
      }
    },
  );

  testWidgets('a duty in the standing of the whole entity leads on only where it was given too', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.status,
      answers: {
        '/legal/status/1': statusReport([dutyRow(1, 'at_risk'), dutyRow(2, 'at_risk')]),
      },
      engagements: [
        engagement({
          'areas': ['obligations'],
          'pages': ['compliance_standing'],
          'open_records': {
            'obligation': [2],
          },
        }),
      ],
    );

    VoidCallback? press(String duty) => tester
        .widget<InkWell>(
          find.ancestor(of: find.textContaining(duty), matching: find.byType(InkWell)).first,
        )
        .onTap;

    expect(page.says('Example return 1'), isTrue);
    expect(
      find
              .ancestor(of: find.textContaining('Example return 1'), matching: find.byType(InkWell))
              .evaluate()
              .isEmpty ||
          press('Example return 1') == null,
      isTrue,
    );
    expect(press('Example return 2'), isNotNull);
  });
}
