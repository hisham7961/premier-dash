/// The black piece of a subject: what each place of a study answers on it, drawn as the question asks.
///
/// A share that may be owned is a field as wide as the share. Costs that may be compared stand on one scale, and those
/// that may not each stand for themselves. The way out of a place is its days, what could go wrong its blocks, a tax its
/// rates. A place nobody looked into is hatched, whatever the question.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart' show SmallWords;
import 'expansion_board.dart' show besideEach, hueOfAnswer;
import 'expansion_words.dart';
import 'legal_rates.dart' show percentOf;
import 'scenario_tables.dart' show whyNot;

/// What was found is read under the drawing where it is the answer itself, and not once more where it was read.
bool isToldAbove(Json subject, Json cell) =>
    subject['shape'] == 'requirement' && cell['rules'] == null ||
    answerFor(cell) != null && cell['outcome'] == 'unknown';

class SubjectAnswers extends StatelessWidget {
  const SubjectAnswers(this.subject, {super.key, required this.places, required this.currency});

  final Json subject;
  final List<Json> places;

  /// The money of the study.
  final String currency;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final answered = [
      for (final place in places)
        if (isAnswered(cellOf(subject, place))) place,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.five,
      children: [
        if (subject['group'] == 'tax')
          _Rates(subject, places: answered)
        else
          for (final place in answered) _of(context, strings, place, answered),
      ],
    );
  }

  Widget _of(BuildContext context, Strings strings, Json place, List<Json> answered) {
    final cell = cellOf(subject, place);
    final name = wordsOf(strings, place, 'name') ?? '';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: switch (subject['shape']) {
        'permission' => _permission(context, strings, name, cell),
        'money' => _money(context, strings, name, cell, answered),
        'risk_list' => _risks(context, strings, name, cell),
        _ => _asked(context, strings, name, cell),
      },
    );
  }

  Widget _name(BuildContext context, String name) =>
      NameText(name, style: context.type.titleMedium);

  // ─── May it be done ───

  List<Widget> _permission(BuildContext context, Strings strings, String name, Json cell) {
    final answer = answerFor(cell);
    final outcome = mapOf(cell['for_this_study'])['outcome'];
    final basis = mapOf(mapOf(cell['for_this_study'])['basis']);
    final cap = _number(basis['cap_percent'] ?? cell['cap_percent']);
    final turnover = _Turnover.of(basis, currency);

    return [
      AnswerField(
        name: name,
        says: answerIn(strings, cell),
        hue: hueOfAnswer(context, cell),
        share: cap != null && outcome == 'capped' ? (cap / 100).clamp(0, 1) : 1,
      ),
      if (turnover != null)
        _TurnoverLine(turnover, currency: currency, hue: hueOfAnswer(context, cell)),
      // Where the place itself gives no answer, what was found says more than that none can be drawn.
      if (answer != null && cell['outcome'] != 'unknown')
        ProseText(wordsOf(strings, answer, 'reason') ?? '', style: context.type.bodyMedium)
      else if (isFound(cell))
        ProseText(
          written(wordsOf(strings, cell, 'statement') ?? ''),
          style: context.type.bodyMedium,
        ),
      SmallWords([...nearOf(strings, cell), _unchecked(strings, cell)]),
    ];
  }

  String? _unchecked(Strings strings, Json cell) =>
      cell['rules'] == null && isFound(cell) && cell['needs_expert_verification'] == true
      ? strings('legal.expansion.unchecked')
      : null;

  // ─── What it costs, and how long it takes ───

  /// The most any of [answered] comes to, where the server sets them against each other and two of them have an amount.
  double? _scale(List<Json> answered) {
    if (mapOf(subject['comparability'])['state'] != 'same_conditions') return null;
    final most = [
      for (final place in answered)
        if (_span(figureOf(cellOf(subject, place))) case (_, final high)) high,
    ];

    return most.length < 2 ? null : most.reduce((a, b) => a > b ? a : b);
  }

  static (double, double)? _span(Metric? figure) {
    if (figure == null) return null;
    final (low, high) = figure.isRange
        ? (_number(figure.low), _number(figure.high))
        : figure.isAvailable
        ? (_number(figure.raw), _number(figure.raw))
        : (null, null);

    return low == null || high == null || high <= 0 ? null : (low, high);
  }

  List<Widget> _money(
    BuildContext context,
    Strings strings,
    String name,
    Json cell,
    List<Json> answered,
  ) {
    final figure = figureOf(cell);
    final quoted = Metric.from(cell['native_figure']);
    final isConverted = figure != null && (figure.isAvailable || figure.isRange);
    final isQuoted = quoted.isAvailable || quoted.isRange;
    final span = _span(figure);
    final most = _scale(answered);
    final steps = stepsOf(cell);
    final length = lengthIn(strings, cell);
    final hasLength = length != null && Metric.from(cell['takes']).reason == null;

    return [
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [_name(context, name), SmallWords(nearOf(strings, cell))],
      ),
      if (hasLength) ProseText(length, style: context.type.headlineSmall),
      if (steps.any((step) => step['days'] != null)) _Days(steps),
      if (figure?.reason == 'not_yet_measured')
        ProseText(
          whyNot(strings, mapOf(cell['breakdown'])['total']) ?? '',
          style: context.type.bodyMedium,
        )
      else if (figure != null)
        CostText(
          cell,
          style: // Two amounts on one line are each kept with their money.
          (hasLength || figure.isRange ? FigureSize.row : FigureSize.head).style(
            context,
          ),
        ),
      if (most != null && span != null)
        ExcludeSemantics(
          child: _Amount(low: span.$1 / most, high: span.$2 / most),
        )
      else if (span != null && span.$1 < span.$2)
        const ExcludeSemantics(child: _Between())
      else if (span != null)
        ?_madeOf(cell),
      if (isQuoted && isConverted)
        NameAndFigure(
          least: 80,
          way: Directionality.of(context),
          children: [
            Text(strings('legal.expansion.quoted'), style: context.type.bodySmall),
            Figure(quoted, style: context.type.bodySmall),
          ],
        ),
      SmallWords([
        if (isQuoted && !isConverted)
          strings('legal.expansion.noRate', {'date': dayOf(strings, cell['as_of'])}),
        if (length != null && !hasLength) length,
        _unchecked(strings, cell),
      ]),
    ];
  }

  /// The parts of an amount that stands for itself, where all of them are quoted in one money.
  Widget? _madeOf(Json cell) {
    final parts = [for (final part in partsOf(cell)) Metric.from(part['native_figure'])];
    final amounts = [for (final part in parts) ?_number(part.raw)];

    return parts.length < 2 ||
            amounts.length < parts.length ||
            amounts.any((one) => one <= 0) ||
            {for (final part in parts) part.currency}.length > 1
        ? null
        : ExcludeSemantics(child: _MadeOf(amounts));
  }

  // ─── What could go wrong ───

  List<Widget> _risks(BuildContext context, Strings strings, String name, Json cell) => [
    _name(context, name),
    if (risksOf(cell) case final risks when risks.isNotEmpty)
      LayoutBuilder(
        builder: (context, room) {
          final least = 76 * MediaQuery.textScalerOf(context).scale(1);
          final across = (room.maxWidth / least).floor().clamp(1, risks.length.clamp(1, 4));

          return besideEach(across, [
            for (final risk in risks)
              _Block(
                strings('legal.risk.severity.${risk['severity']}'),
                hue: hueOfSeverity(context, risk['severity']),
              ),
          ]);
        },
      )
    else if (isFound(cell))
      ProseText(written(wordsOf(strings, cell, 'statement') ?? ''), style: context.type.bodyMedium),
    SmallWords([...nearOf(strings, cell), _unchecked(strings, cell)]),
  ];

  // ─── What is asked for ───

  List<Widget> _asked(BuildContext context, Strings strings, String name, Json cell) => [
    _name(context, name),
    if (isFound(cell))
      ProseText(
        written(wordsOf(strings, cell, 'statement') ?? ''),
        style: context.type.titleMedium,
      ),
    for (final one in requirementsOf(cell))
      Padding(
        padding: const EdgeInsets.only(top: Space.one),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.one,
          children: [
            ProseText(
              written(wordsOf(strings, one, 'statement') ?? ''),
              style: context.type.bodyMedium,
            ),
            _Market(
              one['applies_to_all_markets'] == true
                  ? strings('legal.expansion.everyMarket')
                  : strings('legal.expansion.forMarkets', {
                      'markets': namesOf(strings, [
                        for (final market in rowsOf(one['triggered_by_named']))
                          wordsOf(strings, market, 'name'),
                      ]),
                    }),
              isEvery: one['applies_to_all_markets'] == true,
            ),
          ],
        ),
      ),
    SmallWords([_otherMarkets(strings, cell), ...nearOf(strings, cell), _unchecked(strings, cell)]),
  ];

  /// The rules on trade with markets the study does not name, counted and not told.
  String? _otherMarkets(Strings strings, Json cell) {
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
}

