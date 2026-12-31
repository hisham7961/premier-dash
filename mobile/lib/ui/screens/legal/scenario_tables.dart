/// The figures of a scenario's answer as a page reads them, one kind of scenario at a time.
///
/// The rules are the web's (`scenarioTables.js` in `resources/js/lib`). What is a table there is
/// rows here: what a row is read for stands beside its name, and whatever explains it underneath.
/// Every figure is the server's, and none is worked out on the phone. What a scenario does to the
/// profit is in `scenario_effect.dart`.
library;

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'expansion_words.dart' show namesOf, wordsOf;
import 'legal_rates.dart' show percentOf;
import 'period_words.dart';
import 'scenario_words.dart';

/// An answer with everything its figures are read by.
class Reading {
  Reading(
    this.strings, {
    required this.scenario,
    required this.answer,
    required this.catalogue,
    this.places = const [],
  });

  final Strings strings;
  final Json scenario;

  /// `data` of an outcome or of a run.
  final Json answer;

  /// `/legal/simulation-types`, whole.
  final Json catalogue;

  /// Those a past run was about, where the question has moved elsewhere since.
  final List<Json> places;

  Formats get formats => Formats(strings.locale.languageCode);
  List<Json> rows(String key) => rowsOf(answer[key]);
  String? words(Json row, String key) => wordsOf(strings, row, key);

  /// What a rule or a charge is called.
  String titleOf(Json row) =>
      words(row, 'title') ?? words(row, 'label') ?? '${row['rule_key'] ?? ''}';

  String placeOf(Object? id) => switch ([
    ...rowsOf(scenario['places']),
    ...places,
  ].where((place) => '${place['id']}' == '$id').firstOrNull) {
    final place? => words(place, 'name') ?? '',
    null => '',
  };

  String companyOf(Object? id) =>
      switch (rows('legs').where((leg) => leg['legal_entity_id'] == id).firstOrNull) {
        final leg? => named(words(leg, 'name')),
        null => '',
      };

  /// Where each of [all] is, for as long as they are not all in the same place.
  String? Function(Json row) whereOf(Iterable<Json> all) {
    final several = {for (final row in all) row['jurisdiction_id']}.length > 1;

    return (row) => several ? named(placeOf(row['jurisdiction_id'])) : null;
  }

  /// What a rate is charged on. It is worded to stand inside a sentence, and here it is a line. An
  /// answer from before its words were kept with it is read by the catalogue.
  String? charged(Json rate) {
    final listed = mapOf(mapOf(mapOf(catalogue['meta'])['charged_on'])['${rate['charged_on']}']);
    final said = inLanguage(
      strings,
      rate['charged_on_label'] ?? listed['en'],
      rate['charged_on_label_ar'] ?? listed['ar'],
    );

    return said == null ? null : '${said[0].toUpperCase()}${said.substring(1)}';
  }
}

// ─── What a row holds ───

/// A figure, a word that answers a question, or plain words.
sealed class Cell {
  const Cell();
}

class FigureCell extends Cell {
  const FigureCell(this.metric, {this.kind = MetricKind.money, this.signed = false});

  final Metric metric;
  final MetricKind kind;
  final bool signed;
}

class AnswerCell extends Cell {
  const AnswerCell(this.words, this.tone);

  final String words;
  final Tone tone;
}

class WordsCell extends Cell {
  const WordsCell(this.words);

  final String words;
}

class ScenarioRow {
  const ScenarioRow(
    this.what, {
    this.beside,
    this.under = const [],
    this.lines = const [],
    this.strong = false,
  });

  final String what;

  /// What the row is read for.
  final Cell? beside;
  final List<String> under;

  /// The rest of it, each under its own name.
  final List<(String label, Cell cell)> lines;

  /// The one that was supposed, among others that were not.
  final bool strong;

  /// Its first figure there is none of.
  Metric? get missing => [?beside, for (final (_, cell) in lines) cell]
      .whereType<FigureCell>()
      .map((cell) => cell.metric)
      .where((one) => !one.isAvailable && !one.isRange)
      .firstOrNull;
}

class ScenarioTable {
  const ScenarioTable(
    this.title,
    this.rows, {
    this.heading,
    this.total,
    this.notes = const [],
    this.said = const {},
  });

  final String title;

