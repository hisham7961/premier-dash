/// One part of a company's record: what it lacks, what is on record, and what may be written there.
/// The page that enters a company part by part draws the same records
/// (`onboarding_steps_screen.dart`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'bank_requests.dart';
import 'company_behind.dart';
import 'company_months.dart' show booksOf;
import 'company_footprint.dart';
import 'company_forms.dart';
import 'company_links.dart';
import 'company_part_lead.dart';
import 'company_pieces.dart';
import 'company_signers.dart';
import 'company_words.dart';
import 'decision_dividend.dart' show DividendsPanel;
import 'forms_of_company.dart';
import 'listed_mark.dart';
import 'paper_pieces.dart';
import 'report_line.dart';
import 'share_transfer.dart';
import 'waiting_changes.dart';

/// What the records of one part are drawn from.
typedef PartRead = ({
  Json kinds,
  List<Json> facts,

  /// The company's own row, for the part that says who it is.
  Json? company,

  /// The whole answers about its places and its registrations, for the parts that name them.
  Json? places,
  Json? registrations,
});

Future<PartRead> readPart(CompanyDesk desk, String part) async {
  final record = desk.record;
  final (kinds, facts) = (record.kinds(), record.facts());
  final company = part == 'identity' ? LegalRepository(desk.auth.api).entity(desk.id) : null;
  final places = part == 'presence' ? record.places() : null;
  final registrations = part == 'registrations' ? record.registrations() : null;
  // Awaited together and not with the `wait` of a record, which wraps a refusal in an error of its
  // own: the page would then say that something broke, and not that it is not permitted.
  await Future.wait([kinds, facts, ?company, ?places, ?registrations]);

  return (
    kinds: await kinds,
    facts: await facts,
    company: mapOrNull((await company)?['data']),
    places: await places,
    registrations: await registrations,
  );
}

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

  Future<(Json, PartRead)> _load() async {
    final (twin, read) = (desk.record.twin(), readPart(desk, part));
    await Future.wait<Object?>([twin, read]);

    return (
      rowsOf((await twin)['sections']).firstWhere((section) => section['key'] == part),
      await read,
    );
  }

  @override
  Widget build(BuildContext context) => CompanyPage<(Json, PartRead)>(
    desk: desk,
    title: title,
    load: _load,
    regions: (context, answer) {
      final (section, read) = answer;
      Future<void> written() => Future.wait([SectionedPage.refresh(context), onWritten()]);
      final records = PartRecords(
        context,
        desk: desk,
        part: part,
        section: section,
        read: read,
        onWritten: written,
      );

      final lacks = lacking(Strings.of(context), rowsOf(section['findings']));
      Widget lead([Cuts? grip]) => PartLead(records, grip: grip);

      final next = <Widget>[
        ...switch (part) {
          'ownership' => [
            // The part of the record names the owners. Who stands behind them is asked for by itself.
            AsyncSection<Json>(
              title: Strings.of(context)('legal.owners.through.title'),
              load: desk.record.ownership,
              builder: (context, register) => BehindOwners(desk, register),
            ),
            ...records.panels(),
            AsyncSection<List<Json>>(
              title: Strings.of(context)('legal.owners.dividends'),
              load: desk.record.decisions,
              builder: (context, acts) => DividendsPanel(records.forms, acts, onWritten: written),
            ),
          ],
          'people' => [...records.panels(), SignersPanel(records.forms, onWritten: written)],
          'activities' => [...records.panels(), BooksFootprint(desk)],
          'money' => [
            ...records.panels(),
            BankRequests(records.forms, onWritten: written),
            ...booksOf(desk, onWritten: written, isLimeFree: !desk.mayWrite || lacks.isEmpty),
          ],
          'licences' || 'registrations' => [
            ...records.panels(),
            ?reportLine(
              context,
              'legal_licences',
              auth: desk.auth,
              filters: desk.filters,
              of: desk.company,
            ),
          ],
          _ => records.panels(),
        },
      ];
      // What identifies it are short pieces, and they go beside its name together.
      final beside = lacks.isEmpty
          ? 0
          : part == 'identity'
          ? next.length
          : 1;

      return [
        HeldTogether(
          above: lead,
          below: lacks.isEmpty ? null : (grip) => PartLacks(records, lacks, grip: grip),
          beneath: [...next.take(beside)],
        ),
        ...next.skip(beside),
      ];
    },
  );
}

