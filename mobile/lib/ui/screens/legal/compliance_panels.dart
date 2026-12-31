/// The parts of an area's page, each named by the server and given nothing but what it asks for.
///
/// The ones here read what is on the entity's file. The checks, the workflows and the reports have
/// files of their own.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/sources.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'change_screen.dart';
import 'compliance_checks.dart';
import 'compliance_dates.dart' show DuesDrawn, farOff;
import 'compliance_lists.dart';
import 'compliance_pieces.dart';
import 'compliance_register.dart';
import 'compliance_reports.dart';
import 'compliance_screening.dart';
import 'compliance_workflows.dart';
import 'legal_modules.dart';
import 'listed_mark.dart';
import 'paper_pieces.dart' show Desk, Panel;
import 'source_pieces.dart';
import 'source_screen.dart';

/// The part of the page the server calls [name], or null for one this app does not know yet.
Widget? compliancePanel(
  String name, {
  required ComplianceDesk desk,
  required Json area,
  required Json meta,
  required FilingPeriod? period,
}) => switch (name) {
  'regime' => _Regime(desk, area),
  'registrations' => _Registrations(area),
  'parties' => _Parties(desk, area),
  'required_and_held' => _Held(desk, area, rowsOf(meta['held_states'])),
  'markets' => _Markets(area, rowsOf(meta['requirement_statuses'])),
  'screening' => ScreeningPanel(desk),
  'controls' => ControlsPanel(desk),
  'invoice_readiness' when period != null => _Invoices(desk, area, period),
  'cases' => _Cases(desk, area),
  'changes' => _Changes(desk, area),
  'workflows' => WorkflowsPanel(desk),
  'knowledge' => _Knowledge(desk),
  'reports' => ReportsPanel(desk),
  'cost' => CostPanel(desk),
  'evidence' => ReportsPanel(desk, only: 'evidence'),
  _ => null,
};

/// Whether the European regulation reaches this business: somebody's recorded answer, and never a
/// guess from an address.
class _Regime extends StatelessWidget {
  const _Regime(this.desk, this.area);

  final ComplianceDesk desk;
  final Json area;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final regime = mapOf(mapOf(area['on_file'])['regime']);
    final registers = rowsOf(area['registers']);
    final kind = registers.where((one) => one['key'] == 'regime_determination').firstOrNull;

