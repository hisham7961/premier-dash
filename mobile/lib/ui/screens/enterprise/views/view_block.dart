/// One part of a page told by the server, by its kind. The kinds are a closed list on both sides; one this app does
/// not know says so, with its rows where it has some, and one it cannot read harms itself alone.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/enterprise_view.dart';
import '../../../../models/metric.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/charts.dart';
import 'course.dart';
import 'figures.dart';
import 'opening_of.dart' show hueOfFigure;
import 'sources.dart';
import 'table.dart';
import 'view_scope.dart';

/// What a kind is drawn as: a picture or a figure first, rows beneath it, and what is said of them at the end.
typedef Drawn = ({
  List<Widget> head,
  List<Widget> rows,
  List<Widget> foot,
  int? most,
  String? tone,
});

Drawn drawn({
  List<Widget> head = const [],
  List<Widget> rows = const [],
  List<Widget> foot = const [],
  int? most,
  String? tone,
}) => (head: head, rows: rows, foot: foot, most: most, tone: tone);

class ViewBlockCard extends StatelessWidget {
  const ViewBlockCard(this.block, {super.key, this.isHeaded = true});

  /// Off where the piece over it has said its name and its note already.
  final bool isHeaded;

  final ViewBlock block;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final block = this.block;
    final parts = switch (block) {
      UnknownBlock(:final table?) => tableDrawn(
        context,
        table,
        note: phoneSay(strings, 'unknownTable'),
      ),
      UnknownBlock() => _only(phoneSay(strings, 'unknownKind')),
      UnreadBlock() => _only(phoneSay(strings, 'unreadPart')),
      _ when block.holdsNothing => _only(groundSay(strings, 'nothingHere')),
      FiguresBlock() => _figures(context, block),
      CourseBlock() => drawn(head: [CoursePart(block)], foot: courseFoot(context, block)),
      BarsBlock() => _bars(context, block),
      SharesBlock() => _shares(context, block),
      StepsBlock() => _steps(context, block),
      FunnelBlock() => _funnel(context, block),
      TableBlock() => tableDrawn(context, block),
      CohortsBlock() => _cohorts(context, block),
      PointsBlock() => _points(context, block),
      PathsBlock() => _paths(context, block),
      BesideBlock() => _beside(context, block),
      TimelineBlock() => _timeline(context, block),
      FoundBlock() => _found(context, block),
      SaidBlock() => _said(context, block),
      TrustBlock() => drawn(rows: [SourcesTold(block.sources)]),
      LeadsBlock() => _leads(context, block),
    };

    final title = ViewScope.of(context).quiet || !isHeaded ? null : block.title.of(strings);
    final note = isHeaded ? block.says?.of(strings) : null;
    return RowPanel(
      title: title,
      about: title == null ? null : note,
      // What all of the rows agree on is said once, beside their name.
      beside: parts.tone == null ? null : ToneMark(parts.tone),
      children: [
        if (title == null && note != null) ProseText(note, style: context.type.bodySmall),
        if (parts.head.isNotEmpty) _spaced(parts.head),
        if (parts.most case final most?) ShortList(parts.rows, first: most) else ...parts.rows,
        if (parts.foot.isNotEmpty) _spaced(parts.foot),
      ],
    );
  }

  static Widget _spaced(List<Widget> parts) => Padding(
    padding: const EdgeInsets.symmetric(vertical: Space.two),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: parts,
    ),
  );

  static Drawn _only(String words) => drawn(head: [ProseText(words)]);
}

// ─── Figures ───

Drawn _figures(BuildContext context, FiguresBlock block) {
  final strings = Strings.of(context);
  // One leads where there are enough to need it: with two they are read beside one another.
  final hasLead = block.tiles.length > 2;
  final first = block.tiles.first;
  final small = Theme.of(context).textTheme.bodySmall;

  return drawn(
    head: [
      if (hasLead)
        _Openable(
          open: context.opens(first.link),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 4,
            children: [
              ProseText(first.title.of(strings), style: small),
              ViewFigure(
                first.value,
                style: Theme.of(context).textTheme.displaySmall
                    ?.copyWith(fontSize: TypeStep.five, fontWeight: FontWeight.w500),
              ),
              ...aroundTile(context, first),
            ],
          ),
        ),
    ],
    rows: figureRows(context, block.tiles.skip(hasLead ? 1 : 0)),
    foot: whyLine(context, [for (final tile in block.tiles) (tile.title.of(strings), tile.value)]),
  );
}

