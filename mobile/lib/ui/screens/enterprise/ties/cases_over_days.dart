/// The cases of one currency beside each other, the oldest first: what is missing stands up, what came without being
/// expected hangs down, each as high as what it is about.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../l10n/strings.dart';
import '../../../kit/kit.dart';
import 'money_parts.dart';

double _sizeOf(Json one) => double.tryParse('${mapOf(one['difference'])['value']}') ?? 0;

class CasesOverDays extends StatefulWidget {
  const CasesOverDays(this.cases, {super.key});

  /// Of one currency alone.
  final List<Json> cases;

  @override
  State<CasesOverDays> createState() => _CasesOverDaysState();
}

class _CasesOverDaysState extends State<CasesOverDays> {
  int? _held;

  static const _high = 72.0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final cases = [...widget.cases]..sort((a, b) => idOf(b['days']).compareTo(idOf(a['days'])));
    final sizes = cases.map(_sizeOf).toList();
    final most = sizes.fold(0.0, (most, one) => math.max(most, one.abs()));
    final down = sizes.any((one) => one < 0);
    if (most == 0) return const SizedBox.shrink();
    String days(Json one) => strings.plural('enterprise.ties.days', idOf(one['days']));
    final held = _held == null || _held! >= cases.length ? null : cases[_held!];
    void hold(double at, double wide) =>
        setState(() => _held = (at / wide * cases.length).floor().clamp(0, cases.length - 1));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        // The oldest case stands at the left in both languages.
        LayoutBuilder(
          builder: (context, room) => GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTapDown: (touch) => hold(touch.localPosition.dx, room.maxWidth),
            onHorizontalDragUpdate: (touch) => hold(touch.localPosition.dx, room.maxWidth),
            child: ExcludeSemantics(
              child: Row(
                textDirection: TextDirection.ltr,
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 3,
                children: [
                  for (final (at, size) in sizes.indexed)
                    Expanded(
                      child: Opacity(
                        opacity: held == null || at == _held ? 1 : 0.4,
                        child: SizedBox(
                          height: down ? _high * 1.8 : _high,
                          child: Stack(
                            children: [
                              Positioned(
                                left: 0,
                                right: 0,
                                top: size < 0 ? _high + 2 : null,
                                bottom: size < 0 ? null : (down ? _high * 0.8 : 0),
                                height: math.max(
                                  4,
                                  size.abs() / most * (size < 0 ? _high * 0.8 - 2 : _high),
                                ),
                                child: DecoratedBox(
                                  decoration: BoxDecoration(
                                    color: size < 0
                                        ? context.hues.azure.hue
                                        : context.hues.coral.hue,
                                    borderRadius: BorderRadius.circular(Corner.small / 2),
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
        if (held != null)
          Text(
            together(strings, [
              caseName(context, mapOf(held['about'])),
              amountSaid(strings, held['difference']),
              days(held),
            ]),
            style: context.type.bodySmall,
          )
        else
          _under(context, [
            Text(days(cases.first), style: context.type.bodySmall),
            Text(days(cases.last), style: context.type.bodySmall),
          ], down),
      ],
    );
  }

  /// How old the first and the last of them are, and between the two what the hues say; under them where letters are large.
  Widget _under(BuildContext context, List<Widget> ends, bool down) {
    final strings = Strings.of(context);
    final key = Wrap(
      spacing: Space.three,
      children: [
        for (final (word, hue) in [
          ('expected', (Spectrum hues) => hues.coral),
          if (down) ('observed', (Spectrum hues) => hues.azure),
        ])
          Row(
            mainAxisSize: MainAxisSize.min,
            spacing: Space.one,
            children: [
              HueMark(hue),
              Text(moneySay(strings, word), style: context.type.bodySmall),
            ],
          ),
      ],
    );
    final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.2;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.one,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          textDirection: TextDirection.ltr,
          children: [ends.first, if (!isLarge) key, ends.last],
        ),
        if (isLarge) key,
      ],
    );
  }
}
