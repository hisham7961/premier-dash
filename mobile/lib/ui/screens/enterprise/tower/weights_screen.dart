/// The weights behind the scores of the tower: what counts how much, who changed it and why. Other weights are proposed
/// on the web, where the password is asked for again.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/tower_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../enterprise_page.dart';

class WeightsScreen extends StatelessWidget {
  const WeightsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.weights',
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      AsyncSection<List<Json>>(
        key: ValueKey('${subject.desk}'),
        rows: 6,
        load: TowerRepository(subject.desk).weights,
        builder: (context, scores) => _Weights(scores),
      ),
    ],
  );
}

class _Weights extends StatelessWidget {
  const _Weights(this.scores);

  final List<Json> scores;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('enterprise.tower.$key', args);
    String named(Json one) =>
        '${strings.locale.languageCode == 'ar' ? one['name_ar'] ?? one['name'] : one['name']}';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ProseText(scores.isEmpty ? t('noScores') : t('weightsSay')),
        for (final one in scores)
          RowsCard(
            title: named(one),
            note: [
              t('version', {'version': one['version']}),
              t('least', {'percent': isolated('${one['least_coverage']}%')}),
            ].join('. '),
            head: [
              for (final part in rowsOf(one['parts']))
                FactRow(named(part), value: '${part['weight']}'),
            ],
            foot: [
              if (one['proposal'] != null)
                ProseText(
                  t('waits', {'by': isolated('${mapOf(one['proposal'])['by'] ?? t('somebody')}')}),
                ),
              for (final its in rowsOf(one['history']))
                ProseText(
                  t('changed', {
                    'version': its['version'],
                    'by': isolated('${its['by'] ?? t('somebody')}'),
                    'when': dayIn(strings, its['since']),
                    'why': isolated('${its['because']}'),
                  }),
                ),
            ],
          ),
      ],
    );
  }
}
