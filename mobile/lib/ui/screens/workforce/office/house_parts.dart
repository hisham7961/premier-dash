/// The house of an office as the pages about its arrangement show it: its plan, and a version of it in words.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/office/arranged.dart';
import '../../../../models/office/plan.dart';
import '../../../../models/papers.dart' show Json, inLanguage;
import '../../../office/hq_colors.dart';
import '../../../office/office_kit.dart';
import '../../../office/plan_drawing.dart';
import '../../../widgets/primitives.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../parts/moments.dart';
import 'office_pieces.dart' show QuietWords;
import 'office_words.dart';

String arrangeSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.arrange.$key', args);

/// "Version 7, 3 January 2027 12:10, by Layla: Arranged by hand." Nobody named means that the office did it itself.
String versionSays(BuildContext context, Json one) {
  final strings = Strings.of(context);
  final by = mapOrNull(one['made_by']);

  return arrangeSay(strings, by == null ? 'version.byItself' : 'version.by', {
    'n': countOf(context, one['number']),
    'when': momentOf(context, one['at']),
    if (by != null) 'who': isolated(inLanguage(strings, by['name'], by['name_ar']) ?? ''),
    'why': inLanguage(strings, one['text'], one['text_ar']) ?? '',
  });
}

/// Who made a version, or null where the office did it itself.
String? makerOf(BuildContext context, Json one) => switch (mapOrNull(one['made_by'])) {
  final by? => isolated(inLanguage(Strings.of(context), by['name'], by['name_ar']) ?? ''),
  null => null,
};

/// Why there is a version: "An employee began to work".
String reasonOf(BuildContext context, Json one) =>
    inLanguage(Strings.of(context), one['text'], one['text_ar']) ?? '';

String sizeOfVersion(BuildContext context, Json one) {
  final strings = Strings.of(context);
  String many(String key, String of) {
    final n = numberOf(one, of);

    return strings.plural('workforce.arrange.$key', n, {'n': countOf(context, n)});
  }

  return arrangeSay(strings, 'version.size', {
    'floors': many('version.floors', 'floors'),
    'rooms': many('version.rooms', 'rooms'),
    'desks': many('desks', 'desks'),
  });
}

Map<String, String> namesOf(BuildContext context, Json layout) =>
    namesIn(layout, (place) => labelOf(Strings.of(context), place), (n) => countOf(context, n));

/// The floors of a house as plans, the lowest first, each under its name.
class HouseSheets extends StatelessWidget {
  const HouseSheets(this.layout, {super.key, required this.label});

  final Json layout;

  /// What the plans show, for whoever hears them. What is in them stands beside them in words.
  final String label;

  @override
  Widget build(BuildContext context) => FutureBuilder<Furniture>(
    future: OfficeKit.kinds(),
    builder: (context, kinds) {
      final furniture = kinds.data;
      if (furniture == null) return const SizedBox(height: 120);
      final colors = HqColors.of(Theme.of(context).brightness);
      const rim = PlanPainter.rim;

      return Semantics(
        label: label,
        image: true,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            for (final floor in HousePlan(layout, furniture).floors)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 4,
                children: [
                  QuietWords(labelOf(Strings.of(context), floor.row)),
                  ConstrainedBox(
                    constraints: const BoxConstraints(maxHeight: 420),
                    child: Align(
                      heightFactor: 1,
                      child: AspectRatio(
                        aspectRatio: (floor.width + 2 * rim) / (floor.depth + 2 * rim),
                        child: CustomPaint(painter: PlanPainter(floor, colors)),
                      ),
                    ),
                  ),
                ],
              ),
          ],
        ),
      );
    },
  );
}