    return Tile(
      title: strings('legal.compliance.regime.title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Text(said(strings, regime), style: FigureSize.head.style(context)),
          SmallWords([
            said(strings, regime, 'basis'),
            if (regime['determined_on'] case final String on)
              strings('legal.compliance.regime.determined', {
                'name': regime['determined_by'] == null
                    ? strings('legal.compliance.nobody')
                    : isolated('${regime['determined_by']}'),
                'date': formatsOf(context).date(on),
              }),
            if (regime['state'] == 'undetermined') strings('legal.compliance.regime.notGuessed'),
            if (regime['rules_available'] != true) strings('legal.compliance.regime.noRules'),
          ]),
          ActBar(
            others: [
              if (desk.mayWrite && kind != null)
                PageAct.asking(
                  strings('legal.compliance.regime.record'),
                  (context) => addEntry(context, desk, kind, registers: registers),
                ),
              if (regime['record_id'] case final Object id)
                PageAct.asking(
                  strings('legal.compliance.regime.reasons'),
                  (context) => openEntry(context, desk, id, area: said(strings, area)),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

/// Registrations and licences on the entity's own file that belong to this duty.
class _Registrations extends StatelessWidget {
  const _Registrations(this.area);

  final Json area;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    final rows = rowsOf(mapOf(area['on_file'])['registrations']);
    final none = strings('legal.compliance.registration.none');
    if (rows.isEmpty) {
      return Tile(
        title: strings('legal.compliance.registration.title'),
        child: ProseText(none, style: context.type.bodyMedium),
      );
    }

    return RowPanel(
      title: strings('legal.compliance.registration.title'),
      children: [
        for (final row in rows)
          if (saidOf(strings, row['withheld_because']) case final why?)
            // One for a tax, withheld from this reader. Nobody is said to have left anything out.
            EntryRow(
              name: said(strings, row),
              state: NewsMark(strings('legal.compliance.withheld')),
              about: why,
            )
          else
            EntryRow(
              name: said(strings, row),
              state: row['lapsed'] == true
                  ? NewsMark(strings('legal.compliance.registration.lapsed'), news: News.critical)
                  : null,
              figureText: switch (row['ends_on']) {
                final String on when row['lapsed'] != true => farOff(strings, daysUntil(on)),
                _ => null,
              },
              about: [
                // A number that starts with digits would otherwise run the other way in Arabic.
                row['number'] == null
                    ? strings('legal.compliance.notRecorded')
                    : isolated('${row['number']}'),
                together(strings, [
                  said(strings, row['jurisdiction'], 'name'),
                  said(strings, row, 'authority'),
                  if (row['registered_on'] case final String on)
                    '${strings('legal.compliance.registration.from')} ${isolated(formats.date(on))}',
                ]),
                if (row['ends_on'] case final String on)
                  '${strings('legal.compliance.registration.until')} ${isolated(formats.date(on))}'
                else
                  strings('legal.compliance.registration.noEnd'),
              ].where((line) => line.isNotEmpty).join('\n'),
            ),
      ],
    );
  }
}

/// Whom the entity's file names as owner, director or bank, and whether somebody verified them.
class _Parties extends StatelessWidget {
  const _Parties(this.desk, this.area);

  final ComplianceDesk desk;
  final Json area;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final file = mapOf(area['on_file']);
    final documents = rowsOf(file['party_documents']);

    String verified(Json row) => together(strings, [
      row['verified_by'],
      if (row['verified_at'] case final String at) formats.date(at),
    ]);

    final parties = rowsOf(file['parties']);
    // Nobody verified, or everybody, is said once over them.
    final shared = sharedState(parties, (row) => row['verified'] == true) as bool?;
    String standing(bool isVerified) =>
        strings('legal.compliance.party.${isVerified ? 'isVerified' : 'notVerified'}');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowPanel(
          title: strings('legal.compliance.party.title'),
          about: shared == null ? null : standing(shared),
          children: [
            if (parties.isEmpty)
              ProseText(strings('legal.compliance.party.none'), style: context.type.bodyMedium),
            for (final row in parties)
              EntryRow(
                name: row['withheld'] == true
                    ? strings('legal.compliance.nameWithheld')
                    : isolated('${row['name']}'),
                state: shared != null
                    ? null
                    : NewsMark(
                        standing(row['verified'] == true),
                        news: row['verified'] == true ? News.good : News.calm,
                      ),
                about: [
                  together(strings, [
                    said(strings, row),
                    if (row['since'] case final String since)
                      '${strings('legal.compliance.party.since')} ${isolated(formats.date(since))}',
                  ]),
                  if (row['verified'] == true) verified(row),
                ].where((line) => line.isNotEmpty).join('\n'),
                beneath: mapOrNull(row['listed']) == null
                    ? null
                    : ListedMark(
                        mapOf(row['listed']),
                        entity: desk.entityId,
                        auth: desk.auth,
                        filters: desk.filters,
                      ),
              ),
          ],
        ),
        if (documents.isNotEmpty)
          RowPanel(
            title: strings('legal.compliance.party.documents'),
            children: [
              for (final row in documents)
                EntryRow(
                  name: row['withheld'] == true
                      ? strings('legal.compliance.evidence.titleWithheld')
                      : isolated(said(strings, row, 'title')),
                  figureText: switch (row['expires_on']) {
                    final String on => farOff(strings, daysUntil(on)),
                    _ => null,
                  },
                  about: together(strings, [
                    strings('legal.compliance.evidence.version', {
                      'n': formats.count(countOf(row['version'])),
                    }),
                    if (row['expires_on'] case final String on)
                      '${strings('legal.compliance.registration.until')} ${isolated(formats.date(on))}'
                    else
                      strings('legal.compliance.registration.noEnd'),
                  ]),
                ),
            ],
          ),
      ],
    );
  }
}

/// What the approved rules ask the business to hold, beside what it holds.
///
/// A thing that cannot be told is a row of its own kind. It is not counted as held because nobody
/// found it missing, nor as missing because nobody could look.
class _Held extends StatelessWidget {
  const _Held(this.desk, this.area, this.states);

  final ComplianceDesk desk;
  final Json area;
  final List<Json> states;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(area['required_and_held']);

    News newsAt(Json row) => row['state'] == 'unknown' ? News.calm : newsOf(row['state']);
    // What is missing first, then what cannot be told, then what is held.
    final order = [...rows]..sort((a, b) => _rank(newsAt(a)).compareTo(_rank(newsAt(b))));

    return RowPanel(
      title: strings('legal.compliance.held.title'),
      about: strings(rows.isEmpty ? 'legal.compliance.held.none' : 'legal.compliance.held.about'),
      children: [
        if (rows.length > 1)
          ExcludeSemantics(
            child: InHue(
              (hues) => hues.teal,
              child: WayMarks([
                for (final row in order)
                  switch (newsAt(row)) {
                    News.good => 'done',
                    News.critical || News.watch => 'failed',
                    _ => 'open',
                  },
              ], high: 24),
            ),
          ),
        for (final row in order)
          EntryRow(
            name: said(strings, row),
            state: NewsMark(wordFor(strings, states, row['state']), news: newsAt(row)),
            about: [
              together(strings, [
                said(strings, row['jurisdiction'], 'name'),
                said(strings, row, 'because_label'),
              ]),
              if (rowsOf(row['records']).isEmpty) strings('legal.compliance.held.nothing'),
            ].where((line) => line.isNotEmpty).join('\n'),
            goesOn: row['requirement_id'] != null,
            onTap: row['requirement_id'] == null
                ? null
                : () => openRequirement(
                    context,
                    desk,
                    row['requirement_id'],
                    area: said(strings, area),
                  ),
            beneath: rowsOf(row['records']).isEmpty
                ? null
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      for (final record in rowsOf(row['records'])) _record(context, row, record),
                    ],
                  ),
          ),
      ],
    );
  }

  static int _rank(News news) => switch (news) {
    News.critical || News.watch => 0,
    News.good => 2,
    _ => 1,
  };

  Widget _record(BuildContext context, Json row, Json record) {
    final strings = Strings.of(context);
    final lacking = listOf(row['lacking']).contains(record['id']);

    return LinkLine(
      lacking
          ? '${strings('legal.compliance.held.notIn')} ${isolated(said(strings, record))}'
          : isolated(said(strings, record)),
      () => openEntry(context, desk, record['id']),
      below: record['ends_on'] == null || lacking
          ? null
          : DateDue('${record['ends_on']}', what: strings('legal.compliance.date.ends_on')),
    );
  }
}

