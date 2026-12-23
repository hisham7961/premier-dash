/// One transfer pricing file: the argument, what was priced, the rules it answers to, and how far
/// it is from being approved.
///
/// It explains a price that is already in the books. When the books move after it was drawn up it
/// says so, and it is not approved as it stands.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show FirstFew, StateChip;
import 'crossing_screen.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'pricing_acts.dart';
import 'pricing_files_screen.dart' show pricingName;

class PricingFileScreen extends StatelessWidget {
  const PricingFileScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.entity,
    required this.id,
  });

  final AuthController auth;
  final FiltersController filters;
  final int entity;
  final int id;

  Future<Json> _load() async {
    final answer = await CrossBorderRepository(auth.api, entity).pricingFile(id);

    return {...mapOf(answer['data']), 'meta': answer['meta']};
  }

  PricingFileScreen _other(Object? id) =>
      PricingFileScreen(auth: auth, filters: filters, entity: entity, id: idOf(id));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.crossBorder.tabs.pricing'),
      load: _load,
      words: () async => true,
      notFound: (
        title: strings('legal.crossBorder.pricing.missingTitle'),
        body: strings('legal.crossBorder.pricing.missingBody'),
      ),
      open: _other,
      regions: (context, file, _) => _regions(context, file),
    );
  }

  List<Widget> _regions(BuildContext context, Json file) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final acts = PricingActs(context, auth, filters, entity);
    final mayWrite = auth.may('tax.prepare_calculations');
    final maySave = auth.may('reports.export') && auth.may('finance.view');
    final meta = mapOf(file['meta']);
    final rules = rowsOf(file['rules']);
    final versions = rowsOf(file['versions']);
    final draft = file['state'] == 'draft';
    final signed = file['approved_by'] != null;
    String said(String key) => strings('legal.crossBorder.pricing.$key');

    return [
      RecordHead(title: pricingName(strings, file), lines: [partyName(strings, file['party'])]),
      StandingLead(
        label: strings('legal.shared.standing'),
        standing: strings('legal.crossBorder.pricing.state.${file['state']}'),
        signal: pricingSignal(file['state']),
        why: [
          strings('legal.crossBorder.pricing.version', {'n': file['version']}),
          strings('legal.crossBorder.pricing.${signed ? 'approvedBy' : 'draftedBy'}', {
            'who': named(file[signed ? 'approved_by' : 'drafted_by']),
            'on': formats.date('${file[signed ? 'approved_at' : 'drafted_at']}'),
          }),
        ].join('. '),
        answer: [
          if (draft)
            ApprovalStep(
              auth: auth,
              filters: filters,
              approval: mapOrNull(file['approval']),
              may: file['approval'] == null ? mayWrite : auth.may('tax.review_calculations'),
              ask: acts.ask(file),
              carryOut: acts.approve(file),
            ),
        ],
        notes: [
          if (file['has_drifted'] == true) said('drifted'),
          if (draft && rules.isEmpty) said('noRules'),
          ?inLanguage(strings, meta['note'], meta['note_ar']),
        ],
        facts: [
          Fact(
            said('about'),
            file['arrangement'] == null
                ? said('onDealings')
                : named(mapOf(file['arrangement'])['title']),
          ),
          Fact(
            said('period'),
            formats.range('${file['period_from']}', '${file['period_to']}') ?? '',
          ),
          if (maySave)
            Padding(padding: const EdgeInsets.only(top: 6), child: ActRow([acts.save(file)])),
        ],
      ),
      Panel(
        title: said('argument'),
        rows: [PanelRow(children: _argument(strings, file))],
        foot: mayWrite && file['state'] != 'superseded' ? ActRow([acts.change(file)]) : null,
      ),
      _Priced(
        file,
        open: (id) => CrossingScreen(auth: auth, entity: entity, about: 'documents', id: id),
      ),
      if (rules.isNotEmpty)
        Panel(
          title: said('rules'),
          rows: [
            for (final rule in rules)
              RecordRow(
                title: named(titleOf(strings, rule)),
                lines: [
                  strings('legal.crossBorder.answer.ruleIn', {
                    'place': nameOf(strings, file['jurisdiction']) ?? '',
                    'v': named(rule['version_label']),
                  }),
                  strings('legal.crossBorder.answer.outcome.${rule['says']}'),
                ],
              ),
          ],
        ),
      if (versions.length > 1)
        Panel(
          title: said('versions'),
          rows: [
            for (final one in versions)
              RecordRow(
                title: strings('legal.crossBorder.pricing.version', {'n': one['version']}),
                end: StateChip(
                  strings('legal.crossBorder.pricing.state.${one['state']}'),
                  pricingSignal(one['state']),
                ),
                onTap: one['id'] == file['id']
                    ? null
                    : () => openAndReturn(context, _other(one['id'])),
              ),
          ],
        ),
    ];
  }

  /// The argument as it stands. What nobody stated is said, because a gap is what an adviser looks
  /// for.
  List<Widget> _argument(Strings strings, Json file) {
    String said(String key) => strings('legal.crossBorder.pricing.$key');
    final (low, high) = (
      measured(file['range_low'], file['range_unit']),
      measured(file['range_high'], file['range_unit']),
    );
    final study = mapOrNull(file['benchmark_document']);
    Widget fact(String label, String? value, {String? note}) =>
        Fact(said(label), value ?? said('notStated'), note: note, quiet: value == null);

    return [
      fact(
        'methodLabel',
        file['method'] == null
            ? null
            : strings('legal.crossBorder.pricing.method.${file['method']}'),
        note: file['method_reason'] == null ? null : named(file['method_reason']),
      ),
      fact(
        'testedLabel',
        file['tested_party'] == null
            ? null
            : strings('legal.crossBorder.pricing.tested.${file['tested_party']}'),
      ),
      fact(
        'benchmark',
        file['benchmark_source'] == null ? null : named(file['benchmark_source']),
        note: switch (study) {
          null => null,
          {'masked': true} => strings('legal.shared.withheld'),
          _ => named(titleOf(strings, study)),
        },
      ),
      fact(
        'range',
        low == null || high == null
            ? null
            : strings('legal.crossBorder.pricing.rangeText', {'low': low, 'high': high}),
      ),
      fact('result', measured(file['tested_result'], file['range_unit'])),
      fact('conclusion', file['conclusion'] == null ? null : named(file['conclusion'])),
    ];
  }
}

