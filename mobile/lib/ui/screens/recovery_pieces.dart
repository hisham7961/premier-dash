/// What the recoveries of accounts are drawn with: the hours of one, from its opening to its end, and how much its state
/// wants attention.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../kit/kit.dart';
import '../../ui/widgets/primitives.dart' show isolated;
import 'legal/act_sheet.dart' show formatsOf;

News recoveryNews(Object? state) => switch (mapOf(state)['code']) {
  'waiting' => News.watch,
  'finished' => News.good,
  'contested' => News.critical,
  _ => News.calm,
};

/// The hours of a recovery from left to right: what has gone by is whole, what is to come is hatched. A notch stands
/// where a link begins to work, a bead where now is. Under it the same moments in words, each with its mark.
class RecoveryHours extends StatelessWidget {
  const RecoveryHours(this.row, {super.key});

  final Json row;

  static DateTime? _time(Object? moment) => DateTime.tryParse('$moment');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final isOpen = row['is_open'] == true;
    final opened = _time(row['opened_at']);
    final until = _time(isOpen ? row['stands_until'] : row['ended_at']);
    final works = isOpen ? _time(row['usable_from']) : null;
    final now = DateTime.now();

    double? at(DateTime? moment) {
      if (moment == null || opened == null || until == null) return null;
      final whole = until.difference(opened).inSeconds;

      return whole <= 0 ? null : (moment.difference(opened).inSeconds / whole).clamp(0, 1);
    }

    String said(DateTime moment) => isolated(formats.momentInList(moment.toIso8601String()));
    final begins = at(works);
    final code = mapOf(row['state'])['code'];
    final hue = switch (code) {
      'contested' => context.hues.coral,
      'finished' => context.hues.teal,
      _ when isOpen => context.hues.orchid,
      _ => context.hues.mute,
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (opened != null && until != null && until.isAfter(opened)) ...[
          ExcludeSemantics(
            child: SizedBox(
              height: 44,
              child: CustomPaint(
                painter: _Hours(
                  works: begins,
                  now: isOpen ? at(now)! : null,
                  gone: hue,
                  ahead: context.shades.text3,
                  ground: context.shades.edge,
                  bead: context.hues.lime.hue,
                  ink: context.shades.text,
                ),
              ),
            ),
          ),
          const SizedBox(height: Space.two),
        ],
        for (final (name, moment) in [
          (strings('recovery.openedAt'), opened),
          (strings('recovery.hoursWorks'), works),
          (
            strings(switch (code) {
              _ when !isOpen => 'recovery.ended',
              'waiting' => 'recovery.one.agreeBy',
              _ => 'recovery.one.standsUntil',
            }),
            until,
          ),
        ])
          if (moment != null)
            MergeSemantics(
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.one),
                child: Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  spacing: Space.three,
                  children: [
                    Text(name, style: context.type.bodyMedium),
                    Text(said(moment), style: context.type.titleSmall),
                  ],
                ),
              ),
            ),
      ],
    );
  }
}

/// The same strip where nobody waits: all of it is still to come.
class NoHours extends StatelessWidget {
  const NoHours({super.key});

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox(
      height: 44,
      child: CustomPaint(
        size: Size.infinite,
        painter: _Hours(
          works: null,
          now: null,
          gone: context.hues.mute,
          ahead: context.shades.text3,
          ground: context.shades.edge,
          bead: context.hues.lime.hue,
          ink: context.shades.text,
          isNone: true,
        ),
      ),
    ),
  );
}

class _Hours extends CustomPainter {
  const _Hours({
    required this.works,
    required this.now,
    required this.gone,
    required this.ahead,
    required this.ground,
    required this.bead,
    required this.ink,
    this.isNone = false,
  });

  /// Nothing has begun, so nothing has gone by.
  final bool isNone;

  /// As parts of the whole. Null where it is over.
  final double? works;
  final double? now;
  final HueStep gone;
  final Color ahead;
  final Color ground;
  final Color bead;
  final Color ink;

  static const double _high = 22;

  @override
  void paint(Canvas canvas, Size size) {
    final box = Rect.fromLTWH(0, (size.height - _high) / 2, size.width, _high);
    final whole = RRect.fromRectAndRadius(box, const Radius.circular(_high / 2));
    final here = (now ?? (isNone ? 0 : 1)) * size.width;

    canvas
      ..save()
      ..clipRRect(whole)
      ..drawRect(box, Paint()..color = ground);
    final slanted = Paint()
      ..color = ahead
      ..strokeWidth = 1.2;
    for (var x = here; x < size.width + _high; x += 7) {
      canvas.drawLine(Offset(x, box.bottom), Offset(x + _high, box.top), slanted);
    }
    final past = Rect.fromLTRB(0, box.top, here, box.bottom);
    canvas
      ..drawRect(
        past,
        Paint()
          ..shader = LinearGradient(colors: [gone.from, gone.to])
              .createShader(past.isEmpty ? box : past),
      )
      ..restore();

    if (works case final part?) {
      final x = (part * size.width).clamp(1.5, size.width - 1.5);
      canvas.drawLine(
        Offset(x, 0),
        Offset(x, size.height),
        Paint()
          ..color = ink
          ..strokeWidth = 3
          ..strokeCap = StrokeCap.round,
      );
    }
    if (now != null) {
      final x = here.clamp(_high / 2, size.width - _high / 2);
      canvas
        ..drawCircle(Offset(x, size.height / 2), 16, Paint()..color = bead.withValues(alpha: .28))
        ..drawCircle(Offset(x, size.height / 2), 9, Paint()..color = bead);
    }
  }

  @override
  bool shouldRepaint(_Hours old) =>
      works != old.works || now != old.now || gone != old.gone || ground != old.ground;
}
