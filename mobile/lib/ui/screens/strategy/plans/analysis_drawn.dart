/// What leads an analysis, by its kind: its places with the points in them, the matrix of growth and share, the map of who
/// stands where, the last year beside what it would have been, and what asks for money beside the cash there is.
/// Under each point stands what its drawing knows of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../office/brief_points.dart' show LargeSentence;
import '../parts/charts.dart';
import '../parts/figures.dart';
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../parts/project.dart' show projectLines;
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

/// What the drawing of an analysis knows of one point: what differs between its row and the next, and the rest of it
/// for whoever opens the row.
typedef PointTold = ({String? about, Widget? figure, List<Widget> within});

const PointTold _nothingTold = (about: null, figure: null, within: []);

PointTold toldOf(BuildContext context, String kind, Json drawn, Json point, PlansDesk desk) {
  final name = point['text'];
  Json? among(String key) => rowsOf(drawn[key]).where((one) => one['name'] == name).firstOrNull;

  return switch (kind) {
    'bcg' => switch (among('drawn')) {
      final one? => (
        about: codeSaid(context, one['field']),
        figure: null,
        within: [
          Pairs([
            (say(context, 'fields.across'), _plain(context, one['relative_share'])),
            (say(context, 'fields.up'), shareIn(context, one['growth'])),
          ]),
        ],
      ),
      _ => _nothingTold,
    },
    'positioning' => switch (among('drawn')) {
      final one? => (
        about: one['is_us'] == true ? say(context, 'map.us') : null,
        figure: null,
        within: [
          Pairs([
            for (final (axis, key) in const [(0, 'x'), (1, 'y')])
              if (rowsOf(drawn['axes']).elementAtOrNull(axis) case final its?)
                (_axis(context, its), _plain(context, one[key])),
          ]),
        ],
      ),
      _ => _nothingTold,
    },
    'scenarios' => switch (among('cases')) {
      final one? => (about: null, figure: null, within: [CaseFigures(drawn, one: one)]),
      _ => _nothingTold,
    },
    'capital' => switch (among('options')) {
      final one? => _option(context, one, desk),
      _ => _nothingTold,
    },
    _ => _nothingTold,
  };
}

String _plain(BuildContext context, Object? value) =>
    valueText(Strings.of(context), value, null) ?? notKnown(context);

/// An axis with its two ends, as far as somebody named them.
String _axis(BuildContext context, Json one) => one['low'] != null && one['high'] != null
    ? say(context, 'map.axis', {
        'name': asSaid(one['name']),
        'low': asSaid(one['low']),
        'high': asSaid(one['high']),
      })
    : formatsOf(context).facts([asSaid(one['name']), asSaid(one['low']), asSaid(one['high'])]);

/// A sentence for each place where nothing is drawn, or null.
List<Widget> _missing(BuildContext context, Json drawn, String title) => [
  if (listOf(drawn['missing']).isNotEmpty) SaidLines(drawn['missing'], title: title),
];

/// What leads an analysis whose points stand on a drawing of their own.
class DrawnLead extends StatelessWidget {
  const DrawnLead(this.one, {super.key, required this.kind, required this.title, this.grip});

  final Json one;
  final String kind;

  /// The name of the analysis over its kind.
  final (String, String) title;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final drawn = mapOf(one['drawn']);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: title.$1,
      about: title.$2,
      child: Builder(
        builder: (context) => switch (kind) {
          'bcg' => _MatrixLead(drawn),
          'positioning' => _MapLead(drawn),
          'scenarios' => _CasesLead(drawn),
          _ => _MoneyLead(drawn),
        },
      ),
    );
  }
}

/// Products by the growth of their market and by our share of it beside the largest rival's.
class _MatrixLead extends StatefulWidget {
  const _MatrixLead(this.drawn);

  final Json drawn;

  @override
  State<_MatrixLead> createState() => _MatrixLeadState();
}

class _MatrixLeadState extends State<_MatrixLead> {
  int? _held;

  static HueStep _hue(Object? field, Spectrum hues) => switch (codeOf(field)) {
    'star' => hues.teal,
    'cash_cow' => hues.violet,
    'question_mark' => hues.amber,
    _ => hues.mute,
  };

