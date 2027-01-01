/// What the settings are drawn with: the locks around an account, the themes as small pages of themselves, and the
/// question before something is ended.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../kit/kit.dart';

/// Asks once more before something ends. It names what it is about under its title, for the row it was opened from
/// lies under the sheet. True only where the act itself was pressed.
Future<bool> isSure(
  BuildContext context, {
  required String title,
  required String act,
  String? about,
  String? follows,
  bool harms = true,
}) async =>
    await openSheet<bool>(
      context,
      title: title,
      about: about,
      fits: true,
      builder: (sheet) => Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (follows != null)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.three),
              child: Text(follows, style: sheet.type.bodyMedium),
            ),
          Act(
            act,
            kind: harms ? ActKind.usual : ActKind.main,
            isWide: true,
            harms: harms,
            onPressed: () => Navigator.of(sheet).pop(true),
          ),
          Act(
            Strings.of(sheet)('app.cancel'),
            kind: ActKind.plain,
            isWide: true,
            onPressed: () => Navigator.of(sheet).pop(false),
          ),
        ],
      ),
    ) ??
    false;

/// One lock: what it is called, whether it is on, and what is said of it where it is not.
typedef Lock = ({String name, bool isOn, String? off});

/// The locks around somebody's account, the outermost first: a whole ring for one that is on, a broken one for one
/// that is not, and in the middle whoever they are around.
class LockRings extends StatelessWidget {
  const LockRings(this.locks, {super.key, required this.name});

  final List<Lock> locks;
  final String name;

  static const double _size = 156;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final drawing = ExcludeSemantics(
      child: SizedBox.square(
        dimension: _size,
        child: CustomPaint(
          painter: _Rings(
            [for (final lock in locks) lock.isOn],
            on: context.hues.teal,
            off: context.shades.text3,
          ),
          child: Center(child: Initial(name, size: 46)),
        ),
      ),
    );
    final said = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      spacing: Space.three,
      children: [
        for (final lock in locks)
          MergeSemantics(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.two,
              children: [
                Padding(
                  padding: const EdgeInsets.only(top: 2),
                  child: Icon(
                    lock.isOn ? Signs.checkCircle : Signs.circle,
                    size: 18,
                    color: lock.isOn ? context.hues.teal.ink : context.shades.text3,
                  ),
                ),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(lock.name, style: context.type.titleSmall),
                      Text(
                        lock.isOn ? strings('settings.lock.on') : lock.off!,
                        style: context.type.bodySmall,
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
      ],
    );

    return LayoutBuilder(
      builder: (context, room) =>
          room.maxWidth < _size * 1.8 || MediaQuery.textScalerOf(context).scale(1) > 1.2
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                Center(child: drawing),
                said,
              ],
            )
          : Row(
              spacing: Space.four,
              children: [
                drawing,
                Expanded(child: said),
              ],
            ),
    );
  }
}

class _Rings extends CustomPainter {
  const _Rings(this.locks, {required this.on, required this.off});

  final List<bool> locks;
  final HueStep on;
  final Color off;

  @override
  void paint(Canvas canvas, Size size) {
    const wide = 11.0;
    const apart = 5.0;
    final centre = size.center(Offset.zero);

    for (final (at, isOn) in locks.indexed) {
      final radius = size.shortestSide / 2 - wide / 2 - at * (wide + apart);
      final ring = Rect.fromCircle(center: centre, radius: radius);
      final paint = Paint()
        ..style = PaintingStyle.stroke
        ..strokeCap = StrokeCap.round;

      if (isOn) {
        paint
          ..strokeWidth = wide
          ..shader = LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [on.from, on.to],
          ).createShader(ring);
        canvas.drawCircle(centre, radius, paint);
        continue;
      }

      // Broken, as everything is drawn that is not there.
      paint
        ..strokeWidth = 2
        ..color = off;
      final parts = (radius * 2 * math.pi / 11).round();
      for (var part = 0; part < parts; part++) {
        final step = 2 * math.pi / parts;
        canvas.drawArc(ring, part * step, step * 0.45, false, paint);
      }
    }
  }

  @override
  bool shouldRepaint(_Rings old) => '$locks' != '${old.locks}' || on != old.on || off != old.off;
}

/// The three themes, each as a small page of itself: one chooses by looking.
class ThemePages extends StatelessWidget {
  const ThemePages({super.key, required this.chosen, required this.onChoose});

