/// What a scenario comes to, drawn: an amount as what it is made of or what is taken from it, an answer that is a number
/// of duties as those duties.
///
/// The rules are the web's (`scenarioDrawing.js`). Every figure that is written is one that was sent; only where a bar
/// begins is found, by which of them follow each other.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'expansion_words.dart' show dayOf;
import 'scenario_tables.dart';
import 'scenario_words.dart';

/// One amount on the scale of the piece. [isLead] is the headline itself, whose figure stands over the bars.
typedef AmountBar = ({
  String name,
  String? note,
  Metric metric,
  double from,
  double until,
  double of,
  bool isLead,
});

double _size(Metric metric) => double.parse('${metric.raw}');

/// The amounts beside the headline on one scale: what it is made of end to end, what is taken from something where that
/// ends, the rest from nought. None where they are not all known, in one currency and over nought.
List<AmountBar> barsOf(Reading reading) {
  final headline = mapOf(reading.answer['headline']);
  final figure = headline['figure'] == null ? null : Metric.from(headline['figure']);
  final border = borderTable(reading);
  final told = <(String, String?, Metric)>[
    if (border.rows.isNotEmpty)
      for (final row in border.rows)
        if (row.beside case FigureCell(:final metric))
          (row.what, row.under.join(' '), metric)
        else
          (row.what, null, Metric.missing)
    else
      for (final one in rowsOf(headline['beside']))
        (reading.words(one, 'label') ?? '', null, Metric.from(one['figure'])),
  ];
  final all = [for (final (_, _, metric) in told) metric, ?figure];
  if (told.isEmpty ||
      !all.every(
        (one) =>
            one.isAvailable &&
            (double.tryParse('${one.raw}') ?? -1) >= 0 &&
            one.currency == all.first.currency,
      )) {
    return const [];
  }

  bool near(double a, double b) => (a - b).abs() < 0.005 * math.max(1, b.abs() / 1000);
  final whole = figure == null ? null : _size(figure);
  final values = [for (final (_, _, metric) in told) _size(metric)];
  // How many of them, from the first, come to the headline.
  var parts = 0;
  if (whole != null) {
    var sum = values.first;
    for (var at = 1; at < values.length && parts == 0; at++) {
      sum += values[at];
      if (near(sum, whole)) parts = at + 1;
    }
  }
  final starts = <double>[];
  for (final (at, value) in values.indexed) {
    if (at < parts) {
      starts.add(at == 0 ? 0 : starts[at - 1] + values[at - 1]);
      continue;
    }
    final follows = [if (whole != null && parts == 0) whole, ...values.take(at)]
        .where((one) => values.indexed.any((sum) => sum.$1 != at && near(one + value, sum.$2)))
        .firstOrNull;
    starts.add(follows ?? (values.length == 1 && whole != null ? whole : 0));
  }
  final bars = [
    // What one thing alone is taken from is the other bar.
    if (values.length == 1 && whole != null)
      (reading.words(headline, 'label') ?? '', null, figure!, 0.0, whole, true),
    for (final (at, (name, note, metric)) in told.indexed)
      (name, note, metric, starts[at], starts[at] + values[at], false),
  ];
  final end = bars.map((bar) => bar.$5).reduce(math.max);

  return end <= 0
      ? const []
      : [
          for (final (name, note, metric, from, until, isLead) in bars)
            (
              name: name,
              note: note,
              metric: metric,
              from: from,
              until: until,
              of: end,
              isLead: isLead,
            ),
        ];
}

/// Duties by what they are read under, each with how it would fall: `yes`, `unknown`, `no`.
typedef DutyRow = ({String name, Map<String, int> falls, bool isSame});

const _sides = {'only_first': 0, 'only_second': 1};