  /// What the figures beside the names are, where the title does not say.
  final String? heading;
  final List<ScenarioRow> rows;
  final ScenarioRow? total;
  final List<String?> notes;

  /// Reasons the page gives elsewhere, which are not given again beneath.
  final Set<String> said;
}

/// A figure, or the two ends it lies between.
bool isKnown(Metric metric) => metric.isAvailable || metric.isRange;

/// Why figures of these rows are missing: each reason once, naming the rows it is given for unless
/// it holds for all of them. [said] are those the page gives elsewhere.
List<String> whyMissing(Reading reading, List<ScenarioRow> rows, {Set<String> said = const {}}) => [
  for (final note in figureNotes([
    for (final row in rows)
      if (row.missing case final metric?) (row.what, metric),
  ], reading.strings))
    if (!said.contains(note.text))
      note.labels.length == rows.length
          ? note.text
          : '${reading.formats.list([for (final label in note.labels) named(label)])}: ${note.text}',
];

// ─── The tables ───

FigureCell _money(Object? metric) => FigureCell(Metric.from(metric));

String? _share(Object? rate) => rate == null ? null : percentOf(rate);

List<ScenarioTable> scenarioTables(Reading reading) => [
  for (final table in [
    ..._employment(reading),
    _destinations(reading),
    if (borderCharges(reading).isNotEmpty) borderTable(reading),
    _withheld(reading),
    _limits(reading),
    _rates(reading),
  ])
    if (table.rows.isNotEmpty) table,
];

/// Whether the rows of [tables] show every one of [figures] already.
bool areSaidIn(List<ScenarioTable> tables, Iterable<Metric> figures) {
  final said = {
    for (final table in tables)
      for (final row in [...table.rows, ?table.total])
        if (row.beside case FigureCell(:final metric)) (metric.currency, '${metric.raw}'),
  };

  return figures.every((figure) => said.contains((figure.currency, '${figure.raw}')));
}

/// What each contribution adds to a salary or takes from it, and each place's total where there are
/// several.
List<ScenarioTable> _employment(Reading reading) {
  final Reading(:strings) = reading;
  final places = reading.rows('employment');
  final whereIs = reading.whereOf(places);

  String rateOf(Json one, Object? currency) => one['rate_percent'] != null
      ? strings('legal.scenario.table.ofSalary', {'share': percentOf(one['rate_percent'])})
      : [
          strings('legal.scenario.table.eachPerson', {
            'amount': supposedAmountIn(strings, one['amount_per_person'], currency),
          }),
          if (one['per'] != null) oftenText(strings, one['per']),
        ].join(' ');

  return [
    if (places.length > 1)
      ScenarioTable(
        strings('legal.scenario.table.eachPlace'),
        heading: strings('legal.scenario.table.cost'),
        [
          for (final one in places)
            ScenarioRow(
              named(reading.placeOf(one['jurisdiction_id'])),
              beside: _money(one['employer_cost']),
              lines: [
                (
                  strings('legal.scenario.form.people'),
                  WordsCell(reading.formats.count(one['headcount'] as num?)),
                ),
                (strings('legal.scenario.table.salaries'), _money(one['salaries'])),
                (strings('legal.scenario.table.onTop'), _money(one['employer_contributions'])),
              ],
            ),
        ],
      ),
    ScenarioTable(
      strings('legal.scenario.table.contributions'),
      heading: strings('legal.scenario.table.inAYear'),
      [
        for (final place in places)
          for (final one in rowsOf(place['contributions']))
            ScenarioRow(
              reading.titleOf(one),
              beside: _money(one['amount']),
              under: [
                ?whereIs(place),
                together(strings, [
                  strings('legal.scenario.table.borneBy.${one['borne_by']}'),
                  rateOf(one, place['currency']),
                ]),
              ],
            ),
      ],
    ),
  ];
}

const _registers = {'yes': Tone.note, 'no': Tone.plain};

