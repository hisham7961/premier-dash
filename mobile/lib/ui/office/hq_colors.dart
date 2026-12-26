/// The colours of the virtual office, by day and in the evening: those of the web (`--hq-*` in `app.css`), which
/// `office_colours_test.dart` compares them with.
library;

import 'package:flutter/widgets.dart';

import '../../models/office/picture.dart';

class HqColors {
  const HqColors._({
    required this.paper,
    required this.card,
    required this.plate,
    required this.plateEdge,
    required this.ink,
    required this.muted,
    required this.line,
    required this.teal,
    required this.onTeal,
    required this.tealInk,
    required this.tint,
    required this.brass,
    required this.planFloor,
    required this.planRoom,
    required this.planMeet,
    required this.planRest,
    required this.planHeld,
    required this.planWall,
    required this.planGlass,
    required this.planWood,
    required this.planLine,
    required this.planRug,
    required this.planSoft,
    required this.planChair,
    required this.planPlant,
    required this.planLeaf,
    required this.planLamp,
    required this.planShade,
  });

  static HqColors of(Brightness brightness) => brightness == Brightness.dark ? evening : day;

  static const day = HqColors._(
    paper: Color(0xFFF3EDE8),
    card: Color(0xFFFFFDF9),
    plate: Color(0xFFFBF4E6),
    plateEdge: Color(0xFFE6D6BD),
    ink: Color(0xFF2A211B),
    muted: Color(0xFF695B50),
    line: Color(0xFFE0D5C9),
    teal: Color(0xFF0F5257),
    onTeal: Color(0xFFFDF8EF),
    tealInk: Color(0xFF0F5257),
    tint: Color(0xFFE2ECE8),
    brass: Color(0xFF8F6D35),
    planFloor: Color(0xFFDCC3A5),
    planRoom: Color(0xFFEFE2D0),
    planMeet: Color(0xFFF4E8D6),
    planRest: Color(0xFFF1E9DE),
    planHeld: Color(0xFFFBE3B4),
    planWall: Color(0xFF6F5A49),
    planGlass: Color(0xFF8FA9AD),
    planWood: Color(0xFF9B7355),
    planLine: Color(0xFFB9A28B),
    planRug: Color(0xFFE6D9C8),
    planSoft: Color(0xFFD9C7B2),
    planChair: Color(0xFF55483E),
    planPlant: Color(0xFF7D9A6B),
    planLeaf: Color(0xFF4F6D43),
    planLamp: Color(0xFFF6C566),
    planShade: Color(0xFFDCCFC2),
  );

  static const evening = HqColors._(
    paper: Color(0xFF111D29),
    card: Color(0xFF182736),
    plate: Color(0xFF15222F),
    plateEdge: Color(0xFF6F5D40),
    ink: Color(0xFFF5EEE3),
    muted: Color(0xFFB9B1A5),
    line: Color(0xFF2D3D4E),
    teal: Color(0xFF1B6668),
    onTeal: Color(0xFFF5FBF9),
    tealInk: Color(0xFF86D3CC),
    tint: Color(0xFF1D3844),
    brass: Color(0xFFC9A263),
    planFloor: Color(0xFF4A3A2E),
    planRoom: Color(0xFF5B4837),
    planMeet: Color(0xFF65513E),
    planRest: Color(0xFF54463B),
    planHeld: Color(0xFF8F6A37),
    planWall: Color(0xFFB7A48F),
    planGlass: Color(0xFF7F9AA3),
    planWood: Color(0xFF2F221A),
    planLine: Color(0xFF8A735E),
    planRug: Color(0xFF6D5A48),
    planSoft: Color(0xFF8B7763),
    planChair: Color(0xFF1F1814),
    planPlant: Color(0xFF55754D),
    planLeaf: Color(0xFF8FB07C),
    planLamp: Color(0xFFFFD286),
    planShade: Color(0xFF0B141D),
  );

  final Color paper;
  final Color card;
  final Color plate;
  final Color plateEdge;
  final Color ink;
  final Color muted;
  final Color line;
  final Color teal;
  final Color onTeal;
  final Color tealInk;
  final Color tint;
  final Color brass;
  final Color planFloor;
  final Color planRoom;
  final Color planMeet;
  final Color planRest;
  final Color planHeld;
  final Color planWall;
  final Color planGlass;
  final Color planWood;
  final Color planLine;
  final Color planRug;
  final Color planSoft;
  final Color planChair;
  final Color planPlant;
  final Color planLeaf;
  final Color planLamp;
  final Color planShade;

  /// The paper a sign is drawn on. The signs are the same in both lights.
  static const signPaper = Color(0xFFFFFAF2);
  static Color sign(OfficeSign sign) => switch (sign) {
    OfficeSign.busy => const Color(0xFF0F766E),
    OfficeSign.waits => const Color(0xFFB7791F),
    OfficeSign.review => const Color(0xFF4263C0),
    OfficeSign.stopped => const Color(0xFF6F7888),
    OfficeSign.failed => const Color(0xFFB93838),
    OfficeSign.done => const Color(0xFF2F7D46),
    OfficeSign.old => const Color(0xFF8A8275),
    OfficeSign.free => const Color(0xFF858C97),
    OfficeSign.none => const Color(0xFF858C97),
  };
}
