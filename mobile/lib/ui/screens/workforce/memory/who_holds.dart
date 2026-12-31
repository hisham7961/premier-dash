/// What an office keeps, by who is told of it: three arches round the number in use, the whole company innermost, its
/// departments, and what one employee alone was told outermost. Under them the same three as presses that narrow the
/// list.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../parts/amounts.dart' show CountedDisc;
import '../parts/moments.dart' show dayInRow;
import 'memory_words.dart';

/// The hue of whoever is told.
HueStep hueOfLayer(BuildContext context, Object? layer) => switch (layer) {
  'company' => context.hues.sky,
  'work' => context.hues.teal,
  _ => context.hues.orchid,
};

/// How far each arch stands from the middle, of the half of the width.
const _far = {'company': 0.46, 'work': 0.7, 'employee': 0.94};
const _broad = 0.13;

class WhoHolds extends StatefulWidget {
  const WhoHolds({
    super.key,
    required this.counts,
    required this.items,
    required this.today,
    required this.layer,
    required this.onLayer,
    required this.open,
    this.grip,
  });

  /// `{holds: {company, work, employee}, waiting: {…}}` of the server.
  final Json counts;

  /// The things themselves, those in use and those that wait, as far as they were told.
  final List<Json> items;
  final String? today;

  /// Whom the list is narrowed to.
  final String? layer;
  final ValueChanged<String?> onLayer;
  final VoidCallback? Function(Object? id) open;
  final Cuts? grip;

  @override
  State<WhoHolds> createState() => _WhoHoldsState();
}

class _WhoHoldsState extends State<WhoHolds> {
  /// The one the finger is on, or was last; before that the one that was seen last.
  Json? _touched;

  Json? get _near =>
      _touched ??
      [
        for (final one in widget.items)
          if (one['state'] != 'proposed' && _dayOf(one) != null) one,
      ].fold<Json?>(
        null,
        (last, one) => last == null || _dayOf(one)!.isAfter(_dayOf(last)!) ? one : last,
      );

  int _of(String what, String layer) => (mapOf(widget.counts[what])[layer] as num? ?? 0).toInt();

  /// Each on its day, moved no further than keeps it apart from the one before.
  List<_Bead> _beads(DateTime? from, DateTime? until, double half) => [
    for (final layer in keptLayers)
      ...() {
        final its = [
          for (final one in widget.items)
            if (one['layer'] == layer && _dayOf(one) != null) one,
        ]..sort((a, b) => _dayOf(a)!.compareTo(_dayOf(b)!));
        final length = math.pi * half * _far[layer]!;
        final shown = its.skip(math.max(0, its.length - length ~/ 14)).toList();
        final gap = math.min(18.0, length / math.max(1, shown.length)) / length;
        final span = from == null || until == null ? 0 : until.difference(from).inDays;
        final at = [
          for (final one in shown) span > 0 ? _dayOf(one)!.difference(from!).inDays / span : 1.0,
        ];
        for (var i = 1; i < at.length; i++) {
          at[i] = math.max(at[i], at[i - 1] + gap);
        }
        for (var i = at.length - 1, most = 1.0; i >= 0; i--, most -= gap) {
          at[i] = math.min(at[i], most);
        }

        return [
          for (final (i, one) in shown.indexed)
            (one: one, layer: layer, at: math.pi * (1 - at[i]), far: _far[layer]!),
        ];
      }(),
  ];

