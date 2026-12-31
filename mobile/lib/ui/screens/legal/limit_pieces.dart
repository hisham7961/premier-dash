/// A registration limit as the way gone towards it, large on the piece that leads and small in the row of every other.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/registration_limits.dart';
import '../../kit/kit.dart';

/// How far a business has come towards a limit: solid as far as its books say, hatched where it may be more or nobody
/// can tell, and coral past the limit. The limit is the stem across it.
class WayToLimit extends StatelessWidget {
  const WayToLimit(this.limit, {super.key, this.high = 12, this.sign});

  final RegistrationLimit limit;
  final double high;

  /// What the limit is, on its stem.
  final Widget? sign;

  /// Past four times the limit the drawing ends, and the share beside it goes on.
  static const _farthest = 400.0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final share = limit.share;
    final most = switch ((limit.upTo, limit.limit)) {
      (final upTo?, final amount) => switch ((_sized(upTo), _sized(amount))) {
        (final up, final of) when of > 0 => up / of * 100,
        _ => null,
      },
      _ => null,
    };
    final end = [100.0, share ?? 0, most ?? 0].reduce(math.max).clamp(100.0, _farthest);
    final gone = (share ?? 0).clamp(0.0, end);
    // What may be more reaches to where somebody can say it ends, or to the limit.
    final open = share == null || (limit.atLeast && most == null)
        ? math.max(100.0, gone)
        : math.max(gone, (most ?? 0).clamp(0.0, end));
    final hues = context.hues;
    final stem = high > 20 ? Space.two : Space.one;

    return Semantics(
      label: share == null ? strings('legal.threshold.state.unknown') : null,
      child: LayoutBuilder(
        builder: (context, room) {
          double at(double percent) => room.maxWidth * percent / end;
          final limitAt = math.min(at(100), room.maxWidth - 2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (sign case final words?)
                Padding(
                  // On its stem, and never narrower than its words need.
                  padding: EdgeInsetsDirectional.only(
                    end: math.min(room.maxWidth - limitAt, room.maxWidth * .4),
                  ),
                  child: Align(alignment: AlignmentDirectional.centerEnd, child: words),
                ),
              SizedBox(
                height: high + stem * 2,
                child: Stack(
                  children: [
                    Positioned.fill(
                      top: stem,
                      bottom: stem,
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(high > 20 ? Corner.inner : Corner.pill),
                        child: ColoredBox(
                          color: context.shades.text.withValues(alpha: .08),
                          child: Stack(
                            children: [
                              if (open > gone)
                                PositionedDirectional(
                                  key: const ValueKey('way.open'),
                                  start: at(gone),
                                  width: at(open - gone),
                                  top: 0,
                                  bottom: 0,
                                  child: Hatched(color: context.shades.text3),
                                ),
                              if (gone > 0)
                                PositionedDirectional(
                                  key: const ValueKey('way.gone'),
                                  start: 0,
                                  width: math.max(3, at(math.min(gone, 100))),
                                  top: 0,
                                  bottom: 0,
                                  child: ColoredBox(color: hues.violet.hue),
                                ),
                              if (gone > 100)
                                PositionedDirectional(
                                  key: const ValueKey('way.over'),
                                  start: at(100),
                                  width: at(gone - 100),
                                  top: 0,
                                  bottom: 0,
                                  child: ColoredBox(color: hues.coral.hue),
                                ),
                            ],
                          ),
                        ),
                      ),
                    ),
                    PositionedDirectional(
                      start: limitAt,
                      width: 2,
                      top: 0,
                      bottom: 0,
                      child: ColoredBox(color: context.shades.text),
                    ),
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

double _sized(dynamic metric) => double.tryParse('${metric.raw}') ?? 0;
