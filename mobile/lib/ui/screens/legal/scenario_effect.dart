/// What a scenario does to sales, to profit and to what is left after tax: for the company it is
/// about, or for each place compared, and for the companies seen together.
///
/// The rules are the web's (`whatItDoes` in `resources/js/lib/scenarioTables.js`). Every figure is
/// the server's, and none is worked out on the phone.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'expansion_words.dart' show dayOf;
import 'legal_rates.dart' show percentOf;
import 'paper_pieces.dart';
import 'risk_words.dart' show amountIn;
import 'scenario_tables.dart';
import 'scenario_words.dart';

/// A table for each company and one for them together, what nobody has stated, and what is said of all
/// of it.
typedef Effect = ({List<ScenarioTable> tables, List<String> unknown, List<String> notes});

/// More sales and a move of sales start from the books and have their six figures in a table each. The
/// tax and what is left join those, so nothing is drawn twice. A table with nothing known in it is not
/// drawn at all: what is missing is what there is to say.
Effect whatItDoes(Reading reading) {
  final Reading(:strings, :formats, :answer) = reading;
  final effect = mapOf(answer['effect']);
  final parts = rowsOf(effect['parts']);
  final period = mapOf(effect['period']);
  final unknown = [
    for (final one in rowsOf(effect['unknown'])) ?inLanguage(strings, one['en'], one['ar']),
  ];
  final others = [
    for (final (at, part) in parts.indexed)
      if (!switch (answer['scenario_type']) {
        'sales_growth' => at == 0,
        'relocation' => part['whose'] != 'group',
        _ => false,
      })
        part,
  ];
  final tables = [
    ..._sales(reading, unknown),
    ..._moved(reading, unknown),
    for (final part in others)
      if (_saysSomething(part)) _profitOf(reading, part, unknown),
  ];

  return (
    tables: tables,
    unknown: unknown,
    notes: [
      for (final part in others)
        if (!_saysSomething(part))
          for (final why in _reasonsOf(strings, part))
            if (!unknown.contains(why))
              strings('legal.scenario.effect.withheld', {
                'what': _calledAs(reading, part),
                'why': why,
              }),
      for (final note in rowsOf(effect['notes'])) ?inLanguage(strings, note['en'], note['ar']),
      if (period.isNotEmpty && tables.any((table) => _showsToday(strings, table)))
        strings('legal.scenario.effect.booksOf', {
          'period': formats.range('${period['from']}', '${period['to']}') ?? '',
        }),
    ],
  );
}

bool _showsToday(Strings strings, ScenarioTable table) => [
  ...table.rows,
  ?table.total,
].any((row) => row.lines.any((line) => line.$1 == strings('legal.scenario.now')));

// ─── From the books ───

const _periodLines = [
  'revenue',
  'cost_of_sales',
  'gross_profit',
  'gross_margin_percent',
  'operating_expenses',
  'unclassified_expenses',
  'net_profit',
];

/// What changes is what a row is read for, and what it is today and would be then stand beneath.
ScenarioRow _beforeAndAfter(
  Strings strings,
  String what, {
  required Object? before,
  required Object? after,
  required Object? change,
  MetricKind kind = MetricKind.money,
  List<String> under = const [],
}) => ScenarioRow(
  what,
  beside: FigureCell(Metric.from(change), kind: kind, signed: true),
  under: under,
  lines: [
    (strings('legal.scenario.now'), FigureCell(Metric.from(before), kind: kind)),
    (strings('legal.scenario.then'), FigureCell(Metric.from(after), kind: kind)),
  ],
);

List<ScenarioRow> _periodOf(Strings strings, Json financial) {
  final [before, after, impact] = [
    for (final key in ['baseline', 'scenario', 'impact']) mapOf(financial[key]),
  ];

  return [
    for (final line in _periodLines)
      if (before[line] != null)
        _beforeAndAfter(
          strings,
          strings('whatIf.line.$line'),
          before: before[line],
          after: after[line],
          change: mapOf(impact[line])['change'],
          kind: line == 'gross_margin_percent' ? MetricKind.percent : MetricKind.money,
        ),
  ];
}

