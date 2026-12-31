/// What leads on a paper on going into a market, the step it waits for, and its lines over the months of the plan.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice, EntryRow;
import '../../../kit/rows.dart' as kit show EntryRow;
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/coded.dart';
import '../parts/former.dart';
import '../parts/lights.dart';
import '../parts/project.dart';
import '../parts/said.dart';
import '../parts/words.dart' show PartsBelow, beside;
import 'market_desk.dart';

/// What holds a paper back, and which of it is a point of its plan that can be given out.
class EntryHolds {
  EntryHolds(this.one);

  final Json one;

  late final bool isDraft = wordOf(one['state']) == 'draft';
  late final List<Json> inTheWay = _held(isInTheWay: true);
  late final List<Json> toWeigh = _held(isInTheWay: false);

  List<Json> _held({required bool isInTheWay}) => [
    for (final each in rowsOf(one['holds_back']))
      if ((each['is_in_the_way'] == true) == isInTheWay) each,
  ];

  /// The open points in the order in which they are said to be in the way. A sentence names its point in words alone, so
  /// they are laid beside each other only where there is one for each.
  late final Map<Json, Json> _points = () {
    if (!isDraft) return <Json, Json>{};
    final said = [
      for (final each in inTheWay)
        if (each['what'] == 'ask_open') each,
    ];
    final open = [
      for (final ask in rowsOf(mapOf(one['newest'])['asks']))
        if (wordOf(ask['state']) == 'open') ask,
    ];

    return {
      if (said.length == open.length)
        for (final (index, one) in said.indexed) one: open[index],
    };
  }();

  Json? pointOf(Json held) => _points[held];

  /// The points the step names.
  Iterable<Json> get named => _points.values;

  /// What the step does not say: beside what is in the way what is to be weighed, and all of it where nothing is asked.
  List<Json> get rest => !isDraft
      ? [...inTheWay, ...toWeigh]
      : inTheWay.isEmpty
      ? const []
      : toWeigh;
}

/// How deep the money goes down and when, its months under it, and what is left in the end.
class EntryLead extends StatelessWidget {
  const EntryLead(this.one, this.shown, {super.key, required this.desk, this.grip});

  final Json one;

  /// The version that is read.
  final Json shown;
  final MarketDesk desk;
  final Cuts? grip;

  String _t(String key) => desk.strings('strategy.parts.project.figures.$key');

  @override
  Widget build(BuildContext context) {
    final figures = mapOf(shown['figures']);
    Metric of(String key) => Metric.from(figureIn(figures, 'base', key));
    final (lowest, net, back) = (of('lowest_cash'), of('net_cash'), of('payback_months'));
    final month = lowest.isAvailable && lowest.meta['month'] is String
        ? isolated(desk.formats.bucket(lowest.meta['month'] as String, 'month'))
        : null;
    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: isolated('${one['name']}'),
      about: beside(desk.strings, [
        amidLine(
          desk.t('entry.about', {
            'market': named(desk.name(one['market'])),
            'n': desk.count(shown['version']),
          }),
        ),
        amidLine(desk.label(one['state'])),
      ]),
      child: Builder(
        builder: (context) {
          final small = context.type.bodySmall;

          return PartsBelow(spacing: Space.three, [
            PartsBelow(spacing: Space.one, [
              Text(beside(desk.strings, [_t('lowest_cash'), ?month]), style: small),
              Figure(lowest, size: FigureSize.lead),
              if (back.isAvailable)
                Text(
                  desk.says(
                    _t('payback_months'),
                    measureOf(
                      'payback_months',
                      back.currency,
                    ).write(Decimal.tryParse('${back.raw}')),
                  ),
                  style: small,
                )
              else
                for (final note in figureNotes([
                  (_t('lowest_cash'), lowest),
                  (_t('payback_months'), back),
                ], desk.strings))
                  ProseText(note.text, style: small),
            ]),
            ProjectCash(figures, isWithin: true, how: [desk.t('entry.cashHow')]),
            AboveGrip(
              grip,
              child: PartsBelow(spacing: 0, [
                Text(_t('net_cash'), style: small),
                Figure(net, size: FigureSize.row, marked: false),
              ]),
            ),
          ]);
        },
      ),
    );
  }
}

