/// What the kinds of event set off, as lines of beads: a line for each effect, and every kind in the same place on all of
/// them. The finger reads which kind stands there.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import 'event_days.dart';
import 'hub_parts.dart';

/// The hue of what an event can set off.
HueStep Function(Spectrum hues) hueOfEffect(String code) => switch (code) {
  'finding' => (hues) => hues.teal,
  'brief' => (hues) => hues.sky,
  'work' => (hues) => hues.orchid,
  '' => (hues) => hues.mute,
  _ => (hues) => hues.azure,
};

/// An effect by its code, its name and where the kinds stand that have it. Without a code nothing follows.
typedef Effect = ({String code, String name, Set<int> has});

class KindsSetOff extends StatefulWidget {
  const KindsSetOff(this.kinds, {super.key, required this.effects, this.grip});

  /// In the order they stand in under the drawing.
  final List<Json> kinds;
  final List<Effect> effects;
  final Cuts? grip;

  @override
  State<KindsSetOff> createState() => _KindsSetOffState();
}

class _KindsSetOffState extends State<KindsSetOff> {
  int _at = 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final count = widget.kinds.length;
    final at = _at.clamp(0, count - 1);
    final kind = widget.kinds[at];
    // The first kind stands where the reader begins.
    int turned(int place) =>
        Directionality.of(context) == TextDirection.rtl ? count - 1 - place : place;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Finger(
          count: count,
          chosen: turned(at),
          onChoose: (to) => setState(() => _at = turned(to)),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              for (final one in widget.effects)
                MergeSemantics(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      Row(
                        spacing: Space.two,
                        children: [
                          Expanded(child: Text(one.name, style: context.type.bodySmall)),
                          Digits(Decimal.tryParse(one.has.length), style: context.type.titleMedium),
                        ],
                      ),
                      SizedBox(
                        height: Space.four,
                        child: CustomPaint(
                          painter: _Beads(
                            context,
                            {for (final place in one.has) turned(place)},
                            count: count,
                            at: turned(at),
                            hue: hueOfEffect(one.code),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
            ],
          ),
        ),
        AboveGrip(
          widget.grip,
          child: Semantics(
            liveRegion: true,
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.two,
              children: [
                Padding(
                  padding: const EdgeInsets.only(top: Space.one),
                  child: HueMark(hueOfSeverity(kind['usually'])),
                ),
                Flexible(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(told(strings, kind['type']), style: context.type.titleSmall),
                      Text(usuallyOf(strings, kind), style: context.type.bodySmall),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

/// How grave a kind is as a rule.
String usuallyOf(Strings strings, Json kind) => hubSay(strings, 'rules.usually', {
  'severity': strings.isArabic
      ? told(strings, kind['usually'])
      : amidLine(told(strings, kind['usually'])),
});

class _Beads extends Painted {
  _Beads(super.context, this.has, {required this.count, required this.at, required this.hue});

  final Set<int> has;
  final int count;
  final int at;
  final HueStep Function(Spectrum hues) hue;

  @override
  List<Object?> get drawn => [...has, count, at];

  @override
  void paint(Canvas canvas, Size size) {
    final slot = size.width / count;
    final middle = size.height / 2;
    final full = (slot * 0.42).clamp(2.0, size.height / 2);
    canvas.drawLine(
      Offset(0, middle),
      Offset(size.width, middle),
      Paint()
        ..color = shades.line
        ..strokeWidth = 1,
    );
    for (var place = 0; place < count; place += 1) {
      final here = Offset(slot * (place + 0.5), middle);
      final isOn = has.contains(place);
      canvas.drawCircle(
        here,
        isOn ? full : 1.6,
        Paint()..color = isOn ? hue(hues).hue : shades.text3,
      );
      if (place == at && isOn) {
        canvas.drawCircle(here, full * 0.4, Paint()..color = hue(hues).on);
      }
    }
  }
}