/// Higher sales or another price: the period's own figures, then what the tax leaves of them.
List<ScenarioTable> _sales(Reading reading, List<String> unknown) {
  final Reading(:strings, :answer) = reading;
  final financial = mapOf(answer['financial']);
  if (financial['baseline'] == null) return const [];

  final tax = mapOf(answer['tax']);
  final left = mapOrNull(tax['net_profit_after_tax']);
  final even = Metric.from(mapOf(financial['break_even'])['revenue']);
  final part = answer['scenario_type'] == 'sales_growth'
      ? rowsOf(mapOf(answer['effect'])['parts']).firstOrNull
      : null;
  // Which company it is about is asked for beneath, and that is why there is no tax.
  final untaxed = unknown.isEmpty ? null : whyNot(strings, tax['change']);

  return [
    ScenarioTable(
      strings('legal.scenario.table.sales'),
      heading: strings('whatIf.column.change'),
      [
        ..._periodOf(strings, financial),
        if (tax['baseline'] != null)
          _beforeAndAfter(
            strings,
            strings('legal.scenario.table.tax'),
            before: tax['baseline'],
            after: tax['scenario'],
            change: tax['change'],
            under: part == null ? const [] : _takenBy(reading, part),
          ),
      ],
      total: left == null
          ? null
          : _beforeAndAfter(
              strings,
              strings('legal.scenario.table.left'),
              before: left['baseline'],
              after: left['scenario'],
              change: left['change'],
            ),
      notes: [
        if (untaxed != null) strings('legal.scenario.effect.waits'),
        // Said of every tax on the page together, where the answer says it.
        if (answer['effect'] == null) reading.words(tax, 'note'),
        if (even.isAvailable)
          strings('legal.scenario.table.breakEven', {
            'amount': amountIn(strings, mapOf(financial['break_even'])['revenue']),
          }),
      ],
      said: {?untaxed},
    ),
  ];
}

/// Both companies of a move, each in its own currency and taxed by the rules of its own place.
List<ScenarioTable> _moved(Reading reading, List<String> unknown) {
  final Reading(:strings, :answer) = reading;
  final financial = mapOf(answer['financial']);
  if (answer['scenario_type'] != 'relocation') return const [];

  ScenarioTable of(String side) {
    final leg = reading.rows('legs').where((leg) => leg['side'] == side).firstOrNull;
    final part = rowsOf(mapOf(answer['effect'])['parts'])
        .where((part) => part['whose'] == side && listOf(part['lines']).isNotEmpty)
        .firstOrNull;
    final place = reading.placeOf(part?['taxed_in']);

    return ScenarioTable(
      written(leg == null ? '' : reading.words(leg, 'name') ?? ''),
      heading: strings('whatIf.column.change'),
      [
        ..._periodOf(strings, mapOf(financial[side])),
        if (part != null)
          _lineAs(
            reading,
            _lineOf(part, 'tax'),
            under: [
              if (place.isNotEmpty)
                strings('legal.scenario.effect.rulesOf', {'place': named(place)}),
              ..._takenBy(reading, part),
            ],
          ),
      ],
      total: part == null ? null : _lineAs(reading, _lineOf(part, 'left')),
      notes: [
        if (side == 'from') reading.words(financial, 'note'),
        if (part != null) ..._saidOf(reading, part, unknown),
      ],
      said: {...unknown},
    );
  }

  return [
    for (final side in ['from', 'to'])
      if (financial[side] != null) of(side),
  ];
}

// ─── From what was supposed ───

Json _lineOf(Json part, String key) =>
    rowsOf(part['lines']).firstWhere((line) => line['key'] == key, orElse: () => {});

