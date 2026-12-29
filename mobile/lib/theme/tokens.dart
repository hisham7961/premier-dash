// Written by design/build.mjs out of design/tokens.json. Change it there.
import 'package:flutter/widgets.dart';

/// Sizes of type.
abstract final class TypeStep {
  static const double zero = 12;
  static const double one = 13;
  static const double two = 15;
  static const double three = 17;
  static const double four = 21;
  static const double five = 30;
  static const double six = 46;
  static const double seven = 68;
}

/// Sizes of a figure that leads.
abstract final class FigureStep {
  static const double small = 20;
  static const double middle = 24;
  static const double large = 30;
  static const double lead = 56;
  static const double great = 68;
}

/// How heavy a word or a figure is.
abstract final class Heft {
  static const double text = 400;
  static const double word = 500;
  static const double name = 600;
  static const double figure = 660;
  static const double lead = 700;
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
  static const double mark = 6;
  static const double small = 12;
  static const double inner = 20;
  static const double tile = 28;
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
    required this.now,
    required this.trunk,
    required this.onTrunk,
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

  /// The chosen thing of a row of words: a page, a tab, a language.
  final Color bone;

  /// Text on bone.
  final Color onBone;

  /// Now, chosen, needs you: one block of it in a window, beside the marks of what is chosen.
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

  /// The signal by the name of a control: what is switched on.
  final Color accent;

  /// Text on the accent.
  final Color onAccent;

  /// The accent as a word or a line on a tile.
  final Color accentInk;

  /// The mark that stands now, in a drawing on a plain piece.
  final Color now;

  /// The trunk of what was sold, where words stand on it.
  final Color trunk;

  /// A word or a figure on the trunk.
  final Color onTrunk;

  static const dark = Shades(
    page: Color(0xFF000000),
    tile: Color(0xFF1A1B1E),
    up: Color(0xFF28292E),
    floating: Color(0xFF232428),
    line: Color(0xFF303238),
    edge: Color(0xFF7D7F89),
    body: Color(0xFF383A42),
    text: Color(0xFFFFFFFF),
    text2: Color(0xFFC6C8CF),
    text3: Color(0xFF9C9EA8),
    bone: Color(0xFFFFFFFF),
    onBone: Color(0xFF0A0A0C),
    signal: Color(0xFFD2FB28),
    onSignal: Color(0xFF0D1000),
    signalInk: Color(0xFFD2FB28),
    inflow: Color(0xFF4FE08D),
    outflow: Color(0xFFFF8A70),
    third: Color(0xFFB99FFF),
    fourth: Color(0xFFFFBF47),
    good: Color(0xFF4FE08D),
    watch: Color(0xFFFFBF47),
    critical: Color(0xFFFF8080),
    scrim: Color(0xC4000000),
    accent: Color(0xFFD2FB28),
    onAccent: Color(0xFF0D1000),
    accentInk: Color(0xFFD2FB28),
    now: Color(0xFFD2FB28),
    trunk: Color(0xFF7D42F4),
    onTrunk: Color(0xFFFFFFFF),
  );

  static const light = Shades(
    page: Color(0xFFE8EAEE),
    tile: Color(0xFFFFFFFF),
    up: Color(0xFFEFF1F4),
    floating: Color(0xFFFFFFFF),
    line: Color(0xFFDFE2E8),
    edge: Color(0xFF7B7F8B),
    body: Color(0xFFD5D9E1),
    text: Color(0xFF0A0A0C),
    text2: Color(0xFF43454F),
    text3: Color(0xFF5F626E),
    bone: Color(0xFF0A0A0C),
    onBone: Color(0xFFFFFFFF),
    signal: Color(0xFFD2FB28),
    onSignal: Color(0xFF0D1000),
    signalInk: Color(0xFF4A5F00),
    inflow: Color(0xFF0A6D3B),
    outflow: Color(0xFFC4330F),
    third: Color(0xFF6A2BE0),
    fourth: Color(0xFF845500),
    good: Color(0xFF0A6D3B),
    watch: Color(0xFF845500),
    critical: Color(0xFFC21A2B),
    scrim: Color(0xA60A0A0C),
    accent: Color(0xFFD2FB28),
    onAccent: Color(0xFF0D1000),
    accentInk: Color(0xFF4A5F00),
    now: Color(0xFF0A0A0C),
    trunk: Color(0xFF7D42F4),
    onTrunk: Color(0xFFFFFFFF),
  );
}

/// A hue of the drawings: a mark runs from its lit step over the hue to its deep one, and its ink is the hue as a word or a line
/// on a piece. As a block of colour it runs [from] its lit end [to] its deep one, and all that stands on it is [on].
class HueStep {
  const HueStep(
    this.lit,
    this.hue,
    this.deep,
    this.ink, {
    required this.from,
    required this.to,
    required this.on,
  });