/// Selling into places: whether each would ask for a registration, and what would be charged there.
ScenarioTable _destinations(Reading reading) {
  final Reading(:strings) = reading;
  final places = reading.rows('destinations');

  return ScenarioTable(
    strings('legal.scenario.table.destinations'),
    heading: strings('legal.scenario.table.registration'),
    [
      for (final one in places)
        ScenarioRow(
          named(reading.placeOf(one['jurisdiction_id'])),
          beside: AnswerCell(
            strings('legal.scenario.table.registers.${one['registration']}'),
            _registers[one['registration']] ?? Tone.watch,
          ),
          lines: [
            if (one['sales'] != null)
              (
                strings('legal.scenario.form.salesThere'),
                FigureCell(supposedAmount(one['sales'], one['currency'])),
              ),
            (
              strings('legal.scenario.table.rate'),
              WordsCell(_share(one['rate_percent']) ?? strings('legal.scenario.table.noRate')),
            ),
            if (one['tax'] != null) (strings('legal.scenario.table.charged'), _money(one['tax'])),
          ],
        ),
    ],
    notes: {for (final one in places) reading.words(mapOf(mapOf(one['tax'])['meta']), 'reading')}
        .toList(),
  );
}

/// What is charged as goods come in.
List<Json> borderCharges(Reading reading) => rowsOf(mapOf(reading.answer['tax'])['components']);

ScenarioTable borderTable(Reading reading) {
  final charges = borderCharges(reading);
  final whereIs = reading.whereOf(charges);
  final oneTotal = charges.length > 1 && whereIs(charges.first) == null;

  return ScenarioTable(
    reading.strings('legal.scenario.table.border'),
    [
      for (final one in charges)
        ScenarioRow(
          reading.titleOf(one),
          beside: _money(one['amount']),
          under: [?whereIs(one), ?_share(one['rate_percent'])],
        ),
    ],
    total: oneTotal
        ? ScenarioRow(
            reading.strings('legal.scenario.table.all'),
            beside: _money(mapOf(reading.answer['tax'])['liability']),
          )
        : null,
  );
}

/// A distribution made from several places: what is left of it after each. One place is the figure
/// the page leads with.
ScenarioTable _withheld(Reading reading) {
  final held = [
    for (final one in reading.rows('legal_impact'))
      if (one['net_to_shareholder'] != null) one,
  ];
  final whereIs = reading.whereOf(held);

  return ScenarioTable(
    reading.strings('legal.scenario.table.withheld'),
    heading: reading.strings('legal.scenario.table.reaches'),
    [
      if (held.length > 1)
        for (final one in held)
          ScenarioRow(
            reading.titleOf(one),
            beside: _money(one['net_to_shareholder']),
            under: [?whereIs(one), ?_share(one['rate_percent'])],
          ),
    ],
  );
}

const _limitTones = {'passed': Tone.watch, 'below': Tone.good, 'elsewhere': Tone.plain};

String _limitStands(Json limit) => switch (limit['crossed']) {
  false => 'below',
  _ when limit['covers'] == 'no' => 'elsewhere',
  true => 'passed',
  _ => 'unknown',
};

/// A limit the supposed sales were held against, or may be. One written for others, with nothing
/// held against it, is not.
bool isALimitHere(Json entry) =>
    entry['kind'] == 'registration_threshold' &&
    entry['rule_version_id'] != null &&
    (entry['crossed'] is bool || entry['covers'] != 'no');

/// Each registration limit against what was supposed, except the one the page leads with.
ScenarioTable _limits(Reading reading) {
  final Reading(:strings, :formats) = reading;
  final found = reading.rows('legal_impact').where(isALimitHere).toList();
  final whereIs = reading.whereOf(found);
  final leads = reading.answer['scenario_type'] == 'threshold_crossing' && found.length == 1;

  return ScenarioTable(strings('legal.scenario.table.limits'), [
    if (!leads)
      for (final one in found)
        ScenarioRow(
          reading.titleOf(one),
          beside: AnswerCell(
            strings('legal.scenario.table.limitIs.${_limitStands(one)}'),
            _limitTones[_limitStands(one)] ?? Tone.watch,
          ),
          under: [?whereIs(one)],
          lines: [
            (
              strings('legal.threshold.limit'),
              FigureCell(supposedAmount(one['limit'], one['limit_currency'])),
            ),
            if (one['supposed'] ?? one['unavailable'] ?? one['measured'] case final against?)
              (strings('legal.scenario.table.against'), _money(against)),
            if (one['headroom'] != null)
              (strings('legal.threshold.headroom'), _money(one['headroom'])),
            if (mapOf(one['crossing'])['month'] case final month?)
              (
                strings('legal.scenario.table.month'),
                WordsCell(formats.bucket('$month-01', 'month')),
              ),
          ],
        ),
  ]);
}