/// What each market asks of whoever sells in it, one kind of source at a time.
///
/// A market nobody has approved a rule for is a line that says so. Left out, it would read as a
/// place where nothing is owed.
class _Markets extends StatelessWidget {
  const _Markets(this.area, this.statuses);

  final Json area;
  final List<Json> statuses;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowsCard(
      title: strings('legal.compliance.markets.title'),
      note: strings('legal.compliance.markets.about'),
      rows: [
        for (final market in rowsOf(area['coverage']))
          RowTile(
            title: said(strings, market['jurisdiction'], 'name'),
            lines: [
              for (final source in rowsOf(market['by_source']))
                '${said(strings, source)}: ${standingWords(strings, formatsOf(context), SourceGroup.counted(source, statuses), statuses)}',
              if (market['state'] != 'covered' ||
                  rowsOf(market['by_source'])
                      .every((source) => source['source_class'] != 'statute'))
                _unknown(strings, formatsOf(context), market),
            ],
          ),
      ],
    );
  }

  /// What is not known of a market's law, whatever a contract there asks for.
  static String _unknown(Strings strings, Formats formats, Json market) => [
    strings(
      'legal.compliance.markets.${market['state'] == 'covered' ? 'notListed' : market['state']}',
    ),
    if (countOf(market['drafts']) case final drafts when drafts > 0)
      strings('legal.compliance.markets.drafts', {'n': formats.count(drafts)}),
  ].join(' ');
}

/// Which invoices of the period carry what an approved rule asks an invoice to carry.
///
/// Nothing here is cleared: no invoice goes to a tax authority from this platform, and a complete
/// one is only complete.
class _Invoices extends StatelessWidget {
  const _Invoices(this.desk, this.area, this.period);