  final Color lit;
  final Color hue;
  final Color deep;
  final Color ink;
  final Color from;
  final Color to;
  final Color on;
}

/// The hues of one theme.
class Hues {
  const Hues({
    required this.lime,
    required this.violet,
    required this.azure,
    required this.coral,
    required this.orchid,
    required this.teal,
    required this.aqua,
    required this.amber,
    required this.sky,
    required this.petrol,
    required this.graphite,
  });

  /// Now, chosen, needs you; what is left at the end of a flow.
  final HueStep lime;

  /// Sold and earned, profit.
  final HueStep violet;

  /// Money in hand, collected.
  final HueStep azure;

  /// Owed to us and late, money out, at risk.
  final HueStep coral;

  /// People: customers, representatives.
  final HueStep orchid;

  /// In order, what runs, what passes between systems.
  final HueStep teal;

  /// The current itself, and what is at rest in it.
  final HueStep aqua;

  /// Goods, and what is to be watched.
  final HueStep amber;

  /// The world outside, places.
  final HueStep sky;

  /// The brand: water, and nothing that is counted.
  final HueStep petrol;

  /// The measure, the rest.
  final HueStep graphite;

  static const night = Hues(
    lime: HueStep(
      Color(0xFFEAFF8A),
      Color(0xFFD2FB28),
      Color(0xFFA8CF00),
      Color(0xFFD2FB28),
      from: Color(0xFFE2FF5E),
      to: Color(0xFFC2EC0D),
      on: Color(0xFF0D1000),
    ),
    violet: HueStep(
      Color(0xFFC3A8FF),
      Color(0xFF8F5BFF),
      Color(0xFF5A22CF),
      Color(0xFFBDA3FF),
      from: Color(0xFF783CF0),
      to: Color(0xFF5C22D4),
      on: Color(0xFFFFFFFF),
    ),
    azure: HueStep(
      Color(0xFF9DBFFF),
      Color(0xFF3F7BFF),
      Color(0xFF1746D1),
      Color(0xFF8FB4FF),
      from: Color(0xFF2459E8),
      to: Color(0xFF1141D0),
      on: Color(0xFFFFFFFF),
    ),
    coral: HueStep(
      Color(0xFFFFB3A1),
      Color(0xFFFF6647),
      Color(0xFFC93517),
      Color(0xFFFF8A70),
      from: Color(0xFFFF8468),
      to: Color(0xFFFF6242),
      on: Color(0xFF1C0500),
    ),
    orchid: HueStep(
      Color(0xFFEDB8FF),
      Color(0xFFD56BFA),
      Color(0xFF9A2FC4),
      Color(0xFFE39CFF),
      from: Color(0xFFDF86FF),
      to: Color(0xFFC65CF0),
      on: Color(0xFF17001F),
    ),
    teal: HueStep(
      Color(0xFF7FF0E0),
      Color(0xFF1FC9B5),
      Color(0xFF0A8A7B),
      Color(0xFF45DCCB),
      from: Color(0xFF45E3CF),
      to: Color(0xFF14BFAB),
      on: Color(0xFF00201B),
    ),
    aqua: HueStep(
      Color(0xFFC0FBF3),
      Color(0xFF5FE3D3),
      Color(0xFF1CBCAB),
      Color(0xFF8FF0E4),
      from: Color(0xFF8FF3E6),
      to: Color(0xFF4FD9C8),
      on: Color(0xFF00201B),
    ),
    amber: HueStep(
      Color(0xFFFFDC97),
      Color(0xFFFFB021),
      Color(0xFFB87400),
      Color(0xFFFFBF47),
      from: Color(0xFFFFC65A),
      to: Color(0xFFFFA60A),
      on: Color(0xFF1F1200),
    ),
    sky: HueStep(
      Color(0xFFBFE3FF),
      Color(0xFF6BBCF5),
      Color(0xFF2D7FC0),
      Color(0xFF8FD0FF),
      from: Color(0xFF92D2FF),
      to: Color(0xFF5FB2F0),
      on: Color(0xFF001A2B),
    ),
    petrol: HueStep(
      Color(0xFF4F9DB2),
      Color(0xFF1D6E86),
      Color(0xFF0A4557),
      Color(0xFF7FC4D6),
      from: Color(0xFF0E5870),
      to: Color(0xFF073645),
      on: Color(0xFFFFFFFF),
    ),
    graphite: HueStep(
      Color(0xFF7C7E8A),
      Color(0xFF55575F),
      Color(0xFF35373D),
      Color(0xFFC6C8CF),
      from: Color(0xFF34363D),
      to: Color(0xFF202226),
      on: Color(0xFFFFFFFF),
    ),
  );