/// The rules a tax was worked out by, but for those that found nothing to charge.
List<Json> rulesUsed(Json part) => [
  for (final rule in rowsOf(part['rules']))
    if (Decimal.tryParse(rule['base'])?.isZero != true) rule,
];

/// The rates a business of the supposed shape would fall under, with what each comes to where the
/// scenario states what it is charged on. One a tax on the profit was worked out by stands there, with
/// the part of the profit it is charged on.
ScenarioTable _rates(Reading reading) {
  final Reading(:strings, :answer) = reading;
  final effect = mapOrNull(answer['effect']);
  (Object?, Object?) idOf(Json rule) => (rule['jurisdiction_id'], rule['rule_version_id']);
  final used = {
    for (final part in rowsOf(effect?['parts']))
      for (final rule in rulesUsed(part))
        if (rule['base'] != null) idOf(rule),
  };
  final rates = [
    for (final one in rowsOf(mapOf(answer['tax'])['rates']))
      if (!used.contains(idOf(one))) one,
  ];
  final amounts = [
    for (final one in rates)
      if (Metric.from(one['comes_to']) case final amount when isKnown(amount)) amount,
  ];
  final whereIs = reading.whereOf(rates);
  final stated = rates.any((one) => one['charged_on'] != null);
  final settled = rates.every((one) => one['applies'] == 'yes');

  /// "9%", "1,200 AED each year", or what a relief leaves of it.
  String? inWords(Json one) {
    final relieved = one['relief'] == null
        ? null
        : inLanguage(strings, one['relief_label'], one['relief_label_ar']) ??
              strings('legal.scenario.table.${one['relief'] == 'full' ? 'exempt' : 'reduced'}');

    if (one['relief'] == 'full') return relieved;
    if (one['amount'] != null) {
      return chargeText(
        strings,
        supposedAmountIn(strings, one['amount'], one['amount_currency']),
        one['per'],
      );
    }

    return _share(one['rate_percent']) ?? relieved;
  }

  return ScenarioTable(
    strings('legal.scenario.table.rates'),
    [
      for (final one in rates)
        ScenarioRow(
          reading.titleOf(one),
          beside: switch (inWords(one)) {
            final words? => WordsCell(words),
            null => null,
          },
          under: [?whereIs(one)],
          lines: [
            if (stated && one['relief'] == null)
              (
                strings('legal.scenario.table.chargedOn'),
                WordsCell(reading.charged(one) ?? strings('legal.scenario.table.notStated')),
              ),
            if (Metric.from(one['comes_to']) case final amount when isKnown(amount))
              (strings('legal.scenario.table.comesTo'), FigureCell(amount)),
            if (!settled) (strings('legal.scenario.stands'), appliesCell(strings, one['applies'])),
          ],
        ),
    ],
    // Where everything is stated, why there is still no amount is said of the tax on the profit.
    notes: amounts.isNotEmpty
        ? {for (final amount in amounts) reading.words(amount.meta, 'reading')}.toList()
        : [
            if (effect == null || listOf(effect['unknown']).isNotEmpty)
              strings('legal.scenario.table.ratesNote'),
          ],
  );
}

// ─── Duties ───

/// Whether a duty would fall on what was supposed.
AnswerCell appliesCell(Strings strings, Object? applies) =>
    AnswerCell(strings('legal.scenario.applies.$applies'), switch (applies) {
      'yes' => Tone.note,
      'no' => Tone.plain,
      _ => Tone.watch,
    });

