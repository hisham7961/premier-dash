/// The kinds of data a provider tells, each as far back as it goes, up to today.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart' show amidLine;
import '../../../kit/kit.dart';
import 'connect_parts.dart';

/// A kind of data: how many days it goes back (null where it goes to its beginning), and how what is new comes.
typedef ToldBack = ({String name, int? days, String comes});

class HowFarBack extends StatelessWidget {
  const HowFarBack(this.kinds, {super.key});

  final List<ToldBack> kinds;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => centerSay(strings, 'provider.$key');
    final longest = kinds
        .map((one) => one.days ?? 0)
        .fold(1, (most, one) => one > most ? one : most);
    final ways = {for (final one in kinds) one.comes};
    String said(int? days) =>
        days == null ? t('noEnd') : strings.plural('enterprise.center.provider.days', days);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Text(centerSay(strings, 'phone.howFarBack'), style: context.type.labelLarge),
        for (final way in ways) ...[
          Text(
            '${t('every')}: ${way.isEmpty ? way : amidLine(way)}',
            style: context.type.bodySmall,
          ),
          for (final one in kinds)
            if (one.comes == way)
              Semantics(
                container: true,
                label: '${one.name}. ${t('back')}: ${said(one.days)}',
                excludeSemantics: true,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one + 2,
                  children: [
                    NameAndFigure(
                      least: Space.eight,
                      way: Directionality.of(context),
                      children: [
                        Text(one.name, style: context.type.bodyMedium),
                        Text(
                          said(one.days),
                          textAlign: TextAlign.end,
                          style: context.type.titleSmall,
                        ),
                      ],
                    ),
                    // Days run from left to right in both languages, so every bar ends at today, on the right.
                    SizedBox(
                      height: Space.two,
                      child: Stack(
                        fit: StackFit.expand,
                        children: [
                          DecoratedBox(decoration: bead(context, Ground.raised(context))),
                          Align(
                            alignment: Alignment.centerRight,
                            child: FractionallySizedBox(
                              widthFactor: one.days == null
                                  ? 1
                                  : (one.days! / longest).clamp(0.02, 1).toDouble(),
                              heightFactor: 1,
                              child: DecoratedBox(decoration: bead(context, context.hues.teal.hue)),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
        ],
        Align(
          alignment: Alignment.centerRight,
          child: Text(centerSay(strings, 'phone.today'), style: context.type.bodySmall),
        ),
      ],
    );
  }
}