  final ComplianceDesk desk;
  final Json area;
  final FilingPeriod period;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: () => desk.repository.invoiceReadiness(from: period.from, to: period.to),
    panel: true,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final formats = formatsOf(context);
      final small = Theme.of(context).textTheme.bodySmall;
      final data = mapOf(answer['data']);
      final mandates = rowsOf(data['mandates']);
      final fields = [...rowsOf(data['fields'])]..sort((a, b) => _open(a).compareTo(_open(b)));
      final ready = Metric.from(data['ready']);
      final checked = countOf(data['checked']);
      final share = ready.isAvailable && checked > 0 ? countOf(ready.raw) * 100 / checked : null;
      final names = {for (final field in fields) field['field']: said(strings, field)};
      final invoices = mapOf(data['invoices']);
      final short = rowsOf(invoices['data']);
      String word(String key, [Map<String, Object?>? args]) =>
          strings('legal.compliance.invoice.$key', args);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          PartLead(
            title: word('ready'),
            answer: Figure(ready, kind: MetricKind.count, size: FigureSize.lead),
            beneath: [
              if (share != null)
                InHue((hues) => hues.teal, child: ShareDots(share, says: word('ready'))),
              SmallWords([
                if (!ready.isAvailable)
                  ready.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
                formats.range('${data['from']}', '${data['to']}'),
                if (data['checked'] != null)
                  strings.plural('legal.compliance.invoice.checked', countOf(data['checked'])),
                for (final (key, fact) in const [
                  ('leftOut', 'companies_not_verified'),
                  ('withheld', 'withheld_companies'),
                ])
                  if (countOf(data[fact]) case final n when n > 0)
                    strings.plural('legal.compliance.invoice.$key', n),
              ]),
            ],
          ),
          _details(context, fields, countOf(data['checked'])),
          if (mandates.isNotEmpty)
            RowsCard(
              title: word('mandates'),
              rows: [
                for (final one in mandates)
                  RowTile(
                    title: said(strings, one, 'title'),
                    chips: [
                      StateChip(
                        strings('legal.compliance.applies.${one['applicability']}'),
                        signalOf(one['applicability']),
                      ),
                    ],
                    lines: [
                      together(strings, [
                        said(strings, one['jurisdiction'], 'name'),
                        if (one['in_force_from'] case final String on)
                          word('inForceFrom', {'date': formats.date(on)}),
                      ]),
                    ],
                    onTap: () => openRequirement(
                      context,
                      desk,
                      one['requirement_id'],
                      area: said(strings, area),
                    ),
                  ),
              ],
            ),
          if (countOf(invoices['total']) case final total when total > 0)
            FirstFew(
              count: short.length,
              most: 8,
              builder: (context, shown, more) => RowsCard(
                title: word('short'),
                rows: [
                  for (final row in short.take(shown))
                    RowTile(
                      title: isolated('${row['number']}'),
                      lines: [
                        together(strings, [
                          formats.date('${row['date']}'),
                          mapOf(row['company'])['name'],
                        ]),
                        strings('legal.compliance.countOf', {
                          'what': word('missing'),
                          'n': formats.list([
                            for (final key in [
                              ...listOf(row['blank']),
                              ...listOf(row['not_known']),
                            ])
                              names[key] ?? '$key',
                          ]),
                        }),
                      ],
                    ),
                ],
                foot: [
                  ...more,
                  if (total > short.length)
                    ProseText(
                      word('firstOf', {
                        'shown': formats.count(short.length),
                        'n': formats.count(total),
                      }),
                      style: small,
                    ),
                ],
              ),
            ),
        ],
      );
    },
  );

  /// The details an invoice leaves open, each against all that were read, and those no invoice lacks in one line.
  Widget _details(BuildContext context, List<Json> fields, int checked) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key) => strings('legal.compliance.invoice.$key');
    String isAsked(Json field) => strings('legal.compliance.countOf', {
      'what': word('required'),
      'n': word(
        'isRequired.${switch (field['required']) {
          true => 'yes',
          false => 'no',
          _ => 'unknown',
        }}',
      ),
    });
    String counted(String key, int n) =>
        strings('legal.compliance.countOf', {'what': word(key), 'n': formats.count(n)});
    // Nothing was read where nobody may read it, and that is not nought.
    bool isWhole(Json field) => field['blank'] != null && _open(field) == 0;
    final whole = fields.where(isWhole).toList();

    Widget row(Json field) => EntryRow(
      name: said(strings, field),
      about: isAsked(field),
      figureText: isWhole(field) || field['blank'] == null
          ? null
          : countOf(field['blank']) > 0
          ? counted('blank', countOf(field['blank']))
          : counted('notKnown', countOf(field['not_known'])),
      beneath: isWhole(field) || field['blank'] == null
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (countOf(field['blank']) > 0 && countOf(field['not_known']) > 0)
                  SmallWords([counted('notKnown', countOf(field['not_known']))]),
                ExcludeSemantics(
                  child: InHue(
                    (hues) => field['required'] == true ? hues.coral : hues.amber,
                    child: Bullet(
                      value: _open(field).toDouble(),
                      of: checked.toDouble(),
                      isNotYet: countOf(field['blank']) == 0,
                    ),
                  ),
                ),
              ],
            ),
    );

    return RowPanel(
      title: word('fields'),
      about: fields.any((field) => field['required'] == null) ? word('unknownRequired') : null,
      children: [
        for (final field in fields.reversed)
          if (!isWhole(field)) row(field),
        if (whole.isNotEmpty)
          CalmLine(
            counted('blank', 0),
            [for (final field in whole) said(strings, field)],
            [for (final field in whole) row(field)],
          ),
      ],
    );
  }

  /// How many invoices leave a detail open, so that the ones to deal with come first.
  static int _open(Json field) => countOf(field['blank']) + countOf(field['not_known']);
}

