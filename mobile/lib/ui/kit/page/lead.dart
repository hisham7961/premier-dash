/// What a page leads with: the figure that answers its question, and under it how it came to be.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/metric.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart' show ProseText;
import '../act.dart';
import '../draw/draw.dart';
import '../figure.dart';
import '../panes.dart';
import '../said.dart';
import '../tile.dart';

/// The figure of the page over its columns. The finger on a column puts the amount of that day in the place of the
/// figure, and a press on its name gives the whole back.
class LeadTile extends StatefulWidget {
  const LeadTile({
    super.key,
    required this.name,
    required this.metric,
    this.kind = MetricKind.money,
    this.about,
    this.hint,
    this.beside,
    this.moved,
    this.plots = const [],
    this.isComing = false,
    this.drawing,
    this.guide,
    this.goodIsUp,
    this.high = 132,
    this.says,
    this.foot,
    this.onOpen,
    this.openSays,
    this.rank = Rank.lead,
    this.grip,
    this.matter,
    this.runsUpToNow = false,
  });

  /// The corner taken out of its foot for what grips into it. [foot] stands beside that corner.
  final Cuts? grip;
  final HueStep Function(Spectrum hues)? matter;

  /// The last place of the course is the one that runs now.
  final bool runsUpToNow;

  final String name;
  final Metric metric;
  final MetricKind kind;

  /// Quiet under the name: the days it is counted over.
  final String? about;

  /// Beside the name: the way to what it means.
  final Widget? hint;

  /// What the figure is shown for and can be set to: its period, as a part that is pressed.
  final Widget? beside;

  /// How it moved, and against what.
  final Widget? moved;

  /// The figure day by day. None where it has no course.
  final List<Plot> plots;

  /// [plots] are on their way: their room is kept, so that nothing under them moves when they come.
  final bool isComing;

  /// Drawn in the place of [plots] where the figure is made of parts and not of days.
  final Widget? drawing;
  final (String, Decimal)? guide;
  final bool? goodIsUp;
  final double high;

  /// What the drawing shows, for whoever hears the page.
  final String? says;

  /// Under the drawing: what the figure is made of.
  final Widget? foot;
  final void Function(BuildContext tile)? onOpen;
  final String? openSays;
  final Rank rank;

  @override
  State<LeadTile> createState() => _LeadTileState();
}

class _LeadTileState extends State<LeadTile> {
  int? _at;
  bool? _isTable;

  @override
  void didUpdateWidget(LeadTile old) {
    super.didUpdateWidget(old);
    if (old.plots.length != widget.plots.length || old.metric.raw != widget.metric.raw) _at = null;
  }

  @override
  Widget build(BuildContext context) => Tile(
    rank: widget.rank,
    title: widget.name,
    about: widget.about,
    beside: widget.hint,
    onOpen: widget.onOpen,
    openSays: widget.openSays,
    grip: widget.grip,
    matter: widget.matter,
    padding: widget.grip == null ? Tile.room : Tile.room.copyWith(bottom: 0),
    child: Builder(builder: _inside),
  );