/// What a duty comes to in practice, a line for each thing its rule states: the return and how
/// often, how long records are kept, the rate, and the questions it is still waiting for.
List<String> termsOf(Reading reading, Json entry) {
  final Reading(:strings, :formats) = reading;
  final by = mapOf(mapOf(entry['crossing'])['register_by']);
  final asked = [...reading.rows('open_questions'), ...reading.rows('answered')];
  final waits = [
    for (final input in listOf(entry['waiting_for']))
      if (asked.where((one) => one['input'] == input).firstOrNull case final one?)
        ?reading.words(one, 'label'),
  ];

  return [
    if (entry['form'] != null)
      strings('legal.scenario.files', {
        'form': named(entry['form']),
        'often': oftenText(strings, entry['frequency']),
      }),
    if (entry['years'] case final num years)
      strings.plural('legal.scenario.keptYears', years.toInt()),
    if (entry['months'] case final num months)
      strings.plural('legal.scenario.keptMonths', months.toInt()),
    ?_share(entry['rate_percent']),
    if (by['to'] != null)
      strings('legal.scenario.registerBetween', {
        'days': isolated(formats.range('${by['from']}', '${by['to']}') ?? ''),
      }),
    if (reading.words(entry, 'because_of') case final activity?)
      strings('legal.scenario.becauseOf', {'activity': named(activity)}),
    if (entry['applies'] == 'unknown' && waits.isNotEmpty)
      strings('legal.expansion.turnsOn', {'questions': formats.list(waits)}),
  ];
}

/// Whose texts a list of duties was read from: [ofAll] in one sentence where it is the same for all of
/// them, and [of] each where it is not. A text recorded without its authority says nothing about one.
({String? ofAll, String? Function(Json duty) of}) issuersOf(Reading reading, List<Json> duties) {
  final Reading(:strings) = reading;
  String issuers(Json duty) =>
      namesOf(strings, [for (final one in rowsOf(duty['issued_by'])) ?reading.words(one, 'name')]);
  final all = {for (final duty in duties) issuers(duty)};
  final isOne = duties.length > 1 && all.length == 1 && all.first.isNotEmpty;

  return (
    ofAll: isOne ? strings('legal.scenario.allIssuedBy', {'who': all.first}) : null,
    of: (duty) => isOne || issuers(duty).isEmpty
        ? null
        : strings('legal.scenario.issuedBy', {'who': issuers(duty)}),
  );
}

/// The duties that would fall on what was supposed or may, those that would not, and what no rule on
/// file answers.
///
/// Where two situations are set beside each other their duties stand there, and only the last is
/// said again.
({List<Json> asked, List<Json> ruledOut, Set<String> silences}) dutiesOf(Reading reading) {
  final impact = reading.rows('legal_impact');
  final compared = reading.rows('comparisons').isNotEmpty;
  final stated = [
    if (!compared)
      for (final entry in impact)
        if (entry['rule_version_id'] != null) entry,
  ];

  return (
    asked: [
      for (final applies in ['yes', 'unknown'])
        for (final entry in stated)
          if (entry['applies'] == applies) entry,
    ],
    ruledOut: [
      for (final entry in stated)
        // A limit that is not passed says so beside its own figures.
        if (entry['applies'] == 'no' && !isALimitHere(entry)) entry,
      if (!compared) ...reading.rows('ruled_out'),
    ],
    silences: {
      for (final entry in impact)
        if (entry['rule_version_id'] == null) ?reading.words(entry, 'note'),
    },
  );
}

// ─── One thing beside another ───

/// A branch beside a company, or a company before and after.
typedef Difference = ({ScenarioTable table, List<String> same});

const _differs = ['only_first', 'only_second', 'not_settled'];

/// The duties that are not the same for both sides, or may not be, and those that apply either way.
List<Difference> differences(Reading reading) => [
  for (final one in reading.rows('comparisons')) _difference(reading, one),
];

Difference _difference(Reading reading, Json one) {
  final Reading(:strings, :answer) = reading;
  final rows = rowsOf(one['rows']);
  final sides = rowsOf(one['sides']);
  final whereIs = reading.whereOf(rows);
  final issuers = issuersOf(reading, [
    for (final row in rows)
      if (row['effect'] != 'both') row,
  ]);

  List<String> terms(Json row) {
    final duty = reading
        .rows('legal_impact')
        .where(
          (entry) =>
              entry['rule_version_id'] == row['rule_version_id'] &&
              entry['jurisdiction_id'] == row['jurisdiction_id'] &&
              (one['side'] == null || entry['side'] == one['side']),
        )
        .firstOrNull;

    return duty == null ? [?_share(row['rate_percent'])] : termsOf(reading, duty);
  }

  return (
    table: ScenarioTable(
      reading.words(one, 'title') ??
          strings(
            answer['scenario_type'] == 'new_branch'
                ? 'legal.scenario.differs.choice'
                : 'legal.scenario.differs.change',
          ),
      [
        for (final effect in _differs)
          for (final row in rows)
            if (row['effect'] == effect)
              ScenarioRow(
                reading.titleOf(row),
                under: [?whereIs(row), ...terms(row), ?issuers.of(row)],
                lines: [
                  for (final side in sides)
                    (
                      named(inLanguage(strings, side['en'], side['ar'])),
                      _owed(strings, mapOf(row['answers'])['${side['key']}']),
                    ),
                ],
              ),
      ],
      notes: [issuers.ofAll],
    ),
    // A rate that applies either way is among the rates.
    same: [
      for (final row in rows)
        if (row['effect'] == 'both' && row['kind'] != 'rate')
          [named(reading.titleOf(row)), ...terms(row)].join(': '),
    ],
  );
}

