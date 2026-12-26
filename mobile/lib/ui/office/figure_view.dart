/// Somebody at their full height, as they stand in the office in what they wear.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../models/papers.dart' show Json;
import 'hq_colors.dart';
import 'office_kit.dart';

class FigureView extends StatefulWidget {
  const FigureView(this.look, {super.key, required this.label, this.height = 300});

  final Json? look;
  final String label;
  final double height;

  @override
  State<FigureView> createState() => _FigureViewState();
}

class _FigureViewState extends State<FigureView> {
  OfficeKit? _kit;
  int _asked = 0;

  @override
  void initState() {
    super.initState();
    _bring().ignore();
  }

  @override
  void didUpdateWidget(FigureView old) {
    super.didUpdateWidget(old);
    _bring().ignore();
  }

  Future<void> _bring() async {
    final mine = ++_asked;
    final kit = await OfficeKit.shared();
    await kit.bring('whole', [kit.lookOf(widget.look)]);
    if (mounted && mine == _asked) setState(() => _kit = kit);
  }

  @override
  Widget build(BuildContext context) => Semantics(
    image: true,
    label: widget.label,
    child: RepaintBoundary(
      child: CustomPaint(
        size: Size(double.infinity, widget.height),
        painter: _FigurePainter(
          _kit,
          _kit?.lookOf(widget.look),
          HqColors.of(Theme.of(context).brightness),
        ),
      ),
    ),
  );
}

class _FigurePainter extends CustomPainter {
  const _FigurePainter(this.kit, this.wears, this.colors);
  final OfficeKit? kit;
  final Wearing? wears;
  final HqColors colors;

  @override
  void paint(Canvas canvas, Size size) {
    final frame = RRect.fromRectAndRadius(Offset.zero & size, const Radius.circular(18));
    canvas
      ..clipRRect(frame)
      ..drawRRect(
        frame,
        Paint()
          ..shader = LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [colors.planRest, colors.planRug],
          ).createShader(Offset.zero & size),
      )
      ..drawRect(
        Rect.fromLTRB(0, size.height * 0.86, size.width, size.height),
        Paint()..color = colors.planFloor,
      );
    final dressed = wears == null ? null : kit?.person('whole', wears!);
    final cut = dressed?.sheet.cuts.values.firstOrNull;
    if (dressed == null || cut == null) return;
    final scale = math.min(size.height * 0.86 / cut.from.height, size.width * 0.9 / cut.from.width);
    final foot = Offset(size.width / 2, size.height * 0.94);
    final seen = (foot - cut.foot * scale) & (cut.from.size * scale);
    canvas
      ..drawOval(
        Rect.fromCenter(center: foot, width: seen.width * 0.9, height: seen.width * 0.2),
        Paint()
          ..color = colors.planShade.withValues(alpha: 0.7)
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 7),
      )
      ..drawImageRect(
        dressed.sheet.image,
        cut.from,
        seen,
        Paint()..filterQuality = FilterQuality.medium,
      );
    for (final over in [dressed.cloth, dressed.accent]) {
      if (over case (final image, final tone)) {
        canvas.drawImageRect(
          image,
          cut.from,
          seen,
          Paint()
            ..filterQuality = FilterQuality.medium
            ..colorFilter = ColorFilter.mode(tone, BlendMode.modulate),
        );
      }
    }
  }

  @override
  bool shouldRepaint(_FigurePainter old) =>
      old.kit != kit || old.wears != wears || old.colors != colors;
}
