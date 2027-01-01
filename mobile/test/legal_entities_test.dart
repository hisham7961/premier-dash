/// One company at a glance, and each part of its record: what is said of what nobody recorded, of
/// what is withheld, and of what is only half known.
///
/// The changes a phone may make are in `legal_company_forms_test.dart`.
library;

import 'dart:convert';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart' show ExpansionTile;
import 'package:premier_dashboard/ui/kit/kit.dart' show AskedMarks, EntryRow, Signs;
import 'package:premier_dashboard/ui/kit/kit.dart' as kit show Asked;
import 'package:premier_dashboard/ui/screens/legal/companies_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_company.dart';
import 'legal_screen.dart';

void main() {
  group('How many companies there are', () {
    testWidgets('those that exist and those only planned are two figures, never one', (
      tester,
    ) async {
      final page = await openCompany(tester, recordOf(), meta: {'registered': 4, 'planned': 1});

      expect(page.says('4 registered companies'), isTrue);
      expect(page.says('1 planned company'), isTrue);
      expect(page.says('5 '), isFalse, reason: 'the two were added together');
    });

    testWidgets('of those only planned it is said that nothing is due and nobody counts them', (
      tester,
    ) async {
      final page = await openCompany(
        tester,
        recordOf(),
        others: [
          companyOf({
            'name': 'Dune Ventures',
            'name_ar': null,
            'kind': 'planned',
            'source': 'planned',
            'registration_number': null,
            'company_links': const <Json>[],
          }),
        ],
        meta: {'registered': 1, 'planned': 1},
        then: ['All companies'],
      );

      page.inOrder(['Not formed yet', 'Dune Ventures', 'To be formed in']);
      expect(page.says('Nothing is due from them and no other count includes them.'), isTrue);
    });

    testWidgets('what is kept from an adviser from outside is neither nought nor missing', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.entities,
        engagements: [
          engagement({
            'areas': ['corporate'],
          }),
        ],
        page: (auth, filters) => CompaniesScreen(auth: auth, filters: filters),
        answers: {
          '/legal/entities': {
            'data': [
              for (final id in const [1, 2])
                companyOf({
                  'id': id,
                  'kind': 'registered',
                  'name': 'Company $id',
                  'registration_number': null,
                  'fact_count': null,
                }),
            ],
            'meta': const <String, dynamic>{},
          },
        },
      );

      expect(page.lines, containsAll(['Company 1', 'Company 2']));
      expect(page.says('Facts on record of each company'), isFalse);
      expect(page.says('Not recorded'), isFalse);
      expect(page.lines, isNot(contains('0')));
    });

    testWidgets('a company is searched for, and a name nobody has is said and taken back', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.entities,
        page: (auth, filters) => CompaniesScreen(auth: auth, filters: filters),
        answers: {
          '/legal/entities': (Asked request) => {
            'data': [
              if ((request.query['search'] ?? '').isEmpty)
                companyOf({'id': 1, 'kind': 'registered', 'name': 'Company 1', 'fact_count': 3}),
            ],
            'meta': const <String, dynamic>{},
          },
        },
      );
      expect(page.says('Company 1'), isTrue);

      await page.tap('Search');
      await page.enter('Name or registration number', 'zzzz');
      await page.tap('Search');
      expect(page.says('Company 1'), isFalse);
      expect(page.says('Nothing here matches.'), isTrue);

      await tester.tap(find.byIcon(Signs.close).last);
      await page.settle();
      expect(page.says('Company 1'), isTrue);
    });

    testWidgets('more than one Odoo system is said, and one is not', (tester) async {
      Json scope(List<int> systems) => {
        'scope': {'connection_ids': systems},
      };

      final two = await openCompany(tester, recordOf(), meta: scope([3, 4]));
      expect(two.says('read from 2 Odoo systems. No figure adds one to another.'), isTrue);

      final one = await openCompany(tester, recordOf(), meta: scope([3]));
      expect(one.says('Odoo systems'), isFalse);
    });
  });

  group('Where its figures come from', () {
    const adding = 'No figure adds one to another';
    final identity = [sectionOf('identity', 'Who the company is', 'unknown')];

    testWidgets('a company that is not on Odoo has no figures to miss', (tester) async {
      final page = await openCompany(
        tester,
        recordOf(sections: identity, company: {'source': 'standalone', 'company_links': <Json>[]}),
        company: {'source': 'standalone', 'company_links': <Json>[]},
      );

      expect(page.says('not on Odoo'), isTrue);
      expect(page.says('No confirmed Odoo company holds its books'), isTrue);

      await page.tap('Who the company is');
      expect(page.says('No Odoo company holds its books.'), isTrue);
    });

    testWidgets('a company nobody confirmed is not a source yet, and raises no rule about adding', (
      tester,
    ) async {
      final links = [
        linkOf(),
        linkOf({'id': 6, 'odoo_connection_id': 4, 'link_state': 'proposed', 'verified_at': null}),
      ];
      final page = await openCompany(
        tester,
        recordOf(
          sections: identity,
          company: {'company_links': links},
          twin: {
            'position': {
              ...twinOf()['position'] as Json,
              'companies_counted': 1,
              'companies_to_confirm': 1,
            },
          },
        ),
        company: {'company_links': links, 'source': 'link_proposed'},
      );

      expect(page.says('Odoo company to confirm'), isTrue);
      expect(page.says('waiting to be confirmed, so its figures are not here'), isTrue);
      expect(page.says(adding), isFalse);

      await page.tap('Who the company is');
      page.inOrder(['Companies in Odoo', 'First Trading', 'To be confirmed']);
    });

    testWidgets('an Odoo company the reader was never given is on the list without its name', (
      tester,
    ) async {
      final links = [
        linkOf(),
        linkOf({'id': 6, 'company_id': 12, 'company_name': null, 'connection_name': null}),
      ];
      final page = await openCompany(
        tester,
        recordOf(sections: identity, company: {'company_links': links}),
        company: {'company_links': links},
        then: ['Who the company is'],
      );

      expect(page.says('First Trading'), isTrue);
      expect(page.says('A company outside your access'), isTrue);
      expect(page.says('null'), isFalse);
    });

    testWidgets('two confirmed ones on two systems carry the rule about never adding', (
      tester,
    ) async {
      final page = await openCompany(
        tester,
        recordOf(),
        company: {
          'source': 'multi_source',
          'company_links': [
            linkOf(),
            linkOf({'id': 6, 'odoo_connection_id': 4}),
          ],
        },
      );

      expect(page.says('In several Odoo companies'), isTrue);
      expect(page.says(adding), isTrue);
    });

    testWidgets('a figure that cannot be given says why, and none is drawn as nought', (
      tester,
    ) async {
      const why = 'No exchange rate is recorded for part of this period.';
      final page = await openCompany(
        tester,
        recordOf(
          twin: {
            'position': {
              'figures': [
                {
                  'key': 'turnover',
                  'window': 'fiscal_year',
                  ...called('Turnover', 'المبيعات'),
                  'currency': 'KWD',
                  'metric': unavailable('missing_exchange_rate', why),
                  'from': '2026-01-01',
                  'to': '2026-12-22',
                },
              ],
              'tax': null,
              'companies_counted': 1,
              'companies_to_confirm': 0,
              'own_books': {'state': 'no_year', 'currencies': <Json>[]},
            },
          },
        ),
      );

      expect(page.says('Turnover'), isTrue);
      expect(page.says('Not available'), isTrue);
      expect(page.says(why), isTrue);
      expect(page.says('0.000'), isFalse);
      expect(page.says('Nobody has recorded when its year begins'), isTrue);
    });
  });

  group('Whether its record is complete', () {
    final lacking = recordOf(
      twin: {
        'record': {'not_recorded': 2, 'to_check': 1},
      },
      sections: [
        sectionOf('tax', 'Tax standing', 'unknown', {
          'not_recorded': 2,
          'findings': [
            findingOf('Tax classification', 'Nobody has recorded this.'),
            findingOf('Tax residency', 'Nobody has recorded this.'),
          ],
        }),
        sectionOf('people', 'Who runs it', 'warning', {
          'to_check': 1,
          'findings': [
            findingOf('Directors', 'Recorded with no document behind it.', {'state': 'warning'}),
          ],
        }),
        sectionOf('identity', 'Who the company is', 'healthy', {'on_record': 4}),
        sectionOf('presence', 'Where it operates', 'unknown'),
      ],
    );

    testWidgets('what is missing is named and counted, and no share of a list is given', (
      tester,
    ) async {
      final page = await openCompany(tester, lacking);

      page.inOrder(['2 things are missing', 'Tax classification and tax residency']);
      expect(page.says('One more is on record and nobody has checked it.'), isTrue);
      expect(page.lines.where((line) => line.contains('%')), isEmpty);
      page.inOrder(['Where it operates', 'Nothing is recorded here']);
    });

    testWidgets('what is not known is never drawn as what is in order', (tester) async {
      final page = await openCompany(tester, lacking);
      // Told apart by the shape of a mark for each thing asked for, beside the counts in words.
      List<kit.Asked> marksOf(String part) => tester
          .widget<AskedMarks>(
            find.descendant(
              of: find.ancestor(of: find.text(part), matching: find.byType(EntryRow)).first,
              matching: find.byType(AskedMarks),
            ),
          )
          .states;

      expect(marksOf('Tax standing'), [kit.Asked.missing, kit.Asked.missing]);
      expect(marksOf('Who runs it'), [kit.Asked.unchecked]);
      expect(marksOf('Who the company is'), everyElement(kit.Asked.held));
      page.inOrder(['Tax standing', '2 not recorded', 'Who runs it', '1 to check', '4 in order']);
    });

    testWidgets('what is withheld from this reader is not said to be missing', (tester) async {
      final page = await openCompany(
        tester,
        recordOf(
          twin: {
            'record': {'withheld': 1},
          },
          sections: [
            sectionOf('ownership', 'Who owns it', 'unknown', {
              'withheld': 1,
              'findings': [
                findingOf('Shareholders', 'Your account does not show who owns the company.', {
                  'because': 'not_yours_to_see',
                }),
              ],
            }),
          ],
        ),
      );

      expect(page.says('Nothing is missing from what you may see'), isTrue);
      expect(page.says('One more is on record and withheld from you.'), isTrue);
      expect(page.says('1 withheld from you'), isTrue);
      expect(page.says('not recorded'), isFalse);
    });

    testWidgets('the seven kinds of record stay seven, each named where there is none', (
      tester,
    ) async {
      final page = await openCompany(
        tester,
        recordOf(
          twin: {
            'records': {
              'legal_entity': [
                {'id': 1, ...called('First Trading Company W.L.L.')},
              ],
              'warehouse': [
                {'id': 4, 'name': 'Example store', 'stands_for': null},
              ],
              'establishment': [
                {'id': 31, ...called('Head office'), 'use': 'office'},
              ],
            },
          },
        ),
      );

      await page.tap('The company and what belongs to it');
      // Those with a record stand before those with none, and no kind is left out.
      page.inOrder([
        'Legal entity',
        'Other places of work',
        'Head office  ·  Office',
        'Warehouses in Odoo',
        'Example store  ·  Linked to no place on record',
        'Company in Odoo',
        'None recorded',
        'Branches',
        'None recorded',
        'Tax registrations',
        'None recorded',
        'Plans and scenarios',
        'None recorded',
      ]);
    });

    testWidgets('no duty on record is not said to be no duty at all', (tester) async {
      final none = await openCompany(tester, recordOf());
      expect(none.says('No duty is on record. That does not mean there is none.'), isTrue);

      final some = await openCompany(
        tester,
        recordOf(
          twin: {
            'obligations': {
              'on_record': 3,
              'counts': {'pending': 2, 'unknown': 1},
              'next_due_on': '2027-01-30',
              'places_without_rules': [called('Dubai', 'دبي')],
              'unanswered': 2,
            },
          },
        ),
      );
      some.inOrder(['Still to do', '2', 'Not known', '1', 'Next one due', '30 Jan 2027']);
      some.inOrder(['No approved rules for', 'Dubai', '2 rules could not be answered']);
    });
  });

  group('Who the company is', () {
    Future<LegalScreen> identity(WidgetTester tester, Json company, {String locale = 'en'}) =>
        openCompany(
          tester,
          recordOf(
            company: company,
            sections: [sectionOf('identity', 'Who the company is', 'unknown')],
          ),
          locale: locale,
          then: ['Who the company is'],
        );

    testWidgets('what nobody recorded keeps its line and says so', (tester) async {
      final page = await identity(tester, {});

      page.inOrder(['Registration number', 'EXAMPLE-1', 'Tax number', 'Not recorded']);
    });

    testWidgets('where it is taxed is never presumed from where it is registered', (tester) async {
      final page = await identity(tester, {});
      page.inOrder(['Registered in', 'Kuwait', 'Tax resident in', 'Not recorded']);
      expect(page.times('Kuwait'), 1);

      final said = await identity(tester, {'tax_residency_country': 'AE'});
      page.inOrder(['Tax resident in', 'United Arab Emirates']);
      expect(said.says('Not recorded'), isTrue, reason: 'the tax number is still missing');
    });
  });

  group('Who owns it', () {
    Future<LegalScreen> ownership(
      WidgetTester tester, {
      Json register = const {},
      List<Json> facts = const [],
      List<Json>? kinds,
      List<String> open = const [],
    }) => openCompany(
      tester,
      recordOf(
        kinds: kinds ?? [shareholder],
        facts: facts,
        sections: [
          sectionOf('ownership', 'Who owns it', 'unknown', {'register': ownershipOf(register)}),
        ],
      ),
      then: ['Who owns it', ...open],
    );

    Json register(String state, String total, String unknown, List<Json> holders) => {
      'state': state,
      'classes': [classOf(state, total, unknown, holders)],
    };

    testWidgets('a register that adds up says so, and a holding carries its per-cent sign', (
      tester,
    ) async {
      final holders = [holding('Owner One', '60.000000'), holding('Owner Two', '40.000000')];
      final page = await ownership(
        tester,
        register: register('complete', '100.000000', '0.000000', holders),
        facts: holders,
      );

      expect(page.says('The holdings recorded make up the whole company.'), isTrue);
      page.inOrder(['Owner One', '60%', 'Owner Two', '40%']);
      expect(page.lines, isNot(contains('60')));
    });

    testWidgets('one that is short says how much is not known, and puts nobody in its place', (
      tester,
    ) async {
      final holders = [holding('Owner One', '60.5')];
      final page = await ownership(
        tester,
        register: register('incomplete', '60.5', '39.5', holders),
        facts: holders,
      );

      expect(
        page.says('60.5% of the company is recorded. Who holds the other 39.5% is not known.'),
        isTrue,
      );
    });

    testWidgets('one that comes to more than the whole is said to be wrong', (tester) async {
      final holders = [holding('Owner One', '60'), holding('Owner Two', '45')];
      final page = await ownership(
        tester,
        register: register('over_one_hundred', '105', '0', holders),
      );

      expect(page.says('come to 105%, more than the whole company. One of them is wrong.'), isTrue);
    });

    testWidgets('one nobody entered is unknown, and not nought', (tester) async {
      final page = await ownership(tester);

      expect(page.says('Nobody has recorded who owns this company.'), isTrue);
      expect(page.says('0%'), isFalse);
      expect(page.says('withheld'), isFalse);
    });

    testWidgets('one that is withheld gives up no total, and is not a company without owners', (
      tester,
    ) async {
      final page = await ownership(
        tester,
        // Even a total sent by mistake is not shown: with one holder it is that holder's share.
        register: {...register('withheld', '60', '40', []), 'withheld': true},
        facts: [
          holding(mask, mask, {'masked': true, 'source_note_masked': true}),
        ],
        open: ['Name withheld'],
      );

      expect(page.says('Who owns it is withheld.'), isTrue);
      expect(page.says('60'), isFalse);
      expect(page.says('Nobody has recorded who owns'), isFalse);
      page.inOrder(['Shareholders', 'Name withheld', 'Not checked', 'Since 1 Jan 2024']);
      page.inOrder(['Source', 'Note withheld']);
      expect(page.says(mask), isTrue, reason: 'the share keeps its line');
    });

    testWidgets('the day it became true and the day it was written down each have their own word', (
      tester,
    ) async {
      final page = await ownership(
        tester,
        facts: [holding('Owner One', '60')],
        open: ['Owner One'],
      );

      page.inOrder(['Held true', 'Since 1 Jan 2024', 'Written down', 'First Clerk, 30 Nov 2026']);
    });

    testWidgets('what no longer stands is folded away and keeps its days and its reason', (
      tester,
    ) async {
      final page = await ownership(
        tester,
        facts: [
          holding('Owner One', '60'),
          holding('Owner Zero', '100', {
            'id': 89,
            'state': 'ended',
            'effective_from': '2020-03-01',
            'effective_to': '2023-12-31',
            'closing_note': 'Sold to Owner One',
          }),
        ],
        open: ['1 earlier record', 'Owner Zero'],
      );

      page.inOrder(['Owner One', 'Owner Zero', 'Ended', '1 Mar 2020 to 31 Dec 2023']);
      expect(page.says('Sold to Owner One'), isTrue);
    });
  });

  group('Its places, registrations and licences', () {
    Future<LegalScreen> part(
      WidgetTester tester,
      String key, {
      List<Json> places = const [],
      List<Json> registrations = const [],
      List<Json> facts = const [],
      String? open,
    }) => openCompany(
      tester,
      recordOf(
        kinds: [licence],
        places: places,
        registrations: registrations,
        facts: facts,
        sections: [sectionOf(key, 'This part', 'unknown')],
      ),
      then: ['This part', ?open],
    );

    testWidgets('an activity the platform knows is read in the reader\u2019s language', (
      tester,
    ) async {
      const known = {
        'code': {'name': 'Import and export', 'name_ar': 'الاستيراد والتصدير', 'withheld': false},
      };
      final page = await openCompany(
        tester,
        recordOf(
          kinds: [activity],
          facts: [
            factOf(
              'actual_activity',
              {'label': 'Import and export', 'code': 'import_export'},
              {'names': known},
            ),
            factOf(
              'actual_activity',
              {'label': 'Example glassware', 'code': 'import_export'},
              {'id': 91, 'names': known},
            ),
          ],
          sections: [sectionOf('activities', 'This part', 'unknown')],
        ),
        then: ['This part'],
        locale: 'ar',
      );

      expect(page.says('الاستيراد والتصدير'), isTrue);
      // What somebody wrote in their own words stays as it was written.
      expect(page.says('Example glassware'), isTrue);
      expect(page.says('import_export'), isFalse);
      expect(page.says('Import and export'), isFalse);
    });

    testWidgets('a part with nothing in it says so', (tester) async {
      expect((await part(tester, 'presence')).says('No place is on record.'), isTrue);
      expect((await part(tester, 'registrations')).says('No registration is on record.'), isTrue);
      expect((await part(tester, 'licences')).says('None recorded'), isTrue);
    });

    testWidgets('how often a return is due is never guessed', (tester) async {
      final unknown = await part(
        tester,
        'registrations',
        registrations: [registrationOf()],
        open: 'Value added tax',
      );
      expect(unknown.says('Nobody has said how often'), isTrue);
      expect(
        unknown.lines.join(' '),
        isNot(matches(RegExp('annual|yearly', caseSensitive: false))),
      );

      final known = await part(
        tester,
        'registrations',
        registrations: [
          registrationOf({'filing_period_days': 90}),
        ],
        open: 'Value added tax',
      );
      expect(known.says('Every 90 days'), isTrue);
    });

    testWidgets('a kind this build has no word for keeps the server\u2019s own', (tester) async {
      final page = await part(
        tester,
        'registrations',
        registrations: [
          registrationOf({'kind': 'excise_duty_2031', 'kind_name': null}),
        ],
      );

      expect(page.says('excise_duty_2031'), isTrue);
    });

    testWidgets('one for a tax that is withheld is on the list, and says why no more is', (
      tester,
    ) async {
      final page = await part(
        tester,
        'registrations',
        registrations: [
          registrationWithheld(const {
            'en': 'Seeing which tax it is for takes a permission you do not hold.',
            'ar': 'تتطلب معرفة الضريبة المقصودة صلاحية لا تملكها.',
          }),
        ],
        open: 'Tax registration',
      );

      page.inOrder([
        'Tax registration',
        'Withheld',
        'Seeing which tax it is for takes a permission you do not hold.',
      ]);
      expect(page.says('null'), isFalse);
      expect(page.says('Value added tax'), isFalse);
    });

    testWidgets('a tax number that is withheld is not said to be missing', (tester) async {
      const why = 'Reading the tax number takes a permission you do not hold.';
      const company = {
        'tax_identification_number': null,
        'tax_number_withheld_because': {'en': why, 'ar': why},
      };
      final page = await openCompany(
        tester,
        recordOf(company: company, sections: [sectionOf('identity', 'This part', 'unknown')]),
        company: company,
        then: ['This part'],
      );

      page.inOrder(['Tax number', why]);
    });

    testWidgets('a registration nobody compared with its document is not drawn as settled', (
      tester,
    ) async {
      final page = await part(
        tester,
        'registrations',
        registrations: [
          registrationOf(),
          registrationOf({
            'id': 42,
            'kind_name': called('Customs'),
            'verified_at': '2026-05-01T08:00:00Z',
          }),
        ],
      );

      page.inOrder(['Value added tax', 'Active, not checked', 'Customs']);
    });

    testWidgets('a warehouse out of reach is not called absent, and none is not mentioned', (
      tester,
    ) async {
      Future<LegalScreen> read(Json over) =>
          part(tester, 'presence', places: [placeOf(over)], open: 'Head office');

      final hidden = await read({'warehouse_id': 4, 'warehouse_withheld': true});
      expect(hidden.says('Linked to a warehouse you have no access to'), isTrue);

      final named = await read({'warehouse_id': 4, 'warehouse': 'Example store'});
      expect(named.says('Example store'), isTrue);

      expect((await read({})).says('Warehouse in Odoo'), isFalse);
    });

    testWidgets('a licence says the day it ends, and one that has ended is not in force', (
      tester,
    ) async {
      Json ending(String id, String on, String state) => factOf(
        'licence',
        {'label': 'Licence $id', 'number': 'EXAMPLE-LIC-$id', 'expires_on': on},
        {
          'expiry': {'on': on, 'state': state},
          'verified_at': '2026-01-05T08:00:00Z',
        },
      );
      final page = await part(
        tester,
        'licences',
        facts: [ending('A', '2020-01-31', 'expired'), ending('B', '2099-01-31', 'current')],
      );

      page.inOrder(['Licence A', 'Expired', 'valid until 31 Jan 2020']);
      page.inOrder(['Licence B', 'valid until 31 Jan 2099']);
      expect(page.says('Not checked'), isFalse, reason: 'somebody checked both');

      // Of one that is in force and was checked nothing else is told: no word comes between its name and its day.
      final read = page.lines.toList();
      final after = read.indexWhere((line) => line.contains('Licence B')) + 1;
      expect(read[after], contains('valid until 31 Jan 2099'));
    });
  });

  group('What a page asks the server', () {
    testWidgets('the company by its number, and no Odoo company', (tester) async {
      final page = await openCompany(tester, recordOf());

      expect(
        {for (final one in page.asked) one.path},
        {'/legal/entities', '/legal/entities/1/twin', '/legal/fact-keys'},
      );
      expect(page.asked.expand((one) => one.query.keys), isNot(contains('companies')));
      expect(page.asked.map((one) => one.method).toSet(), {'GET'});
    });

    testWidgets('a part that is refused says so, and is neither empty nor broken', (tester) async {
      final answers = recordOf(sections: [sectionOf('people', 'Who runs it', 'unknown')]);
      final page = await openCompany(
        tester,
        {...answers, '/legal/entities/1/authorities': 403},
        then: ['Who runs it'],
      );

      expect(page.says('Nobody is on record as able to sign.'), isFalse);
      expect(page.says('Something went wrong'), isFalse);
      expect(page.says('Not permitted'), isTrue);

      final whole = await openCompany(tester, {...answers, '/legal/entities/1/twin': 403});
      expect(whole.says('Not permitted'), isTrue);
      expect(whole.says('1 registered company'), isTrue, reason: 'the rest of the page stands');

      final broken = await openCompany(tester, {...answers, '/legal/entities/1/twin': 500});
      expect(broken.says('Not permitted'), isFalse);
      expect(broken.says('Try again'), isTrue);
    });
  });

  group('In both languages and both themes', () {
    final everything = recordOf(
      twin: {
        'record': {'not_recorded': 3, 'to_check': 2},
      },
      kinds: [shareholder],
      facts: [holding('Example Holding Company for General Trading and Contracting', '60.5')],
      registrations: [registrationOf()],
      places: [placeOf()],
      sections: [
        sectionOf('ownership', 'Who owns it', 'unknown', {
          'not_recorded': 1,
          ...called('Who owns it', 'ملكيتها'),
          'register': ownershipOf({
            'state': 'incomplete',
            'classes': [
              classOf('incomplete', '60.5', '39.5', [holding('Owner One', '60.5')]),
            ],
          }),
        }),
        sectionOf('presence', 'Where it operates', 'warning', {
          'to_check': 2,
          ...called('Where it operates', 'أماكن عملها'),
        }),
        sectionOf('registrations', 'Tax registrations', 'unknown', {
          'not_recorded': 2,
          ...called('Tax registrations', 'التسجيلات الضريبية'),
        }),
      ],
    );

    testWidgets('Arabic is the reader\u2019s own language, and no figure is turned round', (
      tester,
    ) async {
      final page = await openCompany(tester, everything, locale: 'ar');
      expect(page.says('هل سجلها مكتمل؟'), isTrue);
      expect(page.says('تنقصه 3 بنود'), isTrue);
      expect(page.driftingFigures(), isEmpty);

      await page.tap('ملكيتها');
      expect(page.says('المدوَّن 60.5% من الشركة، ولا يُعرف من يملك 39.5% الباقية.'), isTrue);
      expect(page.driftingFigures(), isEmpty);
      // What is left in English is what somebody wrote in English, and the names of what was asked.
      final english = page.lines.where((line) => RegExp('[a-z]{4,}').hasMatch(line));
      expect(
        english,
        everyElement(anyOf(contains('Example Holding'), 'Shareholders', 'Owner One')),
      );
    });

    for (final locale in const ['ar', 'en']) {
      testWidgets('nothing is cut at one and a half times the text size ($locale)', (tester) async {
        final parts = locale == 'ar'
            ? ['ملكيتها', 'أماكن عملها', 'التسجيلات الضريبية']
            : ['Who owns it', 'Where it operates', 'Tax registrations'];

        for (final part in [null, ...parts]) {
          final page = await openCompany(
            tester,
            // Every fold is opened, and so what each part of the center needs is asked for too.
            {
              ...everything,
              '/legal/modules': const {'data': <dynamic>[]},
            },
            locale: locale,
            textScale: 1.5,
            then: [?part],
            permissions: taxWriter,
          );
          for (final row in find.byType(ExpansionTile).evaluate().toList()) {
            await tester.tap(find.byWidget(row.widget));
          }
          await page.settle();

          expect(tester.takeException(), isNull, reason: 'on "$part"');
          expect(clippedIn(tester, find.byType(Navigator)), isEmpty, reason: 'on "$part"');
        }
      });
    }

    testWidgets('a dark page says the same as a light one', (tester) async {
      final light = await openCompany(tester, everything);
      final dark = await openCompany(tester, everything, brightness: Brightness.dark);

      expect(dark.lines, light.lines);
      expect(jsonEncode(dark.lines), contains('3 things are missing'));
    });
  });
}