/// Figures as rows. Bare noughts of a kind stand together in one of them: six rows of nought say one thing.
List<Widget> figureRows(BuildContext context, Iterable<TileOf> tiles) {
  final strings = Strings.of(context);
  bool isBareNought(TileOf one) =>
      one.value.isAvailable &&
      !one.value.isEstimate &&
      one.value.currency == null &&
      one.value.meta['unit'] == null &&
      placeOf(one.value) == 0 &&
      context.opens(one.link) == null &&
      aroundTile(context, one).isEmpty;
  final noughts = tiles.where(isBareNought).toList();
  final joined = noughts.length > 1 ? noughts : const <TileOf>[];

  return [
    for (final one in tiles)
      if (!joined.contains(one))
        EntryRow(
          name: one.title.of(strings),
          figure: ViewFigure(one.value),
          beneath: switch (aroundTile(context, one)) {
            [] => null,
            final around => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: around,
            ),
          },
          goesOn: context.opens(one.link) != null,
          onTap: context.opens(one.link),
        ),
    if (joined.isNotEmpty) _noughts(context, [for (final one in joined) one.title.of(strings)]),
  ];
}

Widget _noughts(BuildContext context, List<String> names) => MergeSemantics(
  child: Padding(
    padding: const EdgeInsets.symmetric(vertical: Space.three),
    child: Row(
      spacing: Space.four,
      children: [
        Expanded(
          child: Text(
            names.join(Strings.of(context).isArabic ? '، ' : ', '),
            style: context.type.bodyMedium,
          ),
        ),
        Text('0', style: context.type.titleSmall),
      ],
    ),
  ),
);

/// What a figure was before, whether that is good news, and how it went lately.
List<Widget> aroundTile(BuildContext context, TileOf tile, {bool isNoted = true}) {
  final strings = Strings.of(context);
  final small = Theme.of(context).textTheme.bodySmall;
  final change = tile.change;
  final before = tile.before;

  return [
    if ((change?.isAvailable ?? false) || (before?.isAvailable ?? false))
      Wrap(
        spacing: 10,
        runSpacing: 4,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          if (change != null && change.isAvailable)
            ChangeBadge(
              change,
              // A movement can be an amount or a number of things as well as a share.
              said: valueSaid(strings, change.raw, change, signed: true),
              favourable: tile.isWelcome,
              unjudged: tile.isWelcome == null,
              direction: switch (change.decimal) {
                final moved? when moved.isZero => 'flat',
                final moved? => moved.negative ? 'down' : 'up',
                null => null,
              },
            ),
          if (before != null && before.isAvailable)
            Text(
              groundSay(strings, 'before', {'value': figureSaid(strings, before)}),
              style: small,
            ),
        ],
      ),
    if (tile.says?.of(strings) case final words? when isNoted && words.isNotEmpty)
      ProseText(words, style: small),
    if (tile.course.nonNulls.length > 1)
      CourseLately(
        tile.course,
        label: groundSay(strings, 'course', {'title': tile.title.of(strings)}),
      ),
  ];
}

/// Something that leads on, with the mark of it, or the same without either.
class _Openable extends StatelessWidget {
  const _Openable({required this.open, required this.child});

  final VoidCallback? open;
  final Widget child;

  @override
  Widget build(BuildContext context) => open == null
      ? child
      : Semantics(
          button: true,
          child: InkWell(
            onTap: open,
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 48),
              child: Row(
                children: [
                  Expanded(child: child),
                  const SizedBox(width: 4),
                  Icon(Signs.onward, size: 20, color: PremierColors.of(context).subtle),
                ],
              ),
            ),
          ),
        );
}

