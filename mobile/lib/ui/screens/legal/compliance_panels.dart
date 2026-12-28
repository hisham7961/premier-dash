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
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'change_screen.dart';
import 'compliance_checks.dart';
import 'compliance_lists.dart';
import 'compliance_pieces.dart';
import 'compliance_register.dart';
import 'compliance_reports.dart';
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
    final text = Theme.of(context).textTheme;
    final regime = mapOf(mapOf(area['on_file'])['regime']);
    final registers = rowsOf(area['registers']);
    final kind = registers.where((one) => one['key'] == 'regime_determination').firstOrNull;
    final undetermined = regime['state'] == 'undetermined';

    return SectionCard(
      title: strings('legal.compliance.regime.title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 8,
        children: [
          StateChip(said(strings, regime), signalOf(regime['state'])),
          for (final words in [
            said(strings, regime, 'basis'),
            if (regime['determined_on'] case final String on)
              strings('legal.compliance.regime.determined', {
                'name': regime['determined_by'] == null
                    ? strings('legal.compliance.nobody')
                    : isolated('${regime['determined_by']}'),
                'date': formatsOf(context).date(on),
              }),
            if (undetermined) strings('legal.compliance.regime.notGuessed'),
            if (regime['rules_available'] != true) strings('legal.compliance.regime.noRules'),
          ])
            if (words.isNotEmpty) ProseText(words, style: text.bodyMedium),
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

    return RowsCard(
      title: strings('legal.compliance.registration.title'),
      empty: strings('legal.compliance.registration.none'),
      rows: [
        for (final row in rowsOf(mapOf(area['on_file'])['registrations']))
          if (saidOf(strings, row['withheld_because']) case final why?)
            // One for a tax, withheld from this reader. Nobody is said to have left anything out.
            RowTile(
              title: said(strings, row),
              quiet: true,
              chips: [StateChip(strings('legal.compliance.withheld'), Signal.none)],
              lines: [why],
            )
          else
            RowTile(
              title: said(strings, row),
              chips: [
                if (row['lapsed'] == true)
                  StateChip(strings('legal.compliance.registration.lapsed'), Signal.danger),
                Text(
                  '${row['number'] ?? strings('legal.compliance.notRecorded')}',
                  style: Theme.of(context).textTheme.bodyMedium,
                  // A number that starts with digits would otherwise run the other way in Arabic.
                  textDirection: row['number'] == null ? null : TextDirection.ltr,
                ),
              ],
              lines: [
                together(strings, [
                  said(strings, row['jurisdiction'], 'name'),
                  said(strings, row, 'authority'),
                  if (row['registered_on'] case final String on)
                    '${strings('legal.compliance.registration.from')} ${formats.date(on)}',
                ]),
                if (row['ends_on'] == null) strings('legal.compliance.registration.noEnd'),
              ],
              children: [
                if (row['ends_on'] case final String on)
                  DateDue(on, what: strings('legal.compliance.registration.until')),
              ],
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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: strings('legal.compliance.party.title'),
          empty: strings('legal.compliance.party.none'),
          rows: [
            for (final row in rowsOf(file['parties']))
              RowTile(
                title: row['withheld'] == true
                    ? strings('legal.compliance.nameWithheld')
                    : isolated('${row['name']}'),
                quiet: row['withheld'] == true,
                chips: [
                  row['verified'] == true
                      ? StateChip(strings('legal.compliance.party.isVerified'), Signal.positive)
                      : StateChip(strings('legal.compliance.party.notVerified'), Signal.info),
                  Text(said(strings, row), style: Theme.of(context).textTheme.bodySmall),
                ],
                lines: [
                  if (row['since'] case final String since)
                    '${strings('legal.compliance.party.since')} ${formats.date(since)}',
                  if (row['verified'] == true) verified(row),
                ],
                children: [
                  if (mapOrNull(row['listed']) case final mark?)
                    ListedMark(mark, entity: desk.entityId, auth: desk.auth, filters: desk.filters),
                ],
              ),
          ],
        ),
        if (documents.isNotEmpty)
          RowsCard(
            title: strings('legal.compliance.party.documents'),
            rows: [
              for (final row in documents)
                RowTile(
                  title: row['withheld'] == true
                      ? strings('legal.compliance.evidence.titleWithheld')
                      : isolated(said(strings, row, 'title')),
                  quiet: row['withheld'] == true,
                  lines: [
                    strings('legal.compliance.evidence.version', {
                      'n': formats.count(countOf(row['version'])),
                    }),
                    if (row['expires_on'] == null) strings('legal.compliance.registration.noEnd'),
                  ],
                  children: [
                    if (row['expires_on'] case final String on)
                      DateDue(on, what: strings('legal.compliance.registration.until')),
                  ],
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

    return RowsCard(
      title: strings('legal.compliance.held.title'),
      note: strings(rows.isEmpty ? 'legal.compliance.held.none' : 'legal.compliance.held.about'),
      rows: [
        for (final row in rows)
          RowTile(
            title: said(strings, row),
            chips: [
              StateChip(
                wordFor(strings, states, row['state']),
                row['state'] == 'unknown' ? Signal.info : signalOf(row['state']),
              ),
              Text(
                said(strings, row['jurisdiction'], 'name'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ],
            lines: [
              said(strings, row, 'because_label'),
              if (rowsOf(row['records']).isEmpty) strings('legal.compliance.held.nothing'),
            ],
            onTap: row['requirement_id'] == null
                ? null
                : () => openRequirement(
                    context,
                    desk,
                    row['requirement_id'],
                    area: said(strings, area),
                  ),
            children: [for (final record in rowsOf(row['records'])) _record(context, row, record)],
          ),
      ],
    );
  }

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
      final fields = [...rowsOf(data['fields'])]..sort((a, b) => _open(b).compareTo(_open(a)));
      final names = {for (final field in fields) field['field']: said(strings, field)};
      final invoices = mapOf(data['invoices']);
      final short = rowsOf(invoices['data']);
      String word(String key, [Map<String, Object?>? args]) =>
          strings('legal.compliance.invoice.$key', args);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          LeadFigure(
            label: word('ready'),
            metric: Metric.from(data['ready']),
            kind: MetricKind.count,
            scope: [
              Text(formats.range('${data['from']}', '${data['to']}') ?? '', style: small),
              if (data['checked'] != null)
                ProseText(
                  strings.plural('legal.compliance.invoice.checked', countOf(data['checked'])),
                  style: small,
                ),
              for (final (key, fact) in const [
                ('leftOut', 'companies_not_verified'),
                ('withheld', 'withheld_companies'),
              ])
                if (countOf(data[fact]) case final n when n > 0)
                  ProseText(strings.plural('legal.compliance.invoice.$key', n), style: small),
            ],
          ),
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
          FirstFew(
            count: fields.length,
            most: 6,
            builder: (context, shown, more) => RowsCard(
              title: word('fields'),
              note: fields.any((field) => field['required'] == null)
                  ? word('unknownRequired')
                  : null,
              rows: [
                for (final field in fields.take(shown))
                  RowTile(
                    title: said(strings, field),
                    lines: [
                      together(strings, [
                        for (final (what, n) in [
                          (
                            'required',
                            word(
                              'isRequired.${switch (field['required']) {
                                true => 'yes',
                                false => 'no',
                                _ => 'unknown',
                              }}',
                            ),
                          ),
                          // Nothing was read where nobody may read it, and that is not nought.
                          if (field['blank'] != null)
                            ('blank', formats.count(countOf(field['blank']))),
                          if (countOf(field['not_known']) case final n when n > 0)
                            ('notKnown', formats.count(n)),
                        ])
                          strings('legal.compliance.countOf', {'what': word(what), 'n': n}),
                      ]),
                    ],
                  ),
              ],
              foot: more,
            ),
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
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final facts = mapOf(mapOf(area['on_file'])['cases']);
    final small = Theme.of(context).textTheme.bodySmall;

    ProseText next(String key, Object? on) => ProseText(
      strings('legal.compliance.case.$key', {
        'date': on == null ? strings('legal.compliance.notRecorded') : formats.date('$on'),
      }),
      style: small,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: strings('legal.compliance.case.open'),
          metric: Metric(state: MetricState.ok, raw: '${countOf(facts['open'])}'),
          kind: MetricKind.count,
          scope: [
            next('nextHearing', facts['next_hearing_on']),
            next('nextDeadline', facts['next_deadline']),
          ],
        ),
        AsyncSection<Json>(
          load: desk.repository.cases,
          builder: (context, answer) => RowsCard(
            title: strings('legal.compliance.case.list'),
            empty: strings('legal.compliance.case.none'),
            rows: [
              for (final row in rowsOf(answer['data']))
                RowTile(
                  title: row['masked'] == true
                      ? strings('legal.compliance.case.withheld')
                      : isolated(said(strings, row, 'title')),
                  quiet: row['masked'] == true,
                  lines: [
                    said(strings, row, 'jurisdiction'),
                    if (row['action_deadline'] == null)
                      strings('legal.compliance.countOf', {
                        'what': strings('legal.compliance.case.answerBy'),
                        'n': strings('legal.compliance.notRecorded'),
                      }),
                    if (row['hearing_on'] case final String on)
                      strings('legal.compliance.countOf', {
                        'what': strings('legal.compliance.case.hearing'),
                        'n': formats.date(on),
                      }),
                    strings('legal.compliance.ownedBy', {
                      'name': row['responsible'] == null
                          ? strings('legal.compliance.nobody')
                          : isolated('${row['responsible']}'),
                    }),
                  ],
                  children: [
                    if (row['action_deadline'] case final String on)
                      DateDue(on, what: strings('legal.compliance.case.answerBy')),
                  ],
                ),
            ],
          ),
        ),
      ],
    );
  }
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
      final small = Theme.of(context).textTheme.bodySmall;
      final rows = _changeRows(context, desk, desk.center, answer);
      final meta = mapOf(answer['meta']);
      final unread = countOf(meta['unread']);
      // Read by somebody, and waiting for whoever may decide.
      final read = countOf(meta['total']) - unread;

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          LeadFigure(
            label: strings('legal.compliance.change.waiting'),
            metric: Metric(state: MetricState.ok, raw: '$unread'),
            kind: MetricKind.count,
            scope: [
              if (read > 0)
                ProseText(strings.plural('legal.compliance.change.read', read), style: small),
              ProseText(strings('legal.compliance.change.notAFinding'), style: small),
              LinkLine(
                strings('legal.compliance.change.review'),
                () => desk.open(context, LegalModule.sources.screen(desk.auth, desk.filters)),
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