/// The duties of an answer by subject, by place where there are several, and where two situations are set beside each other
/// by the one each falls on.
List<DutyRow> dutiesDrawn(Reading reading) {
  final Reading(:strings, :answer, :catalogue) = reading;
  final compared = rowsOf(answer['comparisons']).firstOrNull;
  if (compared != null) {
    final sides = rowsOf(compared['sides']);

    return [
      for (final effect in const ['only_first', 'only_second', 'not_settled', 'both'])
        if (rowsOf(compared['rows'])
                .where(
                  (row) => row['effect'] == effect && (effect != 'both' || row['kind'] != 'rate'),
                )
                .length
            case final count when count > 0)
          (
            name: switch (_sides[effect]) {
              final side? => inLanguage(strings, sides[side]['en'], sides[side]['ar']) ?? '',
              null => strings(
                effect == 'both' ? 'legal.scenario.side.same' : 'legal.scenario.applies.unknown',
              ),
            },
            falls: {effect == 'not_settled' ? 'unknown' : 'yes': count},
            isSame: effect == 'both',
          ),
    ];
  }

  final written = [
    for (final one in rowsOf(answer['legal_impact']))
      if (one['rule_version_id'] != null) one,
  ];
  final byPlace = {for (final one in written) one['jurisdiction_id']}.length > 1;
  final subjects = mapOf(mapOf(catalogue['meta'])['categories']);
  final rows = <Object?, Map<String, int>>{};
  for (final one in written) {
    rows
        .putIfAbsent(one[byPlace ? 'jurisdiction_id' : 'category'], () => {})
        .update('${one['applies']}', (count) => count + 1, ifAbsent: () => 1);
  }
  int all(Map<String, int> falls) => falls.values.fold(0, (sum, one) => sum + one);

  return [
    for (final MapEntry(:key, value: falls) in rows.entries)
      (
        name: byPlace ? reading.placeOf(key) : labelOf(strings, subjects['$key'], '${key ?? ''}'),
        falls: falls,
        isSame: false,
      ),
  ]..sort((a, b) => all(b.falls) - all(a.falls));
}

/// The one black piece of a scenario: the figure or the sentence, its drawing, and what is to be known in one line.
class ScenarioLead extends StatelessWidget {
  const ScenarioLead(this.reading, {super.key, this.grip});

  final Reading reading;
  final Cuts? grip;

  static const _hues = <HueStep Function(Spectrum hues)>[_sky, _azure, _violet, _teal];
  static HueStep _sky(Spectrum hues) => hues.sky;
  static HueStep _azure(Spectrum hues) => hues.azure;
  static HueStep _violet(Spectrum hues) => hues.violet;
  static HueStep _teal(Spectrum hues) => hues.teal;

  @override
  Widget build(BuildContext context) {
    final Reading(:strings, :answer) = reading;
    final lead = mapOf(answer['headline']);
    final figure = lead['figure'] == null ? null : Metric.from(lead['figure']);
    final bars = barsOf(reading);
    final duties = bars.isEmpty ? dutiesDrawn(reading) : const <DutyRow>[];
    final reason = figure == null ? null : whyNot(strings, lead['figure']);
    final also = [
      for (final one in rowsOf(lead['also'])) ?inLanguage(strings, one['en'], one['ar']),
    ];
    // For a branch beside a company the server counts each line of the drawing in a sentence of its own: it stands over
    // its dots, and not a second time above them.
    final isNamed =
        bars.isEmpty &&
        answer['scenario_type'] == 'new_branch' &&
        also.isNotEmpty &&
        also.length == duties.where((row) => !row.isSame).length;
    final hasReliefs = listOf(mapOf(answer['optimization'])['options']).isNotEmpty;

    return Tile(
      title: reading.words(lead, 'label'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (reading.words(lead, 'statement') case final says?)
                  ProseText(says, style: context.type.headlineSmall)
                else if (figure != null)
                  Figure(
                    figure,
                    size: figure.isAvailable || figure.isRange ? FigureSize.lead : FigureSize.head,
                    marked: false,
                  ),
                ?switch (reason) {
                  final why? => ProseText(why, style: context.type.bodyMedium),
                  null => null,
                },
                if (!isNamed)
                  for (final words in also) ProseText(words, style: context.type.bodyMedium),
              ],
            ),
            for (final (at, bar) in bars.indexed) _bar(context, bar, _hues[at % _hues.length]),
            if (duties.isNotEmpty) _duties(context, duties, isNamed ? also : const []),
            FractionallySizedBox(
              widthFactor: grip == null ? 1 : 0.46,
              alignment: AlignmentDirectional.centerStart,
              child: StateLine([
                Caution(
                  title: strings('legal.scenario.simulated'),
                  points: [
                    strings('legal.scenario.supposedNote'),
                    // An approved relief is listed further down and in no figure: whether it applies is for a person
                    // to decide.
                    if (hasReliefs) strings('legal.scenario.reliefs.notTakenOff'),
                  ],
                  news: News.calm,
                  sign: Signs.info,
                ),
              ]),
            ),
          ],
        ),
      ),
    );
  }

  Widget _bar(BuildContext context, AmountBar bar, HueStep Function(Spectrum hues) hue) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      if (bar.isLead)
        Text(bar.name, style: context.type.bodySmall)
      else
        FigureRow(
          start: Text(
            [written(bar.name), if (bar.note?.isNotEmpty ?? false) bar.note!].join('\n'),
            style: context.type.bodyMedium,
          ),
          end: Figure(bar.metric, marked: false),
        ),
      InHue(
        hue,
        child: Bullet(
          value: bar.until,
          from: bar.from,
          of: bar.of,
          high: 30,
          color: hue(context.hues).hue,
          isNotYet: bar.metric.state != MetricState.ok,
        ),
      ),
    ],
  );

  /// [said] are the sentences that count the rows, in their order, where there are any.
  Widget _duties(BuildContext context, List<DutyRow> rows, List<String> said) {
    final strings = reading.strings;
    String says(String look) => strings('legal.scenario.applies.$look');
    const looks = ['yes', 'unknown', 'no'];
    HueStep hue(String look, Spectrum hues) => switch (look) {
      'yes' => hues.teal,
      'unknown' => hues.amber,
      _ => hues.mute,
    };
    final used = [
      for (final look in looks)
        if (rows.any((row) => row.falls.containsKey(look))) look,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        for (final (at, row) in rows.indexed)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              Text(said.elementAtOrNull(at) ?? row.name, style: context.type.bodyMedium),
              CountDots(
                [
                  for (final look in used)
                    if (row.falls[look] case final count?)
                      (says(look), count, (hues) => hue(look, hues)),
                ],
                unsure: {
                  if ([
                        for (final look in used)
                          if (row.falls.containsKey(look)) look,
                      ].indexOf('unknown')
                      case final at when at >= 0)
                    at,
                },
                says:
                    '${row.name}: ${together(strings, [for (final look in used)
                      if (row.falls[look] case final count?) '${says(look)} ${reading.formats.count(count)}'])}',
              ),
            ],
          ),
        DrawingKey([for (final look in used) (says(look), hue(look, context.hues).hue)]),
      ],
    );
  }
}

