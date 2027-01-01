/// Entering a company on a handset: those somebody began, how another one comes in, and going
/// through its record a part at a time.
///
/// Two things must hold whatever else changes. A company never gets a second record because nobody
/// was asked whether it is here already, and a part somebody went through still says what it lacks.
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show ExpansionTile, TextField;
import 'package:premier_dashboard/ui/kit/kit.dart' show Act;
import 'package:premier_dashboard/ui/screens/legal/entities_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/onboarding_steps_screen.dart';

import 'layout_fit.dart';
import 'legal_company.dart';
import 'legal_screen.dart';

const _start = '/legal/onboarding';
const _entering = '/legal/entities/1/onboarding';
const _duplicates = '/legal/entities/duplicates';

/// The parts of a record, in the order the server names them.
const _parts = [
  ('identity', 'Who the company is', 'هوية الشركة'),
  ('ownership', 'Who owns it', 'ملكيتها'),
  ('people', 'Who runs and advises it', 'من يديرها ومن يستشار فيها'),
  ('presence', 'Where it operates', 'أماكن عملها'),
  ('activities', 'What it does and for whom', 'نشاطها وعملاؤها'),
  ('registrations', 'Tax registrations', 'التسجيلات الضريبية'),
  ('licences', 'Licences and certificates', 'الرخص والشهادات'),
  ('tax', 'Tax standing and financial year', 'الوضع الضريبي والسنة المالية'),
  ('money', 'Bank accounts and books', 'الحسابات البنكية والدفاتر'),
];

const _done = {'state': 'done', 'at': '2026-12-02T08:00:00Z'};

/// A company being entered, as its own address answers. [stand] says how some of its parts do.
Json _entered([Map<String, Json> stand = const {}, Json over = const {}]) {
  final steps = [
    for (final (key, name, arabic) in _parts)
      {
        'key': key,
        ...called(name, arabic),
        'state': 'open',
        'note': null,
        'note_masked': false,
        'at': null,
        'record': const {'on_record': 0, 'to_check': 0, 'not_recorded': 0, 'withheld': 0},
        'lacks': const <Json>[],
        ...?stand[key],
      },
  ];
  Json? first(String state) => steps.where((step) => step['state'] == state).firstOrNull;
  final next = first('open') ?? first('later');

  return {
    'entity': {
      'id': 1,
      ...called('First Trading Company W.L.L.', 'شركة الأولى للتجارة ذ.م.م'),
      'kind': 'registered',
      'status': 'active',
      'country_code': 'KW',
    },
    'way_in': {'key': 'without_odoo', ...called('It is not on Odoo', 'ليست على أودو')},
    'gone_through': steps.where((step) => step['state'] != 'open').length,
    'parts': steps.length,
    'next': next == null
        ? null
        : {
            for (final key in const ['key', 'name', 'name_ar']) key: next[key],
          },
    'started_by': 'كاتب المثال',
    'started_at': '2026-12-01T08:00:00Z',
    'last_at': '2026-12-03T08:00:00Z',
    'finished_at': null,
    'steps': steps,
    ...over,
  };
}

/// The same company in the list of those begun, where its parts are not spelled out.
Json _begun([Map<String, Json> stand = const {}]) => _entered(stand)..remove('steps');

/// A company in Odoo that nobody made a record of.
const _inOdoo = {
  'id': 12,
  'name': 'Second Trading',
  'legal_name': 'Second Trading Company',
  'country_code': 'OM',
  'currency': 'OMR',
};

Json _found([List<Json> candidates = const []]) => {
  'data': {'candidates': candidates, 'number_is_taken': false},
};

/// The record here that a new company might be, and the company in Odoo that has none.
const _recordHere = {
  'kind': 'entity',
  'id': 1,
  'name': 'First Trading Company W.L.L.',
  'name_ar': null,
  'company_ids': <int>[],
  'because': ['similar_name'],
};
const _onlyInOdoo = {
  'kind': 'company',
  'id': 12,
  'name': 'Second Trading',
  'name_ar': null,
  'company_ids': [12],
  'because': ['same_name'],
};

