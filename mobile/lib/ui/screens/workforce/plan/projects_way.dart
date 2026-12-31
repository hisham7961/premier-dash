/// The way a project goes: planned, approved, worked on, decided. How many stand where on it, and one of them on its
/// own way with its parts laid between approval and decision. It runs with the reading, as the page does.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../parts/states.dart';
import 'plan_words.dart';

/// Where a project stands on its way; one that is over stands on none of these.
const _stops = [
  ['planning'],
  ['proposed'],
  ['running', 'stuck'],
  ['to_decide'],
];

/// The matter of a state: work that runs, work that is held up, and what waits for a person.
HueStep hueOfProject(Spectrum hues, Object? state) => switch (state) {
  'running' => hues.sky,
  'stuck' || 'refused' => hues.coral,
  'completed' => hues.teal,
  'cancelled' => hues.mute,
  _ => hues.amber,
};

/// "0 of 5 steps", or that no plan is in force.
String stepsOfProject(Strings strings, Json project) {
  final steps = mapOrNull(project['steps']);
  final all = (steps?['all'] as num?)?.toInt();
  final done = (steps?['done'] as num?)?.toInt();

  return steps == null
      ? chiefSay(strings, 'list.noPlan')
      : all == null || all == 0 || done == null
      ? strings('workforce.parts.steps.unknown')
      : strings.plural('workforce.parts.steps.of', all, {'done': '$done'});
}

/// How many it goes on without, where there are any.
String? withoutOfProject(Strings strings, Json project) {
  final without = (mapOf(project['steps'])['without'] as num? ?? 0).toInt();

  return without > 0 ? strings.plural('workforce.chief.list.without', without) : null;
}

/// How many projects stand at each state, a disc a project, on the line they go along. A press on one shows those alone.
class ProjectsAlong extends StatelessWidget {
  const ProjectsAlong(this.counts, {super.key, required this.states, required this.onState});

  /// How many there are of each state, as the server counted them.
  final Map<String, Json> counts;

  /// Those told of, in the order of the way.
  final List<String> states;
  final void Function(String state) onState;

  static const double _disc = 28;
  static const _each = [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000];

  int _of(String state) => (counts[state]?['count'] as num? ?? 0).toInt();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // Work that is held up has a place of its own only where there is some.
    final shown = [
      for (final state in states)
        if (state != 'stuck' || _of(state) > 0) state,
    ];
    final isWay = states.contains('running');
    final top = [for (final state in shown) _of(state)].fold(1, (a, b) => a > b ? a : b);
    final each = _each.firstWhere((n) => top / n <= 12, orElse: () => _each.last);
    final size = top > 4 ? 15.0 : _disc;
    String name(String state) => state != 'stuck' && isWay
        ? chiefSay(strings, 'list.stops.$state')
        : saidOf(strings, counts[state]) ?? stateWord(strings, StateOf.project, state);
    Widget discs(String state, {WrapAlignment to = WrapAlignment.center}) {
      final hue = hueOfProject(context.hues, state);
      final count = _of(state);

      return Wrap(
        alignment: to,
        spacing: 3,
        runSpacing: 3,
        children: [
          for (var n = 0; n < (count == 0 ? 0 : (count / each).round().clamp(1, 12)); n++)
            Container(
              width: size,
              height: size,
              decoration: bead(context, hue.hue),
              child: size < _disc
                  ? null
                  : Icon(stateLook(StateOf.project, state).$2, size: 16, color: hue.on),
            ),
        ],
      );
    }

    Widget pressed(String state, {Widget? child}) => Semantics(
      button: _of(state) > 0,
      label: '${name(state)}: ${_of(state)}',
      onTap: _of(state) > 0 ? () => onState(state) : null,
      excludeSemantics: true,
      child: InkWell(
        key: ValueKey('state:$state'),
        borderRadius: BorderRadius.circular(Corner.small),
        onTap: _of(state) > 0 ? () => onState(state) : null,
        child: child,
      ),
    );
    Text count(String state) => Text(
      '${_of(state)}',
      style: FigureSize.high
          .style(context)
          .copyWith(color: _of(state) == 0 ? context.shades.text3 : null, height: 1.2),
    );
    Text label(String state, {TextAlign? align}) => Text(
      name(state),
      textAlign: align,
      style: context.type.bodySmall?.copyWith(
        color: _of(state) == 0 ? context.shades.text3 : context.shades.text,
        height: 1.35,
      ),
    );
    final more = each > 1
        ? Text(strings('workforce.phone.ops.disc', {'n': each}), style: context.type.bodySmall)
        : null;

    // Letters this large would break beside each other: a line for each.
    if (MediaQuery.textScalerOf(context).scale(10) > 12) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final state in shown)
            pressed(
              state,
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 48),
                child: Row(
                  spacing: Space.three,
                  children: [
                    count(state),
                    Expanded(child: label(state)),
                    Flexible(child: discs(state, to: WrapAlignment.end)),
                  ],
                ),
              ),
            ),
          ?more,
        ],
      );
    }

    Widget line(int from, {required bool isBefore}) => Expanded(
      child: Container(
        height: 2,
        color: (isBefore ? from == 0 : from == shown.length - 1) ? null : context.shades.edge,
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Stack(
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    for (final state in shown)
                      Expanded(
                        child: Padding(
                          padding: const EdgeInsets.symmetric(horizontal: Space.one),
                          child: Column(
                            spacing: Space.one,
                            children: [
                              count(state),
                              SizedBox(
                                width: size < _disc ? 3 * size + 6 : size,
                                child: discs(state),
                              ),
                            ],
                          ),
                        ),
                      ),
                  ],
                ),
                if (isWay)
                  Row(
                    children: [
                      for (final (at, state) in shown.indexed)
                        Expanded(
                          child: Row(
                            children: [
                              line(at, isBefore: true),
                              Container(
                                width: 10,
                                height: 10,
                                decoration: bead(
                                  context,
                                  _of(state) > 0 ? hueOfProject(context.hues, state).hue : null,
                                ),
                              ),
                              line(at, isBefore: false),
                            ],
                          ),
                        ),
                    ],
                  ),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    for (final state in shown)
                      Expanded(child: label(state, align: TextAlign.center)),
                  ],
                ),
              ],
            ),
            Positioned.fill(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [for (final state in shown) Expanded(child: pressed(state))],
              ),
            ),
          ],
        ),
        ?more,
      ],
    );
  }
}