// ─── Lengths ───

Drawn _bars(BuildContext context, BarsBlock block) {
  final strings = Strings.of(context);
  final small = Theme.of(context).textTheme.bodySmall;
  final longest = longestOf([for (final bar in block.bars) bar.value]);
  final second = block.second?.of(strings);
  final leadsOn = block.bars.any((bar) => context.opens(bar.link) != null);
  final bare = [
    for (final bar in block.bars)
      if (bar.value.isAvailable &&
          !bar.value.isEstimate &&
          bar.value.currency == null &&
          bar.value.meta['unit'] == null &&
          placeOf(bar.value) == 0 &&
          bar.beside == null &&
          context.opens(bar.link) == null)
        bar,
  ];
  // Things of which there is none stand in one line at the end, and not each over an empty bar.
  final noughts = bare.length > 1 ? bare : const <BarOf>[];

  return drawn(
    head: [if (block.measure?.of(strings) case final measure?) ProseText(measure, style: small)],
    rows: [
      for (final bar in block.bars)
        if (!noughts.contains(bar))
          EntryRow(
            name: _nameOf(strings, bar.title),
            figure: ViewFigure(bar.value),
            onTap: context.opens(bar.link),
            goesOn: leadsOn,
            beneath: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                LengthBar.of(
                  bar.value,
                  longest,
                  // Below nought is told by its sign as well.
                  color: (placeOf(bar.value) ?? 0) < 0
                      ? context.shades.outflow
                      : hueOfFigure(block.key)(context.hues).hue,
                ),
                if (second != null && bar.beside != null)
                  ProseText('$second: ${figureSaid(strings, bar.beside)}', style: small),
              ],
            ),
          ),
      if (noughts.isNotEmpty)
        _noughts(context, [for (final one in noughts) _nameOf(strings, one.title)]),
    ],
    foot: [
      if (block.rest?.of(strings) case final rest?) ProseText(rest, style: small),
      ...whyLine(context, [
        for (final bar in block.bars) ...[
          (bar.title.of(strings), bar.value),
          if (second != null && bar.beside != null) (_both(strings, bar.title, second), bar.beside),
        ],
      ]),
    ],
  );
}

/// Two names for one figure: the thing, and what is measured of it.
String _both(Strings strings, Told one, String other) =>
    [one.of(strings), other].join(groundSay(strings, 'apart'));

/// A name somebody gave keeps its own direction.
String _nameOf(Strings strings, Told title) =>
    title.isName ? isolated(title.of(strings)) : title.of(strings);

const _notKnown = {'unknown', 'not_known', 'rest', 'other'};

Drawn _shares(BuildContext context, SharesBlock block) {
  final strings = Strings.of(context);
  final hues = context.hues;
  final order = [hues.violet, hues.teal, hues.azure, hues.coral, hues.orchid, hues.amber, hues.sky];
  // The order of the hues is that of a ranking; the key beside each name says which is whose.
  Color? inkOf(int at) =>
      _notKnown.contains(block.parts[at].key) ? null : order[at % order.length].hue;
  final widths = [for (final part in block.parts) double.tryParse(part.share ?? '') ?? 0];

  return drawn(
    head: [
      FactRow(
        groundSay(strings, 'whole'),
        child: ViewFigure(
          block.whole,
          style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w500),
        ),
      ),
      if (widths.any((one) => one > 0))
        ExcludeSemantics(
          child: SizedBox(
            height: 26,
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                for (final (at, width) in widths.indexed)
                  if (width > 0)
                    Expanded(
                      flex: (width * 100).round().clamp(1, 1 << 30),
                      child: _Swatch(inkOf(at)),
                    ),
              ],
            ),
          ),
        ),
    ],
    rows: [
      for (final (at, part) in block.parts.indexed)
        EntryRow(
          lead: ExcludeSemantics(child: SizedBox.square(dimension: 12, child: _Swatch(inkOf(at)))),
          name: _nameOf(strings, part.title),
          about: part.share == null ? null : _percent(strings, part.share!),
          figure: ViewFigure(part.value),
          onTap: context.opens(part.link),
          goesOn: context.opens(part.link) != null,
        ),
    ],
    foot: whyLine(context, [
      (groundSay(strings, 'whole'), block.whole),
      for (final part in block.parts) (part.title.of(strings), part.value),
    ]),
  );
}

