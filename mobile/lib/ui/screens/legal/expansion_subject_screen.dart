/// What every place of a study answers on one subject: the answer, what it rests on, and where it
/// was read.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/planning_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'common_asks.dart' show Asking;
import 'expansion_forms.dart';
import 'expansion_next.dart' show TextOnFile;
import 'expansion_words.dart';
import 'form_asks.dart';
import 'law_pieces.dart' show intoRule;
import 'paper_pieces.dart';
import 'risk_words.dart';
import 'scenario_tables.dart' show whyNot;

class ExpansionSubjectScreen extends StatelessWidget {
  const ExpansionSubjectScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.study,
    required this.subject,
    required this.first,
    required this.onRecorded,
    this.on,
  });

  final AuthController auth;
  final FiltersController filters;
  final Json study;
  final String subject;

  /// The comparison it was opened from, and the day its rules were read for where one was chosen.
  final Json first;
  final String? on;

  /// Something was written down, so the page behind this one has to ask again.
  final Future<void> Function() onRecorded;

  bool _can(String permission) => auth.user?.can(permission) ?? false;

  /// Taxes are the rules' to state. An amount this reader cannot see is not theirs to write over.
  bool _writable(Json row) =>
      _can('legal.manage_jurisdictions') &&
      row['group'] != 'tax' &&
      (row['shape'] != 'money' || _can('legal.view_financial_exposure'));

  Future<Object?> _write(BuildContext context, Json place, Json cell) => sheetOf(
    context,
    () => findingChoices(auth.api),
    (choices) => findingSheet(
      Asking(context, auth),
      auth.api,
      choices,
      places: [place],
      currency: '${study['reporting_currency']}',
      seesCosts: _can('legal.view_financial_exposure'),
      cell: cell,
    ),
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('legal.expansion.title'))),
      body: SectionedPage(
        child: AsyncSection<Json>(
          initial: first,
          load: () => ExpansionRepository(auth.api).comparison(idOf(study['id']), on: on),
          builder: (context, comparison) {
            final row = rowsOf(comparison['dimensions'])
                .firstWhere((row) => row['dimension'] == subject);
            final writable = _writable(row);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                RecordHead(
                  title: subjectName(strings, row),
                  lines: [
                    wordsOf(strings, study, 'title'),
                    if (comparedIn(comparison).length > 1) apartFrom(strings, row),
                    onlyPotential(strings, row),
                  ],
                ),
                for (final place in comparedIn(comparison))
                  _Place(
                    cellOf(row, place),
                    desk: Desk(auth: auth, filters: filters, entity: const {}),
                    place: wordsOf(strings, place, 'name') ?? '',
                    foot: writable
                        ? ActRow(
                            [
                              RecordAct(
                                strings(
                                  isFound(cellOf(row, place))
                                      ? 'legal.expansion.correct'
                                      : 'legal.expansion.record',
                                ),
                                () => _write(context, place, cellOf(row, place)),
                              ),
                            ],
                            done: (_) async {
                              sayDone(context, strings('legal.expansion.form.recorded'));
                              await Future.wait([SectionedPage.refresh(context), onRecorded()]);
                            },
                          )
                        : null,
                  ),
              ],
            );
          },
        ),
      ),
    );
  }
}

/// One place's answer whole.
class _Place extends StatelessWidget {
  const _Place(this.cell, {required this.desk, required this.place, required this.foot});

  final Json cell;
  final Desk desk;
  final String place;
  final Widget? foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;

    if (!isAnswered(cell)) {
      return Panel(
        title: isolated(place),
        rows: [
          PanelRow(children: [Text(nothingIn(strings, cell), style: small)]),
        ],
        foot: foot,
      );
    }

    final parts = partsOf(cell);
    final facts = _facts(strings);

