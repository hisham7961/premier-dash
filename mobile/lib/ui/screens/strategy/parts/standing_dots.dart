/// How the answers to one question stand, one dot for each, before they are read one by one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../kit/kit.dart';

class StandingDots extends StatelessWidget {
  const StandingDots(this.states, {super.key});

  /// `act`, `watch`, `good`, `plain` or `unknown`, as the server says of each.
  final List<String> states;

  static HueStep _hueOf(String state, Spectrum hues) => switch (state) {
    'act' => hues.coral,
    'watch' => hues.amber,
    'good' => hues.teal,
    _ => hues.mute,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final kinds = [
      for (final state in const ['act', 'watch', 'good', 'unknown'])
        if (states.where((one) => one == state).length case final count when count > 0)
          (strings('strategy.parts.tower.$state'), count, (Spectrum hues) => _hueOf(state, hues)),
    ];
    if (kinds.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        CountDots(kinds, says: kinds.map((one) => '${one.$1}: ${one.$2}').join(', ')),
        Wrap(
          spacing: Space.four,
          runSpacing: Space.one,
          children: [
            for (final (name, count, hue) in kinds)
              Row(
                mainAxisSize: MainAxisSize.min,
                spacing: 6,
                children: [
                  HueMark(hue),
                  Text('$count', style: context.type.labelLarge),
                  Text(name, style: context.type.bodySmall),
                ],
              ),
          ],
        ),
      ],
    );
  }
}