  @override
  Widget build(BuildContext context) {
    String t(String key) => say(context, 'fields.$key');
    final strings = Strings.of(context);
    final drawn = widget.drawn;
    final points = [
      for (final one in rowsOf(drawn['drawn']))
        if (shareOf(one['relative_share']) != null && shareOf(one['growth']) != null) one,
    ];
    final lines = mapOf(drawn['lines']);
    if (points.isEmpty) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          LargeSentence(
            sentence(context, drawn['refusal']) ?? say(context, 'study.none.bcg'),
            style: context.type.headlineSmall,
          ),
          ..._missing(context, drawn, t('missing')),
        ],
      );
    }

    final (share, growth) = (shareOf(lines['share']), shareOf(lines['growth']));
    // The lines are inside the field, and the farthest mark is as well.
    double most(String key, num? line) => [
      for (final one in points) shareOf(one[key])!.toDouble(),
      (line ?? 0) * 1.6,
      1.0,
    ].reduce((a, b) => a > b ? a : b);
    final wide = most('relative_share', share);
    final high = most('growth', growth);
    final low = [
      for (final one in points) shareOf(one['growth'])!.toDouble(),
      0.0,
    ].reduce((a, b) => a < b ? a : b);
    double up(num value) => (value - low) / (high - low);
    final held = _held == null ? null : points[_held!];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        MarkField(
          [
            for (final one in points)
              FieldMark(
                '${one['name']}',
                shareOf(one['relative_share'])! / wide,
                up(shareOf(one['growth'])!),
                hue: _hue(one['field'], context.hues),
                isUnsure: one['is_a_proxy'] == true,
              ),
          ],
          says: beside(strings, [
            for (final one in points) '${one['name']}: ${codeSaid(context, one['field'])}',
          ]),
          lines: (share == null ? null : share / wide, growth == null ? null : up(growth)),
          ends: (left: '', right: '', foot: '', top: t('up')),
          chosen: _held,
          onChoose: (place) => setState(() => _held = place),
        ),
        // What grows to the right, at the end it grows to.
        Text(
          t('across'),
          textAlign: TextAlign.right,
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
        if (held != null)
          _Read(
            name: asSaid(held['name']) ?? '',
            state: codeSaid(context, held['field']),
            hue: _hue(held['field'], context.hues),
            figures: [
              (t('across'), _plain(context, held['relative_share'])),
              (t('up'), shareIn(context, held['growth'])),
            ],
          )
        else
          Wrap(
            spacing: Space.four,
            runSpacing: Space.one,
            children: [
              for (final field in {
                for (final one in points) codeOf(one['field']): one['field'],
              }.values)
                _Key(_hue(field, context.hues), codeSaid(context, field)),
              for (final (key, isProxy) in const [('published', false), ('proxy', true)])
                if (points.any((one) => (one['is_a_proxy'] == true) == isProxy))
                  _Key(null, t(key), isWhole: !isProxy),
            ],
          ),
        FoldRow(
          name: strings('strategy.phone.study.how'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              ProseText(t('says')),
              Pairs([
                (t('shareLine'), _plain(context, share)),
                (t('growthLine'), shareIn(context, growth)),
              ]),
              SaidLines([
                ...sentencesOf(strings, drawn['notes']),
                if (drawn['lines_are_usual'] == true) t('usualLines'),
              ], isQuiet: true),
            ],
          ),
        ),
        ..._missing(context, drawn, t(drawn['refusal'] == null ? 'missing' : 'notDrawn')),
      ],
    );
  }
}

/// A mark of the drawing and what it stands for.
class _Key extends StatelessWidget {
  const _Key(this.hue, this.says, {this.isWhole = true});

  final HueStep? hue;
  final String says;
  final bool isWhole;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.two,
    children: [
      Container(
        width: Space.three,
        height: Space.three,
        decoration: isWhole
            ? bead(context, hue?.hue ?? context.shades.text2)
            : bead(context, null, edge: context.shades.text2, width: 2),
      ),
      Flexible(child: Text(says, style: context.type.bodySmall)),
    ],
  );
}

/// What the finger holds, in words.
class _Read extends StatelessWidget {
  const _Read({required this.name, this.state, required this.hue, required this.figures});

