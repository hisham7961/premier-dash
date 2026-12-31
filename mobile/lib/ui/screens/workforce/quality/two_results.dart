/// Two accepted results that give the same figure otherwise: where they differ, side by side, and the other one in whole.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../parts/moments.dart';
import '../parts/who.dart';
import 'quality_words.dart';
import 'result_whole.dart';

class TwoResults extends StatelessWidget {
  const TwoResults(this.review, {super.key});

  final Json review;

  @override
  Widget build(BuildContext context) => Tile(
    title: qualitySay(Strings.of(context), 'two.title'),
    about: qualitySay(Strings.of(context), 'two.how'),
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key) => qualitySay(strings, 'two.$key');
        final differences = rowsOf(review['differences']);
        final beside = mapOrNull(review['beside']);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (review['beside_is_hidden'] == true)
              Text(t('hidden'), style: context.type.bodyMedium),
            for (final one in differences) _Difference(one),
            if (differences.isEmpty && beside != null)
              Text(t('noDifference'), style: context.type.titleMedium),
            if (beside != null) ...[
              WhoLine(
                beside['made_by'],
                beneath: Text(
                  isolated(
                    '${mapOf(beside['order'])['title'] ?? qualitySay(strings, 'review.noTitle')}',
                  ),
                  style: context.type.bodySmall,
                ),
              ),
              FoldRow(name: t('whole'), within: (_) => ResultInWhole(mapOf(beside['content']))),
            ],
          ],
        );
      },
    ),
  );
}

/// One figure as each of the two has it.
class _Difference extends StatelessWidget {
  const _Difference(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => qualitySay(strings, 'two.$key');

    return MergeSemantics(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          Text(
            together(strings, [
              saidIn(strings, one['label']) ?? t('figure'),
              if (one['as_of'] != null) dayOf(context, one['as_of']),
            ]),
            style: context.type.titleSmall,
          ),
          Wrap(
            spacing: Space.six,
            runSpacing: Space.two,
            children: [
              for (final (side, hue) in <(String, HueStep Function(Spectrum))>[
                ('this', (hues) => hues.violet),
                ('other', (hues) => hues.amber),
              ])
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: Space.two,
                      children: [
                        HueMark(hue),
                        Text(t(side), style: context.type.bodySmall),
                      ],
                    ),
                    Text(
                      resultValue(context, {
                        'value': one[side],
                        'currency': one['currency'],
                        'unit': one['unit'],
                      }),
                      style: context.type.titleLarge,
                    ),
                  ],
                ),
            ],
          ),
        ],
      ),
    );
  }
}
