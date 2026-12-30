/// The drawings of the studio: the road from a draft to the first day of work, with whoever stands at each stop.
library;

import 'package:material_ui/material_ui.dart';

import '../../strategy/parts/words.dart' show countOf;
import '../../../kit/kit.dart';
import '../parts/who.dart';

/// One stop of the road: its name, how many are there, and who.
typedef RoadStop = ({String key, String name, int count, List<Somebody> who});

/// The stops side by side as the page is read, whoever waits at one standing over it by their faces. A press goes to a
/// stop: who is there is told beneath the road.
class StageRoad extends StatelessWidget {
  const StageRoad(this.stops, {super.key, required this.chosen, required this.onChoose});

  final List<RoadStop> stops;
  final String chosen;
  final ValueChanged<String> onChoose;

  /// How many faces stand over a stop. The figure under it counts them all.
  static const _most = 4;
  static const _face = 36.0;
  static const _step = 29.0;

  @override
  Widget build(BuildContext context) {
    final tallest = [for (final stop in stops) stop.who.length.clamp(0, _most)]
        .fold(1, (most, n) => n > most ? n : most);

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (final (at, stop) in stops.indexed)
          Expanded(
            child: _stop(
              context,
              stop,
              high: (tallest - 1) * _step + _face,
              isFirst: at == 0,
              isLast: at == stops.length - 1,
            ),
          ),
      ],
    );
  }

  Widget _stop(
    BuildContext context,
    RoadStop stop, {
    required double high,
    required bool isFirst,
    required bool isLast,
  }) {
    final (shades, own, isHere) = (context.shades, InHue.of(context), stop.key == chosen);
    final faces = stop.who.take(_most).toList();
    Widget line(bool isDrawn) =>
        Expanded(child: Container(height: 4, color: isDrawn ? own.hue : null));

    return Semantics(
      button: true,
      inMutuallyExclusiveGroup: true,
      selected: isHere,
      label: '${stop.name} (${countOf(context, stop.count)})',
      excludeSemantics: true,
      onTap: () => onChoose(stop.key),
      child: InkWell(
        onTap: () => onChoose(stop.key),
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Column(
          children: [
            SizedBox(
              height: high,
              width: _face,
              child: Stack(
                children: [
                  for (final (at, who) in faces.indexed.toList().reversed)
                    Positioned(
                      bottom: at * _step,
                      child: Container(
                        padding: const EdgeInsets.all(2),
                        decoration: BoxDecoration(
                          color: shades.tile,
                          borderRadius: BorderRadius.circular(Corner.mark),
                        ),
                        child: WhoFace(who, size: _face - 4, isMarked: false),
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(height: Space.two),
            SizedBox(
              height: 18,
              child: Row(
                children: [
                  line(!isFirst),
                  Container(
                    width: isHere ? 18 : 12,
                    height: isHere ? 18 : 12,
                    padding: const EdgeInsets.all(3),
                    decoration: BoxDecoration(shape: BoxShape.circle, color: own.hue),
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        color: isHere ? shades.text : (stop.count > 0 ? own.hue : shades.tile),
                      ),
                    ),
                  ),
                  line(!isLast),
                ],
              ),
            ),
            const SizedBox(height: Space.one),
            Text(
              countOf(context, stop.count),
              style: FigureSize.head
                  .style(context)
                  .copyWith(color: stop.count == 0 ? shades.text3 : shades.text),
            ),
            Text(
              stop.name,
              textAlign: TextAlign.center,
              style: (isHere ? context.type.labelMedium : context.type.bodySmall)?.copyWith(
                color: isHere ? shades.text : shades.text2,
                fontSize: TypeStep.zero,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
