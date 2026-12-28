/// How far an employee may go by itself, one to four, each with what it means. No level lets anything out of
/// the house.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../parts/asking.dart' show QuietLine;
import 'step_asks.dart';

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
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Semantics(
      inMutuallyExclusiveGroup: true,
      checked: isChosen,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(Corner.inner),
            border: Border.all(
              color: isChosen ? colors.brand : theme.dividerColor,
              width: isChosen ? 2 : 1,
            ),
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: 12,
            children: [
              UprightIcon(
                isChosen ? Signs.picked : Signs.circle,
                size: 22,
                color: isChosen ? colors.brand : colors.muted,
              ),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 2,
                  children: [
                    Text(ownWords(strings, one) ?? '', style: theme.textTheme.titleMedium),
                    ProseText(
                      ownWords(strings, one, 'says') ?? '',
                      style: theme.textTheme.bodySmall,
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