/// Disputes and proceedings that are still open, with the day each has to be answered by.
class _Cases extends StatelessWidget {
  const _Cases(this.desk, this.area);

  final ComplianceDesk desk;
  final Json area;

  @override
  Widget build(BuildContext context) {
    final facts = mapOf(mapOf(area['on_file'])['cases']);

    return AsyncSection<Json>(
      load: desk.repository.cases,
      panel: true,
      builder: (context, answer) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);
        final rows = rowsOf(answer['data']);
        final late = <Json>[], ahead = <Json>[];
        for (final row in rows) {
          (switch (row['action_deadline']) {
            final String on when daysUntil(on) < 0 => late,
            _ => ahead,
          }).add(row);
        }
        String next(String key, Object? on) => strings('legal.compliance.case.$key', {
          'date': on == null ? strings('legal.compliance.notRecorded') : formats.date('$on'),
        });
        Widget part(List<Json> rows, Cuts? grip) =>
            _CasesPart(rows, isLate: identical(rows, late), grip: grip);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            ...gripped(
              context,
              above: (grip) => PartLead(
                title: strings('legal.compliance.case.open'),
                grip: grip,
                answer: LeadCount(countOf(facts['open'])),
                beneath: [
                  Builder(
                    builder: (context) => DuesDrawn([
                      for (final row in rows)
                        if (row['action_deadline'] case final String on)
                          {
                            'title': row['masked'] == true
                                ? strings('legal.compliance.case.withheld')
                                : said(strings, row, 'title'),
                            'days_left': daysUntil(on),
                            'overdue': daysUntil(on) < 0,
                          },
                    ], leads: false),
                  ),
                  Builder(
                    builder: (context) => LinkLine(
                      strings('legal.modules.cases'),
                      () => desk.open(context, LegalModule.cases.screen(desk.auth, desk.filters)),
                    ),
                  ),
                ],
                foot: [
                  next('nextHearing', facts['next_hearing_on']),
                  next('nextDeadline', facts['next_deadline']),
                ].join('\n'),
              ),
              below: (grip) => part(late.isEmpty ? ahead : late, grip),
            ),
            if (late.isNotEmpty && ahead.isNotEmpty) part(ahead, null),
          ],
        );
      },
    );
  }
}

/// The cases whose day to answer has passed, on coral, or those that still have one.
class _CasesPart extends StatelessWidget {
  const _CasesPart(this.rows, {required this.isLate, this.grip});

