/// What a sum lies in: one layer on the other, each as thick as its part, the largest at the foot.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../theme/app_theme.dart';
import '../light.dart';
import '../touch.dart';
import 'drawing.dart';

/// One layer. [isEstimate] where a part of it is known and the rest is not.
class Stratum {
  const Stratum(this.name, this.value, {this.isEstimate = false});

  final String name;
  final Decimal value;
  final bool isEstimate;
}

/// The layers carry their name and figure themselves, so there is no key beside them. A press makes one stand out and
/// writes it whole over them.
class Strata extends StatefulWidget {
  const Strata(
    this.layers, {
    super.key,
    required this.says,
    this.measure = const Measure(),
    this.high = 200,
  });

  final List<Stratum> layers;
  final String says;
  final Measure measure;
  final double high;

  @override
  State<Strata> createState() => _StrataState();
}

class _StrataState extends State<Strata> {
  int? _chosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final layers = widget.layers;
    if (layers.isEmpty) return const SizedBox.shrink();
    final sizes = [for (final one in layers) math.max(0.0, double.parse('${one.value}'))];
    final whole = sizes.fold(0.0, (sum, one) => sum + one);
    if (whole <= 0) return const SizedBox.shrink();
    final type = context.type.labelMedium!.copyWith(fontSize: TypeStep.zero, height: 1.2);
    // Thick enough for its own words; the rest of the height is shared out by the amounts.
    final least = MediaQuery.textScalerOf(context).scale(TypeStep.zero) * 1.2 + 7;
    final spare = math.max(0.0, widget.high - least * layers.length);
    final own = InHue.of(context);
    final chosen = _chosen;

    return Drawing(
      says: widget.says,
      rows: [
        for (final one in layers)
          (
            one.isEstimate ? '${one.name} · ${strings('metric.estimate')}' : one.name,
            widget.measure.write(one.value),
          ),
      ],
      readout: Text(widget.says, style: context.type.labelLarge),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 3,
        children: [
          for (final (index, one) in layers.indexed.toList().reversed)
            Semantics(
              label: '${one.name}: ${widget.measure.write(one.value)}',
              excludeSemantics: true,
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: () {
                  Feel.choose();
                  setState(() => _chosen = chosen == index ? null : index);
                },
                child: Builder(
                  builder: (context) {
                    final isChosen = chosen == index;
                    // From the full hue at the foot to its deepest step at the top.
                    final hue = isChosen
                        ? context.hues.lime
                        : own.behind(context.shades.tile, 1 - 0.5 * index / layers.length);
                    final ink = isChosen
                        ? context.hues.lime.on
                        : hue.hue.computeLuminance() > 0.22
                        ? const Color(0xFF0B0B0D)
                        : const Color(0xFFFFFFFF);

                    return Container(
                      height: least + spare * sizes[index] / whole,
                      padding: const EdgeInsets.symmetric(horizontal: Space.three),
                      decoration: BoxDecoration(
                        color: hue.hue,
                        borderRadius: BorderRadius.vertical(
                          top: Radius.circular(index == layers.length - 1 ? 14 : 5),
                          bottom: Radius.circular(index == 0 ? 14 : 5),
                        ),
                      ),
                      child: Row(
                        spacing: Space.two,
                        children: [
                          Expanded(
                            child: FittedBox(
                              fit: BoxFit.scaleDown,
                              alignment: AlignmentDirectional.centerStart,
                              child: Text(one.name, style: type.copyWith(color: ink)),
                            ),
                          ),
                          Directionality(
                            textDirection: TextDirection.ltr,
                            child: Text(
                              isChosen
                                  ? widget.measure.write(one.value)
                                  : '${one.isEstimate ? '≈ ' : ''}${widget.measure.brief(one.value)}',
                              style: type.copyWith(color: ink, fontWeight: FontWeight.w700),
                            ),
                          ),
                        ],
                      ),
                    );
                  },
                ),
              ),
            ),
        ],
      ),
    );
  }
}