/// What was priced: what it adds up to by movement and currency, and the entries behind that.
class _Priced extends StatelessWidget {
  const _Priced(this.file, {required this.open});

  final Json file;
  final Widget Function(int document) open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final rows = rowsOf(file['transactions']);
    final left = (file['transactions_left_out'] as num?)?.toInt() ?? 0;

    return Panel(
      title: strings('legal.crossBorder.pricing.transactions'),
      rows: [
        if (rows.isEmpty) NothingYet(strings('legal.crossBorder.pricing.noTransactions')),
        for (final total in rowsOf(file['totals']))
          PanelRow(
            children: [
              FigureRow(
                start: Text(
                  strings('legal.crossBorder.flow.${total['flow']}'),
                  style: theme.textTheme.bodyLarge,
                ),
                end: switch (figureOf(total['amount'])) {
                  final amount? => MetricText(amount, strong: true),
                  null => const SizedBox.shrink(),
                },
              ),
              ProseText(
                strings.plural('legal.crossBorder.ledger.is', (total['count'] as num).toInt()),
                style: theme.textTheme.bodySmall,
              ),
            ],
          ),
        if (rows.isNotEmpty)
          FirstFew(
            count: rows.length,
            most: 5,
            builder: (context, shown, more) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (index, row) in rows.take(shown).indexed) ...[
                  if (index > 0) const Divider(),
                  RecordRow(
                    // What was worked out has no name of its own: its movement says what it is.
                    title: row['name'] == null
                        ? strings('legal.crossBorder.flow.${row['flow']}')
                        : named(row['name']),
                    end: switch (figureOf(row['amount'])) {
                      final amount? => MetricText(amount),
                      null => null,
                    },
                    lines: [
                      together(strings, [
                        if (row['name'] != null) strings('legal.crossBorder.flow.${row['flow']}'),
                        formatsOf(context).date('${row['on']}'),
                      ]),
                    ],
                    onTap: row['what'] == 'document'
                        ? () => openAndReturn(context, open(idOf(row['id'])))
                        : null,
                  ),
                ],
                ...more,
              ],
            ),
          ),
        if ([
              if (left > 0) strings.plural('legal.crossBorder.pricing.leftOut', left),
              if (file['amounts_withheld'] == true) strings('legal.shared.amountsWithheld'),
              if (file['estimates_withheld'] == true) strings('legal.shared.estimatesWithheld'),
            ]
            case final notes when notes.isNotEmpty)
          PanelRow(
            children: [for (final note in notes) ProseText(note, style: theme.textTheme.bodySmall)],
          ),
      ],
    );
  }
}
