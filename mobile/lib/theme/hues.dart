/// The hues in force where something is drawn, and the light the pieces stand in.
///
/// A colour is a matter, the same on every page (`tokens.dart` holds each and what it stands for). On a block of
/// colour there are no other hues: what is drawn there are steps of what is written on it.
library;

import 'dart:ui' show lerpDouble;

import 'package:material_ui/material_ui.dart';

import 'tokens.dart';

extension HueWork on HueStep {
  /// A mark from its lit end to its deep one.
  LinearGradient run([
    Alignment from = Alignment.topCenter,
    Alignment to = Alignment.bottomCenter,
  ]) => LinearGradient(
    begin: from,
    end: to,
    colors: [Color.lerp(lit, hue, 0.35)!, hue, Color.lerp(hue, deep, 0.72)!],
    stops: const [0, 0.45, 1],
  );

  HueStep mix(HueStep other, double t) {
    Color of(Color a, Color b) => Color.lerp(a, b, t)!;

    return HueStep(
      of(lit, other.lit),
      of(hue, other.hue),
      of(deep, other.deep),
      of(ink, other.ink),
      from: of(from, other.from),
      to: of(to, other.to),
      on: of(on, other.on),
    );
  }

  /// This hue drawn weaker over [ground], where another one is chosen.
  HueStep behind(Color ground, double strength) => HueStep(
    Color.lerp(ground, lit, strength)!,
    Color.lerp(ground, hue, strength)!,
    Color.lerp(ground, deep, strength)!,
    ink,
    from: from,
    to: to,
    on: on,
  );
}

@immutable
class Spectrum extends ThemeExtension<Spectrum> {
  const Spectrum({
    required this.hues,
    required this.hatch,
    required this.track,
    required this.tileA,
    required this.tileB,
    required this.rimA,
    required this.rimB,
    required this.shade,
    required this.breath,
    this.block,
  });

  final Hues hues;

  /// The lines of what did not happen.
  final Color hatch;

  /// The groove a mark runs in.
  final Color track;

  /// A piece from its lit side to the other, its edge at the top and at the foot, and what it casts.
  final Color tileA;
  final Color tileB;
  final Color rimA;
  final Color rimB;
  final Color shade;

  /// How much petrol there is in the depth of the ground.
  final double breath;

  /// The block of colour everything here stands on.
  final HueStep? block;

  /// Now, chosen, needs you, and what is left.
  HueStep get lime => hues.lime;

  /// Sold and earned.
  HueStep get violet => hues.violet;

  /// Money in hand.
  HueStep get azure => hues.azure;

  /// Late, money out, at risk.
  HueStep get coral => hues.coral;

  /// People.
  HueStep get orchid => hues.orchid;

  /// In order, what runs.
  HueStep get teal => hues.teal;
  HueStep get aqua => hues.aqua;

  /// Goods, and what is to be watched.
  HueStep get amber => hues.amber;

  /// The world outside, places.
  HueStep get sky => hues.sky;
  HueStep get petrol => hues.petrol;

  /// The measure, the rest.
  HueStep get mute => hues.graphite;

  /// The order in which parts of one whole take their hues, where they have none of their own.
  List<HueStep> get series => [violet, teal, azure, coral, orchid, amber, sky];

  /// Ages, from what is not due to what is long past.
  List<HueStep> get ages => [azure, sky, amber, coral.mix(amber, 0.4), coral];

  HueStep named(String name) => switch (name) {
    'lime' => lime,
    'violet' => violet,
    'azure' => azure,
    'coral' => coral,
    'orchid' => orchid,
    'teal' => teal,
    'aqua' => aqua,
    'amber' => amber,
    'sky' => sky,
    'petrol' => petrol,
    _ => mute,
  };

  static const dark = Spectrum(
    hues: Hues.night,
    hatch: Color(0xFF8D8F9A),
    track: Color(0xFF2C2D33),
    tileA: Color(0xFF242529),
    tileB: Color(0xFF16171A),
    rimA: Color(0x30FFFFFF),
    rimB: Color(0x0AFFFFFF),
    shade: Color(0x00000000),
    breath: 0.34,
  );