  static DateTime? _dayOf(Json one) => DateTime.tryParse('${one['observed_on']}');

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: memorySay(Strings.of(context), 'list.title'),
    grip: widget.grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final days = [for (final one in widget.items) ?_dayOf(one)]..sort();
        final today = DateTime.tryParse(widget.today ?? '');
        final last = [
          ?today,
          ?days.lastOrNull,
        ].fold<DateTime?>(null, (most, day) => most == null || day.isAfter(most) ? day : most);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            _drawn(context, days.firstOrNull, last),
            if (days.isNotEmpty) _foot(context, strings, days.first, last!, last == today),
            for (final layer in keptLayers) _press(context, strings, layer),
            if (days.isNotEmpty)
              AboveGrip(
                widget.grip,
                child: Text(
                  memorySay(strings, 'layers.drawn'),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              ),
          ],
        );
      },
    ),
  );

  Widget _drawn(BuildContext context, DateTime? from, DateTime? until) {
    final strings = Strings.of(context);
    final all = keptLayers.fold(0, (sum, layer) => sum + _of('holds', layer));

    return LayoutBuilder(
      builder: (context, room) {
        final wide = math.min(room.maxWidth, 420.0);
        final half = wide / 2;
        final beads = _beads(from, until, half);
        final foot = half + 10;
        void at(Offset finger) {
          _Bead? next;
          var least = 32.0;
          for (final bead in beads) {
            final away = (_placeOf(bead, half) - finger).distance;
            if (away < least) (next, least) = (bead, away);
          }
          if (next != null && !identical(next.one, _near)) setState(() => _touched = next!.one);
        }

        return Center(
          child: Semantics(
            label: [
              '${isolated('$all')} ${memorySay(strings, 'layers.inUse')}',
              memorySay(strings, 'layers.drawn'),
            ].join('. '),
            excludeSemantics: true,
            child: GestureDetector(
              key: const ValueKey('arches'),
              behavior: HitTestBehavior.opaque,
              onTapDown: (touch) => at(touch.localPosition),
              onHorizontalDragUpdate: (touch) => at(touch.localPosition),
              child: SizedBox(
                width: wide,
                height: foot,
                child: Stack(
                  alignment: Alignment.bottomCenter,
                  children: [
                    Positioned.fill(
                      child: CustomPaint(
                        painter: _Arches(
                          beads,
                          near: _near,
                          chosen: widget.layer,
                          hues: {
                            for (final layer in keptLayers) layer: hueOfLayer(context, layer).hue,
                          },
                          ink: context.shades.text,
                        ),
                      ),
                    ),
                    MediaQuery.withClampedTextScaling(
                      maxScaleFactor: 1.2,
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Digits(Decimal.tryParse('$all'), style: FigureSize.lead.style(context)),
                          Text(memorySay(strings, 'layers.inUse'), style: context.type.bodySmall),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        );
      },
    );
  }

  /// The first day and today, and between them what the finger is on: its name leads to its page.
  Widget _foot(BuildContext context, Strings strings, DateTime first, DateTime last, bool isToday) {
    String iso(DateTime day) => day.toIso8601String().substring(0, 10);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final way = Directionality.of(context);
    Widget day(String words) => Text(words, style: quiet, textDirection: way);
    final near = _near;
    final open = near == null ? null : widget.open(near['id']);
    final comma = strings.isArabic ? '، ' : ', ';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // Time runs from left to right in both languages.
        Row(
          textDirection: TextDirection.ltr,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            day(dayInRow(context, iso(first))),
            day(isToday ? strings('workforce.cost.limits.today') : dayInRow(context, iso(last))),
          ],
        ),
        if (near != null)
          Column(
            children: [
              if (open != null)
                WordLink.on(calledItem(strings, near), onPressed: open)
              else
                Text(calledItem(strings, near), style: context.type.titleSmall),
              Text(
                [
                  placeOfItem(strings, near),
                  dayInRow(context, near['observed_on']),
                  if (near['state'] == 'proposed')
                    amidLine(memorySay(strings, 'list.stands.waiting')),
                ].join(comma),
                style: quiet,
                textAlign: TextAlign.center,
              ),
            ],
          ),
      ],
    );
  }

  Widget _press(BuildContext context, Strings strings, String layer) {
    final waiting = _of('waiting', layer);
    final isChosen = widget.layer == layer;
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Semantics(
      button: true,
      selected: isChosen,
      child: RowTouch(
        key: ValueKey('layer:$layer'),
        onTap: () => widget.onLayer(isChosen ? null : layer),
        padding: const EdgeInsets.symmetric(vertical: Space.two),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            Padding(
              padding: const EdgeInsets.only(top: 5),
              child: CountedDisc(hueOfLayer(context, layer).hue, size: 14),
            ),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    memorySay(strings, 'layers.names.$layer'),
                    style: context.type.titleMedium?.copyWith(
                      color: isChosen ? context.hues.lime.ink : null,
                    ),
                  ),
                  ProseText(memorySay(strings, 'layers.says.$layer'), style: quiet),
                  if (waiting > 0)
                    Row(
                      spacing: Space.two,
                      children: [
                        CountedDisc(context.shades.text, isWhole: false),
                        Flexible(
                          child: Text(
                            strings.plural('workforce.memory.layers.waiting', waiting),
                            style: context.type.labelMedium,
                          ),
                        ),
                      ],
                    ),
                ],
              ),
            ),
            Digits(
              Decimal.tryParse('${_of('holds', layer)}'),
              style: FigureSize.head.style(context),
            ),
            if (isChosen) const Icon(Signs.check, size: TypeStep.four),
          ],
        ),
      ),
    );
  }
}

typedef _Bead = ({Json one, String layer, double at, double far});

/// Where a bead lies, from the head of the drawing; the foot of the arches is where the half circle ends.
Offset _placeOf(_Bead bead, double half) =>
    Offset(half + half * bead.far * math.cos(bead.at), half - half * bead.far * math.sin(bead.at));

class _Arches extends CustomPainter {
  _Arches(
    this.beads, {
    required this.near,
    required this.chosen,
    required this.hues,
    required this.ink,
  });

  final List<_Bead> beads;
  final Json? near;
  final String? chosen;
  final Map<String, Color> hues;
  final Color ink;

  @override
  void paint(Canvas canvas, Size size) {
    final half = size.width / 2;
    final broad = half * _broad;
    bool isBack(String layer) => chosen != null && chosen != layer;

    for (final MapEntry(key: layer, value: far) in _far.entries) {
      canvas.drawArc(
        Rect.fromCircle(center: Offset(half, half), radius: half * far),
        math.pi,
        math.pi,
        false,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeCap = StrokeCap.round
          ..strokeWidth = broad
          ..color = hues[layer]!.withValues(alpha: isBack(layer) ? 0.1 : 0.26),
      );
    }
    for (final bead in beads) {
      final place = _placeOf(bead, half);
      final isNear = identical(bead.one, near);
      final waits = bead.one['state'] == 'proposed';
      final paint = Paint()
        ..color = (waits ? ink : hues[bead.layer]!).withValues(
          alpha: isBack(bead.layer) ? 0.35 : 1,
        );
      if (waits) {
        paint
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2;
      }
      canvas.drawCircle(place, waits ? 6 : 7, paint);
      if (isNear) {
        canvas.drawCircle(
          place,
          11,
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2
            ..color = ink,
        );
      }
    }
  }

  @override
  bool shouldRepaint(_Arches old) =>
      old.near != near || old.chosen != chosen || old.beads != beads || old.ink != ink;
}
