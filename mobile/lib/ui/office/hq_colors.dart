/// The colours of the virtual office, by day and in the evening: those of the web (`--hq-*` in `office.css`), which
/// `office_state_test.dart` compares them with.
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
    required this.chosen,
    required this.onChosen,
    required this.lead,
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
    paper: Color(0xFFDFE9EE),
    card: Color(0xFFFFFFFF),
    plate: Color(0xFFFFFFFF),
    plateEdge: Color(0xFFCFDBE1),
    ink: Color(0xFF0C1316),
    muted: Color(0xFF4A585F),
    line: Color(0xFFDDE4E8),
    chosen: Color(0xFF0B0C0E),
    onChosen: Color(0xFFFFFFFF),
    lead: Color(0xFF0A6660),
    tint: Color(0xFFE9F0F2),
    brass: Color(0xFF8A6630),
    planFloor: Color(0xFFD8B68D),
    planRoom: Color(0xFFF4E8D7),
    planMeet: Color(0xFFF8EEDF),
    planRest: Color(0xFFF3EBE0),
    planHeld: Color(0xFFFFE2A4),
    planWall: Color(0xFF5D4736),
    planGlass: Color(0xFF6FA3AD),
    planWood: Color(0xFFA87A55),
    planLine: Color(0xFFBFA587),
    planRug: Color(0xFFE8DAC6),
    planSoft: Color(0xFFDCCAB4),
    planChair: Color(0xFF4B3F37),
    planPlant: Color(0xFF6F9A5C),
    planLeaf: Color(0xFF3F6236),
    planLamp: Color(0xFFFFC34D),
    planShade: Color(0xFF1F4A5A),
  );

  static const evening = HqColors._(
    paper: Color(0xFF061A22),
    card: Color(0xFF17181B),
    plate: Color(0xFF101A1F),
    plateEdge: Color(0xFF33474F),
    ink: Color(0xFFF6F7F8),
    muted: Color(0xFFAAB3B8),
    line: Color(0xFF2A2E33),
    chosen: Color(0xFFFFFFFF),
    onChosen: Color(0xFF0B0C0E),
    lead: Color(0xFF7FE0D4),
    tint: Color(0xFF23272B),
    brass: Color(0xFFD3A765),
    planFloor: Color(0xFF6A4C35),
    planRoom: Color(0xFF7A5D45),
    planMeet: Color(0xFF86684E),
    planRest: Color(0xFF705845),
    planHeld: Color(0xFFC08D42),
    planWall: Color(0xFF2C1F17),
    planGlass: Color(0xFF7FB4BE),
    planWood: Color(0xFF55392A),
    planLine: Color(0xFF9D8266),
    planRug: Color(0xFF8D7257),
    planSoft: Color(0xFFB39A80),
    planChair: Color(0xFF1C1511),
    planPlant: Color(0xFF4F7A49),
    planLeaf: Color(0xFF9CC487),
    planLamp: Color(0xFFFFCF78),
    planShade: Color(0xFF000406),
  );

  final Color paper;
  final Color card;
  final Color plate;
  final Color plateEdge;
  final Color ink;
  final Color muted;
  final Color line;
  final Color chosen;
  final Color onChosen;
  final Color lead;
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
  static const signPaper = Color(0xFFFFFFFF);
  static Color sign(OfficeSign sign) => switch (sign) {
    OfficeSign.busy => const Color(0xFF0F766E),
    OfficeSign.waits => const Color(0xFFB7791F),
    OfficeSign.review => const Color(0xFF4263C0),
    OfficeSign.stopped => const Color(0xFF6F7888),
    OfficeSign.failed => const Color(0xFFB93838),
    OfficeSign.done => const Color(0xFF2F7D46),
    OfficeSign.old => const Color(0xFF8A8275),
    OfficeSign.free => const Color(0xFF6F7683),
    OfficeSign.none => const Color(0xFF6F7683),
  };
}