  final String name;
  final String? state;
  final HueStep hue;
  final List<(String, String)> figures;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Row(
          spacing: Space.two,
          children: [
            HueMark((_) => hue),
            Flexible(
              child: Text(
                beside(Strings.of(context), [name, ?state]),
                style: context.type.titleMedium,
              ),
            ),
          ],
        ),
        Pairs(figures),
      ],
    ),
  );
}

/// Where we and others stand between two pairs of opposites. Who has no place on both is named, and has no mark.
class _MapLead extends StatefulWidget {
  const _MapLead(this.drawn);

  final Json drawn;

  @override
  State<_MapLead> createState() => _MapLeadState();
}

class _MapLeadState extends State<_MapLead> {
  int? _held;

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => say(context, 'map.$key', args);
    final drawn = widget.drawn;
    final axes = rowsOf(drawn['axes']);
    final placed = [
      for (final one in rowsOf(drawn['drawn']))
        if (shareOf(one['x']) != null && shareOf(one['y']) != null) one,
    ];
    final without = listed(context, [
      for (final one in rowsOf(drawn['not_drawn'])) asSaid(one['name']),
    ]);
    final rest = [
      if (without != null) ProseText(t('notDrawn', {'names': without})),
      ..._missing(context, drawn, t('missing')),
    ];
    if (placed.isEmpty || axes.length < 2) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          LargeSentence(say(context, 'study.none.positioning'), style: context.type.headlineSmall),
          ...rest,
        ],
      );
    }
    HueStep hue(Json one) => one['is_us'] == true ? context.hues.teal : context.hues.sky;
    String end(int axis, String key) => '${axes[axis][key] ?? ''}';
    final held = _held == null ? null : placed[_held!];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        MarkField(
          [
            for (final one in placed)
              FieldMark(
                '${one['name']}',
                shareOf(one['x'])! / 100,
                shareOf(one['y'])! / 100,
                hue: hue(one),
              ),
          ],
          says: beside(Strings.of(context), [
            for (final one in placed)
              '${one['name']} ${_plain(context, one['x'])} ${_plain(context, one['y'])}',
          ]),
          lines: const (0.5, 0.5),
          ends: (
            left: end(0, 'low'),
            right: end(0, 'high'),
            foot: end(1, 'low'),
            top: end(1, 'high'),
          ),
          chosen: _held,
          onChoose: (place) => setState(() => _held = place),
        ),
        if (held != null)
          _Read(
            name: asSaid(held['name']) ?? '',
            state: held['is_us'] == true ? t('us') : null,
            hue: hue(held),
            figures: [
              (_axis(context, axes[0]), _plain(context, held['x'])),
              (_axis(context, axes[1]), _plain(context, held['y'])),
            ],
          )
        else
          Wrap(
            spacing: Space.four,
            runSpacing: Space.one,
            children: [_Key(context.hues.teal, t('us')), _Key(context.hues.sky, t('others'))],
          ),
        FoldRow(
          name: Strings.of(context)('strategy.phone.study.how'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              ProseText(t('says')),
              for (final one in axes) ProseText(_axis(context, one)),
              ProseText(t('method')),
            ],
          ),
        ),
        ...rest,
      ],
    );
  }
}

const _figures = {
  'revenue': MetricKind.money,
  'cost_of_sales': MetricKind.money,
  'gross_profit': MetricKind.money,
  'gross_margin_percent': MetricKind.percent,
  'operating_expenses': MetricKind.money,
  'net_profit': MetricKind.money,
  'break_even': MetricKind.money,
};

/// A figure of a case, or of the year as it was where [one] is null.
Object? _ofCase(Json drawn, Json? one, String line) => one == null
    ? mapOf(drawn['baseline'])[line]
    : line == 'break_even'
    ? mapOf(one['break_even'])['revenue']
    : mapOf(one['scenario'])[line];

/// The lines that are known of the year or of one of its cases.
List<String> _knownLines(Json drawn) => [
  for (final line in _figures.keys)
    if ([
      null,
      ...rowsOf(drawn['cases']),
    ].any((one) => Metric.from(_ofCase(drawn, one, line)).isAvailable))
      line,
];

/// How far a case is from the year as it was.
String? _apart(BuildContext context, Json one, String line) {
  final change = figureOf(mapOf(mapOf(one['impact'])[line])['change'], const {}, signed: true);

  return change == null
      ? null
      : say(context, 'scenarios.${line == 'gross_margin_percent' ? 'points' : 'apart'}', {
          'change': change,
        });
}