  static const light = Spectrum(
    hues: Hues.day,
    hatch: Color(0xFF7B7F8B),
    track: Color(0xFFE7EAF0),
    tileA: Color(0xFFFFFFFF),
    tileB: Color(0xFFFAFBFD),
    rimA: Color(0xFFFFFFFF),
    rimB: Color(0x17141828),
    shade: Color(0x14141828),
    breath: 0,
  );

  /// The piece that leads, the bar and the rail: black in both themes.
  static const inkA = Color(0xFF26272B);
  static const inkB = Color(0xFF0B0B0D);

  /// What there is on a block of [of]: steps of what is written on it, the full one for what is chosen.
  factory Spectrum.on(HueStep of) {
    HueStep step(double lit, double hue, double deep) {
      Color at(double much) => Color.lerp(of.to, of.on, much)!;

      return HueStep(at(lit), at(hue), at(deep), of.on, from: of.on, to: of.on, on: of.to);
    }

    return Spectrum(
      block: of,
      hues: Hues(
        lime: step(1, 1, 1),
        violet: step(0.72, 0.62, 0.52),
        azure: step(0.72, 0.62, 0.52),
        coral: step(0.96, 0.9, 0.84),
        orchid: step(0.62, 0.54, 0.46),
        teal: step(0.54, 0.46, 0.4),
        aqua: step(0.82, 0.74, 0.66),
        amber: step(0.62, 0.54, 0.46),
        sky: step(0.5, 0.42, 0.36),
        petrol: step(0.4, 0.34, 0.28),
        graphite: step(0.36, 0.3, 0.24),
      ),
      hatch: Color.lerp(of.to, of.on, 0.72)!,
      track: Color.lerp(of.to, of.on, 0.16)!,
      tileA: of.from,
      tileB: of.to,
      rimA: const Color(0x80FFFFFF),
      rimB: const Color(0x14FFFFFF),
      shade: const Color(0x00000000),
      breath: 0,
    );
  }

  static Spectrum of(BuildContext context) => Theme.of(context).extension<Spectrum>() ?? light;

  @override
  Spectrum copyWith() => this;

  @override
  Spectrum lerp(Spectrum? other, double t) {
    if (other == null || identical(other, this)) return this;
    Color color(Color Function(Spectrum of) pick) => Color.lerp(pick(this), pick(other), t)!;

    return Spectrum(
      hues: t < 0.5 ? hues : other.hues,
      block: t < 0.5 ? block : other.block,
      hatch: color((of) => of.hatch),
      track: color((of) => of.track),
      tileA: color((of) => of.tileA),
      tileB: color((of) => of.tileB),
      rimA: color((of) => of.rimA),
      rimB: color((of) => of.rimB),
      shade: color((of) => of.shade),
      breath: lerpDouble(breath, other.breath, t)!,
    );
  }
}

/// The colours of whatever stands on a block of [of]. Better and worse are told there by their sign and arrow.
Shades shadesOn(HueStep of) {
  Color at(double much) => Color.lerp(of.to, of.on, much)!;

  return Shades(
    page: of.to,
    tile: of.to,
    up: at(0.13),
    floating: of.to,
    line: at(0.22),
    edge: at(0.62),
    body: at(0.26),
    text: of.on,
    text2: at(0.9),
    text3: at(0.8),
    bone: of.on,
    onBone: of.to,
    signal: of.on,
    onSignal: of.to,
    signalInk: of.on,
    inflow: of.on,
    outflow: of.on,
    trunk: of.on,
    onTrunk: of.to,
    third: of.on,
    fourth: of.on,
    good: of.on,
    watch: of.on,
    critical: of.on,
    scrim: const Color(0xC4000000),
    accent: of.on,
    onAccent: of.to,
    accentInk: of.on,
    now: of.on,
  );
}

extension HuesOf on BuildContext {
  Spectrum get hues => Spectrum.of(this);
}