  final ThemeMode chosen;
  final ValueChanged<ThemeMode> onChoose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.two,
      children: [
        for (final (mode, word) in [
          (ThemeMode.system, strings('settings.theme.system')),
          (ThemeMode.light, strings('settings.theme.light')),
          (ThemeMode.dark, strings('settings.theme.dark')),
        ])
          Expanded(
            child: Semantics(
              button: true,
              selected: mode == chosen,
              inMutuallyExclusiveGroup: true,
              child: InkWell(
                onTap: () => onChoose(mode),
                borderRadius: BorderRadius.circular(Corner.inner),
                child: Column(
                  spacing: Space.two,
                  children: [
                    DecoratedBox(
                      position: DecorationPosition.foreground,
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(Corner.inner),
                        border: Border.all(
                          color: mode == chosen ? context.shades.text : context.shades.line,
                          width: mode == chosen ? 3 : 1,
                        ),
                      ),
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(Corner.inner),
                        child: SizedBox(
                          height: 112,
                          width: double.infinity,
                          child: ExcludeSemantics(child: _page(mode)),
                        ),
                      ),
                    ),
                    Text(
                      word,
                      textAlign: TextAlign.center,
                      style: mode == chosen ? context.type.titleSmall : context.type.bodyMedium,
                    ),
                  ],
                ),
              ),
            ),
          ),
      ],
    );
  }

  static Widget _page(ThemeMode mode) => switch (mode) {
    ThemeMode.light => const _SmallPage(Shades.light, Spectrum.light),
    ThemeMode.dark => const _SmallPage(Shades.dark, Spectrum.dark),
    ThemeMode.system => const Stack(
      fit: StackFit.expand,
      children: [
        _SmallPage(Shades.light, Spectrum.light),
        ClipPath(clipper: _Slant(), child: _SmallPage(Shades.dark, Spectrum.dark)),
      ],
    ),
  };
}

class _Slant extends CustomClipper<Path> {
  const _Slant();

  @override
  Path getClip(Size size) => Path()
    ..moveTo(size.width, 0)
    ..lineTo(size.width, size.height)
    ..lineTo(0, size.height)
    ..close();

  @override
  bool shouldReclip(_Slant old) => false;
}

/// The home of the app at the size of a stamp: the piece that leads with its columns, one that waits, two of colour.
class _SmallPage extends StatelessWidget {
  const _SmallPage(this.shades, this.hues);

  final Shades shades;
  final Spectrum hues;

  @override
  Widget build(BuildContext context) => CustomPaint(painter: _Stamp(shades, hues));
}

class _Stamp extends CustomPainter {
  const _Stamp(this.shades, this.hues);

  final Shades shades;
  final Spectrum hues;

  @override
  void paint(Canvas canvas, Size size) {
    void piece(double left, double top, double right, double bottom, Color colour) =>
        canvas.drawRRect(
          RRect.fromLTRBR(
            size.width * left,
            size.height * top,
            size.width * right,
            size.height * bottom,
            const Radius.circular(Corner.mark),
          ),
          Paint()..color = colour,
        );

    canvas.drawRect(Offset.zero & size, Paint()..color = shades.page);
    piece(.1, .1, .9, .5, shades == Shades.light ? Spectrum.inkB : shades.up);
    for (final (at, high) in [.12, .2, .16, .26, .22].indexed) {
      piece(.18 + at * .135, .45 - high, .26 + at * .135, .45, hues.violet.hue);
    }
    piece(.1, .54, .9, .68, hues.lime.hue);
    piece(.1, .72, .48, .92, hues.azure.hue);
    piece(.52, .72, .9, .92, shades.tile);
  }

  @override
  bool shouldRepaint(_Stamp old) => shades != old.shades;
}

/// What a lamp says: on, on for a part of it, refused by name, or nothing.
enum Lamp { lit, half, refused, out }

/// One lamp for each of what is counted, over the whole line: the lit ones first.
class Lamps extends StatelessWidget {
  const Lamps(this.lamps, {super.key, this.hue, this.half});

  final List<Lamp> lamps;

  /// The matter of what is counted. People, unless it is said otherwise.
  final HueStep Function(Spectrum hues)? hue;

  /// What is half is the same matter in part, unless it says something else: what is late is to be watched.
  final HueStep Function(Spectrum hues)? half;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      size: const Size.fromHeight(14),
      painter: _LampLine(
        [...lamps]..sort((a, b) => a.index - b.index),
        on: (hue?.call(context.hues) ?? context.hues.orchid).hue,
        half: (half ?? hue)?.call(context.hues).hue ?? context.hues.orchid.hue,
        refused: context.hues.coral.hue,
        track: context.hues.track,
        isRight: Directionality.of(context) == TextDirection.rtl,
      ),
    ),
  );
}