/// One project on its way: the line is whole as far as it has come and dotted from there, its mark stands where it is
/// now, and between approval and decision lie its parts, full where done and hatched where it goes on without. What it
/// says stands in words beside it, so that it is not heard a second time.
class ProjectWay extends StatelessWidget {
  const ProjectWay(this.project, {super.key, this.isOnBlock = false});

  /// A line of `GET projects`, or a project.
  final Json project;

  /// On a block of colour all of it takes what is written there.
  final bool isOnBlock;

  static const double _mark = 32;

  /// More parts than this are a line and no pieces.
  static const _most = 12;

  @override
  Widget build(BuildContext context) {
    final state = project['state'];
    final at = _stops.indexWhere((states) => states.contains(state));
    if (at < 0) return const SizedBox.shrink();
    final hue = hueOfProject(context.hues, state);
    final steps = mapOf(project['steps']);
    int of(String key) => (steps[key] as num? ?? 0).toInt();
    final all = of('all');

    return ExcludeSemantics(
      child: CustomPaint(
        painter: _Way(
          at: at,
          all: all > _most ? 0 : all,
          done: of('done'),
          without: of('without'),
          mark: _mark,
          gone: isOnBlock ? context.shades.text : context.hues.sky.hue,
          ahead: isOnBlock ? context.shades.text2 : context.shades.text3,
          isTurned: Directionality.of(context) == TextDirection.rtl,
        ),
        child: SizedBox(
          height: _mark,
          child: Align(
            alignment: AlignmentDirectional(_Way.places[at] * 2 - 1, 0),
            child: Container(
              width: _mark,
              height: _mark,
              decoration: bead(context, isOnBlock ? context.shades.text : hue.hue),
              child: Icon(
                stateLook(StateOf.project, state).$2,
                size: 18,
                color: isOnBlock ? hue.hue : hue.on,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Way extends CustomPainter {
  const _Way({
    required this.at,
    required this.all,
    required this.done,
    required this.without,
    required this.mark,
    required this.gone,
    required this.ahead,
    required this.isTurned,
  });

  /// Where the four stand on the line, of its length.
  static const places = [0.0, 0.18, 0.36, 1.0];

  final int at;
  final int all;
  final int done;
  final int without;
  final double mark;
  final Color gone;
  final Color ahead;
  final bool isTurned;

  @override
  void paint(Canvas canvas, Size size) {
    final middle = size.height / 2;
    double place(double share) => mark / 2 + share * (size.width - mark);
    if (isTurned) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    final whole = Paint()
      ..color = gone
      ..strokeWidth = 2;
    final open = Paint()
      ..color = ahead
      ..strokeWidth = 1.4
      ..style = PaintingStyle.stroke;
    final now = place(places[at]);
    canvas.drawLine(Offset(0, middle), Offset(now, middle), whole);

    // The parts lie clear of the mark on either side.
    final (from, to) = (place(places[2]) + mark / 2 + 6, place(1) - mark / 2 - 6);
    final hasParts = all > 0 && at >= 2 && to - from > all * 8;
    final wide = hasParts ? ((to - from + 4) / all - 4).clamp(4.0, 40.0) : 0.0;
    final lie = [for (var n = 0; n < all && hasParts; n++) from + n * (wide + 4)];
    final past = hasParts ? lie.last + wide + 4 : now + mark / 2;
    if (at < 3) {
      for (var x = past; x < size.width - 10; x += 6) {
        canvas.drawCircle(Offset(x, middle), 1, Paint()..color = ahead);
      }
      canvas.drawCircle(Offset(size.width - 5, middle), 4, open);
    } else if (hasParts && past < now) {
      canvas.drawLine(Offset(past, middle), Offset(now, middle), whole);
    }
    for (final stop in [for (var n = at + 1; n < 3; n++) place(places[n])]) {
      canvas.drawCircle(Offset(stop, middle), 3, Paint()..color = ahead);
    }
    for (final (n, x) in lie.indexed) {
      final box = RRect.fromRectAndRadius(
        Rect.fromLTWH(x, middle - 7, wide, 14),
        const Radius.circular(Corner.pill),
      );
      if (n < done) {
        canvas.drawRRect(box, Paint()..color = gone);
      } else {
        if (n >= all - without) hatch(canvas, box, color: ahead, step: 5);
        canvas.drawRRect(box.deflate(0.7), open);
      }
    }
  }

  @override
  bool shouldRepaint(_Way old) =>
      old.at != at ||
      old.all != all ||
      old.done != done ||
      old.without != without ||
      old.gone != gone ||
      old.ahead != ahead ||
      old.isTurned != isTurned;
}
