/// How far an employee may go by itself, one to four, each with what it means. No level lets anything out of
/// the house.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice, FormStep;
import '../../../widgets/primitives.dart';
import '../parts/asking.dart' show QuietLine;
import 'step_asks.dart';
import 'studio_drawings.dart' show LevelSteps;

class LevelField extends StatelessWidget {
  const LevelField({
    super.key,
    required this.levels,
    required this.level,
    required this.losesSchedule,
    required this.onChanged,
  });

  /// `levels` of `GET studio/choices`.
  final List<Json> levels;
  final int level;

  /// It works on a schedule now, which the first level takes away.
  final bool losesSchedule;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        for (final one in levels)
          _Level(one, isChosen: one['key'] == level, onTap: () => onChanged(idOf(one['key']))),
        if (level < onAScheduleFrom && losesSchedule)
          QuietLine(studioSay(strings, 'level.losesSchedule')),
        if (level >= beginsFrom) QuietLine(studioSay(strings, 'level.governed')),
      ],
    );
  }
}

class _Level extends StatelessWidget {
  const _Level(this.one, {required this.isChosen, required this.onTap});

  final Json one;
  final bool isChosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final sky = context.hues.sky;
    final ink = isChosen ? sky.on : null;

    return Semantics(
      inMutuallyExclusiveGroup: true,
      checked: isChosen,
      child: Material(
        color: isChosen ? sky.hue : context.hues.track,
        borderRadius: BorderRadius.circular(Corner.inner),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(Corner.inner),
          child: Padding(
            padding: const EdgeInsets.all(Space.four),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.four,
              children: [
                InHue((hues) => hues.sky, child: LevelSteps(idOf(one['key']), high: 28, ink: ink)),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 2,
                    children: [
                      Text(
                        ownWords(strings, one) ?? '',
                        style: context.type.titleMedium?.copyWith(color: ink),
                      ),
                      ProseText(
                        ownWords(strings, one, 'says') ?? '',
                        style: context.type.bodyMedium?.copyWith(
                          color: ink ?? context.shades.text2,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
