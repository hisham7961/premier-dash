/// The three cases of an answer as they are drawn: the figure that decides with how far it may lie to both sides, the
/// other lines with their own reach, and what moves the result most. Nothing is worked out here: a machine number is
/// only a place in a picture, and which lines are drawn beside each other is what the web draws (`lib/enterprise/whatif.js`).
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' show Json, amidLine, rowsOf;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../stretches.dart';
import '../views/figures.dart';
import 'what_if_parts.dart';

/// One line of the answer in its three cases, and what came of it where its days are over.
class CaseLine {
  CaseLine(this.key, this.title, Json values, [Json? its])
    : careful = figureOf(values['careful']),
      middle = figureOf(values['middle']),
      hopeful = figureOf(values['hopeful']),
      came = figureOf(its?['came']),
      against = mapOf(its?['inside']);

  final String key;
  final Object? title;
  final Metric? careful;
  final Metric? middle;
  final Metric? hopeful;
  final Metric? came;

  /// Where what came lies against the three cases, in the words of the server.
  final Json against;

  bool get isKnown => _placeOf(middle) != null;
  bool get hasCome => _placeOf(came) != null;

  double get length =>
      [careful, middle, hopeful].map(_placeOf).nonNulls.map((one) => one.abs()).fold(0, math.max);

  /// The two outer cases, the lesser first. Null where one of them is not known, or they are the same.
  ({(String, Metric) least, (String, Metric) most})? get ends {
    if ((careful, hopeful) case (final low?, final high?)) {
      final (from, to) = (_placeOf(low), _placeOf(high));
      if (from == null || to == null || from == to) return null;
      final pair = [('careful', low), ('hopeful', high)];

      return from < to
          ? (least: pair.first, most: pair.last)
          : (least: pair.last, most: pair.first);
    }

    return null;
  }
}

double? _placeOf(Metric? metric) =>
    metric == null || !metric.isAvailable ? null : double.tryParse('${metric.raw}');

/// Without its mark: that all of an answer is worked out from what is supposed is said once, at the figure that decides.
Metric? _plain(Metric? metric) => metric == null || !metric.isEstimate
    ? metric
    : Metric(
        state: MetricState.ok,
        raw: metric.raw,
        currency: metric.currency,
        decimals: metric.decimals,
        meta: metric.meta,
      );

/// Every line of an answer, in the order of its model. The first is the one that decides.
class CasesOf {
  CasesOf._(this.lines, this.title, this.says, this.names, this.cameTitle);

  /// Null where an answer has no cases.
  static CasesOf? of(List<Json> blocks, [List<Json> came = const []]) {
    final cases = blocks.where((one) => one['key'] == 'cases').firstOrNull;
    final lines = rowsOf(cases?['questions']);
    if (cases == null || lines.isEmpty) return null;
    final its = {
      for (final block in came)
        if (block['kind'] == 'table')
          for (final row in rowsOf(block['rows'])) '${row['key']}': mapOf(row['cells']),
    };

    return CasesOf._(
      [
        for (final one in lines)
          CaseLine('${one['key']}', one['title'], mapOf(one['values']), its['${one['key']}']),
      ],
      cases['title'],
      cases['says'],
      {for (final one in rowsOf(cases['things'])) '${one['key']}': one['title']},
      came.firstOrNull?['title'],
    );
  }

  final List<CaseLine> lines;

  /// What the three cases are called.
  final Map<String, Object?> names;
  final Object? cameTitle;
  final Object? title;
  final Object? says;

  CaseLine get first => lines.first;
  Iterable<CaseLine> get rest => lines.skip(1);

  /// How many times as long as the figure that decides another may be, or as short, to be drawn beside it: a price of
  /// one piece among the sums of a month would be a dot at nought.
  static const _scale = 20;

  bool isDrawn(CaseLine line) =>
      line == first ||
      (line.isKnown &&
          first.isKnown &&
          first.middle!.currency != null &&
          line.middle!.currency == first.middle!.currency &&
          line.length * _scale >= first.length &&
          line.length <= first.length * _scale);

  CaseScale scaleOf(CaseLine line) => CaseScale([
    for (final one in [line.careful, line.middle, line.hopeful, line.came]) ?_placeOf(one),
  ]);

  /// The scale the lines that are drawn share. It has nought on it.
  late final CaseScale scale = CaseScale([
    for (final line in lines)
      if (isDrawn(line))
        for (final one in [line.careful, line.middle, line.hopeful, line.came]) ?_placeOf(one),
  ]);
}

class CaseScale {
  CaseScale(Iterable<double> places)
    : _least = places.fold(0.0, math.min),
      _most = places.fold(0.0, math.max);

  final double _least;
  final double _most;

  double at(double place) => _most == _least ? 0 : (place - _least) / (_most - _least);
  bool get crossesNought => _least < 0;
}

/// From the careful to the hopeful case on one line, a stroke at the middle one, and a bead where what came lies.
class CaseLane extends StatelessWidget {
  const CaseLane(this.line, this.scale, {super.key, this.high = 12});