double? _number(Object? figure) => double.tryParse('${figure ?? ''}');

/// How bad something could be, in the hue that says so.
HueStep? hueOfSeverity(BuildContext context, Object? severity) => switch (severity) {
  'critical' => context.hues.coral,
  'high' => context.hues.amber,
  'medium' => context.hues.sky,
  _ => null,
};

/// A place and what it answers on a field in the hue of the answer. Where only a share of the thing may be had the field
/// is whole as far as that share and hatched beyond it.
class AnswerField extends StatelessWidget {
  const AnswerField({super.key, required this.name, required this.says, this.hue, this.share = 1});

  final String name;
  final String says;
  final HueStep? hue;
  final double share;

  @override
  Widget build(BuildContext context) {
    final ink = hue?.on ?? context.shades.text;
    Widget words(Color ink) => Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        NameText(name, style: context.type.bodyMedium?.copyWith(color: ink)),
        Text(says, style: context.type.titleLarge?.copyWith(color: ink)),
      ],
    );
    final whole = bead(context, hue?.hue ?? Ground.raised(context), corner: Corner.inner);
    const room = EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.two);

    if (share >= 1) {
      return DecoratedBox(
        decoration: whole,
        child: Padding(padding: room, child: words(ink)),
      );
    }

    return LayoutBuilder(
      builder: (context, box) {
        final solid = box.maxWidth * share;
        final isInside = solid >= 148 * MediaQuery.textScalerOf(context).scale(1);
        final field = Stack(
          children: [
            Positioned.fill(
              child: Hatched(
                radius: BorderRadius.circular(Corner.inner),
                step: 8,
                color: hue?.hue ?? context.shades.text3,
              ),
            ),
            Container(
              width: solid,
              constraints: const BoxConstraints(minHeight: 28),
              decoration: whole,
              padding: isInside ? room : null,
              child: isInside ? words(ink) : null,
            ),
          ],
        );

        return isInside
            ? field
            : Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [words(context.shades.text), field],
              );
      },
    );
  }
}