/// The records of one part of a company, each kind with what may be written there.
class PartRecords {
  PartRecords(
    this.context, {
    required this.desk,
    required this.part,
    required this.section,
    required this.read,
    required this.onWritten,
    this.isEntered = true,
  }) : strings = Strings.of(context),
       forms = RecordForms(desk, read.kinds);

  final BuildContext context;
  final CompanyDesk desk;
  final String part;

  /// How the part stands, as the server says it.
  final Json section;
  final PartRead read;

  /// Asks for everything again, once something was written.
  final Future<void> Function() onWritten;

  /// False while somebody is entering it. How it came in says then whether it is on Odoo, and one that
  /// is not has no Odoo company to name.
  final bool isEntered;
  final Strings strings;
  final RecordForms forms;
  final String today = todayHere();

  bool get _mayWrite => desk.mayWrite;

  List<Widget> panels() => bareTogether(_all());

  List<Widget> _all() => switch (part) {
    'identity' => [
      // The page that enters a company says nowhere else who it is.
      if (!isEntered) PartLead(this, rank: Rank.usual),
      ?_form(),
      ..._facts(), if (isEntered || _links.isNotEmpty) _companies(),
    ],
    'presence' => [_places(), ..._facts()],
    'registrations' => [_registrations(), ..._facts(), ?_waiting()],
    _ => _facts(),
  };

  // ─── Facts ───

  static const _over = {'withdrawn', 'ended', 'replaced'};