  final CaseLine line;
  final CaseScale scale;
  final double high;

  @override
  Widget build(BuildContext context) {
    final middle = _placeOf(line.middle);
    if (middle == null) return const SizedBox.shrink();
    HueStep hue(Spectrum hues) => line.middle!.currency == null ? hues.sky : hues.violet;
    final ends = line.ends;
    final (from, to) = ends == null
        ? (middle, middle)
        : (_placeOf(ends.least.$2)!, _placeOf(ends.most.$2)!);

    // The end nearer to nought: as far as that every case goes. Null where they lie on both sides of it.
    final near = from >= 0
        ? from
        : to <= 0
        ? to
        : null;

    return Stretches(
      [
        if (near != null && near != 0)
          (
            from: scale.at(math.min(0, near)),
            to: scale.at(math.max(0, near)),
            look: StretchLook.whole,
            hue: hue,
          ),
        if (from != to)
          (from: scale.at(from), to: scale.at(to), look: StretchLook.hatched, hue: hue),
      ],
      high: high,
      marks: [scale.at(middle), if (scale.crossesNought) scale.at(0)],
      seen: _placeOf(line.came) == null ? null : scale.at(_placeOf(line.came)!),
    );
  }
}

/// The figure that decides: what is expected of it, or what came of it once its days are over, and how far it may lie to
/// both sides.
class CasesLead extends StatelessWidget {
  const CasesLead(this.cases, {super.key, this.about, this.above, this.act, this.grip});

  final CasesOf cases;

  /// For which days, quiet under the name.
  final String? about;

  /// What stands over the figure: the name of a kept one.
  final Widget? above;

  /// What belongs to the answer and is done with it.
  final Widget? act;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final line = cases.first;
    final shown = line.hasCome ? line.came : line.middle;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              ?above,
              if (about case final said?) ProseText(said, style: quiet),
              ProseText(
                [
                  saidIn(strings, line.title),
                  if (line.hasCome) amidLine(saidIn(strings, cases.cameTitle)),
                ].join(strings.isArabic ? '، ' : ', '),
                style: context.type.titleSmall,
              ),
              if (line.isKnown || line.hasCome)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: ViewFigure(shown, style: FigureSize.lead.style(context)),
                )
              else
                ProseText(whatIfSay(strings, 'notKnown'), style: FigureSize.lead.words(context)),
              if (line.hasCome && line.against.isNotEmpty) _against(context, line),
              // With no other line there is no list of them under this, and what the cases are is said here.
              if (cases.rest.isEmpty)
                for (final said in [cases.title, cases.says])
                  if (saidIn(strings, said) case final words when words.isNotEmpty)
                    ProseText(words, style: quiet),
              if (line.isKnown) ...[
                CaseLane(line, cases.scaleOf(line), high: 34),
                _Ends(cases, line),
              ] else
                for (final why in {
                  (strings.isArabic ? line.middle?.detailAr : null) ?? line.middle?.detail,
                }.nonNulls)
                  ProseText(why, style: quiet),
              AboveGrip(grip, child: act),
            ],
          );
        },
      ),
    );
  }

  Widget _against(BuildContext context, CaseLine line) {
    final words = saidIn(Strings.of(context), line.against['said']);

    return Align(
      alignment: AlignmentDirectional.centerStart,
      child: line.against['tone'] == null ? ProseText(words) : NewsMark(words, news: News.watch),
    );
  }
}

/// What both ends of a lane are, each under its own end.
class _Ends extends StatelessWidget {
  const _Ends(this.cases, this.line);

  final CasesOf cases;
  final CaseLine line;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final said = [
      if (line.ends case (:final least, most: _)?) least,
      if (line.hasCome) ('middle', line.middle!),
      if (line.ends case (least: _, :final most)?) most,
    ];
    if (said.isEmpty) return const SizedBox.shrink();

    return Wrap(
      alignment: WrapAlignment.spaceBetween,
      spacing: Space.three,
      runSpacing: Space.two,
      children: [
        for (final (key, metric) in said)
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                saidIn(strings, cases.names[key]),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
              ViewFigure(_plain(metric), style: said.length < 3 ? null : context.type.labelMedium),
            ],
          ),
      ],
    );
  }
}

/// The other lines of the answer: each with its middle case, or with what came, and how far apart the outer ones lie.
/// Those in the money of the figure that decides are drawn on its scale. What is nought in every case is one line.
class LinesOfCases extends StatelessWidget {
  const LinesOfCases(this.cases, {super.key, this.says});

  final CasesOf cases;