/// What the paper waits for: what has to be settled first with the point given out on its line, or the word that makes it
/// ready. On an earlier version it says so and leads back.
class EntryStep extends StatelessWidget {
  const EntryStep(
    this.one, {
    super.key,
    required this.desk,
    required this.holds,
    this.past,
    this.toNewest,
    this.acts,
    this.give,
    this.grip,
  });

  final Json one;
  final MarketDesk desk;
  final EntryHolds holds;
  final Json? past;
  final VoidCallback? toNewest;
  final Widget? acts;
  final PageAct Function(Json ask)? give;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final isPast = past != null;
    final held = isPast || !holds.isDraft
        ? const <Json>[]
        : holds.inTheWay.isEmpty
        ? holds.toWeigh
        : holds.inTheWay;
    final title = isPast
        ? desk.t('entry.versionOf', {'n': desk.count(past!['version'])})
        : !holds.isDraft
        ? desk.label(one['state']) ?? ''
        : desk.t(
            'entry.${holds.inTheWay.isNotEmpty
                ? 'inTheWay'
                : held.isNotEmpty
                ? 'toWeigh'
                : 'holdsBack'}',
          );

    // Lime where this reader has the step: to make it ready, or to give out what is still open.
    final isTheirs =
        acts != null && holds.isDraft && (holds.inTheWay.isEmpty || holds.named.isNotEmpty);

    return Tile(
      rank: isTheirs ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          BesideGrip(grip, child: Text(title, style: context.type.titleMedium)),
          if (isPast) ProseText(desk.t('entry.pastNote')),
          if (desk.byAndAt(one['decided_by'], one['decided_at']) case final by?)
            Text(by, style: context.type.bodySmall),
          if (one['decided_because'] case final String why) QuoteText(why),
          if (!isPast && holds.inTheWay.isEmpty && holds.toWeigh.isEmpty)
            ProseText(desk.t('entry.nothingHolds')),
          if (held.isNotEmpty)
            ShortList(first: 4, [
              for (final each in held)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: Space.one),
                  child: _held(context, each),
                ),
            ]),
          SaidLines(one['note_on_approval'], isQuiet: true),
          ?acts,
          if (listOf(one['answered_before']).isNotEmpty) FormerAnswers(one['answered_before']),
          if (toNewest case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(desk.t('entry.toNewest'), onPressed: open),
            ),
        ]),
      ),
    );
  }

  Widget _held(BuildContext context, Json held) {
    final said = ProseText(sentenceOf(desk.strings, held['said']) ?? '');
    final point = holds.pointOf(held);
    if (point == null) return said;

    return Wrap(
      alignment: WrapAlignment.spaceBetween,
      crossAxisAlignment: WrapCrossAlignment.center,
      spacing: Space.two,
      runSpacing: Space.one,
      children: [
        said,
        if (point['note'] case final String note) QuoteText(note),
        if (give case final give?) IntrinsicWidth(child: ActBar(firm: false, first: give(point))),
      ],
    );
  }
}

/// What is to be weighed before somebody decides, each with its light.
class EntryWeighs extends StatelessWidget {
  const EntryWeighs(this.held, {super.key, required this.desk, required this.isDraft});

  final List<Json> held;
  final MarketDesk desk;
  final bool isDraft;

  @override
  Widget build(BuildContext context) => Tile(
    title: desk.t(isDraft ? 'entry.toWeigh' : 'entry.holdsBack'),
    child: isDraft
        ? PartsBelow(spacing: Space.three, [
            for (final each in held)
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.three,
                children: [
                  Padding(
                    padding: const EdgeInsets.only(top: Space.one),
                    child: PointLight(context.hues.amber),
                  ),
                  Expanded(child: ProseText(sentenceOf(desk.strings, each['said']) ?? '')),
                ],
              ),
          ])
        : PartsBelow(spacing: Space.three, [
            SaidLines(
              [
                for (final each in held)
                  if (each['is_in_the_way'] == true) each,
              ],
              title: desk.t('entry.inTheWay'),
              isInTheWay: true,
            ),
            SaidLines([
              for (final each in held)
                if (each['is_in_the_way'] != true) each,
            ], title: desk.t('entry.toWeigh')),
          ]),
  );
}

