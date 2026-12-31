/// What is being weighed, as beads on threads that run from a first draft to what was decided.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/papers.dart' show amidLine, together;
import '../kit.dart';

/// One thing that is weighed: the thread it belongs to and the stage it has come to, by their places.
class RoadBead {
  const RoadBead(this.name, {required this.thread, required this.stage, required this.onOpen});

  final String name;
  final int thread;
  final int stage;
  final VoidCallback onOpen;
}

/// How a stage lies on its thread.
enum RoadStage {
  /// Beside the thread: it cannot go on as it stands.
  off,
  on,

  /// The end of it.
  end,
}

/// Threads beside each other, and across them the stages from top to foot, each with its count. The finger takes a bead
/// and its name stands under the threads, from where it opens.
class Roads extends StatefulWidget {
  const Roads(this.beads, {super.key, required this.threads, required this.stages, this.opensOn});

  final List<RoadBead> beads;
  final List<(String name, HueStep Function(Spectrum hues) hue)> threads;
  final List<(String name, RoadStage lies)> stages;

  /// The bead that is named before a finger is on one.
  final int? opensOn;

  @override
  State<Roads> createState() => _RoadsState();
}

class _RoadsState extends State<Roads> {
  late int? _near = widget.opensOn;

  @override
  void didUpdateWidget(Roads old) {
    super.didUpdateWidget(old);
    if ((_near ?? 0) >= widget.beads.length) _near = widget.opensOn;
  }

  List<int> _at(int thread, int stage) => [
    for (final (at, bead) in widget.beads.indexed)
      if (bead.thread == thread && bead.stage == stage) at,
  ];

  @override
  Widget build(BuildContext context) {
    final near = _near == null ? null : widget.beads[_near!];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        LayoutBuilder(builder: (context, room) => _drawn(context, room.maxWidth)),
        if (near != null)
          EntryRow(
            key: const ValueKey('bead'),
            name: near.name,
            about: together(Strings.of(context), [
              widget.threads[near.thread].$1,
              amidLine(widget.stages[near.stage].$1),
            ]),
            goesOn: true,
            onTap: near.onOpen,
          ),
      ],
    );
  }

  /// Whether each word of the names fits over its thread. Where one does not, the names stand in a key over all of them.
  bool _fits(BuildContext context, double wide) {
    final words = TextPainter(
      textDirection: TextDirection.ltr,
      textScaler: MediaQuery.textScalerOf(context),
    );
    var widest = 0.0;
    for (final (name, _) in widget.threads) {
      for (final word in name.split(' ')) {
        words
          ..text = TextSpan(text: word, style: context.type.bodySmall)
          ..layout();
        widest = math.max(widest, words.width);
      }
    }
    words.dispose();

    return widest + 4 <= wide;
  }

  Widget _drawn(BuildContext context, double wide) {
    final first = math.max(1.3, widget.threads.length * 0.45);
    final small = context.type.bodySmall;
    final isOver = _fits(context, wide / (first + widget.threads.length));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (!isOver)
          Wrap(
            spacing: Space.four,
            runSpacing: Space.one,
            children: [
              for (final (name, hue) in widget.threads)
                Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: Space.two,
                  children: [
                    HueMark(hue),
                    Flexible(child: Text(name, style: small)),
                  ],
                ),
            ],
          ),
        Table(
          columnWidths: {0: FlexColumnWidth(first)},
          defaultVerticalAlignment: TableCellVerticalAlignment.middle,
          children: [
            if (isOver)
              TableRow(
                children: [
                  const SizedBox.shrink(),
                  for (final (name, _) in widget.threads)
                    TableCell(
                      verticalAlignment: TableCellVerticalAlignment.bottom,
                      child: Padding(
                        padding: const EdgeInsets.only(bottom: Space.two),
                        child: Text(name, style: small, textAlign: TextAlign.center),
                      ),
                    ),
                ],
              ),
            for (final (stage, (name, lies)) in widget.stages.indexed)
              TableRow(children: _stage(context, stage, name, lies)),
          ],
        ),
      ],
    );
  }

  List<Widget> _stage(BuildContext context, int stage, String name, RoadStage lies) {
    final each = [
      for (var thread = 0; thread < widget.threads.length; thread++) _at(thread, stage),
    ];
    final count = each.fold(0, (sum, beads) => sum + beads.length);
    final rows = each.fold(1, (most, beads) => math.max(most, _Stretch.rowsOf(beads.length)));

    return [
      ConstrainedBox(
        constraints: BoxConstraints(minHeight: rows * _Stretch.pitch + Space.four),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.one),
          child: MergeSemantics(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Digits(
                  Decimal.tryParse(count),
                  style: (count == 0 ? FigureSize.row : FigureSize.head)
                      .style(context)
                      .copyWith(color: count == 0 ? context.shades.text3 : null),
                ),
                Text(
                  name,
                  style: context.type.bodySmall?.copyWith(
                    color: count == 0 ? context.shades.text3 : null,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
      for (final (thread, beads) in each.indexed)
        TableCell(
          verticalAlignment: TableCellVerticalAlignment.fill,
          child: ExcludeSemantics(
            child: LayoutBuilder(
              builder: (context, room) => GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTapDown: beads.isEmpty
                    ? null
                    : (touch) {
                        final to = _Stretch.nearest(
                          touch.localPosition,
                          beads.length,
                          room.biggest,
                        );
                        Feel.choose();
                        setState(() => _near = beads[to]);
                      },
                child: CustomPaint(
                  size: Size.infinite,
                  painter: _Stretch(
                    context,
                    widget.threads[thread].$2(context.hues),
                    count: beads.length,
                    near: beads.indexOf(_near ?? -1),
                    lies: lies,
                    isFirst: stage == 0 || widget.stages[stage - 1].$2 == RoadStage.off,
                  ),
                ),
              ),
            ),
          ),
        ),
    ];
  }
}

/// A bead before a name, as it lies on its thread.
class RoadMark extends StatelessWidget {
  const RoadMark(this.hue, {super.key, this.lies = RoadStage.on, this.isDecided = true});

  final HueStep Function(Spectrum hues) hue;
  final RoadStage lies;

  /// Whole once somebody was asked, a ring while it is a draft.
  final bool isDecided;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      painter: _Stretch(
        context,
        hue(context.hues),
        count: 1,
        near: -1,
        lies: lies,
        isAlone: true,
        isRing: !isDecided,
      ),
      size: const Size(Space.six, 26),
    ),
  );
}

