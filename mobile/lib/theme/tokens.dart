// Written by design/build.mjs out of design/tokens.json. Change it there.
import 'package:flutter/widgets.dart';

/// Sizes of type.
abstract final class TypeStep {
  static const double zero = 12;
  static const double one = 13;
  static const double two = 15;
  static const double three = 17;
  static const double four = 20;
  static const double five = 28;
  static const double six = 44;
  static const double seven = 72;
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
  static const double tile = 26;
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

  static const dark = Shades(
    page: Color(0xFF0E0E0D),
    tile: Color(0xFF1C1C1A),
    up: Color(0xFF2A2A27),
    floating: Color(0xFF262623),
    line: Color(0xFF34332F),
    edge: Color(0xFF77756B),
    body: Color(0xFF45443F),
    text: Color(0xFFF3F1E8),
    text2: Color(0xFFBDBBB0),
    text3: Color(0xFF9A988D),
    bone: Color(0xFFEBE8DC),
    onBone: Color(0xFF171715),
    signal: Color(0xFFDCE17C),
    onSignal: Color(0xFF1B1C0D),
    signalInk: Color(0xFFDCE17C),
    inflow: Color(0xFF6CB0E0),
    outflow: Color(0xFFEC8A60),
    third: Color(0xFFA68FE8),
    fourth: Color(0xFFD1B14C),
    good: Color(0xFFA3C79A),
    watch: Color(0xFFE8B75C),
    critical: Color(0xFFFF8F7D),
    scrim: Color(0xB3000000),
  );

  static const light = Shades(
    page: Color(0xFFE4E0D6),
    tile: Color(0xFFF4F1EA),
    up: Color(0xFFE4DFD4),
    floating: Color(0xFFFBF9F4),
    line: Color(0xFFD3CCBD),
    edge: Color(0xFF7F7A68),
    body: Color(0xFFCBC5B7),
    text: Color(0xFF191916),
    text2: Color(0xFF4D4B43),
    text3: Color(0xFF605D53),
    bone: Color(0xFF1C1C1A),
    onBone: Color(0xFFF3F1E8),
    signal: Color(0xFFD6DD63),
    onSignal: Color(0xFF1B1C0D),
    signalInk: Color(0xFF5F6712),
    inflow: Color(0xFF146592),
    outflow: Color(0xFFA8421A),
    third: Color(0xFF6A4AA3),
    fourth: Color(0xFF7D5F00),
    good: Color(0xFF33692F),
    watch: Color(0xFF855400),
    critical: Color(0xFFB3261E),
    scrim: Color(0xA6191916),
  );
}