/// Every figure of one case under the year it is told of, each with how far it is from what was.
class CaseFigures extends StatelessWidget {
  const CaseFigures(this.drawn, {super.key, this.one});

  final Json drawn;
  final Json? one;

  @override
  Widget build(BuildContext context) {
    String t(String key) => say(context, 'scenarios.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final line in _knownLines(drawn))
          EntryRow(
            name: t('figures.$line'),
            figure: line == 'break_even' && one == null
                ? null
                : Figure(Metric.from(_ofCase(drawn, one, line)), kind: _figures[line]!),
            about: line == 'break_even' && one == null
                ? t('notWorkedOutForThis')
                : one == null
                ? null
                : _apart(context, one!, line),
          ),
        if (one case final its?)
          SaidLines([
            for (final warning in rowsOf(its['warnings']))
              ?inLanguage(Strings.of(context), warning['message'], warning['message_ar']),
            if (mapOrNull(its['break_even']) case final even?)
              ?inLanguage(Strings.of(context), even['assumes'], even['assumes_ar']),
          ], isQuiet: true),
      ],
    );
  }
}

/// The profit of the last twelve months as it was, whole, and under each scenario, hatched: nobody earned it.
class _CasesLead extends StatelessWidget {
  const _CasesLead(this.drawn);

  final Json drawn;

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => say(context, 'scenarios.$key', args);
    final strings = Strings.of(context);
    final cases = rowsOf(drawn['cases']);
    if (cases.isEmpty) {
      return LargeSentence(
        sentence(context, drawn['why_none']) ?? say(context, 'study.none.scenarios'),
        style: context.type.headlineSmall,
      );
    }
    final known = _knownLines(drawn);
    final baseline = mapOf(drawn['baseline']);
    // The one that says the most of those everybody has.
    final line = const ['net_profit', 'gross_profit', 'revenue', 'cost_of_sales'].firstWhere(
      (line) => Metric.from(baseline[line]).isAvailable,
      orElse: () => known.firstOrNull ?? 'revenue',
    );
    final now = Metric.from(baseline[line]);
    final unknown = listed(context, [
      for (final line in _figures.keys)
        if (!known.contains(line)) t('figures.$line'),
    ]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Text(
          t('figures.$line'),
          style: context.type.titleSmall?.copyWith(color: context.shades.text2),
        ),
        InHue(
          (hues) => hues.violet,
          child: Bars([
            Bar(t('now'), now.isAvailable ? now.decimal : null),
            for (final one in cases)
              if (Metric.from(_ofCase(drawn, one, line)) case final its)
                Bar(
                  asSaid(one['name']) ?? '',
                  its.isAvailable ? its.decimal : null,
                  about: _apart(context, one, line),
                  isNotYet: true,
                ),
          ], measure: Measure(currency: now.currency, decimals: now.displayDecimals)),
        ),
        if (daysTold(strings, drawn['days']) case final days?)
          Text(days, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
        FoldRow(
          name: strings('strategy.phone.study.how'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (sentence(context, drawn['note']) case final note?) ProseText(note),
              SaidLines([
                if (unknown != null) t('unknown', {'names': unknown}),
                ...notesOf(strings, [
                  for (final line in _figures.keys)
                    if (baseline[line] != null) (t('figures.$line'), Metric.from(baseline[line])),
                ]),
              ], isQuiet: true),
            ],
          ),
        ),
      ],
    );
  }
}

/// What money could be put into, on one scale, under the cash there is. They stand in the order they were written and are
/// not ranked. Nothing is paid here.
class _MoneyLead extends StatelessWidget {
  const _MoneyLead(this.drawn);

  final Json drawn;