/// The places with no answer on a subject, each hatched and with the reason.
class SilentPlaces extends StatelessWidget {
  const SilentPlaces(this.subject, {super.key, required this.places});

  final Json subject;
  final List<Json> places;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        for (final place in places)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              NameText(wordsOf(strings, place, 'name') ?? '', style: context.type.titleMedium),
              SizedBox(
                height: 14,
                child: Hatched(
                  radius: BorderRadius.circular(Corner.mark),
                  step: 6,
                  color: context.shades.text3,
                ),
              ),
              ProseText(nothingIn(strings, cellOf(subject, place)), style: context.type.bodySmall),
            ],
          ),
      ],
    );
  }
}

/// What a company expects to sell and the amount from which something is owed, on one line from nought.
class _Turnover {
  const _Turnover(this.low, this.high, this.from);

  /// Null where one of the two is not on file, or no rate brings them into one money.
  static _Turnover? of(Json basis, String currency) {
    final band = mapOf(basis['turnover_band']);
    final low = _number(band['low'] ?? band['high']);
    final high = _number(band['high'] ?? band['low']);
    final from = _number(
      basis['threshold_currency'] == currency
          ? basis['turnover_threshold']
          : basis['threshold_in_study_currency'],
    );

    return low == null || high == null || from == null || high <= 0 || from <= 0
        ? null
        : _Turnover(low, high, from);
  }

  final double low;
  final double high;
  final double from;
}

class _TurnoverLine extends StatelessWidget {
  const _TurnoverLine(this.turnover, {required this.currency, required this.hue});

