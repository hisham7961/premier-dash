/// One part of a company's record: what it lacks, what is on record, and what may be written in it.
/// Entering a company from nothing, with its documents at hand, stays at a desk.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'bank_requests.dart';
import 'company_footprint.dart';
import 'company_forms.dart';
import 'company_pieces.dart';
import 'company_signers.dart';
import 'company_words.dart';
import 'forms_of_company.dart';
import 'paper_pieces.dart';
import 'share_transfer.dart';
import 'waiting_changes.dart';

typedef _Read = ({
  Json section,
  Json kinds,
  List<Json> facts,

  /// The company's own row, for the part that says who it is.
  Json? company,

  /// The whole answer about its places, for the part that names them.
  Json? places,

  /// The whole answer about its registrations, for the part that names them.
  Json? registrations,
});

class CompanyPartScreen extends StatelessWidget {
  const CompanyPartScreen({
    super.key,
    required this.desk,
    required this.part,
    required this.title,
    required this.onWritten,
  });

  final CompanyDesk desk;

  /// The server's name for the part: `ownership`, `licences`.
  final String part;
  final String title;

  /// Asks the page this one was opened from again, once something was written.
  final Future<void> Function() onWritten;

  Future<_Read> _load() async {
    final record = desk.record;
    final (twin, kinds, facts) = (record.twin(), record.kinds(), record.facts());
    final company = part == 'identity' ? LegalRepository(desk.auth.api).entity(desk.id) : null;
    final places = part == 'presence' ? record.places() : null;
    final registrations = part == 'registrations' ? record.registrations() : null;
    // Awaited together and not with the `wait` of a record, which wraps a refusal in an error of
    // its own: the page would then say that something broke, and not that it is not permitted.
    await Future.wait([twin, kinds, facts, ?company, ?places, ?registrations]);

    return (
      section: rowsOf((await twin)['sections']).firstWhere((section) => section['key'] == part),
      kinds: await kinds,
      facts: await facts,
      company: mapOrNull((await company)?['data']),
      places: await places,
      registrations: await registrations,
    );
  }

  @override
  Widget build(BuildContext context) => CompanyPage<_Read>(
    desk: desk,
    title: title,
    load: _load,
    regions: (context, read) => _Part(this, context, read).regions(),
  );
}

/// What the page shows, given everything it read.
class _Part {
  _Part(this.page, this.context, this.read)
    : strings = Strings.of(context),
      forms = RecordForms(page.desk, read.kinds);

  final CompanyPartScreen page;
  final BuildContext context;
  final _Read read;
  final Strings strings;
  final RecordForms forms;
  final String today = todayHere();

  bool get _mayWrite => page.desk.mayWrite;

  Future<void> _written() => Future.wait([SectionedPage.refresh(context), page.onWritten()]);

  List<Widget> regions() => [
    _Stands(read.section),
    ...switch (page.part) {
      'identity' => [_particulars(), ..._facts(), _companies()],
      'presence' => [_places(), ..._facts()],
      'registrations' => _registrations(),
      'ownership' => [HoldingsPanel(mapOf(read.section['register'])), ..._facts()],
      'people' => [..._facts(), SignersPanel(forms, onWritten: _written)],
      'activities' => [..._facts(), BooksFootprint(page.desk)],
      'money' => [..._facts(), BankRequests(forms, onWritten: _written)],
      _ => _facts(),
    },
  ];

  // ─── Facts ───

  static const _over = {'withdrawn', 'ended', 'replaced'};

  List<Widget> _facts() => [for (final kind in forms.kindsIn(page.part)) _kind(kind)];