  Widget _inside(BuildContext context) {
    final strings = Strings.of(context);
    final metric = widget.metric;
    final plots = widget.plots;
    final day = _at == null ? null : plots[_at!];
    final why = metric.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));
    final notch = widget.grip?.bottomEnd;
    final over = widget.moved;
    final isTable = _isTable ?? MediaQuery.accessibleNavigationOf(context);
    final measure = Measure(
      currency: widget.kind == MetricKind.money ? metric.currency : null,
      decimals: metric.displayDecimals ?? (widget.kind == MetricKind.money ? 3 : 0),
      unit: widget.kind == MetricKind.percent ? '%' : '',
    );

    // Nothing stands beside the figure: the button of the table goes into its line, and the columns come up to it.
    final isAlone = widget.beside == null && over == null;
    final whole = Figure(metric, kind: widget.kind, size: FigureSize.lead);
    Widget dayFigure(Plot day) => day.value == null
        ? Text(
            strings('metric.unavailable'),
            style: FigureSize.high.style(context).copyWith(color: context.shades.text3),
          )
        : FittedBox(
            fit: BoxFit.scaleDown,
            alignment: AlignmentDirectional.centerStart,
            child: measure.digits(day.value, size: FigureSize.lead),
          );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (isAlone && plots.length > 1)
          Row(
            children: [
              Expanded(child: day == null ? whole : dayFigure(day)),
              if (day != null)
                Act(
                  strings('kit.all'),
                  kind: ActKind.plain,
                  onPressed: () => setState(() => _at = null),
                ),
              TableTurn(isTable: isTable, onTurn: () => setState(() => _isTable = !isTable)),
            ],
          )
        else if (day == null)
          whole
        else
          dayFigure(day),
        if (day == null && why != null)
          ProseText(why, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
        // One line whatever stands in it, so that the columns stay where the finger is; none where there is nothing.
        if (isAlone && plots.length > 1)
          SizedBox(
            height: MediaQuery.textScalerOf(context).scale(TypeStep.one) * 1.4,
            child: day == null
                ? null
                : Semantics(
                    liveRegion: true,
                    child: Text(day.said(strings), style: context.type.labelLarge),
                  ),
          )
        else if (plots.length > 1 || widget.beside != null || over != null) ...[
          const SizedBox(height: Space.two),
          ConstrainedBox(
            constraints: BoxConstraints(minHeight: notch == null || day != null ? 44 : 0),
            child: Builder(
              builder: (context) {
                final said = day == null
                    ? over ?? const SizedBox.shrink()
                    : Semantics(
                        liveRegion: true,
                        child: Text(day.said(strings), style: context.type.labelLarge),
                      );
                final acts = [
                  if (day != null)
                    Act(
                      strings('kit.all'),
                      kind: ActKind.plain,
                      onPressed: () => setState(() => _at = null),
                    )
                  else
                    ?widget.beside,
                  if (plots.length > 1)
                    TableTurn(isTable: isTable, onTurn: () => setState(() => _isTable = !isTable)),
                ];
                // Large words leave no room beside them: a figure is never broken in two for the sake of a button.
                if (MediaQuery.textScalerOf(context).scale(10) > 13) {
                  return Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      said,
                      Row(mainAxisAlignment: MainAxisAlignment.end, children: acts),
                    ],
                  );
                }

                return Row(
                  children: [
                    Expanded(child: said),
                    ...acts,
                  ],
                );
              },
            ),
          ),
        ],
        if (plots.length > 1) ...[
          const SizedBox(height: Space.two),
          Columns(
            plots,
            says: widget.says ?? widget.name,
            measure: measure,
            chosen: _at,
            waitsForFinger: true,
            onChoose: (at) => setState(() => _at = at),
            guide: widget.guide,
            goodIsUp: widget.goodIsUp,
            high: widget.high,
            hasReadout: false,
            isTable: isTable,
            runsUpToNow: widget.runsUpToNow,
          ),
          // A figure that is an estimate itself has the hatching and its name beside it already.
          if (!metric.isEstimate && plots.any((one) => one.isEstimate)) ...[
            const SizedBox(height: Space.two),
            DrawingKey([(strings('metric.estimate'), null)]),
          ],
        ],
        if (plots.length <= 1 && widget.isComing)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: Shape(height: widget.high),
          ),
        if (widget.drawing case final drawing?) ...[const SizedBox(height: Space.three), drawing],
        if (notch != null)
          Container(
            constraints: BoxConstraints(minHeight: notch.height + Space.two),
            alignment: AlignmentDirectional.centerStart,
            padding: EdgeInsetsDirectional.only(top: Space.three, bottom: 14, end: notch.width),
            child: widget.foot,
          )
        else if (widget.foot case final foot?) ...[
          const SizedBox(height: Space.four),
          foot,
        ],
      ],
    );
  }
}

/// What a page leads with where the answer is words and not a figure. The tile is **named for what it holds**, in two
/// or three words, and the sentence stands under that name, in the place the figure would take. No heading here is a
/// sentence and none carries a figure (`SYSTEM.md`, 28 December).
class LeadWords extends StatelessWidget {
  const LeadWords(
    this.words, {
    super.key,
    required this.name,
    this.about,
    this.act,
    this.below,
    this.rank = Rank.lead,
  });

  /// What the tile is called: what it holds, not what was found in it.
  final String name;

  /// The answer, under the name and in the figure's place.
  final String words;
  final String? about;
  final Widget? act;
  final Widget? below;
  final Rank rank;

  @override
  Widget build(BuildContext context) => Tile(
    title: name,
    rank: rank,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // The answer, not a heading: the tile's own name above it is the heading.
          ProseText(
            words,
            style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.four, height: 1.3),
          ),
          if (about case final said?) ...[
            const SizedBox(height: Space.two),
            ProseText(said, style: context.type.bodyMedium?.copyWith(color: context.shades.text3)),
          ],
          if (below != null) ...[const SizedBox(height: Space.four), below!],
          if (act != null) ...[
            const SizedBox(height: Space.four),
            Align(alignment: AlignmentDirectional.centerStart, child: act),
          ],
        ],
      ),
    ),
  );
}

/// A [LeadTile] while its figure is on the way: one piece, black where the piece that comes is black.
/// Without [hasDrawing] it is the room of a figure or of a sentence.
class LeadShape extends StatelessWidget {
  const LeadShape({super.key, this.hasDrawing = true});

  final bool hasDrawing;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Tile(
      rank: Rank.lead,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Shape(width: 120),
          const SizedBox(height: Space.four),
          const Shape(height: 40, width: 220, radius: Corner.inner),
          const SizedBox(height: Space.three),
          const Shape(width: 160),
          if (hasDrawing) ...[const SizedBox(height: Space.five), Shape.columns()],
        ],
      ),
    ),
  );
}

/// A whole page while it is on the way: the piece that leads, and its rows under it.
class PageShape extends StatelessWidget {
  const PageShape({super.key, this.hasDrawing = false, this.rows = 4});

  final bool hasDrawing;
  final int rows;

  @override
  Widget build(BuildContext context) => ListView(
    padding: pageRoom(context),
    children: [
      LeadShape(hasDrawing: hasDrawing),
      const SizedBox(height: Space.two),
      Shape.rows(rows),
    ],
  );
}