String _percent(Strings strings, String share) =>
    valueSaid(strings, share, const Metric(state: MetricState.ok, meta: {'unit': 'percent'}));

/// The colour of a part, and hatched where nobody knows what it is.
class _Swatch extends StatelessWidget {
  const _Swatch(this.ink);

  final Color? ink;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(Corner.mark);

    return ink == null
        ? Hatched(radius: radius, step: 5, color: context.shades.text3)
        : DecoratedBox(
            decoration: BoxDecoration(color: ink, borderRadius: radius),
          );
  }
}

Drawn _steps(BuildContext context, StepsBlock block) {
  final strings = Strings.of(context);
  final places = [for (final line in block.lines) placeOf(line.value)];
  // A way with a hole in it stands on nothing after the hole, and is not drawn.
  final bars = places.contains(null) ? null : _between(places.cast<double>());
  final leadsOn = block.lines.any((line) => context.opens(line.link) != null);

  return drawn(
    rows: [
      for (final (at, line) in block.lines.indexed)
        EntryRow(
          name: line.title.of(strings),
          about: line.share == null ? null : _percent(strings, line.share!),
          figure: ViewFigure(line.value, signed: !line.isTotal),
          onTap: context.opens(line.link),
          goesOn: leadsOn,
          beneath: bars == null
              ? null
              : LengthBar(
                  from: bars[at].$1,
                  to: bars[at].$2,
                  isEstimate: line.value.isEstimate,
                  color: line.isTotal
                      ? context.hues.violet.hue
                      : places[at]! < 0
                      ? context.shades.outflow
                      : context.shades.inflow,
                ),
        ),
    ],
    foot: whyLine(context, [for (final line in block.lines) (line.title.of(strings), line.value)]),
  );
}

/// Where each bar of a way from one amount to another begins and ends, as shares of the picture. The first and the
/// last stand on nought, and every step hangs where the one before it ended. Only drawn, never told.
List<(double, double)> _between(List<double> places) {
  final spans = <(double, double)>[(0, places.first)];
  var stands = places.first;
  for (final step in places.sublist(1, places.length - 1)) {
    spans.add((stands, stands + step));
    stands += step;
  }
  spans.add((0, places.last));

  final all = [
    for (final span in spans) ...[span.$1, span.$2],
  ];
  final low = all.reduce((a, b) => a < b ? a : b);
  final high = all.reduce((a, b) => a > b ? a : b);
  double share(double place) => high == low ? 0 : (place - low) / (high - low);

  return [for (final span in spans) (share(span.$1), share(span.$2))];
}

Drawn _funnel(BuildContext context, FunnelBlock block) {
  final strings = Strings.of(context);
  final longest = longestOf([for (final stage in block.stages) stage.value]);
  final leadsOn = block.stages.any((stage) => context.opens(stage.link) != null);

  return drawn(
    rows: [
      for (final stage in block.stages)
        EntryRow(
          name: stage.title.of(strings),
          about: stage.ofBefore?.isAvailable ?? false
              ? groundSay(strings, 'ofBefore', {'share': figureSaid(strings, stage.ofBefore)})
              : null,
          figure: ViewFigure(stage.value),
          onTap: context.opens(stage.link),
          goesOn: leadsOn,
          beneath: LengthBar.of(stage.value, longest, color: context.hues.violet.hue),
        ),
    ],
    foot: whyLine(context, [
      for (final stage in block.stages) (stage.title.of(strings), stage.value),
    ]),
  );
}

// ─── Things beside each other ───