AnswerCell _owed(Strings strings, Object? answer) =>
    AnswerCell(strings('legal.scenario.owed.$answer'), switch (answer) {
      'yes' => Tone.note,
      'no' => Tone.plain,
      _ => Tone.watch,
    });

// ─── If the figures were different ───

/// What the amount a scenario comes to is, where it is not all the tax there would be.
const _charged = {
  'hiring': 'hiring',
  'dividends': 'dividends',
  'import': 'import',
  'new_market': 'customers',
  'cross_border_saas': 'customers',
  'new_branch': 'change',
  'new_activity': 'change',
  'structure_change': 'change',
  'relocation': 'together',
};

/// What the profit of each of these is: all of it, or what changes in it.
const _profitOf = {'new_entity': 'planned', 'relocation': 'together'};

/// What an amount does to the profit where no column shows it: nothing, or something the page cannot
/// say.
enum _Silence { withheld, unsaid, several, steady }

_Silence? _silenceOf(List<Json> points, Set<String> columns) {
  if (columns.contains('profit') || columns.contains('left')) return null;
  Iterable<Object?> said(Json point) => [point['profit'], point['left']].nonNulls;

  if (points.any(
    (point) => [
      point['liability'],
      ...said(point),
    ].any((metric) => mapOf(metric)['reason'] == 'not_permitted'),
  )) {
    return _Silence.withheld;
  }
  if (points.every((point) => said(point).any((metric) => !isKnown(Metric.from(metric))))) {
    return _Silence.unsaid;
  }
  if (points.every((point) => point.containsKey('profit') && point['profit'] == null)) {
    return _Silence.several;
  }

  return columns.isEmpty ? _Silence.steady : null;
}

