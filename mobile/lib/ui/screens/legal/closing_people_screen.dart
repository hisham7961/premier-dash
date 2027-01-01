/// Who may prepare, review and approve the closing of each company, and what an owner let somebody do
/// for a time.
///
/// Nothing is worked out here: the server says who holds which part and how, and to whom this reader
/// may give one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart' show UserAdminRepository;
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'common_asks.dart' show today;
import 'company_grants.dart';
import 'form_asks.dart' show Choice, picked, pickAsk;
import 'legal_modules.dart';
import 'legal_page.dart';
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
      hasSides: true,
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
      return Tile(
        rank: Rank.lead,
        child: Blank(title: said('noCompany'), sign: Signs.people),
      );
    }

    final short = [
      for (final company in books)
        if (_isShort(company)) company,
    ];
    final running = [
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

    // The act stands on lime only where giving a part would fill what is missing.
    final helps = short.any(_mayBeGiven);
    final giving = offers.isEmpty ? null : ActRow([_give(strings, isMain: helps)], done: done);
    final needs = Builder(
      builder: (context) => ProseText(said('needs'), style: context.type.bodySmall),
    );
    Widget lead(Cuts? grip) => Tile(
      title: said('lead'),
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.orchid,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Text(
                books.length == 1
                    ? strings.plural('legal.closing.people.count', _approvers(books.single))
                    : short.isNotEmpty
                    ? strings.plural('legal.closing.people.short', short.length)
                    : said('enough'),
                style: FigureSize.head.words(context),
              ),
              if (books.length == 1) ...[
                Signers(_approvers(books.single), enough: _enough),
                _holders(context, strings, books.single),
              ] else
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final company in books) _company(context, strings, company)],
                ),
              if (short.isEmpty) needs,
              if (books.length > 1)
                AboveGrip(
                  grip,
                  child: ProseText(
                    byItsNumber(
                      strings('legal.closing.people.line', {
                        'n': formatsOf(context).count(_enough),
                      }),
                    ),
                    style: context.type.bodySmall,
                  ),
                )
              else if (grip != null)
                AboveGrip(grip),
            ],
          ),
        ),
      ),
    );
    Widget missing(Cuts? grip) => Tile(
      rank: helps ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(isolated(nameOf(strings, short.first) ?? ''))),
            Text(_lack(strings, short.first), style: FigureSize.head.words(context)),
            for (final other in short.skip(1))
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  NameText(nameOf(strings, other) ?? '', style: context.type.titleSmall),
                  ProseText(_lack(strings, other), style: context.type.bodyMedium),
                ],
              ),
            needs,
            if (!helps && short.any(own.contains))
              ProseText(said('notToOwn'), style: context.type.bodySmall),
            if (helps) ?giving,
          ],
        ),
      ),
    );

    final lent = Tile(
      title: said('given'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (running.isEmpty)
              ProseText(said('nothingGiven'), style: context.type.bodyMedium)
            else
              for (final one in running) row(one, counts: true),
            if (over.isNotEmpty)
              FoldRow(
                name: strings.plural('legal.closing.people.over', over.length),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.four,
                  children: [for (final one in over) row(one)],
                ),
              ),
            if ([
                  if (given.isNotEmpty) said('givenNote'),
                  if (own.isNotEmpty && (helps || !short.any(own.contains))) said('notToOwn'),
                ]
                case final notes when notes.isNotEmpty)
              ProseText(notes.join(' '), style: context.type.bodySmall),
            if (!helps) ?giving,
          ],
        ),
      ),
    );
    if (short.isEmpty || !Gripping.isFor(context)) {
      return Sides.led([lead(null), if (short.isNotEmpty) missing(null), lent]);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Gripping(above: lead, below: missing),
        lent,
      ],
    );
  }

  /// Whether this reader may let somebody approve in a company.
  bool _mayBeGiven(Json company) =>
      companies.contains(company) &&
      offers.any(
        (one) => listOf(mapOf(one['for'])['legal.approve_closing']).contains(company['id']),
      );

  /// What a company with too few lacks, in words.
  String _lack(Strings strings, Json company) => _approvers(company) == 0
      ? strings('legal.closing.people.none')
      : strings.plural('legal.closing.people.tooFew', _approvers(company));

  /// How many may approve in one company. Pressed, it opens on who holds each part.
  Widget _company(BuildContext context, Strings strings, Json company) => FoldRow(
    name: isolated(nameOf(strings, company) ?? ''),
    figureText: formatsOf(context).count(_approvers(company)),
    beneath: Signers(_approvers(company), enough: _enough),
    within: (context) => _holders(context, strings, company),
  );

  /// Everybody with a part in one company, those with the most parts first, and how they came to it where it is not their role.
  Widget _holders(BuildContext context, Strings strings, Json company) {
    String said(String key) => strings('legal.closing.people.$key');
    // Two of one name stay two: the count beside the company counts them so.
    final ways = <(String, int), Map<int, String>>{};
    for (final (index, part) in _parts.indexed) {
      final met = <String, int>{};
      for (final one in rowsOf(mapOf(company['holders'])[part])) {
        final name = '${one['name']}';
        final nth = met.update(name, (n) => n + 1, ifAbsent: () => 1);
        (ways[(name, nth)] ??= {})[index] = '${one['how']}';
      }
    }
    String parts(Iterable<int> held) =>
        formatsOf(context).list([for (final index in held) amidLine(said(_parts[index]))]);
    String? about(Map<int, String> held) {
      final apart = {...held.values}..remove('role');
      if (apart.isEmpty) return null;

      return together(strings, [
        for (final how in apart)
          if ([
                for (final MapEntry(:key, :value) in held.entries)
                  if (value == how) key,
              ]
              case final of)
            of.length == held.length ? said('how.$how') : '${said('how.$how')}: ${parts(of)}',
      ]);
    }

    final all = ways.entries.toList()
      ..sort((one, other) => other.value.length.compareTo(one.value.length));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        PartsHeld(
          [
            for (final MapEntry(key: (name, _), value: held) in all)
              Holder(name, held.keys.toSet(), about: about(held), says: parts(held.keys)),
          ],
          parts: [for (final part in _parts) said(part)],
          nobody: said('nobody'),
        ),
        if (ways.values.any((held) => held.values.contains('role')))
          ProseText(said('byRole'), style: context.type.bodySmall),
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

  RecordAct _give(Strings strings, {required bool isMain}) {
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
      primary: isMain,
    );
  }
}