/// Each beginning is a row with what became of it, step by step, in place of a matrix wider than the screen. The shade
/// repeats the figure in it.
Drawn _cohorts(BuildContext context, CohortsBlock block) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final small = Theme.of(context).textTheme.bodySmall;
  // The beginning is all of them, and would leave every other place pale.
  final most = longestOf([for (final row in block.rows) ...row.values.skip(1)]);
  String step(int after) => after == 0
      ? groundSay(strings, 'atFirst')
      : strings.plural('enterprise.ground.after.${block.every}', after);

  Widget cell(int at, Metric metric) {
    final place = placeOf(metric)?.abs() ?? 0;
    final shade = at == 0 || most == 0 ? 0.0 : (place / most * 4).ceil().clamp(0, 4) * 0.09;

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(
        color: Color.alphaBlend(
          context.hues.orchid.hue.withValues(alpha: shade),
          Ground.raised(context),
        ),
        borderRadius: BorderRadius.circular(Corner.mark),
      ),
      child: MergeSemantics(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(step(block.after[at]), style: small),
            Text(
              metric.isAvailable || metric.isRange
                  ? figureSaid(strings, metric)
                  : groundSay(strings, 'notKnown'),
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
            ),
          ],
        ),
      ),
    );
  }

  return drawn(
    rows: [
      for (final row in block.rows)
        EntryRow(
          name: formats.bucket(row.began, block.every),
          about: '${groundSay(strings, 'howMany')}: ${isolated(formats.count(row.number))}',
          beneath: Wrap(
            spacing: Space.one,
            runSpacing: Space.one,
            children: [
              for (final (at, metric) in row.values.take(block.after.length).indexed)
                if (metric != null) cell(at, metric),
            ],
          ),
        ),
    ],
    foot: [
      if (block.rows.any((row) => row.values.contains(null)))
        ProseText(phoneSay(strings, 'notCome'), style: small),
      ...whyLine(context, [
        for (final row in block.rows)
          for (final metric in row.values)
            if (metric != null) (formats.bucket(row.began, block.every), metric),
      ]),
    ],
  );
}

const _groups = ['good', 'watch', 'act'];

Drawn _points(BuildContext context, PointsBlock block) {
  final strings = Strings.of(context);
  final placed = block.points.where(
    (point) => placeOf(point.across) != null && placeOf(point.up) != null,
  );
  final used = {for (final point in placed) point.tone};
  // One nobody judged would stand with those that were.
  final isJudged = used.every(_groups.contains);
  final size = block.size;

  ScatterAxis axis(Told measure, Metric Function(PointOf point) of) {
    final figures = [for (final point in block.points) of(point)];
    return ScatterAxis(
      measure.of(strings),
      // An end of the axis is one of the figures, and is written from it and not from its place.
      write: (value) => figureSaid(
        strings,
        figures.where((one) => '${one.raw}' == '$value' || placeOf(one) == value).firstOrNull ??
            Metric.missing,
      ),
    );
  }

  return drawn(
    head: [
      ScatterField(
        points: [
          for (final point in block.points)
            ScatterPoint(
              name: [
                point.title.of(strings),
                if (size != null) '${size.of(strings)}: ${figureSaid(strings, point.size)}',
              ].join(groundSay(strings, 'apart')),
              across: point.across.isAvailable ? '${point.across.raw}' : null,
              up: point.up.isAvailable ? '${point.up.raw}' : null,
              group: point.tone,
              onTap: context.opens(point.link),
            ),
        ],
        across: axis(block.across, (point) => point.across),
        up: axis(block.up, (point) => point.up),
        groups: [
          if (isJudged)
            for (final tone in _groups)
              if (used.contains(tone)) (key: tone, label: groundSay(strings, 'tone.$tone')),
        ],
      ),
    ],
    foot: whyLine(context, [
      for (final point in block.points)
        for (final metric in [point.across, point.up, ?point.size])
          (point.title.of(strings), metric),
    ]),
  );
}

