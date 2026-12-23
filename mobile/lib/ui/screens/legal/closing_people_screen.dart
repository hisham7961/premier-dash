/// Who may prepare, review and approve the closing of each company, and what an owner let somebody do
/// for a time.
///
/// Nothing is worked out here: the server says who holds which part and how, and to whom this reader
/// may give one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'common_asks.dart' show today;
import 'compliance_pieces.dart' show StateChip;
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
      given = rowsOf(mapOf(answer['data'])['delegations']),
      offers = rowsOf(mapOf(answer['data'])['may_give']),
      parts = rowsOf(mapOf(answer['meta'])['parts']),
      _enough = (mapOf(answer['meta'])['approvers_of_a_sensitive_decision'] as num?)?.toInt() ?? 2;

  final Desk desk;
  final List<Json> companies;
  final List<Json> given;

  /// Everybody this reader may give a part to, and for which companies.
  final List<Json> offers;
  final List<Json> parts;
  final int _enough;

  static bool _isOver(Json one) => one['state'] == 'ran_out' || one['state'] == 'taken_back';
  static int _approvers(Json company) => (company['approvers'] as num?)?.toInt() ?? 0;
  bool _isShort(Json company) => _approvers(company) < _enough;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.closing.people.$key');
    if (companies.isEmpty) {
      return Card(child: NothingYet(said('noCompany')));
    }

    final short = companies.where(_isShort).length;
    final counts = [
      for (final one in given)
        if (!_isOver(one)) one,
    ];
    final over = [
      for (final one in given)
        if (_isOver(one)) one,
    ];
    Future<void> done(Object _) => SectionedPage.refresh(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        StandingLead(
          label: said('lead'),
          standing: companies.length == 1
              ? strings.plural('legal.closing.people.count', _approvers(companies.single))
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
          rows: [for (final company in companies) _company(strings, company)],
        ),
        Panel(
          title: said('given'),
          note: said('givenNote'),
          rows: [
            if (counts.isEmpty) NothingYet(said('nothingGiven')),
            for (final one in counts) _given(context, strings, one, done: done),
            if (over.isNotEmpty)
              FoldedPart(
                title: strings.plural('legal.closing.people.over', over.length),
                inset: 0,
                children: [for (final one in over) _given(context, strings, one)],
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
      title: isolated('${company['name']}'),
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

  /// One part given to one person for one company, from when until when. With [done] it can be taken
  /// back by whoever administers people.
  Widget _given(
    BuildContext context,
    Strings strings,
    Json one, {
    Future<void> Function(Object answer)? done,
  }) {
    String said(String key, [Json? args]) => strings('legal.closing.people.$key', args);
    String day(Object? on) => isolated(formatsOf(context).date('${on ?? ''}'));
    String label(Json row) => named(inLanguage(strings, row['label'], row['label_ar']));
    final needs = rowsOf(one['needs']);
    final ended = mapOrNull(one['ended']);

    return RecordRow(
      title: isolated('${mapOf(one['person'])['name']}'),
      end: StateChip(said('state.${one['state']}'), switch (one['state']) {
        'counts' => Signal.positive,
        'begins_later' => Signal.info,
        _ => Signal.none,
      }),
      lines: [
        said('what', {
          'what': label(mapOf(one['permission'])),
          'company': named(mapOf(one['company'])['name']),
        }),
        one['until'] == null
            ? said('noEnd', {'from': day(one['from'])})
            : said('days', {'from': day(one['from']), 'until': day(one['until'])}),
        said('by', {'name': named(one['given_by']), 'date': day(one['given_at'])}),
        if (!_isOver(one) && needs.isNotEmpty)
          said('inert', {
            'what': together(strings, [for (final need in needs) label(need)]),
          }),
        if (ended != null)
          one['state'] == 'taken_back' && ended['by'] != null
              ? said('endedBy', {'name': named(ended['by']), 'date': day(ended['at'])})
              : said('ranOut', {'date': day(ended['at'])}),
        inLanguage(strings, ended?['reason'], ended?['reason_ar']),
      ],
      children: [
        if (one['purpose'] case final why? when '$why'.trim().isNotEmpty) QuoteText('$why'),
        if (done != null && (desk.auth.user?.can('admin.manage_users') ?? false))
          ActRow([_takeBack(strings, one)], done: done),
      ],
    );
  }

  RecordAct _takeBack(Strings strings, Json one) {
    String said(String key, [Json? args]) => strings('legal.closing.people.$key', args);
    final person = mapOf(one['person']);

    return RecordAct.asking(
      said('takeBack'),
      () => FormSheet(
        title: said('takeBack'),
        action: said('takeBack'),
        body: said('takeBackBody', {
          'name': named(person['name']),
          'company': named(mapOf(one['company'])['name']),
        }),
        danger: true,
        asks: (_) => [FormAsk.words('reason', said('why'), required: true, lines: 3)],
        send: (answers) => desk.closing.takeFrom(
          idOf(person['id']),
          idOf(one['id']),
          '${answers['reason']}'.trim(),
        ),
      ),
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
            FormAsk.choice('person', said('person'), [
              for (final one in offers) personChoice(one),
            ], required: true),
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

          return desk.closing.give(int.parse('${answers['person']}'), {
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
