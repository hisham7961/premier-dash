/// One transfer pricing file: the argument, what was priced, the rules it answers to, and how far
/// it is from being approved.
///
/// It explains a price that is already in the books. When the books move after it was drawn up it
/// says so, and it is not approved as it stands.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/metrics.dart' show MetricText;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'crossing_screen.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'pricing_acts.dart';
import 'pricing_pieces.dart';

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
      hasSides: true,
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

    final approval = mapOrNull(file['approval']);
    final mayStep = approval == null ? mayWrite : auth.may('tax.review_calculations');
    // It asks for this reader's hand only where a rule wants the file and nobody else is waited for.
    final isMine = draft && mayStep && rules.isNotEmpty && approval?['status'] != 'pending';
    // What it was drawn up on has moved, so it is read afresh before anybody approves it.
    final isStale = file['has_drifted'] == true && mayWrite;

    return [
      ...gripped(
        context,
        above: (grip) => _Lead(file, grip: grip),
        below: (grip) => Tile(
          rank: isMine ? Rank.signal : Rank.usual,
          grip: grip,
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                BesideGrip(
                  grip,
                  child: Headline(strings('legal.crossBorder.pricing.state.${file['state']}')),
                ),
                ProseText(
                  [
                    strings('legal.crossBorder.pricing.version', {'n': file['version']}),
                    strings('legal.crossBorder.pricing.${signed ? 'approvedBy' : 'draftedBy'}', {
                      'who': named(file[signed ? 'approved_by' : 'drafted_by']),
                      'on': formats.date('${file[signed ? 'approved_at' : 'drafted_at']}'),
                    }),
                  ].join('. '),
                  style: context.type.bodyMedium,
                ),
                if (file['has_drifted'] == true) ProseText(said('drifted')),
                if (isMine && isStale) ActRow([acts.change(file).leading]),
                if (draft && rules.isEmpty) ProseText(said('noRules')),
                if (draft)
                  ApprovalStep(
                    auth: auth,
                    filters: filters,
                    approval: approval,
                    may: mayStep,
                    ask: isMine && !isStale ? acts.ask(file).leading : acts.ask(file),
                    carryOut: acts.approve(file, primary: !isStale),
                  ),
                SmallWords([?inLanguage(strings, meta['note'], meta['note_ar'])]),
              ],
            ),
          ),
        ),
        beneath: [
          Tile(
            title: said('argument'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ..._argument(strings, file),
                if ([
                      if (mayWrite && file['state'] != 'superseded') acts.change(file),
                      if (maySave) acts.save(file),
                    ]
                    case final offered when offered.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: Space.two),
                    child: ActRow(offered),
                  ),
              ],
            ),
          ),
          _Priced(
            file,
            open: (id) => CrossingScreen(auth: auth, entity: entity, about: 'documents', id: id),
          ),
          if (rules.isNotEmpty)
            RowPanel(
              title: said('rules'),
              children: [
                for (final rule in rules)
                  EntryRow(
                    name: named(titleOf(strings, rule)),
                    about: [
                      strings('legal.crossBorder.answer.ruleIn', {
                        'place': nameOf(strings, file['jurisdiction']) ?? '',
                        'v': named(rule['version_label']),
                      }),
                      strings('legal.crossBorder.answer.outcome.${rule['says']}'),
                    ].join('\n'),
                  ),
              ],
            ),
          if (versions.length > 1)
            RowPanel(
              title: said('versions'),
              children: [
                for (final one in versions)
                  EntryRow(
                    name: strings('legal.crossBorder.pricing.version', {'n': one['version']}),
                    about: strings('legal.crossBorder.pricing.state.${one['state']}'),
                    goesOn: one['id'] != file['id'],
                    onTap: one['id'] == file['id']
                        ? null
                        : () => openAndReturn(context, _other(one['id'])),
                  ),
              ],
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
      Fact(
        said('about'),
        file['arrangement'] == null ? said('onDealings') : pricingName(strings, file),
      ),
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
      // What the black piece says is not said again; what nobody stated is a gap in the argument.
      if (!PriceInRange.isFor(file))
        fact(
          'range',
          low == null || high == null
              ? null
              : strings('legal.crossBorder.pricing.rangeText', {'low': low, 'high': high}),
        ),
      if (file['tested_result'] == null) fact('result', null),
      if (file['conclusion'] == null) fact('conclusion', null),
    ];
  }
}