  Widget _kind(Json kind) {
    final mine = read.facts.where((fact) => fact['fact_key'] == kind['key']);
    final standing = bySize([
      for (final fact in mine)
        if (!_over.contains(fact['state'])) fact,
    ]);
    final name = nameOf(strings, kind) ?? '';
    // One that has only one state at a time is changed, and never given a second beside it.
    final takesAnother = kind['one_state'] != true || standing.isEmpty;

    return RecordPanel(
      title: name,
      note: _about(kind),
      rows: [for (final fact in standing) factRow(strings, fact, kind, today: today)],
      earlier: [
        for (final fact in mine)
          if (_over.contains(fact['state'])) factRow(strings, fact, kind, today: today),
      ],
      empty: strings('legal.record.none'),
      onWritten: _written,
      acts: (row) => _mayWrite && row.record['masked'] != true ? _factActs(kind, row.record) : [],
      foot: _mayWrite && takesAnother
          ? RecordAct(strings('legal.record.add'), () => forms.addFact(context, kind))
          : null,
      // Whoever moves somebody's shares has to be able to see whose they are.
      more: [
        if (_mayWrite &&
            kind['key'] == 'shareholder' &&
            page.desk.may('legal.view_sensitive_parties') &&
            holdersNow(read.facts).isNotEmpty)
          RecordAct(
            strings('legal.owners.transfer.title'),
            () => forms.transferShare(context, read.facts),
          ),
      ],
    );
  }

  List<RecordAct?> _factActs(Json kind, Json fact) => [
    if (fact['verified_at'] == null && fact['state'] != 'not_yet')
      RecordAct(
        strings('legal.record.check.action'),
        () => forms.check(context, () => page.desk.record.checkFact(idOf(fact['id']))),
        primary: true,
      ),
    RecordAct(strings('legal.record.change'), () => forms.changeFact(context, kind, fact)),
    RecordAct(strings('legal.record.end.title'), () => forms.endFact(context, fact)),
    RecordAct(
      strings('legal.record.never.action'),
      () => forms.setFactAside(context, fact),
      quiet: true,
    ),
  ];

  /// What a reader has to know about a kind of record before its rows.
  String? _about(Json kind) => switch (kind['key']) {
    'ultimate_beneficial_owner' => strings('legal.owners.beneficialBody'),
    'assigned_advisor' => strings('legal.record.advisorsBody'),
    'fiscal_period' => switch (mapOf(read.section['year'])) {
      {'name': final String name, 'from': final Object from, 'to': final Object to} => strings(
        'legal.record.yearNow',
        {'name': named(name), 'span': formatsOf(context).range('$from', '$to')},
      ),
      final none => inLanguage(strings, none['text'], none['text_ar']),
    },
    'actual_activity' => _compared(),
    _ => null,
  };

  /// What it does held against what it may do. Two that share no code are for a person to compare.
  String? _compared() {
    final said = <String, List<String>>{};
    String? labelOf(Object? id) => read.facts
        .where((fact) => fact['id'] == id)
        .map((fact) => activityName(strings, fact))
        .firstOrNull;

    for (final one in rowsOf(mapOf(read.section['compared'])['actual'])) {
      if (labelOf(one['fact_id']) case final label?) {
        said.putIfAbsent('${one['standing']}', () => []).add(named(label));
      }
    }

    return said.isEmpty
        ? null
        : [
            for (final MapEntry(key: standing, value: labels) in said.entries)
              '${strings('legal.activity.$standing')}: ${formatsOf(context).list(labels)}.',
          ].join(' ');
  }

  // ─── Who the company is ───

  Widget _particulars() {
    final company = read.company!;

    return Panel(
      title: strings('legal.record.particulars.title'),
      rows: [
        PanelRow(
          children: [
            for (final line in particulars(strings, company))
              Fact(
                line.label,
                line.value == null ? strings('legal.record.notRecorded') : isolated(line.value!),
                quiet: line.value == null,
              ),
          ],
        ),
        // What the law asks of a form is asked for only where the company is known to have one, and
        // is not among what an engagement opens.
        if ('${company['entity_form'] ?? ''}'.isNotEmpty && !page.desk.auth.fromOutside)
          FormOfCompany(page.desk, key: ValueKey(company['entity_form'])),
      ],
      foot: _mayWrite
          ? ActRow([
              if (forms.hasBlanks(strings, company))
                RecordAct(
                  strings('legal.record.particulars.fillIn'),
                  () => forms.fillIn(context, company),
                ),
              RecordAct(
                strings('legal.record.change'),
                () => forms.changeParticulars(context, company),
              ),
            ], done: (_) => _written())
          : null,
    );
  }