/// One stage of one thread.
class _Stretch extends Painted {
  _Stretch(
    super.context,
    this.hue, {
    required this.count,
    required this.near,
    required this.lies,
    this.isFirst = false,
    this.isAlone = false,
    this.isRing = false,
  });

  static const pitch = 28.0;
  static const _round = 10.0;

  final HueStep hue;
  final int count;
  final int near;
  final RoadStage lies;
  final bool isFirst;
  final bool isAlone;
  final bool isRing;

  @override
  List<Object?> get drawn => [hue, count, near, lies, isFirst, isAlone, isRing];

  static int rowsOf(int count) => (count / 2).ceil();

  static Offset _place(int at, int count, Size size) {
    final rows = rowsOf(count);
    final isWhole = at ~/ 2 < rows - 1 || count.isEven;
    final top = (size.height - rows * pitch) / 2;

    return Offset(
      size.width / 2 + (isWhole ? (at.isEven ? -pitch / 2 : pitch / 2) : 0),
      top + pitch * (at ~/ 2 + 0.5),
    );
  }

  static int nearest(Offset touch, int count, Size size) {
    var best = 0;
    for (var at = 1; at < count; at++) {
      if ((_place(at, count, size) - touch).distance <
          (_place(best, count, size) - touch).distance) {
        best = at;
      }
    }

    return best;
  }

  @override
  void paint(Canvas canvas, Size size) {
    final middle = size.width / 2;
    if (!isAlone && lies != RoadStage.off) {
      canvas.drawRect(
        Rect.fromLTRB(
          middle - 1.5,
          isFirst ? size.height / 2 : 0,
          middle + 1.5,
          lies == RoadStage.end ? size.height / 2 : size.height,
        ),
        Paint()..color = hue.hue.withValues(alpha: 0.45),
      );
      if (count == 0) {
        canvas.drawRect(
          Rect.fromLTWH(middle - 6, size.height / 2 - 1, 12, 2),
          Paint()..color = hue.hue.withValues(alpha: 0.45),
        );
      }
    }
    for (var at = 0; at < count; at++) {
      final place = _place(at, count, size);
      final round = isAlone
          ? 7.0
          : lies == RoadStage.end
          ? _round + 2
          : _round;
      if (at == near) {
        canvas.drawCircle(
          place,
          round + 5,
          Paint()
            ..color = shades.text
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2,
        );
      }
      canvas.drawCircle(place, round + 1.5, Paint()..color = shades.tile);
      if (lies == RoadStage.off) {
        notYet(
          canvas,
          RRect.fromRectAndRadius(
            Rect.fromCircle(center: place, radius: round),
            Radius.circular(round),
          ),
          color: hue.hue,
        );
      } else if (isRing) {
        canvas.drawCircle(
          place,
          round - 1,
          Paint()
            ..color = hue.hue
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2.5,
        );
      } else {
        canvas.drawCircle(place, round, Paint()..color = hue.hue);
      }
    }
  }
}
