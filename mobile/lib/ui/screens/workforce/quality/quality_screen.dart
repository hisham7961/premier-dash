/// The quality of an office: what waits for somebody to look, how results were judged lately, which checks fail
/// and what was found.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/quality_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/figures.dart';
import '../../../widgets/metrics.dart' show MetricKind;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../parts/asking.dart' show QuietLine;
import '../parts/further_pages.dart';
import '../parts/moments.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'quality_words.dart';
import 'review_parts.dart';

class QualityScreen extends StatelessWidget {
  const QualityScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.quality',
    auth: auth,
    filters: filters,
    regions: (context, office) => [
      AsyncSection<Json>(
        rows: 8,
        panel: true,
        load: QualityRepository(office.desk).quality,
        builder: (context, now) => _quality(context, office, now),
      ),
      FurtherPages(
        const ['workforce.quality.reviews', 'workforce.quality.rules'],
        office: office,
        auth: auth,
        filters: filters,
      ),
    ],
  );

  Widget _quality(BuildContext context, OfficeSubject office, Json now) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        qualitySay(strings, 'overview.$key', args);
    final (waiting, given) = (mapOf(now['waiting']), mapOf(now['given']));
    final all = waiting['all'] as int? ?? 0;
    final next = rowsOf(now['needs_a_look']);
    Future<void> Function()? reviews(String asked) => workforceLink(
      context,
      '/workforce/quality/reviews?office=${office.desk.office}&$asked',
      auth: auth,
      filters: filters,
    );
    StripFigure figure(String label, Object? count, String asked, {Color? tone}) => StripFigure(
      t(label),
      Metric.from({'state': 'ok', 'value': '${count ?? 0}'}),
      kind: MetricKind.count,
      tone: tone,
      onTap: reviews(asked),
    );
    final days = t('inDays', {'n': countOf(context, now['days'])});
    final checks = rowsOf(now['checks']);
    final issues = rowsOf(now['issues']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: t('waiting'),
          kind: MetricKind.count,
          metric: Metric.from({'state': 'ok', 'value': '$all'}),
          statement: all == 0 ? t('nothingWaits') : null,
          answer: [
            if (waiting['oldest_at'] case final at? when all > 0)
              QuietLine(t('oldest', {'when': momentOf(context, at)})),
          ],
        ),
        if (all > 0)
          FigureStrip(
            figures: [
              figure('mine', waiting['mine'], 'state=waiting&reviewer=me', tone: colors.warning),
              figure('due', waiting['due'], 'state=waiting&kind=due'),
              figure('sample', waiting['sample'], 'state=waiting&kind=sample'),
              figure(
                'thirdLook',
                waiting['third_look'],
                'state=waiting&kind=third_look',
                tone: colors.warning,
              ),
            ],
          ),
        if (next.isNotEmpty)
          RowsCard(
            title: t('next'),
            note: t('nextOrder'),
            most: 5,
            rows: [for (final one in next) ReviewRow(one, auth: auth, filters: filters)],
            foot: [
              if (all > next.length)
                if (reviews('state=waiting') case final open?)
                  LinkLine(
                    strings.plural('workforce.quality.overview.more', all - next.length),
                    open,
                  ),
            ],
          ),
        if (given['all'] == 0)
          SectionCard(title: t('given'), subtitle: days, child: ProseText(t('noneGiven')))
        else ...[
          FigureStrip(
            title: t('given'),
            subtitle: days,
            figures: [
              figure('accepted', given['accepted'], 'verdict=accepted'),
              figure('returned', given['returned'], 'verdict=returned'),
              figure('refused', given['refused'], 'verdict=refused', tone: colors.negative),
              figure('cannotSay', given['cannot_say'], 'verdict=cannot_say'),
            ],
          ),
          QuietLine(
            t('byWhom', {
              'people': countOf(context, given['by_people']),
              'ai': countOf(context, given['by_ai']),
            }),
          ),
        ],
        RowsCard(
          title: t('checks'),
          note: strings.plural('workforce.quality.overview.results', now['results'] as int? ?? 0, {
            'days': countOf(context, now['days']),
          }),
          empty: t('noChecks'),
          head: [
            if (checks.isNotEmpty && checks.every((one) => (one['failed'] as num? ?? 0) == 0))
              ProseText(t('noneFailed')),
          ],
          most: 6,
          rows: [
            for (final one in checks)
              RowTile(
                title: namedIn(strings, one),
                lines: [
                  howIn(strings, one),
                  together(strings, [
                    '${t('failed')}: ${isolated(countOf(context, one['failed']))}',
                    '${t('made')}: ${isolated(countOf(context, one['made']))}',
                  ]),
                ],
              ),
          ],
        ),
        RowsCard(
          title: t('issues'),
          note: days,
          empty: t('noIssues'),
          most: 6,
          rows: [
            for (final one in issues)
              RowTile(
                title: saidIn(strings, one) ?? '',
                figure: Text(countOf(context, one['count'])),
              ),
          ],
        ),
        QuietLine(t('noPromise')),
      ],
    );
  }
}