/// Where this price stands among those of others, and what was concluded from it.
class _Lead extends StatelessWidget {
  const _Lead(this.file, {this.grip});

  final Json file;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.pricing.$key');

    return Tile(
      title: pricingName(strings, file),
      about: inTurn([
        partyName(strings, file['party']),
        formatsOf(context).range('${file['period_from']}', '${file['period_to']}'),
      ]),
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.sky,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(said('result'), style: context.type.bodySmall),
                  if (PriceInRange.resultOf(file) case final result?)
                    Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: PriceInRange.measureOf(file).digits(result, size: FigureSize.lead),
                    )
                  else
                    LeadWord(said('notStated')),
                ],
              ),
              if (PriceInRange.isFor(file))
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(said('range'), style: context.type.bodySmall),
                    PriceInRange(file, isToldBeside: true),
                  ],
                ),
              if (file['conclusion'] case final conclusion?)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(said('conclusion'), style: context.type.bodySmall),
                    NameText(named(conclusion), style: context.type.bodyLarge),
                  ],
                ),
              if (grip != null) AboveGrip(grip),
            ],
          ),
        ),
      ),
    );
  }
}

/// What was priced: what it adds up to by movement and currency, drawn on one scale where the currency is one, and the
/// entries behind that.
class _Priced extends StatelessWidget {
  const _Priced(this.file, {required this.open});

  final Json file;
  final Widget Function(int document) open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(file['transactions']);
    final totals = rowsOf(file['totals']);
    final left = (file['transactions_left_out'] as num?)?.toInt() ?? 0;
    final currencies = {for (final total in totals) total['currency']};
    String flow(Json one) => strings('legal.crossBorder.flow.${one['flow']}');
    String counted(Json total) =>
        strings.plural('legal.crossBorder.ledger.is', (total['count'] as num).toInt());
    Decimal? sum(Json total) => Decimal.tryParse('${mapOf(total['amount'])['amount']}');

    return Tile(
      title: strings('legal.crossBorder.pricing.transactions'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (rows.isEmpty) Text(strings('legal.crossBorder.pricing.noTransactions')),
            for (final currency in currencies)
              if ([
                    for (final total in totals)
                      if (total['currency'] == currency) total,
                  ]
                  case final under)
                if (under.every((total) => sum(total) != null))
                  Bars(
                    [
                      for (final total in under)
                        Bar(flow(total), sum(total), about: counted(total)),
                    ],
                    measure: Measure(
                      currency: '$currency',
                      decimals: (mapOf(under.first['amount'])['decimals'] as num?)?.toInt(),
                    ),
                  )
                else
                  for (final total in under)
                    EntryRow(
                      name: flow(total),
                      about: counted(total),
                      figure: switch (figureOf(total['amount'])) {
                        final amount? => MetricText(amount),
                        null => null,
                      },
                    ),
            if (rows.isNotEmpty)
              ShortList([
                for (final row in rows)
                  EntryRow(
                    // What was worked out has no name of its own: its movement says what it is.
                    name: row['name'] == null ? flow(row) : named(row['name']),
                    about: together(strings, [
                      if (row['name'] != null) flow(row),
                      formatsOf(context).date('${row['on']}'),
                    ]),
                    figure: switch (figureOf(row['amount'])) {
                      final amount? => MetricText(amount),
                      null => null,
                    },
                    onTap: row['what'] == 'document'
                        ? () => openAndReturn(context, open(idOf(row['id'])))
                        : null,
                  ),
              ]),
            SmallWords([
              if (left > 0) strings.plural('legal.crossBorder.pricing.leftOut', left),
              if (file['amounts_withheld'] == true) strings('legal.shared.amountsWithheld'),
              if (file['estimates_withheld'] == true) strings('legal.shared.estimatesWithheld'),
            ]),
          ],
        ),
      ),
    );
  }
}
