/// How a company stands as a whole: a score out of what is known of it, with each part, its weight and what
/// is missing, and how it moved.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart' show TrendChart;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/said.dart';
import '../parts/score.dart';
import '../strategy_page.dart';
import 'plans_words.dart';

class HealthScreen extends StatelessWidget {
  const HealthScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  static String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'health.$key', args);

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.health',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final desk = PlansDesk(auth, filters, subject);

      return [
        PageNote(_t(context, 'subtitle')),
        AsyncSection<Json>(
          rows: 6,
          panel: true,
          load: desk.repository.health,
          builder: (context, told) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (told['is_shown'] == true) ...[
                ScoreCard(
                  score: mapOf(told['score']),
                  title: _t(context, 'score'),
                  partName: (key) => _name(context, told, key),
                  confidence: mapOrNull(told['confidence']),
                ),
                if (sentence(context, told['comparable']) case final said?) PageNote(said),
                _moved(context, mapOf(told['trend'])),
              ] else
                // It is withheld whole: a number without its parts would say less than it seems to.
                SectionCard(
                  title: _t(context, 'score'),
                  child: ProseText(
                    _t(context, 'notShown', {
                      'needs':
                          listed(context, [
                            for (final one in listOf(told['needs'])) sentence(context, one),
                          ]) ??
                          notKnown(context),
                    }),
                  ),
                ),
              RowsCard(
                title: _t(context, 'how'),
                note: _t(context, 'howNote'),
                rows: [
                  for (final MapEntry(:key, :value) in mapOf(told['how']).entries)
                    RowTile(title: _name(context, told, key), lines: [sentence(context, value)]),
                ],
                foot: [
                  if (listed(context, [
                        for (final one in listOf(told['business_model'])) sentence(context, one),
                      ])
                      case final names?)
                    PageNote(_t(context, 'model', {'names': names})),
                ],
              ),
            ],
          ),
        ),
      ];
    },
  );

  static String _name(BuildContext context, Json told, String key) =>
      sentence(context, mapOf(told['names'])[key]) ?? key;

  Widget _moved(BuildContext context, Json trend) {
    // A day without a score is no point of the line, and is not drawn as nought.
    final points = [
      for (final one in rowsOf(trend['points']))
        if (one['value'] != null) one,
    ];
    final change = trend['change'];
    final before = points.length > 1 ? dayOf(context, points[points.length - 2]['on']) : null;

    return SectionCard(
      title: _t(context, 'trend'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          if (change != null && before != null)
            ProseText(
              _t(context, const {-1: 'fell', 0: 'same', 1: 'rose'}[signOf(change)]!, {
                'by': isolated(
                  pointsText(Strings.of(context), '$change'.replaceFirst('-', '')) ?? '',
                ),
                'day': isolated(before),
              }),
            ),
          if (sentence(context, trend['why_not_compared']) case final why?) ProseText(why),
          if (points.length > 1)
            TrendChart(
              points: [
                for (final one in points) {'bucket': one['on'], 'value': one['value']},
              ],
              decimals: 0,
              unit: Strings.of(context)('metric.pointsUnit'),
              grain: 'day',
            ),
          if (isWithheld(trend['withheld'])) PageNote(withheldNote(context)),
        ],
      ),
    );
  }
}
