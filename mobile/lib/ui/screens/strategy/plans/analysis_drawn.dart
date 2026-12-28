/// What an analysis draws of its points, by its kind: the matrix of growth and share, the map of who stands
/// where, scenarios beside what was, and uses of capital beside the cash there is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../theme/app_theme.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../parts/charts.dart';
import '../parts/compare.dart';
import '../parts/figures.dart';
import '../parts/said.dart';
import 'calculation.dart' show projectLines;
import 'plans_words.dart';

/// What a point says beside its words, by the kind it belongs to: in [lines], and in [warnings] what nobody
/// may overlook.
({List<String> lines, List<String> warnings}) pointSays(BuildContext context, Json says) {
  String t(String key, [Map<String, Object?>? args]) => say(context, 'points.$key', args);
  final share = says['our_share'];
  final isPublished = says['basis'] == 'published' && share != null;
  final quote = asSaid(says['quote']);
  final levers = rowsOf(says['levers']);
  final source = asSaid(says['source']);

  return (
    lines: [
      if (share != null)
        t('shares', {
          'ours': shareIn(context, share),
          'rival': shareIn(context, says['largest_rival_share']),
          'growth': shareIn(context, says['growth']),
          'year': isolated('${says['year'] ?? notKnown(context)}'),
        }),
      if (asSaid(says['definition']) case final what?) t('counts', {'what': what}),
      if (isPublished && quote != null) t('quoted', {'words': quote}),
      if (levers.isNotEmpty)
        t('changes', {
          'levers': listed(context, [
            for (final one in levers)
              '${say(context, 'levers.${one['lever']}')} ${signedShare(context, one['percent'])}',
          ]),
        }),
      if (says['use'] != null)
        t(says['amount'] == null ? 'asksNotKnown' : 'asks', {
          'amount': amountOf(says['amount'], {'currency': says['currency']}),
          'use': say(context, 'uses.${says['use']}'),
          'basis': [
            if (says['basis'] case final basis?) say(context, 'project.bases.$basis'),
            ?source,
          ].join(': '),
        }),
    ],
    warnings: [
      if (says['basis'] == 'proxy') t('proxy', {'what': asSaid(says['stands_for']) ?? ''}),
      if (isPublished && quote == null) t('notQuoted'),
    ],
  );
}

class DrawnAnalysis extends StatelessWidget {
  const DrawnAnalysis(this.drawn, {super.key, required this.kind, required this.desk});