Iterable<Asked> _written(LegalScreen page) => page.asked.where((asked) => asked.method != 'GET');

Set<String> _inEnglish(LegalScreen page) => {
  for (final line in page.lines)
    if (RegExp('[A-Za-z]{2}').hasMatch(line)) line,
};

void main() {
  /// The page that lists them and begins another.
  Future<LegalScreen> open(
    WidgetTester tester, {
    Json? start,
    Map<String, Object> more = const {},
    List<String> permissions = writer,
    String locale = 'en',
    double textScale = 1,
  }) => openLegalScreen(
    tester,
    LegalModule.onboarding,
    answers: {
      ...recordOf(),
      _start: start ?? enteringOf(),
      _duplicates: _found(),
      _entering: {'data': _entered()},
      ...more,
    },
    entities: legalEntities([companyOf()]),
    permissions: permissions,
    locale: locale,
    textScale: textScale,
  );

  /// The page that goes through one of them.
  Future<LegalScreen> through(
    WidgetTester tester,
    Json entered, {
    String? step,
    Json company = const {},
    List<Json> kinds = const [],
    Map<String, Object> more = const {},
    List<String> permissions = writer,
    String locale = 'en',
    double textScale = 1,
  }) => openLegalScreen(
    tester,
    LegalModule.onboarding,
    page: (auth, filters) => OnboardingStepsScreen.of(auth, filters, 1, step: step),
    answers: {
      ...recordOf(company: company, kinds: kinds),
      _entering: {'data': entered},
      ...more,
    },
    entities: legalEntities([companyOf(company)]),
    permissions: permissions,
    locale: locale,
    textScale: textScale,
  );

  Future<void> say(LegalScreen page, String name, String country) async {
    await page.enter('Name in English', name);
    await page.tap('Country it is registered in');
    await page.tap(country);
  }

  group('Those somebody began', () {
    testWidgets('each says what is next, and is taken up where it was left', (tester) async {
      final page = await open(
        tester,
        start: enteringOf(
          unfinished: [
            _begun({'identity': _done}),
          ],
        ),
        more: {
          _entering: {
            'data': _entered({'identity': _done}),
          },
        },
      );

      page.inOrder([
        'Started and not finished',
        'First Trading Company W.L.L.',
        '1 of 9 parts gone through. Next: Who owns it.',
        'Started by كاتب المثال, last touched on',
        'Where does it stand today?',
      ]);

      await page.tap('Continue');
      expect(find.byType(OnboardingStepsScreen), findsOneWidget);
      expect(page.says('2. Who owns it'), isTrue);
    });

    testWidgets('one with every part gone through only has to be finished', (tester) async {
      final page = await open(
        tester,
        start: enteringOf(
          unfinished: [
            _begun({for (final (key, _, _) in _parts) key: _done}),
          ],
        ),
      );

      expect(page.says('9 of 9 parts gone through. Only finishing is left.'), isTrue);
    });

    testWidgets('they stand on the companies’ page too, for whoever may enter one', (tester) async {
      final answers = {
        ...recordOf(),
        _start: enteringOf(unfinished: [_begun()]),
      };

      final may = await openCompany(tester, answers, permissions: writer);
      expect(may.says('Started and not finished'), isTrue);
      await may.tap('Add a company');
      expect(may.says('Where does it stand today?'), isTrue);

      final reads = await openCompany(tester, answers);
      expect(reads.says('Started and not finished'), isFalse);
      expect(reads.says('Add a company'), isFalse);
      expect(reads.asked.map((asked) => asked.path), isNot(contains(_start)));
    });

    testWidgets('with no company on record the first is begun where it is missed', (tester) async {
      Future<LegalScreen> on(LegalModule module, List<String> permissions) => openLegalScreen(
        tester,
        module,
        answers: {_start: enteringOf()},
        entities: legalEntities(const []),
        permissions: permissions,
      );

      for (final module in [LegalModule.entities, LegalModule.governance]) {
        final may = await on(module, writer);
        expect(may.says('No legal entity for these companies'), isTrue);
        await may.tap('Add a company');
        expect(may.says('Where does it stand today?'), isTrue);
      }

      // The register of the companies leads nobody back to itself.
      final reads = await on(LegalModule.entities, const ['legal.view']);
      expect(reads.says('whoever may manage them'), isTrue);
      expect(reads.says('Add a company'), isFalse);
      expect(find.byType(Act), findsNothing);
    });

    testWidgets('nothing is said of them while there is none', (tester) async {
      expect((await open(tester)).says('Started and not finished'), isFalse);
    });
  });

  group('Beginning one', () {
    testWidgets('it needs a name and a country, and says so before anything is sent', (
      tester,
    ) async {
      final page = await open(tester);

      await page.tap('Start');
      expect(page.times('This is needed first.'), 2);
      expect(page.asked.map((asked) => asked.path), isNot(contains(_duplicates)));

      await say(page, 'Third Trading', 'Kuwait');
      expect(page.says('This is needed first.'), isFalse);
      expect(_written(page), isEmpty);
    });

    testWidgets('one that runs on Odoo is chosen there, with the name Odoo has offered', (
      tester,
    ) async {
      final page = await open(
        tester,
        start: enteringOf(companies: const [_inOdoo]),
        more: {
          // The company that was chosen is no other company it might be.
          _duplicates: _found(const [_onlyInOdoo]),
          'POST $_start': (201, {'data': _entered()}),
        },
      );
      expect(page.says('What is it called?'), isFalse, reason: 'it is not known which it is');

      await page.tap('Which company in Odoo?');
      await page.tap('Second Trading');
      expect(find.widgetWithText(TextField, 'Second Trading Company'), findsOneWidget);
      expect(page.says('Oman'), isTrue);

      await page.tap('Start');
      expect(page.sent(_start), {
        'name': 'Second Trading Company',
        'country_code': 'OM',
        'way_in': 'in_odoo',
        'company_id': 12,
      });
      expect(find.byType(OnboardingStepsScreen), findsOneWidget);
    });

    testWidgets('one that is not on Odoo names no company there', (tester) async {
      final page = await open(
        tester,
        start: enteringOf(companies: const [_inOdoo]),
        more: {
          'POST $_start': (201, {'data': _entered()}),
        },
      );

      await page.tap('It does not exist yet');
      expect(page.says('Which company in Odoo?'), isFalse);
      await page.enter('Name in English', 'Third Trading');
      await page.enter('Name in Arabic', 'شركة ثالثة');
      await page.tap('Country it will be formed in');
      await page.tap('Oman');
      await page.tap('Start');

      expect(page.sent(_start), {
        'name': 'Third Trading',
        'name_ar': 'شركة ثالثة',
        'country_code': 'OM',
        'way_in': 'planned',
      });
    });

    testWidgets('with every Odoo company taken that way is closed, and says why', (tester) async {
      final page = await open(tester);
      expect(
        page.says('Every Odoo company you may see already belongs to a legal entity.'),
        isTrue,
      );

      await page.tap('It runs on Odoo here');
      expect(page.says('Which company in Odoo?'), isFalse);
      expect(page.says('What is it called?'), isTrue);
    });

    testWidgets('whoever it might already be is shown once, before it gets a record', (
      tester,
    ) async {
      final page = await open(
        tester,
        more: {
          _duplicates: _found(const [_recordHere]),
          'POST $_start': (201, {'data': _entered()}),
        },
      );
      await say(page, 'First Trading', 'Kuwait');
      await page.tap('Start');

      page.inOrder([
        'It may be here already',
        'First Trading Company W.L.L.',
        'Its name begins with the same words.',
      ]);
      expect(_written(page), isEmpty);
      expect(page.asked.last.query, {'name': 'First Trading', 'country_code': 'KW'});

      await page.tap('It is another company, start');
      expect(_written(page), hasLength(1));
      expect(page.asked.where((asked) => asked.path == _duplicates), hasLength(1));
    });

    testWidgets('another name is another question', (tester) async {
      final page = await open(
        tester,
        more: {
          _duplicates: _found(const [_recordHere]),
        },
      );
      await say(page, 'First Trading', 'Kuwait');
      await page.tap('Start');
      expect(page.says('It may be here already'), isTrue);

      await page.enter('Name in English', 'First Trading and Sons');
      expect(page.says('It may be here already'), isFalse);
      await page.tap('Start');
      expect(page.asked.where((asked) => asked.path == _duplicates), hasLength(2));
      expect(_written(page), isEmpty);
    });

    testWidgets('a record that is here already can be opened instead', (tester) async {
      final page = await open(
        tester,
        more: {
          _duplicates: _found(const [_recordHere]),
        },
      );
      await say(page, 'First Trading', 'Kuwait');
      await page.tap('Start');
      await page.tap('Open');

      expect(find.byType(EntitiesScreen), findsOneWidget);
      expect(_written(page), isEmpty);
    });

    testWidgets('a company in Odoo of the same name can be the one that is entered', (
      tester,
    ) async {
      final page = await open(
        tester,
        start: enteringOf(companies: const [_inOdoo]),
        more: {
          _duplicates: _found(const [_onlyInOdoo]),
          'POST $_start': (201, {'data': _entered()}),
        },
      );
      await page.tap('It is not on Odoo');
      await say(page, 'Second Trading', 'Kuwait');
      await page.tap('Start');
      expect(page.says('Same name. It is in Odoo and has no record here yet.'), isTrue);

      await page.tap('Use this one');
      expect(find.widgetWithText(TextField, 'Second Trading Company'), findsOneWidget);
      await page.tap('Start');
      expect((page.sent(_start)! as Json)['company_id'], 12);
    });

    testWidgets('a refusal is said, and what was written stays', (tester) async {
      final page = await open(
        tester,
        more: {
          'POST $_start': (
            422,
            {
              'message': 'Nothing was saved.',
              'details': [
                {'code': 'missing:name', 'en': 'It needs a longer name.', 'ar': 'يلزم اسم أطول.'},
              ],
            },
          ),
        },
      );
      await say(page, 'X', 'Kuwait');
      await page.tap('Start');

      expect(page.says('It needs a longer name.'), isTrue);
      expect(find.widgetWithText(TextField, 'X'), findsOneWidget);
      expect(find.byType(OnboardingStepsScreen), findsNothing);
    });

    testWidgets('its page opens though the list of companies was read before it was there', (
      tester,
    ) async {
      var isThere = false;
      final fresh = {
        ...companyOf({'source': 'standalone', 'company_links': <Json>[]}),
        'id': 2,
        ...called('Third Trading'),
      };
      final page = await openCompany(
        tester,
        {
          ...recordOf(),
          '/legal/entities': (Asked _) => legalEntities([companyOf(), if (isThere) fresh]),
          '/legal/entities/2': {'data': fresh},
          '/legal/entities/2/facts': {'data': <Json>[]},
          '/legal/entities/2/form-of-company': const {
            'data': {'asks': <Json>[], 'offered': <Json>[], 'unsettled': <Json>[]},
          },
          '/legal/entities/2/onboarding': {
            'data': _entered(const {}, {
              'entity': {'id': 2, ...called('Third Trading')},
            }),
          },
          _duplicates: _found(),
          'POST $_start': (Asked _) {
            isThere = true;

            return (
              201,
              {
                'data': _entered(const {}, {
                  'entity': {'id': 2, ...called('Third Trading')},
                }),
              },
            );
          },
        },
        permissions: writer,
        then: ['Add a company'],
      );

      await say(page, 'Third Trading', 'Kuwait');
      await page.tap('Start');

      expect(find.byType(OnboardingStepsScreen), findsOneWidget);
      expect(page.says('Third Trading'), isTrue);
      expect(page.says('1. Who the company is'), isTrue);
    });
  });

  group('Part by part', () {
    testWidgets('a part names what it lacks over the records it holds', (tester) async {
      final page = await through(
        tester,
        _entered({
          'identity': _done,
          'ownership': {
            'lacks': [
              findingOf('Shareholders', 'Nothing is recorded.'),
              findingOf('Beneficial owners', 'Nothing is recorded.'),
            ],
          },
        }),
        kinds: [shareholder, licence],
      );

      page.inOrder([
        'First Trading Company W.L.L.',
        '2. Who owns it',
        'Not gone through',
        '1 of 9 parts gone through.',
        'What this part still lacks',
        'Shareholders and beneficial owners',
        'Nothing is recorded.',
        'Shareholders',
      ]);
      expect(page.says('Licences'), isFalse, reason: 'that is another part');
    });

    testWidgets('any part can be read, whatever is next', (tester) async {
      final page = await through(tester, _entered(), kinds: [shareholder, licence]);
      expect(page.says('Registration number'), isTrue);
      expect(page.lines, isNot(contains('Licences')));

      await page.tap('1. Who the company is');
      expect(page.times('Not gone through'), 10, reason: 'each says how it stands');
      await page.tap('7. Licences and certificates');

      expect(page.says('7. Licences and certificates'), isTrue);
      expect(page.lines, contains('Licences'));
      expect(page.says('Registration number'), isFalse);
    });

    testWidgets('what is written in a part is read again, with what the part then lacks', (
      tester,
    ) async {
      var lacks = [findingOf('Shareholders', 'Nothing is recorded.')];
      final page = await through(
        tester,
        const {},
        step: 'ownership',
        kinds: [shareholder],
        more: {
          _entering: (Asked _) => {
            'data': _entered({
              'ownership': {'lacks': lacks},
            }),
          },
          'POST /legal/entities/1/facts': (Asked _) {
            lacks = [];

            return (
              201,
              {
                'data': factOf('shareholder', {'name': 'Owner One', 'percentage': '60.000000'}),
              },
            );
          },
        },
      );
      expect(page.says('What this part still lacks'), isTrue);

      await page.tap('Add');
      await page.enter('Name', 'Owner One');
      await page.enter('Percentage (%)', '60');
      await page.day('True since', '01/01/2026');
      await page.tap('Add');

      expect(page.sent('/legal/entities/1/facts'), containsPair('fact_key', 'shareholder'));
      expect(page.says('What this part still lacks'), isFalse);
      expect(page.says('2. Who owns it'), isTrue, reason: 'it stays where it was');
    });

    testWidgets('done with a part says once more what it lacks, and goes on to the next', (
      tester,
    ) async {
      final page = await through(
        tester,
        _entered({
          'identity': {
            'lacks': [findingOf('Legal form', 'Nothing is recorded.')],
          },
        }),
        more: {
          'PATCH $_entering': {
            'data': _entered({'identity': _done}),
          },
        },
      );

      await page.tap('Done with this part');
      expect(
        page.says('It still lacks what is listed above. That stays listed until somebody'),
        isTrue,
      );
      await page.tap('Done with this part');

      expect(page.sent(_entering), containsPair('step', 'identity'));
      expect(page.sent(_entering), containsPair('state', 'done'));
      expect(page.says('2. Who owns it'), isTrue);
      expect(page.says('1 of 9 parts gone through.'), isTrue);
    });

    testWidgets('a part is put off only with what it waits for', (tester) async {
      const later = {
        'state': 'later',
        'at': '2026-12-02T08:00:00Z',
        'note': 'the lease of the shop',
      };
      final page = await through(
        tester,
        _entered(),
        more: {
          'PATCH $_entering': {
            'data': _entered(const {'identity': later}),
          },
        },
      );

      await page.tap('Put off');
      await page.tap('Put off');
      expect(page.says('This is needed first.'), isTrue);
      expect(_written(page), isEmpty);

      await page.enter('What it waits for', 'the lease of the shop');
      await page.tap('Put off');
      expect(page.sent(_entering), {
        'step': 'identity',
        'state': 'later',
        'note': 'the lease of the shop',
      });
      expect(page.says('2. Who owns it'), isTrue);

      await page.tap('2. Who owns it');
      await page.tap('1. Who the company is');
      expect(page.says('Put off on 2 Dec 2026: the lease of the shop'), isTrue);
      // It is still to be gone through, and is not put off a second time.
      expect(page.lines, contains('Done with this part'));
      expect(page.lines, isNot(contains('Put off')));
    });

    testWidgets('what a part waits for is withheld where it may name somebody', (tester) async {
      final page = await through(
        tester,
        _entered(const {
          'ownership': {'state': 'later', 'at': '2026-12-02T08:00:00Z', 'note_masked': true},
        }),
        step: 'ownership',
      );

      expect(page.says('Note withheld'), isTrue);
      expect(page.says('Put off on'), isFalse);
    });

    testWidgets('finishing is offered once no part is untouched, and opens the company', (
      tester,
    ) async {
      final all = {for (final (key, _, _) in _parts) key: _done};
      final page = await through(
        tester,
        _entered({...all}..remove('money')),
        more: {
          'PATCH $_entering': {'data': _entered(all)},
          'POST $_entering/finish': {
            'data': _entered(all, {'finished_at': '2026-12-04T08:00:00Z'}),
          },
        },
      );
      expect(page.says('9. Bank accounts and books'), isTrue);
      expect(page.says('Finish'), isFalse);

      await page.tap('Done with this part');
      await page.tap('Done with this part');
      expect(page.says('9. Bank accounts and books'), isTrue, reason: 'nothing comes after it');

      await page.tap('Finish');
      expect(page.says('What is still missing stays listed there.'), isTrue);
      await page.tap('Finish');

      expect(page.says('The company is entered'), isTrue);
      expect(find.byType(OnboardingStepsScreen), findsNothing);
      expect(find.byType(EntitiesScreen), findsOneWidget);
    });

    testWidgets('its Odoo company is shown where it came in from one, and only there', (
      tester,
    ) async {
      final proposed = await through(
        tester,
        _entered(),
        company: {
          'company_links': [
            linkOf({'link_state': 'proposed', 'verified_at': null}),
          ],
        },
      );
      expect(proposed.lines, contains('First Trading'));
      expect(proposed.says('Companies in Odoo'), isTrue);

      final none = await through(tester, _entered(), company: {'company_links': <Json>[]});
      expect(none.says('Companies in Odoo'), isFalse);
    });

    testWidgets('one nobody began says so', (tester) async {
      final page = await through(
        tester,
        const {},
        more: {
          _entering: (404, {'message': 'Nobody has begun entering that company.'}),
        },
      );

      expect(page.says('This is not among the companies being entered'), isTrue);
      expect(page.says('Done with this part'), isFalse);
    });

    testWidgets('somebody who only reads is offered nothing to say or write', (tester) async {
      final page = await through(
        tester,
        _entered({
          'ownership': {'state': 'later', 'at': '2026-12-02T08:00:00Z', 'note': 'a paper'},
        }),
        kinds: [shareholder],
        step: 'ownership',
        permissions: const ['legal.view'],
      );

      expect(page.says('2. Who owns it'), isTrue);
      for (final act in const ['Add', 'Done with this part', 'Put off', 'Next part', 'Finish']) {
        expect(find.text(act), findsNothing, reason: act);
      }
    });
  });

  group('Who may enter one', () {
    testWidgets('nobody else is shown the page, and nothing is asked for them', (tester) async {
      final page = await open(tester, permissions: const ['legal.view']);

      expect(page.says('Not permitted'), isTrue);
      expect(page.asked.where((asked) => asked.path.startsWith('/legal')), isEmpty);
    });

    testWidgets('an adviser from outside does not meet it', (tester) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.onboarding,
        engagements: [
          engagement({
            'areas': const ['corporate'],
            'permissions': const ['legal.view', 'legal.manage_entities'],
          }),
        ],
        answers: const {},
      );

      expect(page.says('This is not part of what you are engaged for'), isTrue);
      expect(page.says('Add a company'), isTrue, reason: 'the bar says which page it is');
      expect(page.says('Where does it stand today?'), isFalse);
      expect(page.asked.where((asked) => asked.path.startsWith('/legal')), isEmpty);
    });
  });

  group('In Arabic and in large letters', () {
    /// A part with something in it, in both languages.
    final entered = _entered({
      'identity': {
        'lacks': [
          findingOf('Legal form', 'Nothing is recorded.', {
            'name_ar': 'الشكل القانوني',
            'text_ar': 'لا شيء مسجَّل.',
          }),
        ],
      },
      'ownership': const {
        'state': 'later',
        'at': '2026-12-02T08:00:00Z',
        'note': 'ورق الشريك الثاني',
      },
    });
    final start = enteringOf(
      unfinished: [
        _begun({'identity': _done}),
      ],
      companies: const [
        {'id': 12, 'name': 'شركة ثانية', 'legal_name': null, 'country_code': 'OM'},
      ],
    );

    testWidgets('no English is left on either page', (tester) async {
      final list = await open(tester, start: start, locale: 'ar');
      // What is chosen is written in the company's own language, and its country in the reader's.
      await list.tap('أي شركة في أودو؟');
      await list.tap('شركة ثانية');

      expect(_inEnglish(list), isEmpty);
      expect(list.driftingFigures(), isEmpty);

      final part = await through(
        tester,
        entered,
        locale: 'ar',
        company: {'company_links': <Json>[]},
      );
      // What its papers write in English, and the code of a currency.
      expect(_inEnglish(part), {'First Trading Company W.L.L.', 'EXAMPLE-1', 'KWD'});
      expect(part.driftingFigures(), isEmpty);

      await part.tap('1. هوية الشركة');
      await part.tap('2. ملكيتها');
      expect(part.says('أُجِّل في 2 ديسمبر 2026: ورق الشريك الثاني'), isTrue);
      expect(part.driftingFigures(), isEmpty);
    });

    for (final locale in const ['ar', 'en']) {
      testWidgets('nothing is cut at one and a half times the size, in $locale', (tester) async {
        final isArabic = locale == 'ar';
        final list = await open(
          tester,
          start: start,
          locale: locale,
          textScale: 1.5,
          more: {
            _duplicates: _found(const [_recordHere]),
          },
        );
        await list.tap(isArabic ? 'أي شركة في أودو؟' : 'Which company in Odoo?');
        await list.tap('شركة ثانية');
        await list.tap(isArabic ? 'بدء' : 'Start');
        expect(
          list.says(isArabic ? 'قد تكون الشركة موجودة هنا' : 'It may be here already'),
          isTrue,
        );
        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(Navigator)), isEmpty);

        for (final step in const ['identity', 'ownership']) {
          final part = await through(
            tester,
            entered,
            step: step,
            locale: locale,
            textScale: 1.5,
            kinds: [shareholder],
          );
          for (final row in find.byType(ExpansionTile).evaluate().toList()) {
            await tester.tap(find.byWidget(row.widget));
          }
          await part.settle();
          expect(tester.takeException(), isNull, reason: step);
          expect(clippedIn(tester, find.byType(Navigator)), isEmpty, reason: step);
        }
      });
    }
  });
}