/// The activities in their order, and under them every way that was gone, the most gone first.
Drawn _paths(BuildContext context, PathsBlock block) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final names = {for (final one in block.activities) one.key: one.title.of(strings)};
  final ways = [...block.ways]..sort((one, other) => other.number.compareTo(one.number));
  String way(WayOf one) => groundSay(strings, 'fromTo', {
    'from': names[one.from] ?? one.from,
    'to': names[one.to] ?? one.to,
  });
  final most = block.activities.fold(1, (most, one) => math.max(most, one.number));
  // A way as it was meant lies under the step it begins at. One that was not meant stands by itself, in sight.
  final meant = [
    for (final one in ways)
      if (one.isPlanned != false && names.containsKey(one.from)) one,
  ];
  String about(WayOf one) => [
    if (one.isPlanned == null) groundSay(strings, 'notKnown'),
    if (one.waits != null) '${groundSay(strings, 'waits')}: ${figureSaid(strings, one.waits)}',
  ].join(groundSay(strings, 'apart'));
  EntryRow row(WayOf one, {NewsMark? state}) => EntryRow(
    name: way(one),
    state: state,
    about: about(one).isEmpty ? null : about(one),
    figureText: formats.count(one.number),
  );

  return drawn(
    head: [
      Text(groundSay(strings, 'howOften'), style: context.type.bodySmall, textAlign: TextAlign.end),
    ],
    rows: [
      for (final one in block.activities)
        if ([
              for (final other in meant)
                if (other.from == one.key) other,
            ]
            case final from)
          if ((
                [
                  groundSay(strings, 'stepNumber', {
                    'n': isolated(formats.count(block.steps[one.key]! + 1)),
                  }),
                  if (one.takes != null)
                    '${groundSay(strings, 'takes')}: ${figureSaid(strings, one.takes)}',
                ].join(groundSay(strings, 'apart')),
                LengthBar(to: one.number / most, color: context.hues.teal.hue),
              )
              case (final said, final bar))
            from.isEmpty
                ? EntryRow(
                    name: one.title.of(strings),
                    about: said,
                    figureText: formats.count(one.number),
                    beneath: bar,
                  )
                : FoldRow(
                    name: one.title.of(strings),
                    about: said,
                    figureText: formats.count(one.number),
                    beneath: bar,
                    within: (context) => Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [for (final one in from) row(one)],
                    ),
                  ),
      for (final one in ways)
        if (!meant.contains(one))
          row(
            one,
            state: one.isPlanned == false
                ? NewsMark(groundSay(strings, 'notPlanned'), news: News.watch)
                : null,
          ),
    ],
    most: block.activities.length + 4,
    foot: whyLine(context, [
      for (final one in block.activities) (one.title.of(strings), one.takes),
      for (final one in ways) (way(one), one.waits),
    ]),
  );
}

/// One question after the other with the answer of each thing under it, so that what is compared stands together.
Drawn _beside(BuildContext context, BesideBlock block) {
  final strings = Strings.of(context);
  final all = [
    for (final question in block.questions)
      for (final thing in block.things)
        (_both(strings, question.title, thing.title.of(strings)), question.values[thing.key]),
  ];

  return drawn(
    rows: [
      for (final question in block.questions)
        EntryRow(
          name: question.title.of(strings),
          beneath: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              for (final thing in block.things)
                MergeSemantics(
                  child: FigureRow(
                    start: ProseText(_nameOf(strings, thing.title), style: context.type.bodySmall),
                    end: Wrap(
                      spacing: Space.two,
                      runSpacing: Space.one,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        ViewFigure(question.values[thing.key]),
                        if (question.better == thing.key)
                          NewsMark(groundSay(strings, 'better'), news: News.good),
                      ],
                    ),
                  ),
                ),
            ],
          ),
        ),
    ],
    foot: [
      for (final thing in block.things)
        if (context.opens(thing.link) case final open?)
          LinkLine(_nameOf(strings, thing.title), open),
      // Two things are only held against each other by what is known of both, so what is missing is in sight with why.
      // What an estimate rests on is a paragraph for each, and opens.
      ...whyMissing(context, all, isOfEstimates: false),
      ...whyLine(context, all.where((one) => one.$2?.isAvailable ?? false).toList()),
    ],
  );
}