  final Json drawn;
  final String kind;
  final PlansDesk desk;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: switch (kind) {
      'bcg' => _fields(context),
      'positioning' => _map(context),
      'scenarios' => _scenarios(context),
      'capital' => _capital(context),
      _ => const [],
    },
  );

  Widget _said(Object? said, {String? title}) => SectionCard(child: SaidLines(said, title: title));

  /// Products by the growth of their market and by our share of it beside the largest rival's.
  List<Widget> _fields(BuildContext context) {
    String t(String key) => say(context, 'fields.$key');
    final points = rowsOf(drawn['drawn']);
    final lines = mapOf(drawn['lines']);
    final instead = mapOrNull(drawn['instead']);
    final missing = listOf(drawn['missing']);

    return [
      if (points.isNotEmpty)
        SectionCard(
          title: t('title'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              ProseText(t('says')),
              ScatterField(
                points: [
                  for (final one in points)
                    ScatterPoint(
                      name: '${one['name']} (${codeSaid(context, one['field'])})',
                      across: one['relative_share'],
                      up: one['growth'],
                      group: one['is_a_proxy'] == true ? 'proxy' : 'published',
                    ),
                ],
                groups: [
                  for (final (key, isProxy) in const [('published', false), ('proxy', true)])
                    if (points.any((one) => (one['is_a_proxy'] == true) == isProxy))
                      (key: key, label: t(key)),
                ],
                across: ScatterAxis(
                  t('across'),
                  min: 0,
                  line: shareOf(lines['share']),
                  lineLabel: t('shareLine'),
                ),
                up: ScatterAxis(
                  t('up'),
                  isPercent: true,
                  line: shareOf(lines['growth']),
                  lineLabel: t('growthLine'),
                ),
              ),
              SaidLines([
                ...sentencesOf(Strings.of(context), drawn['notes']),
                if (drawn['lines_are_usual'] == true) t('usualLines'),
              ], isQuiet: true),
            ],
          ),
        ),
      if (drawn['refusal'] case final refusal?)
        _said([refusal, ...missing], title: t('notDrawn'))
      else if (missing.isNotEmpty)
        _said(missing, title: t('missing')),
      if (instead != null) _instead(context, instead),
    ];
  }

  /// What our own books can say, which is no share of any market.
  Widget _instead(BuildContext context, Json instead) {
    String t(String key) => say(context, 'fields.$key');
    final strings = Strings.of(context);

    return RowsCard(
      title: t('instead'),
      note: [
        ?sentence(context, instead['said']),
        ?daysTold(strings, {'start': instead['from'], 'end': instead['to']}),
      ].join(' '),
      empty: sentence(context, instead['why_none']) ?? notKnown(context),
      most: 12,
      rows: [
        for (final row in rowsOf(instead['rows']))
          RowTile(
            title:
                listed(context, [
                  for (final label in mapOf(row['labels']).values)
                    label is Map ? sentence(context, label) : asSaid(label),
                ]) ??
                t('unnamed'),
            children: [
              for (final (label, key, kind) in const [
                ('sales', 'sales', MetricKind.money),
                ('salesGrowth', 'growth', MetricKind.percent),
                ('ourOwnShare', 'share_of_our_sales', MetricKind.percent),
                ('margin', 'margin', MetricKind.percent),
              ])
                FigureRow(
                  start: PageNote(t(label)),
                  end: MetricText(Metric.from(row[key]), kind: kind),
                ),
              SaidLines(
                notesOf(strings, [
                  for (final (label, key) in const [
                    ('sales', 'sales'),
                    ('salesGrowth', 'growth'),
                    ('ourOwnShare', 'share_of_our_sales'),
                    ('margin', 'margin'),
                  ])
                    (t(label), Metric.from(row[key])),
                ]),
                isQuiet: true,
              ),
            ],
          ),
      ],
    );
  }

  /// Where we and others stand between two pairs of opposites. Who has no place on both is named, and has
  /// no point.
  List<Widget> _map(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => say(context, 'map.$key', args);
    final axes = rowsOf(drawn['axes']);
    final placed = rowsOf(drawn['drawn']);
    final others = rowsOf(drawn['not_drawn']);
    final missing = listOf(drawn['missing']);
    ScatterAxis axis(Json one) => ScatterAxis(
      one['low'] != null && one['high'] != null
          ? t('axis', {
              'name': asSaid(one['name']),
              'low': asSaid(one['low']),
              'high': asSaid(one['high']),
            })
          : formatsOf(context)
                .facts([asSaid(one['name']), asSaid(one['low']), asSaid(one['high'])]),
      min: 0,
      max: 100,
      line: 50,
    );

    return [
      if (placed.isNotEmpty && axes.length > 1)
        SectionCard(
          title: t('title'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              ProseText(t('says')),
              ScatterField(
                points: [
                  for (final one in placed)
                    ScatterPoint(
                      name: '${one['name']}',
                      across: one['x'],
                      up: one['y'],
                      group: one['is_us'] == true ? 'us' : 'others',
                    ),
                ],
                groups: [
                  for (final key in const ['us', 'others']) (key: key, label: t(key)),
                ],
                across: axis(axes[0]),
                up: axis(axes[1]),
              ),
              PageNote(t('method')),
            ],
          ),
        ),
      if (missing.isNotEmpty) _said(missing, title: t('missing')),
      if (listed(context, [for (final one in others) asSaid(one['name'])]) case final names?)
        SectionCard(child: ProseText(t('notDrawn', {'names': names}))),
    ];
  }

  static const _figures = {
    'revenue': MetricKind.money,
    'cost_of_sales': MetricKind.money,
    'gross_profit': MetricKind.money,
    'gross_margin_percent': MetricKind.percent,
    'operating_expenses': MetricKind.money,
    'net_profit': MetricKind.money,
    'break_even': MetricKind.money,
  };

  /// What the figures of the last twelve months would have been under each scenario, beside what they were.
  List<Widget> _scenarios(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => say(context, 'scenarios.$key', args);
    if (drawn['why_none'] case final why?) return [_said(why, title: t('none'))];
    final cases = rowsOf(drawn['cases']);
    if (cases.isEmpty) return const [];

    final strings = Strings.of(context);
    final baseline = mapOf(drawn['baseline']);
    Object? of(Json? one, String line) => one == null
        ? baseline[line]
        : line == 'break_even'
        ? mapOf(one['break_even'])['revenue']
        : mapOf(one['scenario'])[line];
    final lines = [
      for (final line in _figures.keys)
        if ([null, ...cases].any((one) => Metric.from(of(one, line)).isAvailable)) line,
    ];
    final unknown = [
      for (final line in _figures.keys)
        if (!lines.contains(line)) t('figures.$line'),
    ];

    ComparedLine figure(Json? one, String line) {
      final said = of(one, line);
      final change = one == null ? null : mapOf(mapOf(one['impact'])[line])['change'];
      final apart = figureOf(change, const {}, signed: true);

      return ComparedLine(
        t('figures.$line'),
        value: line == 'break_even' && one == null
            ? Text(t('notWorkedOutForThis'))
            : MetricText(Metric.from(said), kind: _figures[line]!, strong: true),
        note: apart == null
            ? null
            : t(line == 'gross_margin_percent' ? 'points' : 'apart', {'change': apart}),
      );
    }

    return [
      SectionCard(
        title: t('caption'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 10,
          children: [
            PageNote(
              [?sentence(context, drawn['note']), ?daysTold(strings, drawn['days'])].join(' '),
            ),
            CompareCards(
              items: [
                for (final one in [null, ...cases])
                  Compared(
                    title: one == null ? t('now') : asSaid(one['name']) ?? '',
                    lines: [for (final line in lines) figure(one, line)],
                  ),
              ],
            ),
            SaidLines([
              if (listed(context, unknown) case final names?) t('unknown', {'names': names}),
              ...notesOf(strings, [
                for (final line in _figures.keys)
                  if (baseline[line] != null) (t('figures.$line'), Metric.from(baseline[line])),
              ]),
              for (final one in cases) ...[
                for (final warning in rowsOf(one['warnings']))
                  ?inLanguage(strings, warning['message'], warning['message_ar']),
                if (mapOrNull(one['break_even']) case final even?)
                  ?inLanguage(strings, even['assumes'], even['assumes_ar']),
              ],
            ], isQuiet: true),
          ],
        ),
      ),
    ];
  }

  /// What money could be put into, beside the cash there is and the ceilings somebody set. The options stand
  /// in the order they were written and are not ranked. Nothing is paid here.
  List<Widget> _capital(BuildContext context) {
    String t(String key) => say(context, 'capital.$key');
    final options = rowsOf(drawn['options']);
    final missing = listOf(drawn['missing']);
    final cash = mapOrNull(drawn['cash']);

    return [
      if (sentence(context, drawn['note']) case final note?) PageNote(note),
      if (cash != null) CenterFigure(label: t('cash'), figure: cash, kind: MetricKind.money),
      if (missing.isNotEmpty) _said(missing, title: say(context, 'map.missing')),
      if (options.isNotEmpty)
        SectionCard(
          title: t('caption'),
          child: CompareCards(items: [for (final one in options) _option(context, one)]),
        ),
    ];
  }

  Compared _option(BuildContext context, Json one) {
    String t(String key) => say(context, 'capital.$key');
    final strings = Strings.of(context);
    final figures = mapOrNull(one['figures']);
    final worst = mapOf(one['worst']);
    final basis = one['basis'] == null ? null : codeSaid(context, one['basis']);
    final source = asSaid(one['source']);
    final with_ = mapOrNull(one['approved_with']);

    return Compared(
      title: asSaid(one['name']) ?? '',
      subtitle: codeSaid(context, one['use']),
      onTap: with_ == null
          ? null
          : desk.tap(context, '/strategy/plans/${with_['plan_id']}?version=${with_['version']}'),
      lines: [
        ComparedLine(
          t('amount'),
          value: Text(amountOf(one['amount'], one) ?? notKnown(context)),
          note: basis == null ? source : [basis, ?source].join(': '),
        ),
        ComparedLine(
          t('beside'),
          value: Text(
            [
              // Whether it fits what there is. Not known is said as not known.
              t(switch (one['is_more_than_the_cash']) {
                true => 'moreThanCash',
                false => 'withinCash',
                _ => 'cashNotKnown',
              }),
              if (one['is_more_than_a_limit'] == true)
                t('moreThanLimit')
              else if (one.containsKey('is_more_than_a_limit') &&
                  one['is_more_than_a_limit'] == null)
                t('limitNotKnown'),
            ].join('\n'),
          ),
        ),
        if (figures == null)
          ComparedLine(say(context, 'work.calculation'), value: Text(t('notWorkedOut')))
        else
          for (final line in const ['net_cash', 'lowest_cash', 'payback_months', 'npv', 'roi'])
            if (Metric.from(figures[line]) case final metric)
              ComparedLine(
                say(context, 'project.figures.$line'),
                value: MetricText(metric, kind: projectLines[line]!, strong: true),
                note: beneath([
                  for (final note in figureNotes([('', metric)], strings)) note.text,
                  if (worst[line] != null)
                    say(context, 'capital.atWorst', {
                      'amount':
                          figureOf(worst[line], {
                            if (projectLines[line] == MetricKind.percent) 'unit': 'percent',
                          }) ??
                          notKnown(context),
                    }),
                ]),
              ),
        ComparedLine(
          t('approved'),
          value: Text(sentencesOf(strings, [one['said'], one['feasibility']]).join('\n')),
        ),
      ],
    );
  }
}