  final List<Json> rows;
  final bool isLate;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: isLate ? (hues) => hues.coral : null,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);
        String day(String key, String on) => strings('legal.compliance.countOf', {
          'what': strings('legal.compliance.case.$key'),
          'n': formats.date(on),
        });

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                strings(isLate ? 'legal.compliance.due.passed' : 'legal.compliance.case.list'),
              ),
            ),
            if (rows.isEmpty)
              ProseText(strings('legal.compliance.case.none'), style: context.type.bodyMedium),
            for (final row in rows)
              EntryRow(
                name: row['masked'] == true
                    ? strings('legal.compliance.case.withheld')
                    : isolated(said(strings, row, 'title')),
                figureText: switch (row['action_deadline']) {
                  final String on => farOff(strings, daysUntil(on)),
                  _ => null,
                },
                about: [
                  if (row['action_deadline'] case final String on)
                    day('answerBy', on)
                  else
                    strings('legal.compliance.countOf', {
                      'what': strings('legal.compliance.case.answerBy'),
                      'n': strings('legal.compliance.notRecorded'),
                    }),
                  if (row['hearing_on'] case final String on) day('hearing', on),
                  together(strings, [
                    said(strings, row, 'jurisdiction'),
                    strings('legal.compliance.ownedBy', {
                      'name': row['responsible'] == null
                          ? strings('legal.compliance.nobody')
                          : isolated('${row['responsible']}'),
                    }),
                  ]),
                ].join('\n'),
              ),
          ],
        );
      },
    ),
  );
}

/// The changes in official texts that wait for a person, each opening on what is different.
Future<Json> _changesFor(Desk law, Json area) =>
    law.law.changes(state: 'open', module: '${area['key']}');

List<Widget> _changeRows(BuildContext context, ComplianceDesk desk, Desk law, Json answer) => [
  for (final change in rowsOf(answer['data']))
    ChangeRow(
      change,
      onTap: () => desk.open(context, ChangeScreen(desk: law, id: idOf(change['id']))),
    ),
];

/// Every official text that no longer reads as it did when it was approved.
class _Changes extends StatelessWidget {
  const _Changes(this.desk, this.area);

  final ComplianceDesk desk;
  final Json area;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: () => _changesFor(desk.center, area),
    panel: true,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final rows = _changeRows(context, desk, desk.center, answer);
      final meta = mapOf(answer['meta']);
      final unread = countOf(meta['unread']);
      // Read by somebody, and waiting for whoever may decide.
      final read = countOf(meta['total']) - unread;

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          PartLead(
            title: strings('legal.compliance.change.waiting'),
            answer: LeadCount(unread),
            beneath: [
              SmallWords([
                if (read > 0) strings.plural('legal.compliance.change.read', read),
                strings('legal.compliance.change.notAFinding'),
              ]),
              Builder(
                builder: (context) => LinkLine(
                  strings('legal.compliance.change.review'),
                  () => desk.open(context, LegalModule.sources.screen(desk.auth, desk.filters)),
                ),
              ),
            ],
          ),
          if (rows.isNotEmpty) Panel(title: strings('legal.compliance.change.list'), rows: rows),
        ],
      );
    },
  );
}

/// The official texts that the rules of one area quote and that no longer read as they did. The
/// page of that area says nothing of them while none has changed.
class LawChanged extends StatelessWidget {
  const LawChanged(this.desk, this.area, {super.key});

  final ComplianceDesk desk;
  final Json area;

  @override
  Widget build(BuildContext context) => OptionalPart(
    title: Strings.of(context)('legal.compliance.change.ofItsRules'),
    note: Strings.of(context)('legal.compliance.change.notAFinding'),
    load: () => _changesFor(desk.center, area),
    rows: (context, answer) => _changeRows(context, desk, desk.center, answer),
  );
}

/// What the approved law, the approved rules and the entity's own papers say about a word.
///
/// Every passage carries where it came from. What was not searched is listed with the answer,
/// because "nothing found" is only as good as what was looked through.
class _Knowledge extends StatefulWidget {
  const _Knowledge(this.desk);

  final ComplianceDesk desk;

  @override
  State<_Knowledge> createState() => _KnowledgeState();
}

class _KnowledgeState extends State<_Knowledge> {
  String _words = '';

  /// The words the answer on screen is about, which are not always the ones being typed.
  String _looked = '';

  /// One letter is in every passage there is.
  bool get _enough => _words.trim().length > 1;