    return Panel(
      title: isolated(place),
      rows: [
        PanelRow(children: _answer(context, strings)),
        for (final part in parts) _part(context, strings, part),
        for (final (at, step) in stepsOf(cell).indexed) _step(context, strings, at + 1, step),
        for (final risk in risksOf(cell)) _risk(context, strings, risk),
        if (facts.isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 5, 16, 7),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (label, says) in facts) Fact(label, says),
                if (mapOrNull(cell['source']) case final text?) ...[
                  const SizedBox(height: 7),
                  Text(
                    strings('legal.expansion.source.text'),
                    style: Theme.of(context).textTheme.bodyMedium,
                  ),
                  TextOnFile(text, desk: desk),
                ],
              ],
            ),
          ),
      ],
      foot: foot,
    );
  }

  List<Widget> _answer(BuildContext context, Strings strings) {
    final theme = Theme.of(context);
    final (small, words) = (theme.textTheme.bodySmall, theme.textTheme.bodyLarge);
    final answer = answerFor(cell);
    // Where the place itself gives no answer, what was found says more than that none can be drawn.
    final reasoned = answer != null && cell['outcome'] != 'unknown';
    final figure = figureOf(cell);
    final quoted = Metric.from(cell['native_figure']);
    final converted = figure != null && (figure.isAvailable || figure.isRange);
    final aside = _otherMarkets(strings);

    return [
      if (answer != null) Row(children: [OutcomeChip(cell)]),
      if (reasoned) ProseText(wordsOf(strings, answer, 'reason') ?? '', style: words),
      if (figure?.reason == 'not_yet_measured')
        ProseText(whyNot(strings, mapOf(cell['breakdown'])['total']) ?? '', style: small)
      else if (figure != null)
        CostText(cell, style: theme.textTheme.titleLarge),
      if (lengthIn(strings, cell) case final length?)
        ProseText(length, style: Metric.from(cell['takes']).reason == null ? words : small),
      if (quoted.isAvailable || quoted.isRange)
        if (converted)
          FigureRow(
            start: Text(strings('legal.expansion.quoted'), style: small),
            end: MetricText(quoted, style: small),
          )
        else
          ProseText(
            strings('legal.expansion.noRate', {'date': dayOf(strings, cell['as_of'])}),
            style: small,
          ),
      if (!reasoned)
        if (wordsOf(strings, cell, 'statement') case final found?)
          Text(written(found), style: words),
      for (final condition in nearOf(strings, cell)) Text(condition, style: small),
      for (final one in requirementsOf(cell))
        QuoteText(
          wordsOf(strings, one, 'statement') ?? '',
          place: one['applies_to_all_markets'] == true
              ? strings('legal.expansion.everyMarket')
              : strings('legal.expansion.forMarkets', {
                  'markets': namesOf(strings, [
                    for (final market in rowsOf(one['triggered_by_named']))
                      wordsOf(strings, market, 'name'),
                  ]),
                }),
        ),
      if (aside != null) ProseText(aside, style: small),
      for (final tax in taxesSaid(cell)) ..._tax(context, strings, tax),
      if (taxesUnsaid(cell).isNotEmpty)
        Padding(
          padding: const EdgeInsets.only(top: 8),
          child: ProseText(
            strings('legal.expansion.taxesUnsaid', {
              'taxes': namesOf(strings, [
                for (final tax in taxesUnsaid(cell)) wordsOf(strings, tax, 'label'),
              ]),
            }),
            style: small,
          ),
        ),
      ..._forms(context, strings),
      if (cell['rules'] == null && isFound(cell) && cell['needs_expert_verification'] == true)
        Text(strings('legal.expansion.unchecked'), style: small),
    ];
  }

  /// What the rules say form by form. It stands beside what somebody found about the place as a
  /// whole.
  List<Widget> _forms(BuildContext context, Strings strings) {
    final theme = Theme.of(context).textTheme;
    final forms = formsIn(cell);

    return [
      if (forms.isNotEmpty)
        Padding(
          padding: const EdgeInsets.only(top: 6),
          child: Text(strings('legal.expansion.byForm'), style: theme.bodyMedium),
        ),
      for (final form in forms) ...[
        LinkText(
          isolated(wordsOf(strings, form, 'name') ?? ''),
          onTap: intoRule(context, desk, mapOf(form['rule'])['rule_version_id']),
        ),
        for (final limit in ownersLimits(strings, form)) ProseText(limit, style: theme.bodyLarge),
        ProseText(comesTo(strings, form), style: theme.bodySmall),
      ],
      if (contestedForms(strings, cell) case final words?) ProseText(words, style: theme.bodySmall),
    ];
  }

  /// The rules on trade with markets the study does not name, counted and not told.
  String? _otherMarkets(Strings strings) {
    final markets = mapOf(cell['for_these_markets']);
    final count = (markets['set_aside'] as num?)?.toInt() ?? 0;

    return count == 0
        ? null
        : strings('legal.expansion.otherMarkets', {
            'count': strings.plural('legal.expansion.requirements', count),
            'markets': namesOf(strings, [
              for (final market in rowsOf(markets['set_aside_named']))
                wordsOf(strings, market, 'name'),
            ]),
          });
  }

  /// What one tax comes to, and under each rate the rule that states it.
  List<Widget> _tax(BuildContext context, Strings strings, Json tax) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;

    return [
      Padding(
        padding: const EdgeInsets.only(top: 6),
        child: Text(wordsOf(strings, tax, 'label') ?? '', style: theme.textTheme.bodyMedium),
      ),
      for (final line in rowsOf(tax['lines'])) ...[
        if (line['rate'] == null)
          Text(written(wordsOf(strings, line, 'title') ?? ''), style: theme.textTheme.bodyLarge)
        else ...[
          Text(
            rateInWords(strings, line),
            style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
          ),
          Text(written(wordsOf(strings, line, 'title') ?? ''), style: small),
        ],
        if (rowsOf(line['depends_on']) case final asks when asks.isNotEmpty)
          ProseText(
            strings('legal.expansion.turnsOn', {
              'questions': namesOf(strings, [
                for (final ask in asks) wordsOf(strings, ask, 'label'),
              ]),
            }),
            style: small,
          ),
      ],
      if (contestedIn(strings, tax) case final words?) ProseText(words, style: small),
    ];
  }

  Widget _part(BuildContext context, Strings strings, Json part) {
    final theme = Theme.of(context);

    return PanelRow(
      children: [
        FigureRow(
          start: Text(
            written(wordsOf(strings, part, 'label') ?? ''),
            style: theme.textTheme.bodyMedium,
          ),
          end: MetricText(Metric.from(part['native_figure']), style: theme.textTheme.bodyLarge),
        ),
        Text(
          strings('legal.expansion.source.read', {'date': dayOf(strings, part['as_of'])}),
          style: theme.textTheme.bodySmall,
        ),
      ],
    );
  }

  /// One step of the way out. What nobody knows the cost of says so, where another step has one.
  Widget _step(BuildContext context, Strings strings, int number, Json step) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final cost = Metric.from(step['cost']);
    final priced = stepsOf(cell).any((one) => mapOf(one['cost'])['reason'] != 'not_yet_measured');
    final days = (step['days'] as num?)?.toInt();

    return PanelRow(
      children: [
        FigureRow(
          start: Text(
            '${isolated('$number.')} ${written(wordsOf(strings, step, 'label') ?? '')}',
            style: theme.textTheme.bodyMedium,
          ),
          end: cost.isAvailable
              ? MetricText(cost, style: theme.textTheme.bodyLarge)
              : priced
              ? Text(
                  strings(
                    cost.reason == 'not_permitted'
                        ? 'legal.risk.withheld'
                        : 'legal.expansion.noCost',
                  ),
                  style: small,
                )
              : const SizedBox.shrink(),
        ),
        Wrap(
          spacing: Space.two,
          children: [
            if (days != null) Text(strings.plural('legal.expansion.stepDays', days), style: small),
            Text(
              strings('legal.expansion.source.read', {'date': dayOf(strings, step['as_of'])}),
              style: small,
            ),
          ],
        ),
      ],
    );
  }

  /// One thing that could go wrong: how bad, about what, what the rule it names charges, and where
  /// it was read.
  Widget _risk(BuildContext context, Strings strings, Json risk) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final penalty = mapOrNull(risk['penalty']);

    return PanelRow(
      children: [
        Wrap(
          spacing: 8,
          runSpacing: 4,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            RiskMarks({'severity': risk['severity']}),
            Text(wordsOf(strings, risk, 'category_label') ?? '', style: small),
          ],
        ),
        Text(written(wordsOf(strings, risk, 'statement') ?? ''), style: theme.textTheme.bodyLarge),
        if (penalty != null) ProseText(penaltyIn(strings, penalty), style: small),
        Text(
          '${strings('legal.expansion.source.where')}: ${named(risk['source_locator'])}',
          style: small,
        ),
      ],
    );
  }

  List<(String, String)> _facts(Strings strings) {
    if (cell['rules'] != null || !isFound(cell)) return const [];

    final reasoned = answerFor(cell) != null && cell['outcome'] != 'unknown';

    return [
      for (final (label, says) in [
        if (reasoned)
          (strings('legal.expansion.source.found'), wordsOf(strings, cell, 'statement')),
        ...farOf(strings, cell),
        for (final one in rowsOf(cell['assumptions']))
          (strings('legal.expansion.source.assumes'), inLanguage(strings, one['en'], one['ar'])),
        (strings('legal.expansion.source.where'), cell['source_locator'] as String?),
        (
          strings('legal.expansion.source.standing'),
          cell['provenance'] == null
              ? null
              : strings('legal.expansion.standing.${cell['provenance']}'),
        ),
        (strings('legal.expansion.form.readOn'), dayOf(strings, cell['as_of'])),
      ])
        if (says != null && says.isNotEmpty) (label, written(says)),
    ];
  }
}
