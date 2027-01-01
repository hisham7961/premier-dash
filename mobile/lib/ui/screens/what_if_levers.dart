/// The levers of the what-if page: each a track with nought in its middle, moved by the finger or a step at a time by the
/// buttons at its ends. Its name takes it into the scenario and out of it, for one that is held at nought is asked about too.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/what_if.dart';
import '../kit/kit.dart';

/// The places a lever can stand at, in per cent, evenly spaced under the thumb.
const leverSteps = [-20, -10, -5, -2, 0, 2, 5, 10, 20];
const _rest = 4;

String percentSaid(num percent) {
  final far = percent.abs();
  final sign = percent > 0
      ? '+'
      : percent < 0
      ? '\u2212'
      : '';

  return '\u2066$sign${far == far.roundToDouble() ? far.round() : far}%\u2069';
}

class LeverPanel extends StatelessWidget {
  const LeverPanel({
    super.key,
    required this.catalogue,
    required this.assumed,
    required this.addedForYou,
    required this.onAssume,
    required this.onReset,
    this.grip,
  });

  final LeverCatalogue catalogue;

  /// Lever to change in per cent, for those that are in the scenario.
  final Map<String, int> assumed;

  /// The lever that is assumed at nought because another cannot travel without it.
  final String? addedForYou;

  /// Null takes the lever out of the scenario.
  final void Function(String lever, int? percent) onAssume;
  final VoidCallback? onReset;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      child: InHue(
        (hues) => hues.violet,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(strings('whatIf.leversTitle'))),
            for (final lever in catalogue.modelled)
              _Lever(
                key: ValueKey(lever.id),
                name: lever.labelText(strings.isArabic),
                touches: lever.touchesText(strings.isArabic),
                percent: addedForYou == lever.id ? 0 : assumed[lever.id],
                isAdded: addedForYou == lever.id,
                onAssume: (percent) => onAssume(lever.id, percent),
              ),
            // Nought is an assumption as well, and this one was made for the reader. It stands under all of them, so that no
            // lever moves away while another is moved.
            if (addedForYou != null)
              if (catalogue.volumeReason(strings.isArabic) case final String why)
                Padding(
                  padding: const EdgeInsets.only(top: Space.two),
                  child: Text(
                    why,
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  ),
                ),
            ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 48),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      strings('whatIf.leversSubtitle', {'limit': catalogue.modelled.length}),
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
                  ),
                  if (onReset != null) WordLink(strings('whatIf.allBack'), onPressed: onReset),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Lever extends StatefulWidget {
  const _Lever({
    super.key,
    required this.name,
    required this.touches,
    required this.percent,
    required this.isAdded,
    required this.onAssume,
  });

  final String name;

  /// Which lines of the books it moves, said once it is in the scenario.
  final String? touches;

  /// Null where it is not in the scenario.
  final int? percent;

  /// It is assumed at nought although nobody asked for it.
  final bool isAdded;
  final void Function(int?) onAssume;

  @override
  State<_Lever> createState() => _LeverState();
}

class _LeverState extends State<_Lever> {
  /// Where the finger holds it, until it lets go.
  int? _held;

  int get _at => _held ?? leverSteps.indexOf(widget.percent ?? 0);

  void _letGo(int at) {
    setState(() => _held = null);
    if (leverSteps[at] != (widget.percent ?? 0)) widget.onAssume(leverSteps[at]);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shades = context.shades;
    final percent = leverSteps[_at];
    final isIn = widget.percent != null || _held != null;

    Widget step(IconData sign, String says, int by) => IconButton(
      tooltip: strings(says, {'name': widget.name}),
      onPressed: _at + by < 0 || _at + by >= leverSteps.length
          ? null
          : () {
              Feel.choose();
              _letGo(_at + by);
            },
      icon: Icon(sign, size: 20),
    );

    return Padding(
      padding: const EdgeInsets.only(top: Space.two),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Choice(
                    widget.name,
                    isOn: isIn,
                    onChange: (now) => widget.onAssume(now ? 0 : null),
                  ),
                ),
              ),
              if (isIn)
                Text(
                  percentSaid(percent),
                  style: percent == 0
                      ? context.type.titleSmall?.copyWith(color: shades.text2)
                      : FigureSize.row.style(context),
                ),
            ],
          ),
          if (isIn && (widget.isAdded || widget.touches != null))
            Text(
              [
                if (widget.isAdded) strings('whatIf.addedForYou'),
                ?widget.touches,
              ].join(strings.isArabic ? '، ' : ', '),
              style: context.type.bodySmall?.copyWith(color: shades.text2),
            ),
          Row(
            children: [
              step(Signs.remove, 'whatIf.less', -1),
              Expanded(
                child: SliderTheme(
                  data: SliderTheme.of(context).copyWith(
                    trackHeight: 12,
                    trackShape: _FromMiddle(hue: InHue.of(context), ground: shades.body),
                    tickMarkShape: SliderTickMarkShape.noTickMark,
                    thumbColor: percent == 0 ? shades.text2 : shades.text,
                    showValueIndicator: ShowValueIndicator.never,
                  ),
                  child: Slider(
                    value: _at.toDouble(),
                    padding: const EdgeInsets.symmetric(horizontal: Space.one, vertical: 18),
                    max: leverSteps.length - 1,
                    divisions: leverSteps.length - 1,
                    semanticFormatterCallback: (at) =>
                        '${widget.name} ${percentSaid(leverSteps[at.round()])}',
                    onChanged: (at) {
                      if (at.round() == _at) return;
                      Feel.choose();
                      setState(() => _held = at.round());
                    },
                    onChangeEnd: (at) => _letGo(at.round()),
                  ),
                ),
              ),
              step(Signs.add, 'whatIf.more', 1),
            ],
          ),
        ],
      ),
    );
  }
}

/// A track that fills from nought, which stands in its middle, to where the lever is.
class _FromMiddle extends SliderTrackShape with BaseSliderTrackShape {
  const _FromMiddle({required this.hue, required this.ground});

  final HueStep hue;
  final Color ground;

  @override
  void paint(
    PaintingContext context,
    Offset offset, {
    required RenderBox parentBox,
    required SliderThemeData sliderTheme,
    required Animation<double> enableAnimation,
    required Offset thumbCenter,
    Offset? secondaryOffset,
    bool isEnabled = false,
    bool isDiscrete = false,
    required TextDirection textDirection,
  }) {
    final track = getPreferredRect(
      parentBox: parentBox,
      offset: offset,
      sliderTheme: sliderTheme,
      isEnabled: isEnabled,
      isDiscrete: isDiscrete,
    );
    final canvas = context.canvas;
    final round = Radius.circular(track.height / 2);
    canvas.drawRRect(RRect.fromRectAndRadius(track, round), Paint()..color = ground);

    // Where it can stand: nought taller than the rest.
    for (var at = 0; at < leverSteps.length; at++) {
      final x = track.left + round.x + (track.width - 2 * round.x) * at / (leverSteps.length - 1);
      canvas.drawCircle(
        Offset(x, track.center.dy),
        at == _rest ? 3 : 1.5,
        Paint()..color = hue.ink.withValues(alpha: at == _rest ? 1 : 0.5),
      );
    }

    final (from, to) = thumbCenter.dx < track.center.dx
        ? (thumbCenter.dx, track.center.dx)
        : (track.center.dx, thumbCenter.dx);
    if (to - from < 1) return;
    canvas.drawRRect(
      RRect.fromLTRBR(from, track.top, to, track.bottom, round),
      Paint()..color = hue.hue,
    );
  }
}