/// The amounts of a line by the number of their month. Nought is the start itself.
Map<int, double> _amountsOf(Json line) {
  final all = line['amounts'];

  return {
    if (all is List)
      for (final (index, amount) in all.indexed) index: ?double.tryParse('$amount')
    else
      for (final MapEntry(:key, :value) in mapOf(all).entries)
        ?int.tryParse(key): ?double.tryParse('$value'),
  };
}

/// Every line of the plan over the same months and on one scale for each currency: when its money moves and how much.
class PlanLanes extends StatelessWidget {
  const PlanLanes(this.desk, this.version, {super.key});

  final MarketDesk desk;
  final Json version;

  @override
  Widget build(BuildContext context) {
    final plan = mapOf(version['plan']);
    final whatFor = mapOf(version['what_for']);
    final lines = rowsOf(plan['lines']);
    final months = math.max(1, (plan['months'] as num?)?.toInt() ?? 1);
    final starts = DateTime.tryParse('${plan['starts_on']}');
    String month(DateTime day) =>
        isolated(desk.formats.bucket(day.toIso8601String().substring(0, 10), 'month'));
    double most(Object? currency) => [
      for (final line in lines)
        if (line['currency'] == currency) ..._amountsOf(line).values.map((one) => one.abs()),
    ].fold(0, math.max);
    String word(String key) => desk.strings('strategy.parts.project.$key');

    return RowPanel(
      title: desk.t('entry.lines'),
      about: desk.t('entry.linesNote'),
      foot: starts == null
          ? null
          : Row(
              textDirection: TextDirection.ltr,
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                for (final day in [starts, DateTime(starts.year, starts.month + months - 1)])
                  Text(month(day), style: context.type.bodySmall),
              ],
            ),
      children: [
        ShortList(first: 15, [
          for (final line in lines)
            kit.EntryRow(
              name: isolated('${line['name']}'),
              about: beside(desk.strings, [
                ?desk.label(whatFor[line['key']]),
                amidLine(word('kinds.${line['kind']}')),
                amidLine(word('bases.${line['basis']}')),
              ]),
              beneath: PartsBelow(spacing: Space.one, [
                ExcludeSemantics(
                  child: CustomPaint(
                    size: const Size(double.infinity, Space.six),
                    painter: _Lane(
                      _amountsOf(line),
                      months: months,
                      most: most(line['currency']),
                      isIn: const ['revenue', 'residual'].contains(line['kind']),
                      isAssumed: line['basis'] == 'assumed',
                      context,
                    ),
                  ),
                ),
                quietly(context, [
                  desk.span(line),
                  desk.says(
                    desk.t('numbers.source'),
                    line['source'] == null ? desk.t('entry.noSource') : named(line['source']),
                  ),
                ]),
              ]),
            ),
        ]),
      ],
    );
  }
}

/// A column for each month, from left to right in both languages: violet for what comes in, coral for what goes out,
/// hatched where nobody has more than an assumption.
class _Lane extends Painted {
  _Lane(
    this.amounts,
    super.context, {
    required this.months,
    required this.most,
    required this.isIn,
    required this.isAssumed,
  });

  final Map<int, double> amounts;
  final int months;
  final double most;
  final bool isIn;
  final bool isAssumed;

  @override
  List<Object?> get drawn => [amounts.toString(), months, most, isIn, isAssumed];

  @override
  void paint(Canvas canvas, Size size) {
    final wide = size.width / (months + 1);
    final gap = math.min(2.0, wide / 4);
    canvas.drawRect(
      Rect.fromLTRB(0, size.height - 1, size.width, size.height),
      Paint()..color = hues.track,
    );
    if (most <= 0) return;
    final hue = isIn ? hues.violet.hue : hues.coral.hue;
    for (final MapEntry(key: month, value: amount) in amounts.entries) {
      if (amount == 0 || month > months) continue;
      final high = math.max(3.0, amount.abs() / most * size.height);
      final column = RRect.fromLTRBAndCorners(
        month * wide,
        size.height - high,
        (month + 1) * wide - gap,
        size.height,
        topLeft: const Radius.circular(2),
        topRight: const Radius.circular(2),
      );
      isAssumed
          ? notYet(canvas, column, color: hue)
          : canvas.drawRRect(column, Paint()..color = hue);
    }
  }
}