class _LampLine extends CustomPainter {
  const _LampLine(
    this.lamps, {
    required this.on,
    required this.half,
    required this.refused,
    required this.track,
    required this.isRight,
  });

  final List<Lamp> lamps;
  final Color on;
  final Color half;
  final Color refused;
  final Color track;
  final bool isRight;

  @override
  void paint(Canvas canvas, Size size) {
    if (lamps.isEmpty) return;
    final step = math.min(size.width / lamps.length, 20.0);
    final wide = step * 0.7;

    void lamp(double middle, double high, Color colour) => canvas.drawRRect(
      RRect.fromRectAndRadius(
        Rect.fromLTWH(
          (isRight ? size.width - middle : middle) - wide / 2,
          size.height - high,
          wide,
          high,
        ),
        Radius.circular(wide / 2),
      ),
      Paint()..color = colour,
    );

    for (final (at, one) in lamps.indexed) {
      final middle = (at + 0.5) * step;
      if (one != Lamp.lit) lamp(middle, size.height, track);
      switch (one) {
        case Lamp.lit:
          lamp(middle, size.height, on);
        case Lamp.half:
          lamp(middle, size.height / 2, half);
        case Lamp.refused:
          lamp(middle, size.height, refused);
        case Lamp.out:
      }
    }
  }

  @override
  bool shouldRepaint(_LampLine old) =>
      '$lamps' != '${old.lamps}' ||
      on != old.on ||
      half != old.half ||
      track != old.track ||
      isRight != old.isRight;
}

/// The files as they run in and through what looks at them: what it answers for goes on, what it found has fallen out
/// under it. Where nothing looks, the ring is broken and they run on as they came.
class FileSieve extends StatelessWidget {
  const FileSieve({super.key, required this.state, required this.found});

  /// As the server calls it: `answering`, `connected`, `silent`, `off`.
  final String state;

  /// How many of those that are shown wait for a decision.
  final int found;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox(
      height: 104,
      child: CustomPaint(
        size: Size.infinite,
        painter: _Sieve(
          state: state,
          found: found,
          isRight: Directionality.of(context) == TextDirection.rtl,
          ring: switch (state) {
            'answering' || 'connected' => context.hues.teal.hue,
            'silent' => context.hues.coral.hue,
            _ => context.shades.text3,
          },
          passed: context.hues.teal.hue,
          caught: context.hues.coral.hue,
          bead: context.shades.text3,
        ),
      ),
    ),
  );
}

class _Sieve extends CustomPainter {
  const _Sieve({
    required this.state,
    required this.found,
    required this.isRight,
    required this.ring,
    required this.passed,
    required this.caught,
    required this.bead,
  });

  final String state;
  final int found;
  final bool isRight;
  final Color ring;
  final Color passed;
  final Color caught;
  final Color bead;

  static const double _wide = 30;

  @override
  void paint(Canvas canvas, Size size) {
    final centre = Offset(size.width / 2, 36);
    const step = 17.0;

    for (var at = 5.0; at < size.width; at += step) {
      final isIn = (at - size.width / 2).abs() < _wide + 6;
      final isPast = at > size.width / 2;
      if (isIn && state != 'off') continue;
      // What is silent lets nothing on that anybody could vouch for.
      if (isPast && state == 'silent') continue;
      canvas.drawCircle(
        Offset(isRight ? size.width - at : at, centre.dy),
        5,
        Paint()..color = isPast && state != 'off' ? passed : bead,
      );
    }

    final paint = Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..color = ring;
    if (state == 'off') {
      paint.strokeWidth = 2;
      const parts = 20;
      for (var part = 0; part < parts; part++) {
        canvas.drawArc(
          Rect.fromCircle(center: centre, radius: _wide),
          part * 2 * math.pi / parts,
          math.pi / parts,
          false,
          paint,
        );
      }
    } else {
      paint.strokeWidth = 9;
      canvas.drawCircle(centre, _wide, paint);
    }

    final most = math.min(found, 7);
    for (var at = 0; at < most; at++) {
      canvas.drawCircle(
        Offset(centre.dx + (at - (most - 1) / 2) * step, 90),
        7,
        Paint()..color = caught,
      );
    }
  }

  @override
  bool shouldRepaint(_Sieve old) =>
      state != old.state || found != old.found || ring != old.ring || isRight != old.isRight;
}
