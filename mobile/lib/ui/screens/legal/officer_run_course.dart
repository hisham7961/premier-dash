/// The course of one run of the legal officer, drawn from its first step to its last: a bead over the line for each thing
/// a step made or moved on, and a ring under the line for each it could not do. The finger reads a step.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/executive_reviews.dart' show countedOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;

/// What one step of a run left behind, and how much of it was left undone.
class RunStep {
  RunStep(this.step);

  final Json step;

  late final List<Json> items = rowsOf(step['items']);
  late final List<Json> left = [
    for (final item in items)
      if (_part(item) != 'read') item,
  ];
  late final List<Json> read = [
    for (final item in items)
      if (_part(item) == 'read') item,
  ];

  int get moved => left.where((item) => _part(item) == 'moved').length;
  int get made => left.length - moved;

  /// Each reason once, as [undoneOf] tells them.
  int get undone => rowsOf(step['not_done']).length + (step['why'] == null ? 0 : 1);

  String name(Strings strings) => saidOf(strings, step['name']) ?? '';

  /// What the things it left are called as they stand, each once.
  List<String> kinds(Strings strings) => {
    for (final item in left) ?(saidOf(strings, item['stands_as']) ?? saidOf(strings, item['kind'])),
  }.toList();

  static Object? _part(Json item) => mapOf(item['part'])['code'];
}

/// The hue of what it made, and of what it moved on.
HueStep madeHue(Spectrum hues) => hues.sky;
HueStep movedHue(Spectrum hues) => hues.teal;

class RunCourse extends StatefulWidget {
  const RunCourse(this.steps, {super.key, this.grip});

  final List<RunStep> steps;
  final Cuts? grip;

  @override
  State<RunCourse> createState() => _RunCourseState();
}

class _RunCourseState extends State<RunCourse> {
  int? _chosen;

  /// The step that left the most behind, which is read before a finger is on the drawing.
  int get _most {
    final steps = widget.steps;
    var at = 0;
    for (var i = 1; i < steps.length; i++) {
      if (steps[i].left.length > steps[at].left.length) at = i;
    }

    return at;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final steps = widget.steps;
    final at = _chosen ?? _most;
    final read = steps[at];
    final name = read.name(strings);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Semantics(
          label: together(strings, [
            for (final step in steps)
              if (step.left.isNotEmpty)
                countedOf(strings, step.name(strings), formats.count(step.left.length)),
          ]),
          child: ExcludeSemantics(
            child: Directionality(
              textDirection: TextDirection.ltr,
              child: Finger(
                count: steps.length,
                chosen: _chosen,
                onChoose: (index) => setState(() => _chosen = index),
                child: LayoutBuilder(
                  builder: (context, room) =>
                      _Beads(steps, wide: room.maxWidth / steps.length, chosen: _chosen, read: at),
                ),
              ),
            ),
          ),
        ),
        AboveGrip(
          widget.grip,
          child: Semantics(
            liveRegion: true,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ProseText(
                  _chosen == null ? strings('kit.highest', {'name': name}) : name,
                  style: context.type.titleSmall,
                ),
                ProseText(
                  together(strings, [
                    if (read.left.isNotEmpty)
                      countedOf(
                        strings,
                        formats.list(read.kinds(strings)),
                        formats.count(read.left.length),
                      )
                    else
                      saidOf(strings, read.step['state']),
                    if (read.undone > 0)
                      countedOf(
                        strings,
                        strings('legal.officer.run.undoneTitle'),
                        formats.count(read.undone),
                      ),
                  ]),
                  style: context.type.bodySmall,
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

class _Beads extends StatelessWidget {
  const _Beads(this.steps, {required this.wide, required this.chosen, required this.read});

  final List<RunStep> steps;

  /// The room of one step.
  final double wide;
  final int? chosen;

  /// The step the words beneath are about.
  final int read;

  /// The most beads over each other. A step that left more is a bar as high as they would be.
  static const _rows = 10;

  @override
  Widget build(BuildContext context) {
    final most = steps.map((step) => step.left.length).fold(1, math.max);
    var slot = 16.0;
    int across() => math.max(1, (wide - Space.one) ~/ slot);
    while (slot > 6 && (most / across()).ceil() > _rows) {
      slot -= 1;
    }
    final isTooMany = (most / across()).ceil() > _rows;
    final lost = steps.map((step) => step.undone).fold(0, math.max);

    Widget one(BoxDecoration look) => SizedBox.square(
      dimension: slot,
      child: Padding(
        padding: const EdgeInsets.all(1.5),
        child: DecoratedBox(decoration: look),
      ),
    );

    Widget pile(RunStep step) => isTooMany
        ? SizedBox(
            width: wide / 2,
            height: _rows * slot * step.left.length / most,
            child: DecoratedBox(
              decoration: bead(
                context,
                (step.moved > step.made ? movedHue : madeHue)(context.hues).hue,
                corner: Corner.small,
              ),
            ),
          )
        : SizedBox(
            width: across() * slot,
            child: Wrap(
              verticalDirection: VerticalDirection.up,
              children: [
                for (var i = 0; i < step.left.length; i++)
                  one(bead(context, (i < step.made ? madeHue : movedHue)(context.hues).hue)),
              ],
            ),
          );

    return Column(
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            for (final (at, step) in steps.indexed)
              Expanded(child: _step(at, Center(heightFactor: 1, child: pile(step)))),
          ],
        ),
        const SizedBox(height: Space.one),
        SizedBox(
          height: 2,
          width: double.infinity,
          child: ColoredBox(color: context.hues.mute.hue),
        ),
        const SizedBox(height: Space.one),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            for (final (at, step) in steps.indexed)
              Expanded(
                child: _step(
                  at,
                  Column(
                    children: [
                      Text(
                        formatsOf(context).count(at + 1),
                        maxLines: 1,
                        style: context.type.bodySmall?.copyWith(
                          color: at == read ? context.shades.text : context.shades.text3,
                        ),
                      ),
                      if (lost > 0)
                        SizedBox(
                          width: math.max(1, (wide - Space.one) ~/ 14) * 14,
                          child: Wrap(
                            alignment: WrapAlignment.center,
                            children: [
                              for (var i = 0; i < step.undone; i++)
                                SizedBox.square(
                                  dimension: 14,
                                  child: Padding(
                                    padding: const EdgeInsets.all(1.5),
                                    child: DecoratedBox(
                                      decoration: bead(
                                        context,
                                        null,
                                        edge: context.hues.amber.hue,
                                        width: 2,
                                      ),
                                    ),
                                  ),
                                ),
                            ],
                          ),
                        ),
                    ],
                  ),
                ),
              ),
          ],
        ),
      ],
    );
  }

  /// Where one is looked at, the others step back.
  Widget _step(int at, Widget child) =>
      Opacity(opacity: chosen == null || at == chosen ? 1 : 0.4, child: child);
}
