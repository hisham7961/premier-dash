// Written by design/build.mjs out of design/tokens.json. Change it there.
import 'package:flutter/widgets.dart';

/// Sizes of type.
abstract final class TypeStep {
  static const double zero = 12;
  static const double one = 13;
  static const double two = 14.5;
  static const double three = 17;
  static const double four = 20;
  static const double five = 28;
  static const double six = 42;
  static const double seven = 64;
}

/// Spaces.
abstract final class Space {
  static const double one = 4;
  static const double two = 8;
  static const double three = 12;
  static const double four = 16;
  static const double five = 24;
  static const double six = 32;
  static const double seven = 48;
  static const double eight = 64;
}

/// Corners.
abstract final class Corner {
  static const double mark = 4;
  static const double inner = 12;
  static const double tile = 22;
  static const double pill = 999;
}

/// How long a movement lasts.
abstract final class Time {
  static const Duration quick = Duration(milliseconds: 180);
  static const Duration base = Duration(milliseconds: 240);
  static const Duration slow = Duration(milliseconds: 320);
}

/// The colours of one theme.
class Shades {
  const Shades({
    required this.page,
    required this.tile,
    required this.up,
    required this.floating,
    required this.line,
    required this.edge,
    required this.body,
    required this.text,
    required this.text2,
    required this.text3,
    required this.bone,
    required this.onBone,
    required this.signal,
    required this.onSignal,
    required this.signalInk,
    required this.inflow,
    required this.outflow,
    required this.third,
    required this.fourth,
    required this.good,
    required this.watch,
    required this.critical,
    required this.scrim,
    required this.accent,
    required this.onAccent,
    required this.accentInk,
  });

  /// The ground under everything.
  final Color page;

  /// A tile, a sheet, the command bar.
  final Color tile;

  /// A control or a chosen row on a tile.
  final Color up;

  /// What floats above the page: dialog, menu, tooltip.
  final Color floating;

  /// A rule between rows.
  final Color line;

  /// The edge of a field, hatching, 3:1 on a tile.
  final Color edge;

  /// The resting fill of a column; its cap carries the contrast.
  final Color body;

  /// Figures and names.
  final Color text;

  /// Labels.
  final Color text2;

  /// Units, places after the point, what may be skipped.
  final Color text3;

  /// The chosen thing.
  final Color bone;

  /// Text on bone.
  final Color onBone;

  /// One thing in a screen: what needs you.
  final Color signal;

  /// Text on the signal.
  final Color onSignal;

  /// The signal as a line, a mark or a word on a tile; focus.
  final Color signalInk;

  /// Money in, better than before; first hue of a series.
  final Color inflow;

  /// Money out, worse than before; second hue of a series.
  final Color outflow;

  /// Third hue of a series, only where two are not enough.
  final Color third;

  /// Fourth hue of a series; a fifth does not exist, the rest is folded.
  final Color fourth;

  /// A state that is well, only where wellness is the news.
  final Color good;

  /// A state to be watched.
  final Color watch;

  /// A state that harms if it is left.
  final Color critical;

  /// Over the page while a dialog is open.
  final Color scrim;

  /// The one electric hue: what is chosen, what is left.
  final Color accent;

  /// Text on the accent.
  final Color onAccent;

  /// The accent as a word or a line on a tile; focus.
  final Color accentInk;

  static const dark = Shades(
    page: Color(0xFF03131A),
    tile: Color(0xFF09212A),
    up: Color(0xFF113240),
    floating: Color(0xFF0D2A35),
    line: Color(0xFF1A3D49),
    edge: Color(0xFF5F8B97),
    body: Color(0xFF1E4A58),
    text: Color(0xFFEFFAF9),
    text2: Color(0xFFB0CBD0),
    text3: Color(0xFF86A8B0),
    bone: Color(0xFFEEFBF9),
    onBone: Color(0xFF04161D),
    signal: Color(0xFFFF9068),
    onSignal: Color(0xFF260A02),
    signalInk: Color(0xFFFFA483),
    inflow: Color(0xFF3FDCCA),
    outflow: Color(0xFFFF8A68),
    third: Color(0xFF7CC4FF),
    fourth: Color(0xFFF8C75A),
    good: Color(0xFF5FDDA6),
    watch: Color(0xFFF8C75A),
    critical: Color(0xFFFF8573),
    scrim: Color(0xB301090D),
    accent: Color(0xFFD2F843),
    onAccent: Color(0xFF0D1C05),
    accentInk: Color(0xFFD2F843),
  );

  static const light = Shades(
    page: Color(0xFFE8F1F4),
    tile: Color(0xFFFFFFFF),
    up: Color(0xFFE8F1F4),
    floating: Color(0xFFFFFFFF),
    line: Color(0xFFD5E3E8),
    edge: Color(0xFF66838D),
    body: Color(0xFFBFD6DD),
    text: Color(0xFF04212B),
    text2: Color(0xFF33525D),
    text3: Color(0xFF52707B),
    bone: Color(0xFF06303C),
    onBone: Color(0xFFF1FBFA),
    signal: Color(0xFFFF8D66),
    onSignal: Color(0xFF260A02),
    signalInk: Color(0xFFB0360F),
    inflow: Color(0xFF08776F),
    outflow: Color(0xFFBF3C1A),
    third: Color(0xFF1C62C4),
    fourth: Color(0xFF845B00),
    good: Color(0xFF0F7047),
    watch: Color(0xFF845B00),
    critical: Color(0xFFB82A18),
    scrim: Color(0xA604212B),
    accent: Color(0xFFC6F135),
    onAccent: Color(0xFF0D1C05),
    accentInk: Color(0xFF436300),
  );
}