  List<Widget> _facts() => [for (final kind in forms.kindsIn(part)) _kind(kind)];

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
      onWritten: onWritten,
      said: (row) => switch (mapOrNull(row.record['listed'])) {
        final mark? => ListedMark(mark, entity: desk.id, auth: desk.auth, filters: desk.filters),
        null => null,
      },
      acts: (row) => _mayWrite && row.record['masked'] != true ? _factActs(kind, row) : [],
      foot: _mayWrite && takesAnother
          ? RecordAct(strings('legal.record.add'), () => forms.addFact(context, kind))
          : null,
      // Whoever moves somebody's shares has to be able to see whose they are.
      more: [
        if (_mayWrite &&
            kind['key'] == 'shareholder' &&
            desk.may('legal.view_sensitive_parties') &&
            holdersNow(read.facts).isNotEmpty)
          RecordAct(
            strings('legal.owners.transfer.title'),
            () => forms.transferShare(context, read.facts),
          ),
      ],
    );
  }

  List<RecordAct?> _factActs(Json kind, RecordRow row) {
    final fact = row.record;
    final about = _asked(kind, row);
    return [
      if (fact['verified_at'] == null && fact['state'] != 'not_yet')
        RecordAct(
          strings('legal.record.check.action'),
          () => forms.check(context, () => desk.record.checkFact(row.id), about: about),
          primary: true,
        ),
      RecordAct(strings('legal.record.change'), () => forms.changeFact(context, kind, fact)),
      RecordAct(
        strings('legal.record.end.title'),
        () => forms.endFact(context, fact, about: about),
      ),
      RecordAct(
        strings('legal.record.never.action'),
        () => forms.setFactAside(context, fact, about: about),
        quiet: true,
      ),
    ];
  }

  /// The record a window is about: what kind of thing it is, and what it says.
  String _asked(Json kind, RecordRow row) =>
      together(strings, [?nameOf(strings, kind), isolated(row.name), ?row.aside]);

  /// What a reader has to know about a kind of record before its rows.
  String? _about(Json kind) => switch (kind['key']) {
    'ultimate_beneficial_owner' => strings('legal.owners.beneficialBody'),
    'assigned_advisor' => strings('legal.record.advisorsBody'),
    'has_none' => strings('legal.record.noneBody'),
    'fiscal_period' => _years(),
    'actual_activity' => _compared(),
    _ => null,
  };

  /// The financial year today falls in, and beside it when the tax year opens in the places it
  /// answers to, where that is on record.
  String? _years() {
    final said = [
      ?switch (mapOf(section['year'])) {
        {'name': final String name, 'from': final Object from, 'to': final Object to} => strings(
          'legal.record.yearNow',
          {'name': named(name), 'span': formatsOf(context).range('$from', '$to')},
        ),
        final none => inLanguage(strings, none['text'], none['text_ar']),
      },
      for (final year in rowsOf(section['years_of_places']))
        ?inLanguage(strings, year['text'], year['text_ar']),
    ];

    return said.isEmpty ? null : said.join(' ');
  }

  /// What it does held against what it may do. Two that share no code are for a person to compare.
  String? _compared() {
    final said = <String, List<String>>{};
    String? labelOf(Object? id) => read.facts
        .where((fact) => fact['id'] == id)
        .map((fact) => activityName(strings, fact))
        .firstOrNull;

    for (final one in rowsOf(mapOf(section['compared'])['actual'])) {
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

  /// What this reader may write of what the company is, or null.
  Widget? particularsActs(Json company) => _mayWrite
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
        ], done: (_) => onWritten())
      : null;

  /// What the law asks of a form is asked for only where the company is known to have one, and is not among what an
  /// engagement opens.
  Widget? _form() => switch (read.company?['entity_form']) {
    final String form when form.isNotEmpty && !desk.auth.fromOutside => FormOfCompany(
      desk,
      key: ValueKey(form),
    ),
    _ => null,
  };

  List<Json> get _links => rowsOf(read.company!['company_links']);

  Widget _companies() => RecordPanel(
    title: strings('legal.record.companies.title'),
    rows: [
      for (final link in _links)
        if (linkIsLive(link)) linkRow(strings, link),
    ],
    earlier: [
      for (final link in _links)
        if (!linkIsLive(link)) linkRow(strings, link),
    ],
    empty: strings(
      desk.isPlanned ? 'legal.record.companies.nonePlanned' : 'legal.record.companies.none',
    ),
    onWritten: onWritten,
    acts: (row) => [
      // Whoever holds that company confirms it or takes it off. One without its name is not theirs.
      if (_mayWrite && row.record['company_name'] != null) ...[
        if (row.record['link_state'] == 'proposed')
          RecordAct(
            strings('legal.record.companies.confirm'),
            () => forms.confirmLink(context, row.record),
            primary: true,
          ),
        RecordAct(
          strings('legal.record.companies.undo'),
          () => forms.undoLink(context, row.record),
          quiet: true,
        ),
      ],
    ],
    foot: _mayWrite && !desk.isPlanned
        ? RecordAct(strings('legal.record.companies.linkAction'), () => forms.linkCompany(context))
        : null,
  );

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
      onWritten: onWritten,
      acts: (row) => [
        if (_mayWrite) ...[
          if (row.record['verified_at'] == null)
            RecordAct(
              strings('legal.record.check.action'),
              () => forms.check(
                context,
                () => desk.record.checkPlace(row.id),
                about: isolated(row.name),
              ),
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

  Widget _registrations() {
    final all = rowsOf(read.registrations!['data']);

    return RecordPanel(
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
      onWritten: onWritten,
      acts: (row) => [
        if (row.record['masked'] != true && forms.keeps(row.record)) ...[
          if (row.record['verified_at'] == null)
            RecordAct(
              strings('legal.record.check.action'),
              () => forms.check(
                context,
                () => desk.record.checkRegistration(row.id),
                about: isolated(row.name),
              ),
              primary: true,
            ),
          RecordAct(
            strings('legal.record.change'),
            () => forms.changeRegistration(context, row.record),
          ),
        ],
      ],
      foot: forms.registrationKinds.isEmpty
          ? null
          : RecordAct(strings('legal.record.add'), () => forms.addRegistration(context)),
    );
  }

  /// What was asked for about its standing with a tax authority and holds nothing yet.
  Widget? _waiting() {
    final changes = rowsOf(mapOf(read.registrations!['meta'])['waiting']);

    return changes.isEmpty
        ? null
        : WaitingChanges(
            changes,
            desk: Desk(auth: desk.auth, filters: desk.filters, entity: desk.company),
            onDecided: onWritten,
          );
  }
}