List<Metric> _figuresOf(Json part) => [
  for (final line in rowsOf(part['lines']))
    for (final key in const ['before', 'after', 'change'])
      if (line[key] != null) Metric.from(line[key]),
];

/// What the scenario does is known in part at least. What a company earns today is no part of that.
bool _saysSomething(Json part) =>
    rowsOf(part['made_of']).any((one) => isKnown(Metric.from(one['amount']))) ||
    rowsOf(part['lines'])
        .any((line) => isKnown(Metric.from(line['after'])) || isKnown(Metric.from(line['change'])));

/// "9.25% of 5,000.000 KWD: Tax on profit" for each rule that takes something, or would.
List<String> _takenBy(Reading reading, Json part) {
  final Reading(:strings) = reading;
  final decimals = _figuresOf(part).map((metric) => metric.decimals).nonNulls.firstOrNull;

  return [
    for (final rule in rulesUsed(part))
      if (rule['base'] case final base?)
        strings('legal.scenario.effect.taxedOn', {
          'rate': percentOf(rule['rate_percent']),
          'amount': amountIn(
            strings,
            Metric(
              state: MetricState.ok,
              raw: base,
              currency: rule['base_currency'] as String?,
              decimals: decimals ?? Decimal.tryParse(base)?.scale,
            ),
          ),
          'rule': named(reading.titleOf(rule)),
        })
      else
        strings('legal.scenario.effect.taxed', {
          'rate': percentOf(rule['rate_percent']),
          'rule': named(reading.titleOf(rule)),
        }),
  ];
}

/// What was taken for a rate, with who stated it, or with its day where it is one Odoo keeps.
String _rateUsed(Strings strings, Json one) =>
    strings('legal.scenario.effect.rate.${one['source']}', {
      'one': supposedAmountIn(strings, '1', one['from']),
      'other': supposedAmountIn(strings, one['rate'], one['to']),
      'date': dayOf(strings, one['published_on']),
    });

/// What the years after the first come to, where something is paid only once.
String? _laterYears(Strings strings, Json part) {
  final later = mapOf(part['later']);
  final [profit, left] = [Metric.from(later['profit']), Metric.from(later['left'])];
  if (!isKnown(profit)) return null;

  final isPlanned = part['whose'] == 'planned';
  if (!isPlanned && [profit, left].every((one) => one.decimal?.isZero ?? false)) {
    return strings('legal.scenario.effect.later.same');
  }
  final years = isPlanned ? 'year' : 'change';

  return strings('legal.scenario.effect.later.${isKnown(left) ? years : '${years}Profit'}', {
    'profit': amountIn(strings, profit),
    'left': amountIn(strings, left),
  });
}

String? _whyMissing(Strings strings, Metric metric) =>
    metric.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));

/// Why its figures are missing, each reason once.
Set<String> _reasonsOf(Strings strings, Json part) => {
  for (final metric in _figuresOf(part)) ?_whyMissing(strings, metric),
  ?whyNot(strings, part['why']),
};

/// What is said beneath the figures of one company, or of the companies together.
List<String> _saidOf(Reading reading, Json part, List<String> unknown) {
  final Reading(:strings) = reading;
  final why = whyNot(strings, part['why']);

  return [
    if (_reasonsOf(strings, part).any(unknown.contains)) strings('legal.scenario.effect.waits'),
    if (why != null &&
        !unknown.contains(why) &&
        !_figuresOf(part).any((metric) => _whyMissing(strings, metric) == why))
      why,
    for (final note in rowsOf(part['notes'])) ?inLanguage(strings, note['en'], note['ar']),
    ?_laterYears(strings, part),
    for (final rate in rowsOf(part['rates'])) _rateUsed(strings, rate),
  ];
}

String _calledAs(Reading reading, Json part) => reading.strings(
  'legal.scenario.effect.of.${part['whose']}',
  {'company': named(reading.words(part, 'name'))},
);