  void _look() => setState(() => _looked = _words.trim());

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        TextField(
          textInputAction: TextInputAction.search,
          textDirection: _words.trim().isEmpty ? null : directionOf(_words),
          decoration: InputDecoration(labelText: strings('legal.compliance.knowledge.ask')),
          onChanged: (written) => setState(() => _words = written),
          onSubmitted: (_) => _enough ? _look() : null,
        ),
        FilledButton(
          onPressed: _enough ? _look : null,
          child: Text(strings('legal.compliance.knowledge.look')),
        ),
        if (_looked.isEmpty)
          StateBlock(
            state: LoadState.empty,
            title: strings('legal.compliance.knowledge.startTitle'),
            body: strings('legal.compliance.knowledge.start'),
          )
        else
          AsyncSection<Json>(
            key: ValueKey(_looked),
            load: () => widget.desk.repository.knowledge(_looked),
            builder: (context, answer) => _found(context, mapOf(answer['data'])),
          ),
      ],
    );
  }

  Widget _found(BuildContext context, Json found) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);
    final law = rowsOf(found['law']);
    final rules = rowsOf(found['rules']);
    final documents = rowsOf(found['documents']);
    final unread = rowsOf(found['not_searched']);

    String version(Json one) => one['version'] == null
        ? ''
        : strings('legal.compliance.knowledge.version', {'version': one['version']});

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (law.isEmpty && rules.isEmpty && documents.isEmpty)
          StateBlock(
            state: LoadState.empty,
            title: strings('legal.compliance.knowledge.nothing', {'words': isolated(_looked)}),
            body: strings('legal.compliance.knowledge.nothingBody'),
          ),
        if (law.isNotEmpty)
          RowsCard(
            title: strings('legal.compliance.knowledge.law'),
            rows: [
              for (final one in law)
                RowTile(
                  title: isolated(said(strings, one, 'source')),
                  onTap: () => widget.desk.open(
                    context,
                    SourceScreen(desk: widget.desk.center, id: idOf(one['source_id'])),
                  ),
                  chips: [
                    if (one['in_force'] != true)
                      StateChip(strings('legal.compliance.knowledge.notInForce'), Signal.warning),
                  ],
                  children: [
                    Text(
                      '${one['passage']}',
                      textDirection: directionOf('${one['passage']}'),
                      style: text.bodyMedium?.copyWith(color: colors.text),
                    ),
                    if (one['is_a_translation'] == true)
                      ProseText(
                        strings('legal.compliance.knowledge.translation'),
                        style: text.bodySmall?.copyWith(color: colors.warning),
                      ),
                    ProseText(
                      together(strings, [
                        said(strings, one, 'authority'),
                        said(strings, one['jurisdiction'], 'name'),
                        one['document'],
                        one['section'],
                        version(one),
                      ]),
                      style: text.bodySmall,
                    ),
                    ProseText(
                      together(strings, [
                        daysCovered(strings, one['effective_from'], one['effective_to']),
                        if (one['published_on'] case final String day)
                          strings('legal.compliance.knowledge.published', {
                            'date': formatsOf(context).date(day),
                          }),
                      ]),
                      style: text.bodySmall,
                    ),
                    ProseText(
                      howChecked(strings, one),
                      style: text.bodySmall?.copyWith(
                        color: one['is_verified'] == true ? null : colors.warning,
                      ),
                    ),
                    for (final part in besideTheWords(strings, one))
                      ProseText('${part.title}: ${isolated(part.words)}', style: text.bodySmall),
                    if (one['url'] case final String url)
                      SelectableText(
                        url,
                        textDirection: TextDirection.ltr,
                        style: text.bodySmall?.copyWith(color: colors.brand),
                      ),
                  ],
                ),
            ],
          ),
        if (rules.isNotEmpty)
          RowsCard(
            title: strings('legal.compliance.knowledge.rules'),
            rows: [
              for (final one in rules)
                RowTile(
                  title: isolated(said(strings, one, 'title')),
                  lines: [
                    together(strings, [
                      said(strings, one['jurisdiction'], 'name'),
                      version(one),
                      if (one['effective_from'] case final String from)
                        strings('legal.compliance.knowledge.from', {
                          'date': formatsOf(context).date(from),
                        }),
                    ]),
                  ],
                ),
            ],
          ),
        if (documents.isNotEmpty)
          RowsCard(
            title: strings('legal.compliance.knowledge.documents'),
            rows: [
              for (final one in documents)
                RowTile(
                  title: one['withheld'] == true
                      ? strings('legal.compliance.evidence.titleWithheld')
                      : isolated(said(strings, one, 'title')),
                  quiet: one['withheld'] == true,
                ),
            ],
          ),
        if (unread.isNotEmpty)
          RowsCard(
            title: strings('legal.compliance.knowledge.notSearched'),
            head: [
              for (final one in unread)
                ProseText('${one[strings.isArabic ? 'ar' : 'en']}', style: text.bodySmall),
            ],
          ),
      ],
    );
  }
}