  final _Turnover turnover;
  final String currency;
  final HueStep? hue;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final end = (turnover.high > turnover.from ? turnover.high : turnover.from) * 1.08;
    double at(double value) => value / end;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        ExcludeSemantics(
          child: SizedBox(
            height: 26,
            child: LayoutBuilder(
              builder: (context, room) => Stack(
                children: [
                  PositionedDirectional(
                    start: 0,
                    end: 0,
                    top: 6,
                    bottom: 6,
                    child: DecoratedBox(decoration: bead(context, Ground.raised(context))),
                  ),
                  PositionedDirectional(
                    start: room.maxWidth * at(turnover.low),
                    width: (room.maxWidth * at(turnover.high - turnover.low)).clamp(
                      6,
                      room.maxWidth,
                    ),
                    top: 6,
                    bottom: 6,
                    child: Hatched(
                      radius: BorderRadius.circular(Corner.mark),
                      step: 5,
                      color: context.shades.text,
                    ),
                  ),
                  PositionedDirectional(
                    start: room.maxWidth * at(turnover.from) - 2,
                    width: 4,
                    top: 0,
                    bottom: 0,
                    child: DecoratedBox(
                      decoration: bead(context, hue?.hue ?? context.shades.text, corner: 2),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
        ProseText(
          '${strings('legal.expansion.turnover')}: '
          '${isolated('${formats.count(turnover.low.round())} – ${formats.count(turnover.high.round())} $currency')}',
          style: context.type.bodySmall,
        ),
      ],
    );
  }
}

/// An amount on the scale of all places: whole as far as it is sure, hatched to where it may go.
class _Amount extends StatelessWidget {
  const _Amount({required this.low, required this.high});

  final double low;
  final double high;

  @override
  Widget build(BuildContext context) => SizedBox(
    height: 16,
    child: LayoutBuilder(
      builder: (context, room) => Row(
        children: [
          SizedBox(
            width: (room.maxWidth * low).clamp(4, room.maxWidth),
            child: DecoratedBox(
              decoration: bead(context, context.hues.coral.hue, corner: Corner.mark),
              child: const SizedBox.expand(),
            ),
          ),
          if (high > low)
            SizedBox(
              width: room.maxWidth * (high - low),
              child: Hatched(
                radius: BorderRadius.circular(Corner.mark),
                step: 5,
                color: context.hues.coral.hue,
                child: const SizedBox.expand(),
              ),
            ),
        ],
      ),
    ),
  );
}

/// Somewhere between two amounts, on no scale but its own.
class _Between extends StatelessWidget {
  const _Between();

  @override
  Widget build(BuildContext context) => SizedBox(
    height: 16,
    child: Row(
      spacing: 3,
      children: [
        _end(context),
        Expanded(
          child: Hatched(
            radius: BorderRadius.circular(Corner.mark),
            step: 5,
            color: context.hues.coral.hue,
            child: const SizedBox.expand(),
          ),
        ),
        _end(context),
      ],
    ),
  );

  Widget _end(BuildContext context) => SizedBox(
    width: 5,
    child: DecoratedBox(
      decoration: bead(context, context.hues.coral.hue),
      child: const SizedBox.expand(),
    ),
  );
}

/// What an amount is made of, each part as wide as its share and told from its neighbour by its shade.
class _MadeOf extends StatelessWidget {
  const _MadeOf(this.parts);

  final List<double> parts;

  @override
  Widget build(BuildContext context) {
    final all = parts.fold(0.0, (sum, one) => sum + one);

    return SizedBox(
      height: 16,
      child: Row(
        spacing: 3,
        children: [
          for (final (at, part) in parts.indexed)
            Expanded(
              flex: (part / all * 1000).round().clamp(20, 1000),
              child: DecoratedBox(
                decoration: bead(
                  context,
                  at.isEven ? context.hues.coral.hue : context.hues.coral.deep,
                  corner: Corner.mark,
                ),
                child: const SizedBox.expand(),
              ),
            ),
        ],
      ),
    );
  }
}

/// The number of a step, the same in the drawing and in the row that tells of it.
class StepMark extends StatelessWidget {
  const StepMark(this.number, {super.key});

  final int number;

  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: bead(context, context.hues.sky.hue, corner: Corner.mark),
    child: SizedBox.square(
      dimension: 24 * MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.3).scale(1),
      child: Center(
        child: Text(
          '$number',
          textScaler: MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.3),
          style: context.type.labelLarge?.copyWith(color: context.hues.sky.on),
        ),
      ),
    ),
  );
}

/// The way out, each step as long as its days, by its number. One nobody knows the days of is hatched.
class _Days extends StatelessWidget {
  const _Days(this.steps);

  final List<Json> steps;

