/// Who may prepare, review and approve the closing of each company, and what an owner let somebody do
/// for a time.
///
/// Nothing is worked out here: the server says who holds which part and how, and to whom this reader
/// may give one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart' show UserAdminRepository;
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'common_asks.dart' show today;
import 'company_grants.dart';
import 'form_asks.dart' show Choice, picked, pickAsk;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show NothingYet, RecordRow, StandingLead;
import 'paper_pieces.dart';

const _parts = ['prepare', 'review', 'approve'];

class ClosingPeopleScreen extends StatelessWidget {
  const ClosingPeopleScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final desk = Desk(auth: auth, filters: filters, entity: const {});

    return LegalPage(
      module: LegalModule.closing,
      page: 'legal.closing.people',
      title: Strings.of(context)('legal.closing.people.title'),
      auth: auth,
      filters: filters,
      regions: (context, _) => [
        AsyncSection<Json>(
          load: desk.closing.people,
          panel: true,
          rows: 6,
          builder: (context, answer) => _People(answer, desk: desk),
        ),
      ],
    );
  }
}

class _People extends StatelessWidget {
  _People(Json answer, {required this.desk})
    : companies = rowsOf(mapOf(answer['data'])['companies']),
      own = rowsOf(mapOf(answer['data'])['own_books']),
      given = rowsOf(mapOf(answer['data'])['delegations']),
      offers = rowsOf(mapOf(answer['data'])['may_give']),
      parts = rowsOf(mapOf(answer['meta'])['parts']),
      _enough = (mapOf(answer['meta'])['approvers_of_a_sensitive_decision'] as num?)?.toInt() ?? 2;

  final Desk desk;
  final List<Json> companies;

  /// The companies that are not on Odoo, which the permission given for one company does not reach.
  final List<Json> own;
  final List<Json> given;

  /// Everybody this reader may give a part to, and for which companies.
  final List<Json> offers;
  final List<Json> parts;
  final int _enough;

  static int _approvers(Json company) => (company['approvers'] as num?)?.toInt() ?? 0;
  bool _isShort(Json company) => _approvers(company) < _enough;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.closing.people.$key');
    final books = [...companies, ...own];
    if (books.isEmpty) {
      return Card(child: NothingYet(said('noCompany')));
    }

    final short = books.where(_isShort).length;
    final counts = [
      for (final one in given)
        if (!grantIsOver(one)) one,
    ];
    final over = [
      for (final one in given)
        if (grantIsOver(one)) one,
    ];
    Future<void> done(Object _) => SectionedPage.refresh(context);
    final mayTake = desk.auth.user?.can('admin.manage_users') ?? false;
    Widget row(Json one, {bool counts = false}) => CompanyGrantRow(
      one,
      whose: isolated('${mapOf(one['person'])['name']}'),
      taking: counts && mayTake ? takingBack(strings, desk.auth, one, mapOf(one['person'])) : null,
      done: done,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        StandingLead(
          label: said('lead'),
          standing: books.length == 1
              ? strings.plural('legal.closing.people.count', _approvers(books.single))
              : short > 0
              ? strings.plural('legal.closing.people.short', short)
              : said('enough'),
          signal: short > 0 ? Signal.warning : Signal.none,
          why: said('needs'),
          answer: [
            if (offers.isNotEmpty) ActRow([_give(strings)], done: done),
          ],
        ),
        Panel(
          title: said('byCompany'),
          rows: [for (final company in books) _company(strings, company)],
        ),
        Panel(
          title: said('given'),
          note: [said('givenNote'), if (own.isNotEmpty) said('notToOwn')].join(' '),
          rows: [
            if (counts.isEmpty) NothingYet(said('nothingGiven')),
            for (final one in counts) row(one, counts: true),
            if (over.isNotEmpty)
              FoldedPart(
                title: strings.plural('legal.closing.people.over', over.length),
                rows: true,
                children: [for (final one in over) row(one)],
              ),
          ],
        ),
      ],
    );
  }

  /// Who holds each part in one company, and how they came to it.
  Widget _company(Strings strings, Json company) {
    String said(String key) => strings('legal.closing.people.$key');
    final holders = mapOf(company['holders']);

    String people(String part) {
      final all = [
        for (final one in rowsOf(holders[part]))
          '${named(one['name'])} (${said('how.${one['how']}')})',
      ];

      return '${said(part)}: ${all.isEmpty ? said('nobody') : together(strings, all)}';
    }

    return RecordRow(
      title: isolated(nameOf(strings, company) ?? ''),
      lines: [for (final part in _parts) people(part)],
      children: [
        if (_isShort(company))
          SaidText((
            text: _approvers(company) == 0
                ? said('none')
                : strings.plural('legal.closing.people.tooFew', _approvers(company)),
            tone: Urgency.warning,
          )),
      ],
    );
  }

  // ─── Giving ───

  /// The companies somebody can be given each part for.
  Json _theirs(Object? person) =>
      mapOf(offers.where((one) => '${one['id']}' == '$person').firstOrNull?['for']);

  List<Json> _partsFor(Json answers) => [
    for (final part in parts)
      if (answers['person'] == null || _theirs(answers['person']).containsKey(part['key'])) part,
  ];

  List<Choice> _companiesFor(Json answers) {
    final open = listOf(_theirs(answers['person'])[answers['permission']]);

    return [
      for (final company in companies)
        if (open.contains(company['id'])) ('${company['id']}', '${company['name']}', null),
    ];
  }

  RecordAct _give(Strings strings) {
    String said(String key) => strings('legal.closing.people.$key');

    return RecordAct.asking(
      said('give'),
      () => FormSheet(
        title: said('give'),
        action: said('giveAct'),
        body: said('giveBody'),
        held: {'from': today},
        asks: (answers) {
          final where = _companiesFor(answers);

          return [
            FormAsk.choice('person', said('person'), peopleChoices(offers), required: true),
            FormAsk.choice('permission', said('part'), [
              for (final part in _partsFor(answers))
                (
                  '${part['key']}',
                  inLanguage(strings, part['label'], part['label_ar']) ?? '',
                  inLanguage(strings, part['description'], part['description_ar']),
                ),
            ], required: true),
            // One company is no choice.
            if (where.length > 1) pickAsk('company_ids', said('companies'), where, required: true),
            FormAsk.day('from', said('from'), required: true),
            FormAsk.day('until', said('until'), required: true),
            FormAsk.words(
              'purpose',
              said('purpose'),
              hint: said('purposeHint'),
              required: true,
              lines: 2,
            ),
          ];
        },
        // What was chosen for one person may not be open for the next.
        settle: (name, answers) {
          if (name == 'person' &&
              !_partsFor(answers).any((one) => one['key'] == answers['permission'])) {
            answers.remove('permission');
          }
          if (name == 'person' || name == 'permission') {
            final open = {for (final (id, _, _) in _companiesFor(answers)) id};
            answers['company_ids'] = [
              for (final id in picked(answers['company_ids']))
                if (open.contains(id)) id,
            ];
          }
        },
        send: (answers) {
          final where = [for (final (id, _, _) in _companiesFor(answers)) id];

          return UserAdminRepository(desk.auth.api)
              .giveForCompanies(int.parse('${answers['person']}'), {
                'permission': answers['permission'],
                'company_ids': [
                  for (final id in where.length == 1 ? where : picked(answers['company_ids']))
                    int.parse(id),
                ],
                'from': answers['from'],
                'until': answers['until'],
                'purpose': '${answers['purpose']}'.trim(),
              });
        },
      ),
      primary: true,
    );
  }
}