  /// Over which days what came was counted, where it is known.
  final String? says;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (known, missing, noughts) = (<CaseLine>[], <CaseLine>[], <CaseLine>[]);
    for (final line in cases.rest) {
      (!line.isKnown && !line.hasCome
              ? missing
              : line.length == 0 && (_placeOf(line.came) ?? 0) == 0
              ? noughts
              : known)
          .add(line);
    }
    if (cases.rest.isEmpty) return const SizedBox.shrink();
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);
    String named(Iterable<CaseLine> lines) =>
        [for (final one in lines) saidIn(strings, one.title)].join(strings.isArabic ? '، ' : ', ');

    return RowPanel(
      title: saidIn(strings, cases.title),
      about: [says, saidIn(strings, cases.says)].nonNulls.where((one) => one.isNotEmpty).join(' '),
      children: [
        for (final line in known)
          EntryRow(
            name: saidIn(strings, line.title),
            figure: ViewFigure(_plain(line.hasCome ? line.came : line.middle)),
            state: line.against['tone'] == null
                ? null
                : NewsMark(saidIn(strings, line.against['said']), news: News.watch),
            beneath: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [if (cases.isDrawn(line)) CaseLane(line, cases.scale), _Reach(cases, line)],
            ),
          ),
        if (noughts.isNotEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: ProseText('${named(noughts)}: ${isolated('0')}', style: small),
          ),
        if (missing.isNotEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: ProseText('${whatIfSay(strings, 'notKnown')}: ${named(missing)}', style: small),
          ),
      ],
    );
  }
}

/// The outer cases of a line in one quiet row under it, and the middle one where what came stands at its end.
class _Reach extends StatelessWidget {
  const _Reach(this.cases, this.line);

  final CasesOf cases;
  final CaseLine line;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final said = [
      if (line.ends != null) ('careful', line.careful!),
      if (line.hasCome && line.isKnown) ('middle', line.middle!),
      if (line.ends != null) ('hopeful', line.hopeful!),
    ];

    return Wrap(
      spacing: Space.four,
      children: [
        for (final (key, metric) in said)
          Row(
            mainAxisSize: MainAxisSize.min,
            spacing: Space.one,
            children: [
              Text(saidIn(strings, cases.names[key]), style: small),
              ViewFigure(_plain(metric), style: small),
            ],
          ),
      ],
    );
  }
}

/// What the result comes to with a tenth less and a tenth more of each value: the farther apart, the more it moves.
class WhatMoves extends StatefulWidget {
  const WhatMoves(this.table, this.result, {super.key});

  final Json table;

  /// The middle case, where every lane has its stroke.
  final Metric? result;

  @override
  State<WhatMoves> createState() => _WhatMovesState();
}

class _WhatMovesState extends State<WhatMoves> {
  static const _few = 4;
  bool _isWhole = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final rows = [for (final row in rowsOf(widget.table['rows'])) mapOf(row['cells'])];
    final titles = {
      for (final one in rowsOf(widget.table['columns']))
        '${one['key']}': saidIn(strings, one['title']),
    };
    final places = [
      for (final row in rows)
        for (final key in const ['less', 'more']) ?_placeOf(figureOf(row[key])),
    ];
    final scale = CaseScale(places);
    final middle = _placeOf(widget.result);
    String? partOf(Json row) => switch (row['part']) {
      final String part when part.isNotEmpty => part,
      final Map<dynamic, dynamic> part => saidIn(strings, part),
      _ => null,
    };
    final parts = {for (final row in rows) partOf(row)};
    // Where every row is of one company or article it is said once over them.
    final isOfOne = rows.length > 1 && parts.length == 1;

    return RowPanel(
      title: saidIn(strings, widget.table['title']),
      about: [
        saidIn(strings, widget.table['says']),
        if (isOfOne) ?parts.single,
      ].where((words) => words.isNotEmpty).join('\n'),
      foot: rows.length <= _few + 1
          ? null
          : Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.folds(
                strings('legal.inbox.showAll'),
                isOpen: _isWhole,
                onPressed: () => setState(() => _isWhole = !_isWhole),
              ),
            ),
      children: [
        for (final row in rows.take(_isWhole || rows.length <= _few + 1 ? rows.length : _few))
          EntryRow(
            name: saidIn(strings, row['lever']),
            about: isOfOne ? null : partOf(row),
            figure: ViewFigure(_plain(figureOf(row['moves']))),
            beneath: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                if ((_placeOf(figureOf(row['less'])), _placeOf(figureOf(row['more']))) case (
                  final less?,
                  final more?,
                ))
                  Stretches(
                    [
                      (
                        from: scale.at(math.min(less, more)),
                        to: scale.at(math.max(less, more)),
                        look: StretchLook.hatched,
                        hue: (hues) => hues.violet,
                      ),
                    ],
                    high: 12,
                    marks: [if (middle != null) scale.at(middle)],
                  ),
                Wrap(
                  spacing: Space.four,
                  children: [
                    for (final key in const ['less', 'more'])
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        spacing: Space.one,
                        children: [
                          Text(titles[key] ?? '', style: small),
                          ViewFigure(_plain(figureOf(row[key])), style: small),
                        ],
                      ),
                  ],
                ),
              ],
            ),
          ),
      ],
    );
  }
}
