/// What holds between two days, drawn: an engagement, a licence, a version of a law. A lane each on the same days with
/// one stem for today, so that what ends before something else does is seen and not worked out.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;

/// How it is drawn: whole where it stands, hatched where it has not begun or nobody agreed to it yet, an outline where it is over.
enum Holding { stands, ahead, over }

/// One of them. [says] is how far it is, in words; [note] a sentence somebody wrote about it.
class Hold {
  const Hold(
    this.name, {
    required this.from,
    required this.until,
    this.how = Holding.stands,
    this.says,
    this.about,
    this.note,
    this.hue,
    this.onOpen,
    this.isHere = false,
    this.group,
    this.beneath,
  });

  final String name;
  final DateTime? from;

  /// Null where no end was set.
  final DateTime? until;
  final Holding how;
  final String? says;
  final String? about;
  final String? note;
  final HueStep Function(Spectrum hues)? hue;
  final VoidCallback? onOpen;

  /// The one the page has open.
  final bool isHere;

  /// The head over the first of another kind.
  final String? group;

  /// What can be done with it, under its lane.
  final Widget? beneath;

  /// From the two days of a record. An end that was brought forward is its end.
  static DateTime? day(Object? on) => on == null ? null : DateTime.tryParse('$on'.substring(0, 10));
}

/// The lanes, one under the other. With [leads] the first of them says how far it is at the size of an answer.
class HoldsAlong extends StatelessWidget {
  const HoldsAlong(this.each, {super.key, required this.today, this.leads, this.isWhole = false});

  final List<Hold> each;
  final DateTime today;

  /// Every day of all of them is drawn, however long ago it began.
  final bool isWhole;

  /// What the figure of the first one is, beside it: "left of the engagement".
  final String? leads;

  @override
  Widget build(BuildContext context) {
    if (each.isEmpty) return const SizedBox.shrink();
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final days = [
      today,
      for (final one in each) ...[?one.from, ?one.until],
    ]..sort();
    final last = days.last;
    // A licence of ten years would leave the weeks ahead a hair wide: what lies behind takes no more room than what is
    // ahead, unless something ended before that, and a lane that began earlier runs in from the edge.
    final ahead = last.difference(today);
    final near = [
      if (ahead > Duration.zero) today.subtract(ahead) else days.first,
      for (final one in each)
        if (one.how == Holding.over) ?one.until,
    ]..sort();
    final first = isWhole || near.first.isBefore(days.first) ? days.first : near.first;
    final hasToday = first != last;
    final whole = math.max(1, last.difference(first).inDays);
    double at(DateTime day) => (day.difference(first).inDays / whole).clamp(0, 1);
    final small = context.type.bodySmall!.copyWith(color: context.shades.text2);
    final way = Directionality.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (index, one) in each.indexed) ...[
          if (one.group case final group?)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: Row(
                spacing: Space.two,
                children: [
                  if (one.hue case final hue?) HueMark(hue),
                  Expanded(child: Text(group, style: context.type.labelLarge)),
                ],
              ),
            ),
          _lane(context, one, isFirst: leads != null && index == 0, at: at),
          ?one.beneath,
        ],
        // Time runs from left to right, a day is written the way its language writes it.
        if (hasToday)
          Directionality(
            textDirection: TextDirection.ltr,
            child: Row(
              spacing: Space.two,
              children: [
                if (first != today)
                  Text(formats.date(_dayOf(first)), textDirection: way, style: small),
                Expanded(
                  child: Align(
                    alignment: Alignment(at(today) * 2 - 1, 0),
                    child: Text(
                      strings('legal.shared.today'),
                      textDirection: way,
                      style: context.type.labelMedium,
                    ),
                  ),
                ),
                if (last != today)
                  Text(formats.date(_dayOf(last)), textDirection: way, style: small),
              ],
            ),
          ),
      ],
    );
  }

  static String _dayOf(DateTime day) => day.toIso8601String().substring(0, 10);

  Widget _lane(
    BuildContext context,
    Hold one, {
    required bool isFirst,
    required double Function(DateTime day) at,
  }) {
    final small = context.type.bodySmall!.copyWith(color: context.shades.text2);
    final name = NameText(
      one.name,
      style: isFirst || one.isHere
          ? context.type.titleMedium
          : context.type.titleSmall?.copyWith(
              color: one.how == Holding.over ? context.shades.text2 : null,
            ),
    );

    final said = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        if (isFirst && one.says != null) ...[
          Wrap(
            spacing: Space.three,
            crossAxisAlignment: WrapCrossAlignment.end,
            children: [
              ProseText(one.says!, style: FigureSize.lead.words(context)),
              ProseText(leads!, style: context.type.bodyMedium),
            ],
          ),
          name,
        ] else if (one.says != null)
          NameAndFigure(
            least: 120,
            way: Directionality.of(context),
            children: [
              name,
              Text(
                one.says!,
                textAlign: TextAlign.end,
                style: context.type.labelLarge?.copyWith(color: context.shades.text2),
              ),
            ],
          )
        else
          name,
        if (one.about case final about? when about.isNotEmpty) ProseText(about, style: small),
        if (one.note case final note? when note.isNotEmpty) NameText(note, style: small),
        const SizedBox(height: Space.one),
        CustomPaint(
          painter: _Held(
            context,
            one.from == null ? 0 : at(one.from!),
            one.until == null ? 1 : at(one.until!),
            today: at(today),
            how: one.how,
            hue: one.hue?.call(context.hues) ?? InHue.of(context),
          ),
          size: Size(double.infinity, isFirst ? Space.six : Space.four),
        ),
      ],
    );

    return Padding(
      padding: const EdgeInsets.only(bottom: Space.three),
      child: one.onOpen == null
          ? MergeSemantics(child: said)
          : MergeSemantics(
              child: Semantics(
                button: true,
                child: InkWell(
                  onTap: one.onOpen,
                  borderRadius: BorderRadius.circular(Corner.small),
                  child: said,
                ),
              ),
            ),
    );
  }
}

/// A lane: the days it holds on, those behind today quieter, and the piece of today's stem that runs through it.
class _Held extends Painted {
  _Held(
    super.context,
    this.from,
    this.until, {
    required this.today,
    required this.how,
    required this.hue,
  });

  final double from;
  final double until;
  final double today;
  final Holding how;
  final HueStep hue;

  @override
  List<Object?> get drawn => [from, until, today, how, hue];

  @override
  void paint(Canvas canvas, Size size) {
    const corner = Radius.circular(Corner.mark);
    canvas.drawRRect(
      RRect.fromRectAndRadius(Offset.zero & size, corner),
      Paint()..color = hues.track,
    );
    final start = math.min(from * size.width, size.width - Space.two);
    final area = RRect.fromLTRBR(
      start,
      0,
      math.max(start + Space.two, until * size.width),
      size.height,
      corner,
    );
    final now = (today * size.width).clamp(1.0, size.width - 1);
    switch (how) {
      case Holding.stands:
        canvas
          ..drawRRect(area, Paint()..color = hue.hue.withValues(alpha: 0.34))
          ..save()
          ..clipRect(Rect.fromLTRB(now, 0, size.width, size.height))
          ..drawRRect(area, Paint()..color = hue.hue)
          ..restore();
      case Holding.ahead:
        notYet(canvas, area, color: hue.hue);
      case Holding.over:
        canvas.drawRRect(
          area.deflate(0.75),
          Paint()
            ..color = shades.text2
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1.5,
        );
    }
    canvas.drawLine(
      Offset(now, 0),
      Offset(now, size.height),
      Paint()
        ..color = shades.text
        ..strokeWidth = 2,
    );
  }
}