  @override
  Widget build(BuildContext context) {
    final days = [for (final step in steps) (step['days'] as num?)?.toDouble()];
    final all = days.nonNulls.fold(0.0, (sum, one) => sum + one);

    return ExcludeSemantics(
      child: Row(
        textDirection: TextDirection.ltr,
        spacing: 3,
        children: [
          for (final (at, one) in days.indexed)
            Expanded(
              // A step of a day among months keeps the room of its number.
              flex: ((one ?? all * 0.12).clamp(all * 0.1, all) * 10).round().clamp(1, 1 << 20),
              child: SizedBox(
                height: 36,
                child: one == null
                    ? Hatched(
                        radius: BorderRadius.circular(Corner.small),
                        color: context.shades.text3,
                        child: const SizedBox.expand(),
                      )
                    : DecoratedBox(
                        decoration: bead(context, context.hues.sky.hue, corner: Corner.small),
                        child: Center(
                          child: Text(
                            '${at + 1}',
                            textScaler: MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.3),
                            style: context.type.labelLarge?.copyWith(color: context.hues.sky.on),
                          ),
                        ),
                      ),
              ),
            ),
        ],
      ),
    );
  }
}

class _Block extends StatelessWidget {
  const _Block(this.says, {this.hue});

  final String says;
  final HueStep? hue;

  @override
  Widget build(BuildContext context) => Container(
    constraints: const BoxConstraints(minHeight: 56),
    decoration: bead(context, hue?.hue ?? Ground.raised(context), corner: Corner.small),
    padding: const EdgeInsets.all(Space.two),
    alignment: AlignmentDirectional.bottomStart,
    child: Text(
      says,
      style: context.type.labelLarge?.copyWith(color: hue?.on ?? context.shades.text),
    ),
  );
}

/// Whom a requirement is asked for: one market by its name, or every one.
class _Market extends StatelessWidget {
  const _Market(this.says, {required this.isEvery});

  final String says;
  final bool isEvery;

  @override
  Widget build(BuildContext context) => Container(
    decoration: bead(
      context,
      isEvery ? context.hues.sky.hue : null,
      edge: isEvery ? null : context.hues.sky.hue,
    ),
    padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: 3),
    child: Text(
      says,
      style: context.type.labelMedium?.copyWith(
        color: isEvery ? context.hues.sky.on : context.shades.text,
      ),
    ),
  );
}

/// Each tax the rules of one place at least state, with what every place charges. A lower rate is not a lower tax, so
/// they stand beside each other as figures and on no scale.
class _Rates extends StatelessWidget {
  const _Rates(this.subject, {required this.places});

  final Json subject;
  final List<Json> places;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final taxes = <Object?, String>{
      for (final place in places)
        for (final tax in taxesSaid(cellOf(subject, place)))
          tax['tax']: wordsOf(strings, tax, 'label') ?? '',
    };

    return LayoutBuilder(
      builder: (context, room) {
        final isEven =
            room.maxWidth / places.length >= 92 * MediaQuery.textScalerOf(context).scale(1);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (isEven)
              besideEach(places.length, [
                for (final place in places)
                  NameText(wordsOf(strings, place, 'name') ?? '', style: context.type.titleMedium),
              ], gap: Space.three),
            for (final MapEntry(key: tax, value: name) in taxes.entries)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Text(name, style: context.type.bodySmall),
                  besideEach(isEven ? places.length : 2, [
                    for (final place in places)
                      _rate(
                        context,
                        strings,
                        place,
                        taxesSaid(cellOf(subject, place))
                            .where((one) => one['tax'] == tax)
                            .firstOrNull,
                        isNamed: !isEven,
                      ),
                  ], gap: Space.three),
                ],
              ),
          ],
        );
      },
    );
  }

  Widget _rate(
    BuildContext context,
    Strings strings,
    Json place,
    Json? tax, {
    required bool isNamed,
  }) {
    final small = context.type.bodySmall;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (isNamed) NameText(wordsOf(strings, place, 'name') ?? '', style: small),
        if (tax == null) Text(strings('legal.expansion.saysNothing'), style: small),
        for (final line in rowsOf(tax?['lines']))
          if (line['unit'] == 'percent' && line['rate'] != null && line['applies_per'] == null) ...[
            Text(percentOf(line['rate']), style: FigureSize.head.style(context)),
            // Two rates of one tax are told from each other by the rules that state them.
            if (rowsOf(tax?['lines']).length > 1)
              ProseText(written(wordsOf(strings, line, 'title') ?? ''), style: small)
            else if (wordsOf(strings, mapOf(line['charged_on']), 'label') case final base?)
              Text(base, style: small),
          ] else
            ProseText(
              line['rate'] == null
                  ? written(wordsOf(strings, line, 'title') ?? '')
                  : rateInWords(strings, line),
              style: context.type.bodyMedium,
            ),
        if (tax != null)
          if (contestedIn(strings, tax) case final words?) ProseText(words, style: small),
      ],
    );
  }
}