// ─── What happened, and what is to be done ───

Drawn _timeline(BuildContext context, TimelineBlock block) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final days = [for (final entry in block.entries) formats.date(entry.at)];

  return drawn(
    head: [
      TimeLine([
        for (final (at, entry) in block.entries.indexed)
          Happening(
            // The day is written once, over the first thing that happened on it, and of some no hour is known.
            [
              if (at == 0 || days[at - 1] != days[at]) days[at],
              if (_isMoment(entry.at)) formats.time(entry.at),
            ].join(groundSay(strings, 'apart')),
            entry.title.of(strings),
            about: switch ([?entry.says?.of(strings), ?entry.source?.of(strings)]) {
              [] => null,
              final said => said.join('\n'),
            },
            state: entry.tone == null || !_groups.contains(entry.tone)
                ? null
                : NewsMark(
                    groundSay(strings, 'tone.${entry.tone}'),
                    news: entry.tone == 'good' ? News.good : newsOfTone(entry.tone),
                  ),
            onOpen: context.opens(entry.link),
          ),
      ]),
    ],
  );
}

bool _isMoment(String at) => at.length > 10;

Drawn _found(BuildContext context, FoundBlock block) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final rest = block.all - block.found.length;
  if (block.found.isEmpty && rest <= 0) {
    return drawn(head: [ProseText(groundSay(strings, 'nothingFound'))]);
  }

  return drawn(
    rows: [
      for (final one in block.found)
        EntryRow(
          name: one.title.of(strings),
          figure: one.value == null ? null : ViewFigure(one.value),
          onTap: context.opens(one.link),
          goesOn: context.opens(one.link) != null,
          state: NewsMark(
            strings.or('legal.risk.severity.${one.severity}', phoneSay(strings, 'unknownState')),
            news: switch (signalOfGravity(one.severity)) {
              Signal.danger => News.critical,
              Signal.warning => News.watch,
              _ => News.calm,
            },
          ),
          about: [
            strings.or('strategy.guard.incidents.states.${one.state}', ''),
            groundSay(strings, 'since', {'day': formats.date(one.since)}),
          ].where((words) => words.isNotEmpty).join(groundSay(strings, 'apart')),
        ),
    ],
    foot: [
      if (rest > 0)
        ProseText(
          strings.plural('enterprise.ground.moreFound', rest),
          style: Theme.of(context).textTheme.bodySmall,
        ),
    ],
  );
}

Drawn _said(BuildContext context, SaidBlock block) {
  final tones = {for (final one in block.sentences) one.tone};
  final isOne = tones.length == 1 && block.sentences.length > 1 && tones.first != null;

  return drawn(
    rows: [for (final one in block.sentences) _Sentence(one, isMarked: !isOne)],
    tone: isOne ? tones.first : null,
    most: 4,
  );
}

class _Sentence extends StatelessWidget {
  const _Sentence(this.one, {this.isMarked = true});

  final SentenceOf one;

  /// Off where all of them stand alike, and the head of the piece says how.
  final bool isMarked;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: Space.two),
    child: _Openable(
      open: context.opens(one.link),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 10,
        children: [
          if (isMarked && one.tone != null) ToneMark(one.tone),
          Expanded(child: ProseText(one.said.of(Strings.of(context)))),
        ],
      ),
    ),
  );
}

/// An act is judged on the page it leads to. One whose page is not this reader's is left out.
Drawn _leads(BuildContext context, LeadsBlock block) {
  final strings = Strings.of(context);
  final rows = [
    for (final lead in block.leads)
      if (context.opens(lead.link) case final open?)
        EntryRow(
          name: lead.title.of(strings),
          about: lead.says?.of(strings),
          onTap: open,
          goesOn: true,
        ),
  ];

  return rows.isEmpty ? drawn(head: [ProseText(groundSay(strings, 'noLeads'))]) : drawn(rows: rows);
}