/// A line of the profit, or a cost on the way to it. A company nobody has formed has no figure of
/// today, so nothing of it changes and the amount itself is what the line is read for.
ScenarioRow _lineAs(Reading reading, Json line, {List<String> under = const []}) {
  final Reading(:strings) = reading;
  final changes = line['change'] != null;
  FigureCell? of(String key) =>
      line[key] == null ? null : FigureCell(Metric.from(line[key]), signed: key == 'change');

  return ScenarioRow(
    reading.words(line, 'label') ?? '',
    beside: of(changes ? 'change' : 'after'),
    under: under,
    lines: [
      if (of('before') case final today?) (strings('legal.scenario.now'), today),
      if (changes)
        if (of('after') case final then?) (strings('legal.scenario.then'), then),
    ],
  );
}

/// One company as the scenario leaves it, or the companies together: what is sold, what that costs,
/// the profit, the tax on it, and what is left.
///
/// What is paid to the owners is no cost, so it stands after the tax and not before the profit.
ScenarioTable _profitOf(Reading reading, Json part, List<String> unknown) {
  final Reading(:strings, :answer) = reading;
  final changes = rowsOf(part['lines']).any((line) => line['change'] != null);
  final made = rowsOf(part['made_of']);
  final isPaidOut = answer['scenario_type'] == 'dividends';
  List<String> stated(Json one) => [
    if (one['stated_by'] case final by?)
      strings('legal.scenario.effect.paid.${one['paid']}', {
        'stated': strings('legal.scenario.effect.statedBy.$by'),
      }),
  ];
  final costs = [
    for (final one in made)
      if (one['adds'] != true)
        _lineAs(reading, {...one, changes ? 'change' : 'after': one['amount']}, under: stated(one)),
  ];
  final places = {
    for (final one in rowsOf(mapOf(answer['effect'])['parts']))
      if (one['whose'] != 'group') one['jurisdiction_id'],
  };
  final place = places.length > 1 ? reading.placeOf(part['jurisdiction_id']) : '';
  final called = _calledAs(reading, part);

  return ScenarioTable(
    place.isEmpty
        ? called
        : strings('legal.scenario.effect.in', {'what': called, 'place': named(place)}),
    heading: strings(changes ? 'whatIf.column.change' : 'legal.scenario.table.inAYear'),
    [
      _lineAs(
        reading,
        _lineOf(part, 'sales'),
        under: [
          for (final one in made)
            if (one['adds'] == true) ...stated(one),
        ],
      ),
      if (!isPaidOut) ...costs,
      _lineAs(reading, _lineOf(part, 'profit')),
      _lineAs(reading, _lineOf(part, 'tax'), under: _takenBy(reading, part)),
      if (isPaidOut) ...costs,
    ],
    total: _lineAs(reading, _lineOf(part, 'left')),
    notes: _saidOf(reading, part, unknown),
    said: {...unknown},
  );
}

// ─── What nobody has stated ───

/// What is missing, once and together, beside the way back to the question that asks for it.
class NotKnownYet extends StatelessWidget {
  const NotKnownYet(this.unknown, {super.key, this.change});

  final List<String> unknown;

  /// Changes the question. Null for a reader who may not, and on an earlier answer.
  final RecordAct? change;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('legal.scenario.effect.unknown'),
      block: (hues) => hues.amber,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            for (final one in unknown) ProseText(one, style: context.type.titleSmall),
            ProseText(strings('legal.scenario.effect.unknownNote'), style: context.type.bodySmall),
            if (change != null) ActRow([change]),
          ],
        ),
      ),
    );
  }
}

/// Short sentences about several tables, close together beneath the last of them.
class SaidOfAll extends StatelessWidget {
  const SaidOfAll(this.notes, {super.key});

  final List<String> notes;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 6,
    children: [
      for (final note in notes) ProseText(note, style: Theme.of(context).textTheme.bodySmall),
    ],
  );
}
