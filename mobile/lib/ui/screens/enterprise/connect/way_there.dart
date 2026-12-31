/// The way to an account that reads by itself, as one cable from socket to socket: what was done is plugged in, the step
/// in hand is lit, what waits for somebody else has a clock, and what comes later is an outline.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import 'connect_parts.dart';

class WayThere extends StatefulWidget {
  const WayThere(this.steps, {super.key, required this.hand, this.grip});

  final List<Json> steps;

  /// The step the page is about; at the end of the way there is none.
  final Json? hand;

  /// What grips into the piece it stands on: the words keep out of that corner, the cable goes over it whole.
  final Cuts? grip;

  @override
  State<WayThere> createState() => _WayThereState();
}

class _WayThereState extends State<WayThere> {
  static const _stop = 28.0;
  static const _inHand = 40.0;

  /// The one under the finger.
  int? _at;

  void _touch(double x, double width) {
    final count = widget.steps.length;
    final from = Directionality.of(context) == TextDirection.rtl ? width - x : x;
    final at = (from / width * count).floor().clamp(0, count - 1);
    if (at != _at) setState(() => _at = at);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final steps = widget.steps;
    // Before a finger is on it, it tells where it ends. At the last step it tells what the one before it proved.
    final isLast = steps.last == widget.hand;
    final shown = _at ?? (widget.hand == null ? null : steps.length - (isLast ? 2 : 1));
    String stateOf(Json one) => centerSay(strings, 'steps.${one['state']}');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Semantics(
          container: true,
          label: [
            for (final (at, one) in steps.indexed)
              '${at + 1}. ${told(strings, one['title'])}: ${amidLine(stateOf(one))}',
          ].join('. '),
          excludeSemantics: true,
          child: LayoutBuilder(
            builder: (context, room) => GestureDetector(
              behavior: HitTestBehavior.opaque,
              onTapDown: (touch) => _touch(touch.localPosition.dx, room.maxWidth),
              onHorizontalDragUpdate: (touch) => _touch(touch.localPosition.dx, room.maxWidth),
              child: SizedBox(
                height: Space.eight,
                child: Row(
                  children: [
                    for (final (at, one) in steps.indexed) ...[
                      if (at > 0) Expanded(child: _Cord(isLive: steps[at - 1]['state'] == 'done')),
                      _stopOf(context, at, one, room.maxWidth),
                    ],
                  ],
                ),
              ),
            ),
          ),
        ),
        if (shown != null && shown >= 0) ...[
          NameAndFigure(
            least: Space.one,
            way: Directionality.of(context),
            children: [
              Text(
                '${shown + 1}. ${told(strings, steps[shown]['title'])}',
                style: context.type.titleSmall,
              ),
              Text(stateOf(steps[shown]), style: context.type.bodySmall),
            ],
          ),
          AboveGrip(
            widget.grip,
            child: ProseText(told(strings, steps[shown]['says']), style: context.type.bodySmall),
          ),
        ],
      ],
    );
  }

  Widget _stopOf(BuildContext context, int at, Json one, double wide) {
    final (teal, lime) = (context.hues.teal, context.hues.lime);
    final isHand = one == widget.hand;
    // Eight of them and their cables fit the narrowest phone.
    final least = (wide - _inHand) / widget.steps.length - Space.one;
    final size = isHand ? _inHand : _stop.clamp(0, least).toDouble();
    final (ground, edge, ink) = switch (one['state']) {
      'done' => (teal.hue, null, teal.on),
      'now' => (lime.hue, null, lime.on),
      'waits' => (null, context.hues.amber.hue, context.hues.amber.ink),
      _ => (null, null, context.shades.text2),
    };

    return AnimatedScale(
      scale: at == _at ? 1.14 : 1,
      duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.quick,
      child: Container(
        width: size,
        height: size,
        alignment: Alignment.center,
        decoration: bead(context, ground, edge: edge, width: edge == null ? 1 : 2),
        child: switch (one['state']) {
          'done' => Icon(Signs.check, size: Space.four, color: ink),
          'waits' => Icon(Signs.clock, size: Space.four, color: ink),
          _ => Text(
            '${at + 1}',
            textScaler: TextScaler.noScaling,
            style: (isHand ? context.type.titleMedium : context.type.labelSmall)?.copyWith(
              color: ink,
            ),
          ),
        },
      ),
    );
  }
}

/// Between two sockets: thick where something runs through it already.
class _Cord extends StatelessWidget {
  const _Cord({required this.isLive});

  final bool isLive;

  @override
  Widget build(BuildContext context) => SizedBox(
    height: isLive ? Space.one : 1,
    child: ColoredBox(color: isLive ? context.hues.teal.hue : context.shades.text3),
  );
}