  @override
  Widget build(BuildContext context) {
    final options = rowsOf(drawn['options']);
    final cash = mapOrNull(drawn['cash']);
    // Sums in two currencies have no scale in common.
    final currencies = {for (final one in options) one['currency']};

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (cash != null)
          CenterFigure(label: say(context, 'capital.cash'), figure: cash, kind: MetricKind.money),
        if (options.isEmpty)
          LargeSentence(say(context, 'study.none.capital'), style: context.type.headlineSmall)
        else
          InHue(
            (hues) => hues.azure,
            child: Bars([
              for (final one in options)
                Bar(
                  asSaid(one['name']) ?? '',
                  currencies.length == 1 ? Decimal.tryParse('${one['amount']}') : null,
                  about: beside(Strings.of(context), [
                    codeSaid(context, one['use']),
                    if (currencies.length > 1) ?amountOf(one['amount'], one),
                  ]),
                  isNotYet: true,
                  news: one['is_more_than_the_cash'] == true || one['is_more_than_a_limit'] == true
                      ? context.hues.coral.hue
                      : null,
                ),
            ], measure: Measure(currency: currencies.length == 1 ? '${currencies.first}' : null)),
          ),
        if (sentence(context, drawn['note']) case final note?)
          Text(note, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
        ..._missing(context, drawn, say(context, 'map.missing')),
      ],
    );
  }
}

/// One way to use money: what it asks for beside what there is, and what it would bring where that was worked out.
PointTold _option(BuildContext context, Json one, PlansDesk desk) {
  String t(String key) => say(context, 'capital.$key');
  final strings = Strings.of(context);
  final figures = mapOrNull(one['figures']);
  final worst = mapOf(one['worst']);
  final plan = mapOrNull(one['approved_with']);
  final isOverALimit = one['is_more_than_a_limit'];

  return (
    about: codeSaid(context, one['use']),
    figure: Text(
      amountOf(one['amount'], one) ?? notKnown(context),
      style: FigureSize.row.style(context),
    ),
    within: [
      for (final line in [
        // Whether it fits what there is. Not known is said as not known.
        t(switch (one['is_more_than_the_cash']) {
          true => 'moreThanCash',
          false => 'withinCash',
          _ => 'cashNotKnown',
        }),
        if (isOverALimit == true)
          t('moreThanLimit')
        else if (one.containsKey('is_more_than_a_limit') && isOverALimit == null)
          t('limitNotKnown'),
        ...sentencesOf(strings, [one['said'], one['feasibility']]),
      ])
        ProseText(line),
      if (figures == null)
        Pairs([(say(context, 'work.calculation'), t('notWorkedOut'))])
      else
        for (final line in const ['net_cash', 'lowest_cash', 'payback_months', 'npv', 'roi'])
          if (Metric.from(figures[line]) case final metric)
            EntryRow(
              name: say(context, 'project.figures.$line'),
              figure: Figure(metric, kind: projectLines[line]!),
              about: beneath([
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
      if (plan != null)
        if (desk.tap(context, '/strategy/plans/${plan['plan_id']}?version=${plan['version']}')
            case final open?)
          WordLink.on(strings('strategy.phone.study.itsPlan'), onPressed: open),
    ],
  );
}

/// What our own books can say of our products, which is no share of any market.
class OwnBooks extends StatelessWidget {
  const OwnBooks(this.instead, {super.key});

  final Json instead;

  @override
  Widget build(BuildContext context) {
    String t(String key) => say(context, 'fields.$key');
    final strings = Strings.of(context);
    final rows = rowsOf(instead['rows']);
    const rest = [
      ('salesGrowth', 'growth'),
      ('ourOwnShare', 'share_of_our_sales'),
      ('margin', 'margin'),
    ];

    return RowPanel(
      title: t('instead'),
      about: [
        ?sentence(context, instead['said']),
        ?daysTold(strings, {'start': instead['from'], 'end': instead['to']}),
      ].join(' '),
      children: [
        if (rows.isEmpty)
          ProseText(sentence(context, instead['why_none']) ?? notKnown(context))
        else
          ShortList(first: 6, [
            for (final row in rows)
              FoldRow(
                name:
                    listed(context, [
                      for (final label in mapOf(row['labels']).values)
                        label is Map ? sentence(context, label) : asSaid(label),
                    ]) ??
                    t('unnamed'),
                figure: Figure(Metric.from(row['sales'])),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final (label, key) in rest)
                      EntryRow(
                        name: t(label),
                        figure: Figure(Metric.from(row[key]), kind: MetricKind.percent),
                      ),
                    SaidLines(
                      notesOf(strings, [
                        (t('sales'), Metric.from(row['sales'])),
                        for (final (label, key) in rest) (t(label), Metric.from(row[key])),
                      ]),
                      isQuiet: true,
                    ),
                  ],
                ),
              ),
          ]),
      ],
    );
  }
}
