/// The changes a phone may make to a company's record: what each asks, what is sent, and what
/// becomes of what was typed when the server does not take it.
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show TextField;
import 'package:premier_dashboard/ui/screens/legal/company_forms.dart' show figureTyped;

import 'layout_fit.dart';
import 'legal_company.dart';
import 'legal_screen.dart';

const _at = '/legal/entities/1';

/// A refusal as the server words it: the reason, and the field it is about.
(int, Object) refusal(String key, String text, [String? arabic]) => (
  422,
  {
    'message': 'This was not taken.',
    'message_ar': 'لم يُقبل هذا.',
    'details': [
      {'code': key, 'en': text, 'ar': arabic ?? '$text (بالعربية)'},
    ],
  },
);

void main() {
  /// The part of the record called [part], open for somebody who may write.
  Future<LegalScreen> open(
    WidgetTester tester,
    String part, {
    List<Json> facts = const [],
    List<Json>? kinds,
    Json company = const {},
    List<Json> places = const [],
    List<Json> registrations = const [],
    List<Json> waiting = const [],
    List<Json> others = const [],
    List<String> then = const [],
    List<String> permissions = writer,
    Map<String, Object> more = const {},
    String locale = 'en',
    double textScale = 1,
  }) => openCompany(
    tester,
    recordOf(
      company: company,
      kinds: kinds ?? [shareholder, licence],
      facts: facts,
      places: places,
      warehouses: [
        {'id': 4, 'name': 'Example store'},
      ],
      registrations: registrations,
      waiting: waiting,
      sections: [sectionOf(part, 'This part', 'unknown')],
      more: more,
    ),
    company: company,
    others: others,
    permissions: permissions,
    locale: locale,
    textScale: textScale,
    then: ['This part', ...then],
  );

  final owner = holding('Owner One', '60.000000');

  group('Who may write', () {
    const offers = ['Add', 'Change', 'Mark as checked', 'End this', 'Set aside', 'Confirm'];

    testWidgets('somebody who only reads is offered nothing to write', (tester) async {
      for (final (part, row) in const [
        ('ownership', 'Owner One'),
        ('presence', 'Head office'),
        ('registrations', 'Value added tax'),
        ('identity', 'First Trading'),
      ]) {
        final page = await open(
          tester,
          part,
          facts: [owner],
          places: [placeOf()],
          registrations: [registrationOf()],
          company: {
            'company_links': [
              linkOf({'link_state': 'proposed'}),
            ],
          },
          permissions: const ['legal.view'],
          then: [row],
        );

        expect(page.lines.toSet().intersection(offers.toSet()), isEmpty, reason: part);
      }
    });

    testWidgets('a protected record is not offered to be written over', (tester) async {
      final page = await open(
        tester,
        'ownership',
        facts: [
          holding(mask, mask, {'masked': true}),
        ],
        then: ['Name withheld'],
      );

      expect(page.says('Change'), isFalse);
      expect(page.says('Set aside'), isFalse);
      expect(page.says('Add'), isTrue, reason: 'another owner can still be written down');
    });

    testWidgets('a kind that has one state at a time is changed, and given no second', (
      tester,
    ) async {
      final address = kindOf(
        'registered_address',
        'Registered address',
        'identity',
        [
          fieldOf('address', 'Address', 'long_text', {'required': true}),
        ],
        {'one_state': true},
      );

      final none = await open(tester, 'identity', kinds: [address]);
      expect(none.says('Add'), isTrue);

      final held = await open(
        tester,
        'identity',
        kinds: [address],
        facts: [
          factOf('registered_address', {'address': 'Example Street 9'}),
        ],
      );
      expect(held.says('Add'), isFalse);
    });

    testWidgets('a registration for a tax is kept by whoever manages those, and no other is', (
      tester,
    ) async {
      final chamber = registrationOf({
        'id': 42,
        'kind': 'chamber_of_commerce',
        'kind_name': called('Chamber of commerce'),
        'is_tax': false,
      });
      Future<LegalScreen> as(List<String> permissions, String row) => open(
        tester,
        'registrations',
        registrations: [registrationOf(), chamber],
        permissions: permissions,
        then: [row],
      );
      const taxOnly = ['legal.view', 'tax.manage_registrations'];

      expect((await as(writer, 'Value added tax')).says('Change'), isFalse);
      expect((await as(writer, 'Chamber of commerce')).says('Change'), isTrue);
      expect((await as(taxOnly, 'Value added tax')).says('Mark as checked'), isTrue);
      expect((await as(taxOnly, 'Chamber of commerce')).says('Mark as checked'), isFalse);
    });

    testWidgets('a kind this reader may not keep is not offered for a new one', (tester) async {
      Future<LegalScreen> kinds(List<String> permissions) =>
          open(tester, 'registrations', permissions: permissions, then: ['Add', 'Registered for']);

      final file = await kinds(writer);
      expect(file.says('Chamber of commerce'), isTrue);
      expect(file.says('Value added tax'), isFalse);

      final both = await kinds(taxWriter);
      expect(both.says('Chamber of commerce'), isTrue);
      expect(both.says('Value added tax'), isTrue);
    });

    testWidgets('the tax number is asked of nobody who may not write it', (tester) async {
      final page = await open(tester, 'identity', then: ['Fill in what is missing']);

      expect(page.says('True since'), isTrue, reason: 'the form is open');
      expect(find.widgetWithText(TextField, 'Tax number'), findsNothing);
    });
  });

  group('A change that waits for somebody else', () {
    const waits = 'Nothing has changed yet. It takes effect once somebody else agrees to it.';

    testWidgets('is said to have changed nothing, and stands beside what it would change', (
      tester,
    ) async {
      var asked = false;
      final page = await open(
        tester,
        'registrations',
        permissions: taxWriter,
        more: {
          '$_at/registrations': (Asked _) => {
            'data': [registrationOf()],
            'meta': {
              'waiting': [
                if (asked) waitingOf({'is_mine': true, 'needs_somebody_else': true}),
              ],
            },
          },
          'PATCH $_at/registrations/41': (Asked _) {
            asked = true;

            return (
              202,
              {
                'data': waitingOf({'is_mine': true, 'needs_somebody_else': true}),
                'meta': {'waits': said(waits, 'لم يتغيّر شيء بعد.')},
              },
            );
          },
        },
        then: ['Value added tax', 'Change'],
      );
      expect(page.says('Waiting for approval'), isFalse);

      await page.day('Changed on', '01/01/2027');
      await page.enter('Number', 'EXAMPLE-VAT-2');
      await page.tap('Save');

      expect(page.says(waits), isTrue);
      expect(page.says('EXAMPLE-VAT-2'), isFalse, reason: 'it is not on record');
      page.inOrder([
        'EXAMPLE-VAT-1',
        'Waiting for approval',
        'Change a registration with a tax authority',
        'You asked, ',
        'Takes effect on',
        'This one needs a second person.',
        'Open',
      ]);
    });

    testWidgets('is read and decided from there by whoever the decision is of', (tester) async {
      final page = await open(
        tester,
        'registrations',
        registrations: [registrationOf()],
        permissions: taxWriter,
        waiting: [
          waitingOf({'may_decide': true, 'request_note': 'Moved to another office'}),
        ],
        more: {
          '/legal/approvals/61': {
            'data': {
              ...waitingOf(),
              'events': const <Json>[],
              'payload': const <String, dynamic>{},
            },
          },
        },
      );

      page.inOrder(['Asked by First Clerk, ', 'Moved to another office', 'Read and decide']);
      expect(page.says('Deciding this needs an authority you do not hold.'), isFalse);

      await page.tap('Read and decide');
      expect(page.asked.last.path, '/legal/approvals/61');
    });

    testWidgets('says why a reader cannot decide it, in Arabic as well', (tester) async {
      final page = await open(
        tester,
        'registrations',
        registrations: [registrationOf()],
        locale: 'ar',
        waiting: [waitingOf()],
      );

      page.inOrder([
        'بانتظار الموافقة',
        'تغيير تسجيل لدى جهة ضريبية',
        'يسري اعتباراً من',
        'يتطلب البتّ في هذا صلاحية لا تملكها.',
        'افتح',
      ]);
      expect(page.driftingFigures(), isEmpty);
    });
  });

  group('The companies it is in Odoo', () {
    const identity = 'identity';

    testWidgets('one that nobody has a record of is named, and is confirmed in a step of its own', (
      tester,
    ) async {
      final page = await open(
        tester,
        identity,
        more: {
          '/legal/onboarding': {
            'data': {
              'unfinished': const <Json>[],
              'companies': [
                {'id': 14, 'name': 'Second Trading', 'legal_name': null, 'country_code': 'KW'},
              ],
            },
            'meta': {'ways': const <Json>[]},
          },
          'POST $_at/companies': (201, {'data': <String, dynamic>{}}),
        },
        then: ['Add an Odoo company', 'Company in Odoo', 'Second Trading', 'Add an Odoo company'],
      );

      expect(page.sent('$_at/companies'), {'company_id': 14});
    });

    testWidgets('with none left to name, the form says so', (tester) async {
      final page = await open(
        tester,
        identity,
        more: {
          '/legal/onboarding': {
            'data': {'unfinished': const <Json>[], 'companies': const <Json>[]},
            'meta': {'ways': const <Json>[]},
          },
        },
        then: ['Add an Odoo company'],
      );

      expect(
        page.says('Every Odoo company you may see already belongs to a legal entity.'),
        isTrue,
      );
    });

    testWidgets('a planned company is in no Odoo company, so none can be named', (tester) async {
      final page = await open(
        tester,
        identity,
        company: {'kind': 'planned', 'company_links': const <Json>[]},
      );

      expect(page.says('Add an Odoo company'), isFalse);
    });

    testWidgets('taking one away asks why', (tester) async {
      final page = await open(
        tester,
        identity,
        more: {
          'DELETE $_at/companies/5': {'data': <String, dynamic>{}},
        },
        then: ['First Trading', 'Separate', 'Separate'],
      );
      expect(page.asked.where((one) => one.method == 'DELETE'), isEmpty);
      expect(page.says('Its figures stop being read here. Nothing changes in Odoo.'), isTrue);

      await page.enter('Why', 'It is another company of the group');
      await page.tap('Separate');
      expect(page.sent('$_at/companies/5'), {'reason': 'It is another company of the group'});
    });
  });

  group('A change to a fact', () {
    const facts = 'POST $_at/facts';
    const taken = {'data': <String, dynamic>{}};

    testWidgets('keeps the earlier record, says since when, and drops nothing on record', (
      tester,
    ) async {
      final page = await open(
        tester,
        'ownership',
        facts: [
          factOf(
            'shareholder',
            {
              'name': 'Owner One',
              'percentage': '60.000000',
              'is_entity': true,
              // A company this reader cannot reach, and the version of a rule: neither can be typed.
              'holder_entity_id': 99,
              'rule_version_id': 7,
            },
            {
              'names': {
                'holder_entity_id': {'withheld': true},
              },
            },
          ),
        ],
        others: [
          {...companyOf(), ...called('Second Company')},
        ],
        more: {facts: taken},
        then: ['Owner One', 'Change'],
      );

      expect(page.says('Withheld'), isTrue, reason: 'the owner out of reach keeps its place');
      await page.enter('Percentage (%)', '55');
      await page.day('Changed on', '05/01/2026');
      await page.enter('Source', 'Register of members');
      await page.tap('Save');

      expect(page.sent('$_at/facts'), {
        'fact_key': 'shareholder',
        'value': {
          'name': 'Owner One',
          'percentage': '55',
          'is_entity': true,
          'holder_entity_id': 99,
          'rule_version_id': 7,
        },
        'effective_from': '2026-05-01',
        'source_note': 'Register of members',
        'supersedes': 90,
      });
      expect(page.says('Save'), isFalse, reason: 'the form is done with');
    });

    testWidgets('that mends a mistake says it never held, since when the other did, and why', (
      tester,
    ) async {
      final page = await open(
        tester,
        'ownership',
        facts: [owner],
        more: {facts: taken},
        then: ['Owner One', 'Change', 'It changed', 'It was written down wrong'],
      );

      await page.enter('Percentage (%)', '65');
      await page.tap('Save');
      expect(page.says('Still needed: What was wrong.'), isTrue);
      expect(page.asked.where((one) => one.method == 'POST'), isEmpty);

      await page.enter('What was wrong', 'Misread the register');
      await page.tap('Save');

      final body = page.sent('$_at/facts')! as Json;
      expect(body['correction'], isTrue);
      expect(body['reason'], 'Misread the register');
      expect(body['effective_from'], '2024-01-01', reason: 'the day it was already true from');
      expect(body['value'], {'name': 'Owner One', 'percentage': '65'});
      expect(body, isNot(contains('how')));
    });

    testWidgets('does not mistake a day the record holds for the day it changed', (tester) async {
      Future<Json> sent(List<String> then, Future<void> Function(LegalScreen) more) async {
        final page = await open(
          tester,
          'activities',
          kinds: [market],
          facts: [
            factOf('market', {'country': 'KW', 'since': '2019-05-01'}),
          ],
          more: {facts: taken},
          then: ['Kuwait', 'Change', ...then],
        );
        await more(page);
        await page.tap('Save');

        return page.sent('$_at/facts')! as Json;
      }

      final changed = await sent([], (page) => page.day('Changed on', '05/01/2026'));
      expect(changed['value'], {'country': 'KW', 'since': '2019-05-01'});
      expect(changed['effective_from'], '2026-05-01');

      final mended = await sent([
        'It changed',
        'It was written down wrong',
      ], (page) => page.enter('What was wrong', 'It began earlier'));
      expect(mended['value'], {'country': 'KW', 'since': '2019-05-01'});
      expect(mended['effective_from'], '2024-01-01', reason: 'the day it was already true from');
    });

    testWidgets('that takes a value away tells the server so', (tester) async {
      final page = await open(
        tester,
        'licences',
        facts: [
          factOf('licence', {'label': 'Trade licence', 'number': 'EXAMPLE-LIC-1'}),
        ],
        more: {facts: taken},
        then: ['Trade licence', 'Change'],
      );

      await page.enter('Number', '');
      await page.day('Changed on', '05/01/2026');
      await page.tap('Save');

      expect((page.sent('$_at/facts')! as Json)['value'], {'label': 'Trade licence'});
    });

    testWidgets('that is refused says why beside the field, and keeps what was typed', (
      tester,
    ) async {
      final page = await open(
        tester,
        'ownership',
        facts: [owner],
        more: {
          facts: refusal(
            'over_one_hundred:percentage',
            'The holdings of this class would come to more than the whole.',
          ),
        },
        then: ['Owner One', 'Change'],
      );

      await page.enter('Percentage (%)', '90');
      await page.day('Changed on', '05/01/2026');
      await page.tap('Save');

      page.inOrder(['The holdings of this class would come to more than the whole.', 'Save']);
      expect(page.says('Look again at: Percentage (%).'), isTrue);
      expect(find.text('90'), findsOneWidget);
      expect(page.says('This was not taken.'), isFalse, reason: 'the reason says it better');
    });

    testWidgets('that is refused for a reason of no field still says it', (tester) async {
      final page = await open(
        tester,
        'ownership',
        facts: [owner],
        more: {facts: refusal('already_replaced', 'Somebody has changed this record since.')},
        then: ['Owner One', 'Change'],
      );

      await page.day('Changed on', '05/01/2026');
      await page.tap('Save');

      expect(page.says('Somebody has changed this record since.'), isTrue);
      expect(page.says('Save'), isTrue);
    });

    testWidgets('is on the page, and on the one behind it, once it is written', (tester) async {
      final page = await open(
        tester,
        'ownership',
        facts: [owner],
        more: {'POST $_at/facts/90/verify': taken},
        then: ['Owner One'],
      );
      int reads(String path) =>
          page.asked.where((one) => one.method == 'GET' && one.path == path).length;
      final (twin, facts) = (reads('$_at/twin'), reads('$_at/facts'));

      await page.tap('Mark as checked');
      await page.tap('Mark as checked');

      expect(page.sent('$_at/facts/90/verify'), isNull, reason: 'who checked it is who is asking');
      expect(reads('$_at/facts'), facts + 1);
      expect(reads('$_at/twin'), twin + 2, reason: 'this page and the overview behind it');
    });
  });

  group('A fact that no longer stands', () {
    testWidgets('ends on its last day, which has to be said', (tester) async {
      final page = await open(
        tester,
        'ownership',
        facts: [owner],
        more: {
          'POST $_at/facts/90/end': {'data': <String, dynamic>{}},
        },
        then: ['Owner One', 'End this', 'End it'],
      );
      expect(page.says('Still needed: Last day it held.'), isTrue);

      await page.day('Last day it held', '06/30/2026');
      await page.tap('End it');

      expect(page.sent('$_at/facts/90/end'), {'effective_to': '2026-06-30'});
    });

    testWidgets('is set aside only with a reason, because it was never true', (tester) async {
      final page = await open(
        tester,
        'ownership',
        facts: [owner],
        more: {
          'POST $_at/facts/90/withdraw': {'data': <String, dynamic>{}},
        },
        then: ['Owner One', 'Set aside', 'Set aside'],
      );
      expect(page.asked.where((one) => one.method == 'POST'), isEmpty);

      await page.enter('Why', 'Entered on the wrong company');
      await page.tap('Set aside');

      expect(page.sent('$_at/facts/90/withdraw'), {'reason': 'Entered on the wrong company'});
    });
  });

  group('A new record', () {
    testWidgets('says what it is, since when, and names its document from the archive', (
      tester,
    ) async {
      final page = await open(
        tester,
        'licences',
        more: {
          'POST $_at/facts': {'data': <String, dynamic>{}},
          '$_at/documents': (Asked asked) => {
            'data': [
              if ((asked.query['q'] ?? 'trade').startsWith('trade'))
                {
                  'id': 12,
                  'title': 'Trade licence 2026',
                  'title_ar': null,
                  'masked': false,
                  'issued_on': '2026-01-05',
                },
            ],
          },
        },
        then: ['Add', 'Add'],
      );
      expect(page.says('Still needed: Name and True since.'), isTrue);
      expect(page.times('This is needed first.'), 2);

      await page.enter('Name', 'Trade licence');
      await page.day('True since', '01/05/2026');
      await page.tap('Document');
      await page.enter('Search', 'trade');
      await tester.pump(const Duration(seconds: 1));
      await page.settle();
      expect(page.asked.last.query, {'q': 'trade'});
      await page.tap('Trade licence 2026');
      await page.tap('Add');

      expect(page.sent('$_at/facts'), {
        'fact_key': 'licence',
        'value': {'label': 'Trade licence'},
        'effective_from': '2026-01-05',
        'evidence_document_id': 12,
      });
    });

    testWidgets('asks which company an owner is only where it is said to be one', (tester) async {
      final page = await open(
        tester,
        'ownership',
        others: [
          {...companyOf(), ...called('Second Company', 'الشركة الثانية')},
        ],
        more: {
          'POST $_at/facts': {'data': <String, dynamic>{}},
        },
        then: ['Add'],
      );
      expect(page.says('Company on this platform'), isFalse);
      expect(page.says('Rule'), isFalse, reason: 'nobody can type the version of a rule');

      await page.tap('It is a company');
      await page.tap('Yes');
      await page.tap('Company on this platform');
      expect(page.says('First Trading Company W.L.L.'), isTrue);
      await page.tap('Second Company');
      await page.enter('Name', 'Second Company');
      await page.enter('Percentage (%)', '40');
      await page.day('True since', '01/01/2026');
      await page.tap('Add');

      expect((page.sent('$_at/facts')! as Json)['value'], {
        'name': 'Second Company',
        'percentage': '40',
        'is_entity': true,
        'holder_entity_id': 2,
      });
    });
  });

  group('Places and registrations', () {
    testWidgets('a place keeps what the change does not touch', (tester) async {
      final page = await open(
        tester,
        'presence',
        places: [
          placeOf({'warehouse_id': 4, 'warehouse': 'Example store', 'licence_number': 'EX-7'}),
        ],
        more: {
          'PATCH $_at/establishments/31': {'data': <String, dynamic>{}},
        },
        then: ['Head office', 'Change'],
      );

      await page.enter('Address', 'Example Street 2');
      await page.day('Changed on', '05/01/2026');
      await page.tap('Save');

      expect(page.sent('$_at/establishments/31'), {
        'effective_on': '2026-05-01',
        'kind': 'office',
        'jurisdiction_id': 2,
        'name': 'Head office',
        'name_ar': 'المركز الرئيسي',
        'address': 'Example Street 2',
        'licence_number': 'EX-7',
        'warehouse_id': 4,
      });
    });

    testWidgets('a place is closed on a day and stays on record', (tester) async {
      final page = await open(
        tester,
        'presence',
        places: [placeOf()],
        more: {
          'POST $_at/establishments/31/close': {'data': <String, dynamic>{}},
        },
        then: ['Head office', 'Close this place'],
      );

      await page.day('Closed on', '06/30/2026');
      await page.tap('Close this place');

      expect(page.sent('$_at/establishments/31/close'), {'closed_on': '2026-06-30'});
    });

    testWidgets('a registration that ended has to say which day', (tester) async {
      final page = await open(
        tester,
        'registrations',
        registrations: [
          registrationOf({
            'filing_period_days': 90,
            'authority_id': 8,
            'authority': called('Example Tax Authority'),
          }),
        ],
        more: {
          'PATCH $_at/registrations/41': {'data': <String, dynamic>{}},
        },
        permissions: taxWriter,
        then: ['Value added tax', 'Change'],
      );
      expect(page.says('In force until'), isFalse);

      await page.tap('Active');
      await page.tap('Deregistered');
      await page.day('Changed on', '07/01/2026');
      await page.tap('Save');
      expect(page.says('Still needed: In force until.'), isTrue);

      await page.day('In force until', '06/30/2026');
      await page.tap('Save');

      final body = page.sent('$_at/registrations/41')! as Json;
      expect(body['status'], 'deregistered');
      expect(body['effective_to'], '2026-06-30');
      expect(
        [body['authority_id'], body['jurisdiction_id'], body['number'], body['filing_period_days']],
        [8, 2, 'EXAMPLE-VAT-1', '90'],
      );
      expect(body, isNot(contains('kind')), reason: 'what it is for would be another registration');
    });

    testWidgets('a registration for a tax is kept only by whoever may keep those', (tester) async {
      const why = {
        'en': 'It needs the permission “See tax registrations”.',
        'ar': 'يحتاج إلى صلاحية «الاطلاع على التسجيلات الضريبية».',
      };
      final page = await open(
        tester,
        'registrations',
        registrations: [
          {
            'id': 41,
            'is_tax': true,
            'kind_name': called('Tax registration', 'تسجيل ضريبي'),
            'masked': true,
            'withheld_because': why,
          },
          registrationOf({
            'id': 42,
            'kind': 'trade_licence',
            'kind_name': called('Commercial licence', 'رخصة تجارية'),
            'is_tax': false,
          }),
        ],
        permissions: const ['legal.view', 'legal.manage_entities'],
      );
      expect(page.says(why['en']!), isTrue);
      expect(page.says('Nobody has said how often'), isFalse, reason: 'withheld is not unknown');

      await page.tap('Tax registration');
      expect(page.says('Change'), isFalse, reason: 'which one it is cannot be seen');

      await page.tap('Commercial licence');
      expect(page.says('Change'), isTrue);

      await page.tap('Add');
      await page.tap('Registered for');
      expect(page.says('Value added tax'), isFalse, reason: 'a kind this reader does not keep');
    });

    testWidgets('a change that waits is not called done, and is decided where it was asked', (
      tester,
    ) async {
      const waits = {'text': 'Nothing has changed yet.', 'text_ar': 'لم يتغيّر شيء بعد.'};
      final page = await open(
        tester,
        'registrations',
        more: {
          '$_at/registrations': registrationsFor(
            writer,
            [registrationOf()],
            {
              'waiting': [
                {
                  'id': 7,
                  'operation': 'legal.tax_registration.change',
                  'operation_label': {'en': 'Change a tax registration', 'ar': 'تغيير تسجيل ضريبي'},
                  'status': 'pending',
                  'payload_digest': 'a' * 64,
                  'summary': [
                    {
                      'label': {'en': 'Number', 'ar': 'الرقم'},
                      'kind': 'typed',
                      'text': {'en': 'EXAMPLE-VAT-2', 'ar': 'EXAMPLE-VAT-2'},
                    },
                  ],
                  'requested_by': 'Test clerk',
                  'requested_at': '2026-05-01T08:00:00Z',
                  'request_note': null,
                  'is_mine': true,
                  'may_decide': false,
                  'needs_somebody_else': true,
                },
              ],
            },
          ),
          'PATCH $_at/registrations/41': (
            202,
            {
              'data': <String, dynamic>{},
              'meta': {'waits': waits},
            },
          ),
        },
      );
      page.inOrder(['Waiting for approval', 'Change a tax registration', 'EXAMPLE-VAT-2']);
      expect(page.says('Read and decide'), isFalse, reason: 'whoever asked does not decide');

      await page.tap('Value added tax');
      await page.tap('Change');
      await page.day('Changed on', '07/01/2026');
      await page.tap('Save');
      expect(page.says(waits['text']!), isTrue);
    });

    testWidgets('an authority is one of those of the place chosen', (tester) async {
      final page = await open(
        tester,
        'registrations',
        more: {
          '/legal/jurisdictions': {
            'data': [
              {'id': 2, 'code': 'KW', 'parent': null, ...called('Kuwait')},
              {'id': 3, 'code': 'AE', 'parent': null, ...called('United Arab Emirates')},
            ],
          },
          '/legal/jurisdictions/2': {
            'data': {
              'authorities': [
                {'id': 8, ...called('Example Tax Authority')},
              ],
            },
          },
        },
        then: ['Add'],
      );
      expect(page.says('Authority'), isFalse);

      await page.tap('Place');
      await page.tap('Kuwait');
      await page.tap('Authority');
      await page.tap('Example Tax Authority');
      expect(page.says('Example Tax Authority'), isTrue);

      await page.tap('Kuwait');
      await page.tap('United Arab Emirates');
      expect(page.says('Example Tax Authority'), isFalse, reason: 'it has no say in that place');
    });
  });

  group('Who the company is', () {
    const patch = 'PATCH $_at';

    testWidgets('filling in a blank sends the blank and nothing that is on record', (tester) async {
      final page = await open(
        tester,
        'identity',
        more: {
          patch: {'data': <String, dynamic>{}},
        },
        permissions: taxWriter,
        then: ['Fill in what is missing'],
      );
      expect(find.widgetWithText(TextField, 'Registration number'), findsNothing);

      await page.enter('Tax number', 'EXAMPLE-TAX-1');
      await page.day('True since', '01/01/2026');
      await page.tap('Save');

      expect(page.sent(_at), {
        'tax_identification_number': 'EXAMPLE-TAX-1',
        'effective_on': '2026-01-01',
      });
    });

    testWidgets('one entered in the wrong country is put right, and its old place goes with it', (
      tester,
    ) async {
      Json place(int id, String code, String name) => {
        'id': id,
        'code': code,
        'country_code': code.substring(0, 2),
        'parent': null,
        ...called(name),
      };
      final kuwait = place(1, 'KW', 'Kuwait');
      final page = await open(
        tester,
        'identity',
        company: {'country_code': 'KW', 'jurisdiction': kuwait, 'formation_date': '2019-05-01'},
        more: {
          '/legal/jurisdictions': {
            'data': [kuwait, place(2, 'AE', 'United Arab Emirates'), place(3, 'AE-DU', 'Dubai')],
          },
          patch: {'data': <String, dynamic>{}},
        },
        then: ['Change'],
      );

      Future<void> move() async {
        await page.tap('What happened');
        await page.tap('It was written down wrong');
        await page.enter('What was wrong', 'Another company of the group');
        await page.tap('Country');
        await page.enter('Search', 'Emirates');
        await page.tap('United Arab Emirates');
      }

      await move();
      await page.tap('Save');
      expect(page.sent(_at), containsPair('country_code', 'AE'));
      expect(page.sent(_at), containsPair('jurisdiction_id', null));

      await page.tap('Change');
      await move();
      final behind = page.times('Kuwait');
      await page.tap('Emirate, free zone or registry');
      expect(page.times('Kuwait'), behind, reason: 'it is offered though it is in another country');
      await page.tap('Dubai');
      await page.tap('Save');
      expect(page.sent(_at), containsPair('jurisdiction_id', 3));
    });

    testWidgets('an Odoo company is confirmed by somebody who read what that means', (
      tester,
    ) async {
      final page = await open(
        tester,
        'identity',
        company: {
          'company_links': [
            linkOf({'link_state': 'proposed', 'verified_at': null}),
          ],
        },
        more: {
          'POST $_at/companies/5/verify': {'data': <String, dynamic>{}},
        },
        then: ['First Trading', 'Confirm'],
      );
      expect(page.asked.where((one) => one.method == 'POST'), isEmpty);
      expect(page.lines.where((line) => line.contains('First Trading')).length, greaterThan(1));

      await page.tap('Confirm');
      expect(
        page.asked.where((one) => one.method == 'POST').single.path,
        '$_at/companies/5/verify',
      );
    });
  });

  group('What is typed', () {
    test('a comma that parts thousands is taken out, and a doubtful one is left to be refused', () {
      expect(figureTyped('1,250'), '1250');
      expect(figureTyped('12,500,000.750'), '12500000.750');
      expect(figureTyped('1,5'), '1,5');
      expect(figureTyped('1,25'), '1,25');
      expect(figureTyped(' 60.5 '), '60.5');
      expect(figureTyped('٦٠٫٥'), '60.5');
      expect(figureTyped('١٬٢٥٠'), '1250');
      expect(figureTyped('sixty'), 'sixty');
    });
  });

  group('In Arabic and with large text', () {
    testWidgets('a refusal is said in the reader\u2019s own language', (tester) async {
      final page = await open(
        tester,
        'ownership',
        facts: [owner],
        locale: 'ar',
        more: {
          'POST $_at/facts/90/withdraw': refusal(
            'too_short:reason',
            'Say what was wrong.',
            'اذكر ما الذي كان خطأ.',
          ),
        },
        then: ['Owner One', 'استبعاد'],
      );

      await page.enter('السبب', '؟');
      await page.tap('استبعاد');

      expect(page.says('اذكر ما الذي كان خطأ.'), isTrue);
      expect(page.says('راجِع: السبب.'), isTrue);
      expect(page.says('Say what was wrong.'), isFalse);
    });

    for (final (locale, change) in const [('ar', 'تعديل'), ('en', 'Change')]) {
      testWidgets('a long form fits at one and a half times the text size ($locale)', (
        tester,
      ) async {
        await open(
          tester,
          'registrations',
          registrations: [registrationOf()],
          permissions: taxWriter,
          locale: locale,
          textScale: 1.5,
          then: [if (locale == 'ar') 'ضريبة القيمة المضافة' else 'Value added tax', change],
        );

        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(Navigator)), isEmpty);
      });
    }
  });
}