/// What moves with one figure, a row for each step either side of it, and what does not move.
///
/// A column that is the same on every row says nothing a sentence does not, so it is left out. Where
/// none is left the page says that nothing changes, unless the amounts are withheld from this reader
/// or not known: they may well change, and that is what the page says.
({List<ScenarioTable> tables, List<String> notes}) ifDifferent(Reading reading) {
  final Reading(:strings, :formats, :answer) = reading;
  final kind = answer['scenario_type'];
  final profitOf = _profitOf[kind] ?? 'change';
  final moved = reading.rows('sensitivity');
  String label(Json one) => reading.words(one, 'label') ?? '';
  String count(Object? value) => isolated(formats.count(num.tryParse('$value')));
  String without(Object? change) => '$change'.replaceFirst('-', '');

  /* An amount moves by a share of itself. A handful of people moves by one of them. */
  String stepOf(Json point) {
    final change = point['change_percent'];
    final supposed = point['is_the_assumption'] == true;

    if (change == null) {
      return supposed
          ? strings('legal.scenario.different.asSupposedBy', {'by': count(point['value'])})
          : count(point['value']);
    }
    if (supposed) return strings('legal.scenario.different.asSupposed');

    return strings(
      '$change'.startsWith('-')
          ? 'legal.scenario.different.lower'
          : 'legal.scenario.different.higher',
      {'by': percentOf(without(change))},
    );
  }

  /// The columns that are not the same on every row, by what each is.
  Map<String, (String, Cell Function(Json point))> columnsOf(List<Json> points) {
    bool varies(Object? Function(Json point) read) =>
        {for (final point in points) read(point)}.length > 1;
    Object? amount(Object? metric) => switch (Metric.from(metric)) {
      Metric(isRange: true, :final low, :final high) => ('$low', '$high'),
      Metric(isAvailable: true, :final raw) => '$raw',
      _ => null,
    };

    return {
      for (final (key, words) in [
        ('liability', 'charge.${_charged[kind] ?? 'tax'}'),
        ('profit', 'profit.$profitOf'),
        ('left', 'left.$profitOf'),
      ])
        if (varies((point) => amount(point[key])))
          key: (strings('legal.scenario.different.$words'), (point) => _money(point[key])),
      for (final key in ['limits_crossed', 'would_apply'])
        if (varies((point) => point[key]))
          key: (
            strings('legal.scenario.different.$key'),
            (point) => FigureCell(counted(point[key]), kind: MetricKind.count),
          ),
    };
  }

  final stepped = [
    for (final one in moved)
      if (rowsOf(one['points']) case final points when points.isNotEmpty)
        (one: one, points: points, columns: columnsOf(points)),
  ];
  List<String> silent(_Silence why) => [
    for (final (:one, :points, :columns) in stepped)
      if (_silenceOf(points, columns.keys.toSet()) == why) label(one),
  ];

  final levers = [
    for (final one in rowsOf(mapOf(answer['financial'])['sensitivity']))
      _steps(
        label(one),
        rowsOf(one['points']),
        (point) => point['is_the_assumption'] == true
            ? strings('legal.scenario.different.asSupposedBy', {
                'by': percentOf(point['change_percent']),
              })
            : percentOf(point['change_percent']),
        [
          for (final (key, words) in [
            ('revenue', 'whatIf.line.revenue'),
            ('net_profit', 'whatIf.line.net_profit'),
            ('net_profit_after_tax', 'legal.scenario.table.left'),
          ])
            if (rowsOf(one['points']).any((point) => Metric.from(point[key]).isAvailable))
              (strings(words), (point) => _money(point[key])),
        ],
      ),
  ];

  return (
    tables: [
      ...levers,
      for (final (:one, :points, :columns) in stepped)
        if (columns.isNotEmpty) _steps(label(one), points, stepOf, [...columns.values]),
    ],
    notes: [
      for (final (:one, :points, :columns) in stepped)
        if (_silenceOf(points, columns.keys.toSet()) == _Silence.steady)
          _steady(strings, one, label(one), count),
      for (final why in const [_Silence.withheld, _Silence.unsaid, _Silence.several])
        if (silent(why) case final what when what.isNotEmpty)
          strings('legal.scenario.different.${why.name}', {'what': formats.list(what)}),
      ...sayOnce(strings, [
        for (final one in moved)
          if (listOf(one['points']).isEmpty) (label(one), reading.words(one, 'reason')),
      ]),
    ],
  );
}

/// One figure of each step beside it, or several under their names.
ScenarioTable _steps(
  String title,
  List<Json> points,
  String Function(Json point) stepOf,
  List<(String label, Cell Function(Json point) cell)> columns,
) => ScenarioTable(title, heading: columns.length == 1 ? columns.first.$1 : null, [
  for (final point in points)
    ScenarioRow(
      stepOf(point),
      strong: point['is_the_assumption'] == true,
      beside: columns.length == 1 ? columns.first.$2(point) : null,
      lines: [
        if (columns.length > 1)
          for (final (label, cell) in columns) (label, cell(point)),
      ],
    ),
]);

String _steady(Strings strings, Json one, String what, String Function(Object? value) count) {
  final points = rowsOf(one['points']);
  final change = points.first['change_percent'];

  return change == null
      ? strings('legal.scenario.different.steadyBetween', {
          'what': what,
          'low': count(points.first['value']),
          'high': count(points.last['value']),
        })
      : strings('legal.scenario.different.steady', {
          'what': what,
          'by': percentOf('$change'.replaceFirst('-', '')),
        });
}

/// Why the figures of a move or of a sales scenario could not be worked out, where that is the
/// answer.
String? whyNoFigures(Reading reading) {
  final financial = mapOf(reading.answer['financial']);
  if (financial['revenue'] == null || financial['baseline'] != null || financial['from'] != null) {
    return null;
  }

  return whyNot(reading.strings, financial['revenue']);
}

/// The reason a figure is missing, as a sentence. Null where there is one, or none was asked for.
String? whyNot(Strings strings, Object? metric) => metric == null
    ? null
    : Metric.from(metric).refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));