  Widget _companies() {
    final links = rowsOf(read.company!['company_links']);

    return RecordPanel(
      title: strings('legal.record.companies.title'),
      rows: [
        for (final link in links)
          if (linkIsLive(link)) linkRow(strings, link),
      ],
      earlier: [
        for (final link in links)
          if (!linkIsLive(link)) linkRow(strings, link),
      ],
      empty: strings(
        page.desk.isPlanned ? 'legal.record.companies.nonePlanned' : 'legal.record.companies.none',
      ),
      onWritten: _written,
      acts: (row) => [
        if (_mayWrite && row.record['link_state'] == 'proposed')
          RecordAct(
            strings('legal.record.companies.confirm'),
            () => forms.confirmCompany(context, row.record),
            primary: true,
          ),
      ],
    );
  }

  // ─── Places and registrations ───

  Widget _places() {
    final places = rowsOf(read.places!['data']);
    final warehouses = rowsOf(mapOf(read.places!['meta'])['warehouses']);

    return RecordPanel(
      title: strings('legal.record.place.titles'),
      rows: [
        for (final place in places)
          if (place['is_open'] == true) placeRow(strings, place),
      ],
      earlier: [
        for (final place in places)
          if (place['is_open'] != true) placeRow(strings, place),
      ],
      empty: strings('legal.record.place.none'),
      onWritten: _written,
      acts: (row) => [
        if (_mayWrite) ...[
          if (row.record['verified_at'] == null)
            RecordAct(
              strings('legal.record.check.action'),
              () => forms.check(context, () => page.desk.record.checkPlace(row.id)),
              primary: true,
            ),
          RecordAct(
            strings('legal.record.change'),
            () => forms.changePlace(context, row.record, warehouses),
          ),
          RecordAct(
            strings('legal.record.place.close'),
            () => forms.closePlace(context, row.record),
            quiet: true,
          ),
        ],
      ],
      foot: _mayWrite
          ? RecordAct(strings('legal.record.add'), () => forms.addPlace(context, warehouses))
          : null,
    );
  }

  /// A registration for a tax is on the list for everybody, and which one it is only for whoever may
  /// see them. Keeping those is a permission of its own, and what would change one waits for somebody
  /// else.
  List<Widget> _registrations() {
    final all = rowsOf(read.registrations!['data']);
    final meta = mapOf(read.registrations!['meta']);
    final may = mapOf(meta['may']);
    final taxes = listOf(meta['taxes']);
    bool keeps({required bool tax}) => may[tax ? 'keep_taxes' : 'keep'] == true;

    return [
      RecordPanel(
        title: strings('legal.record.registration.titles'),
        rows: [
          for (final one in all)
            if (!registrationIsOver(one, today)) registrationRow(strings, one),
        ],
        earlier: [
          for (final one in all)
            if (registrationIsOver(one, today)) registrationRow(strings, one),
        ],
        empty: strings('legal.record.registration.none'),
        onWritten: _written,
        acts: (row) => [
          if (row.record['masked'] != true && keeps(tax: row.record['is_tax'] == true)) ...[
            if (row.record['verified_at'] == null)
              RecordAct(
                strings('legal.record.check.action'),
                () => forms.check(context, () => page.desk.record.checkRegistration(row.id)),
                primary: true,
              ),
            RecordAct(
              strings('legal.record.change'),
              () => forms.changeRegistration(context, row.record),
            ),
          ],
        ],
        foot: keeps(tax: true) || keeps(tax: false)
            ? RecordAct(
                strings('legal.record.add'),
                () => forms.addRegistration(
                  context,
                  keeps: (kind) => keeps(tax: taxes.contains(kind)),
                ),
              )
            : null,
      ),
      WaitingChanges(
        rowsOf(meta['waiting']),
        desk: Desk(auth: page.desk.auth, filters: page.desk.filters, entity: page.desk.company),
        onDecided: _written,
      ),
    ];
  }
}

/// How the part stands, in a word and in counts, and what it lacks by name.
class _Stands extends StatelessWidget {
  const _Stands(this.section);

  final Json section;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final lacks = lacking(strings, rowsOf(section['findings']));

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 14,
        children: [
          FigureRow(
            start: ProseText(partCounts(strings, section), style: theme.textTheme.titleMedium),
            end: StandingChip(partStanding(strings, section)),
          ),
          if (lacks.isNotEmpty)
            LackLines(lacks)
          else if (section['state'] == 'healthy')
            Text(strings('legal.twin.partWhole'), style: theme.textTheme.bodyMedium),
        ],
      ),
    );
  }
}