  static const day = Hues(
    lime: HueStep(
      Color(0xFFEAFF8A),
      Color(0xFFCDF620),
      Color(0xFF9EC400),
      Color(0xFF4A5F00),
      from: Color(0xFFE2FF5E),
      to: Color(0xFFC2EC0D),
      on: Color(0xFF0D1000),
    ),
    violet: HueStep(
      Color(0xFFA985FF),
      Color(0xFF7A3CF5),
      Color(0xFF5A22CF),
      Color(0xFF6A2BE0),
      from: Color(0xFF783CF0),
      to: Color(0xFF5C22D4),
      on: Color(0xFFFFFFFF),
    ),
    azure: HueStep(
      Color(0xFF7DA4FF),
      Color(0xFF2B66FF),
      Color(0xFF1239B0),
      Color(0xFF1B4FDB),
      from: Color(0xFF2459E8),
      to: Color(0xFF1141D0),
      on: Color(0xFFFFFFFF),
    ),
    coral: HueStep(
      Color(0xFFFF9A85),
      Color(0xFFF2492A),
      Color(0xFFB92C10),
      Color(0xFFC4330F),
      from: Color(0xFFFF8468),
      to: Color(0xFFFF6242),
      on: Color(0xFF1C0500),
    ),
    orchid: HueStep(
      Color(0xFFDD8CF8),
      Color(0xFFBD45E6),
      Color(0xFF8F24B8),
      Color(0xFF8D23B6),
      from: Color(0xFFDF86FF),
      to: Color(0xFFC65CF0),
      on: Color(0xFF17001F),
    ),
    teal: HueStep(
      Color(0xFF5FD9CA),
      Color(0xFF0D9F8E),
      Color(0xFF06705F),
      Color(0xFF076F63),
      from: Color(0xFF45E3CF),
      to: Color(0xFF14BFAB),
      on: Color(0xFF00201B),
    ),
    aqua: HueStep(
      Color(0xFF9AEEE3),
      Color(0xFF2FBFAE),
      Color(0xFF0D8B7D),
      Color(0xFF0A7065),
      from: Color(0xFF8FF3E6),
      to: Color(0xFF4FD9C8),
      on: Color(0xFF00201B),
    ),
    amber: HueStep(
      Color(0xFFF5BB55),
      Color(0xFFD98500),
      Color(0xFF8F5600),
      Color(0xFF845500),
      from: Color(0xFFFFC65A),
      to: Color(0xFFFFA60A),
      on: Color(0xFF1F1200),
    ),
    sky: HueStep(
      Color(0xFF93CDF7),
      Color(0xFF2F8FD6),
      Color(0xFF1A639B),
      Color(0xFF1763A0),
      from: Color(0xFF92D2FF),
      to: Color(0xFF5FB2F0),
      on: Color(0xFF001A2B),
    ),
    petrol: HueStep(
      Color(0xFF3F8EA4),
      Color(0xFF15607A),
      Color(0xFF0A4557),
      Color(0xFF0D5B70),
      from: Color(0xFF0E5870),
      to: Color(0xFF073645),
      on: Color(0xFFFFFFFF),
    ),
    graphite: HueStep(
      Color(0xFFC5CAD5),
      Color(0xFF9AA0AE),
      Color(0xFF6D727F),
      Color(0xFF43454F),
      from: Color(0xFF34363D),
      to: Color(0xFF202226),
      on: Color(0xFFFFFFFF),
    ),
  );
}

/// The centers of the house. Each has two hues of its own and a pattern of light.
enum HouseCenter {
  /// Lines of water.
  overview('violet', 'lime', 'current'),

  /// Water that falls.
  finance('azure', 'violet', 'falls'),

  /// Columns that rise.
  sales('violet', 'orchid', 'columns'),

  /// A cloth.
  customers('orchid', 'azure', 'weave'),

  /// Crates on a floor.
  stock('amber', 'teal', 'crates'),

  /// Threads that cross.
  strategy('teal', 'violet', 'threads'),

  /// The rings of a seal; coral only on what is late.
  legal('graphite', 'sky', 'seal'),

  /// Lines from system to system.
  enterprise('teal', 'azure', 'circuit'),

  /// Points in rows.
  workforce('sky', 'lime', 'swarm'),

  /// One line that becomes several.
  plans('violet', 'amber', 'branches'),

  /// A fine grid.
  tools('graphite', 'teal', 'grid');

  const HouseCenter(this.first, this.second, this.pattern);

  /// The names of its hues, as [Hues] has them.
  final String first;
  final String second;
  final String pattern;
}