/// What was supposed to reach it, and what may be done about the question.
class WhatWasSupposed extends StatelessWidget {
  const WhatWasSupposed(this.reading, {super.key, required this.acts});

  final Reading reading;
  final Widget acts;

  @override
  Widget build(BuildContext context) {
    final Reading(:strings, :formats) = reading;
    final unread = reading.rows('answers_nobody_asked_for');
    final notes = [
      for (final one in reading.rows('taken_as')) ?inLanguage(strings, one['en'], one['ar']),
      if (unread.isNotEmpty)
        strings('legal.scenario.unasked', {
          'answers': formats.list([for (final one in unread) named(reading.words(one, 'label'))]),
        }),
    ];

    return Tile(
      title: strings('legal.scenario.asSupposed'),
      block: (hues) => hues.sky,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Pairs(supposedFacts(reading)),
            for (final note in notes) ProseText(note, style: context.type.bodySmall),
            acts,
          ],
        ),
      ),
    );
  }
}

/// Whom it is about, where, and each thing supposed, in the order they were asked.
List<(String label, String says)> supposedFacts(Reading reading) {
  final Reading(:strings, :scenario, :formats) = reading;
  final supposed = reading.rows('assumptions');
  final changes = supposed.where((one) => one['kind'] == 'change');
  final currency = supposed.where((one) => one['kind'] == 'currency').firstOrNull?['value'];
  // Said with each amount, where there is one.
  final hasAmounts = supposed.any(
    (one) => const ['decimal', 'bands', 'amounts_by_jurisdiction'].contains(one['kind']),
  );

  return [
    for (final (label, says) in [
      (strings('legal.scenario.about'), aboutWhom(strings, scenario)),
      (strings('legal.scenario.where'), placesOf(strings, scenario)),
      (
        strings('legal.scenario.supposed'),
        formats.list([for (final one in changes) changeInWords(strings, one)]),
      ),
      for (final one in supposed)
        if (one['kind'] != 'change' && (one['kind'] != 'currency' || !hasAmounts))
          (
            reading.words(one, 'label') ?? '',
            supposedInWords(
              strings,
              one,
              currency: currency,
              placeOf: reading.placeOf,
              companyOf: reading.companyOf,
            ),
          ),
      for (final one in questionsAsked(reading.rows('answered')))
        (questionInWords(strings, one), answerInWords(strings, one)),
      (strings('legal.scenario.rulesOn'), dayOf(strings, reading.answer['as_of'])),
    ])
      if (says.isNotEmpty) (label, says),
  ];
}
