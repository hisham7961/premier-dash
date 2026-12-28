/// How the group stands with the law today: what is wrong, what wants somebody, the share of duties
/// shown to be met, and beneath them what each company owes and what the rules reach.
///
/// Every figure is read from the server as at now and none is worked out here. One nobody can give
/// arrives with its reason and is named at the foot under it: left out, it would be read as nought.
/// Where no approved rules reach, the share is a word, because a share of nothing would read as a
/// clean one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tower.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'amount_parts_screen.dart';
import 'duty_pieces.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'tower_parts.dart';
import 'tower_pieces.dart';

class ControlTowerScreen extends StatelessWidget {
  const ControlTowerScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.overview,
    title: Strings.of(context)('legal.title'),
    auth: auth,
    filters: filters,
    follows: const {ViewPart.place},
    regions: (context, subject) => [
      AsyncSection<Json>(
        rows: 5,
        panel: true,
        load: () =>
            LegalRepository(auth.api)
                .controlTower(companies: filters.companyIds.toList(), view: subject.view),
        builder: (context, answer) => _Tower(
          data: mapOf(answer['data']),
          meta: mapOf(answer['meta']),
          viewed: subject.viewed,
          link: (address) => legalLink(context, address as String?, auth: auth, filters: filters),
          onParts: (company, amount) => openPage<void>(
            context,
            AmountPartsScreen(
              auth: auth,
              filters: filters,
              company: company,
              amount: amount,
              view: subject.view,
            ),
          ),
          onPlace: (id) => filters.legal.place == id ? null : () => filters.legal.choosePlace(id),
        ),
      ),
    ],
  );
}

/// The group's duties, in the order that asks for attention after the first two.
const _duties = <(String key, String label, Urgency? tone)>[
  ('obligations_on_record', 'onRecord', null),
  ('obligations_compliant', 'compliant', null),
  ('obligations_in_breach', 'inBreach', Urgency.danger),
  ('obligations_overdue', 'overdue', Urgency.danger),
  ('obligations_due_soon', 'dueSoon', null),
  ('obligations_at_risk', 'atRisk', Urgency.warning),
  ('obligations_compliance_unknown', 'complianceUnknown', null),
];

class _Tower extends StatelessWidget {
  const _Tower({
    required this.data,
    required this.meta,
    required this.viewed,
    required this.link,
    required this.onParts,
    required this.onPlace,
  });

  final Json data;
  final Json meta;

  /// One place is being read, so a page with nothing on it is not an empty center.
  final bool viewed;
  final TowerLink link;
  final void Function(Json company, TowerFigure amount) onParts;
  final VoidCallback? Function(int id) onPlace;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('legal.tower.$key', args);

    final figures = mapOf(data['figures']);
    final scope = mapOf(data['scope']);
    final companies = rowsOf(data['companies']);
    final score = Metric.from(figures['compliance_score']);
    final shares = sharesShown(figures);
    final amounts = amountsShown(figures, companies);
    final missing = figuresMissing(strings, figures, companies);
    final nobody = Metric.from(figures['legal_entities_live']).count == 0 && companies.isEmpty;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // Above every share: one of ninety-eight says nothing about the breach it left out.
        if (mapOf(data['confirmed_critical']) case final found when (found['count'] ?? 0) != 0)
          ConfirmedFindings(found, link: link, named: true),
        if (nobody)
          StateBlock(
            state: LoadState.empty,
            title: t('emptyTitle'),
            body: viewed ? strings('legal.view.nothing') : t('emptyBody'),
          )
        else ...[
          NeedsYou(
            today: mapOrNull(data['today']),
            attention: mapOrNull(data['attention']),
            link: link,
          ),
          _lead(context, strings, score, scope),
          if (inLanguage(strings, scope['of_the_whole_company'], scope['of_the_whole_company_ar'])
              case final String whole)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 4),
              child: ProseText(whole, style: Theme.of(context).textTheme.bodySmall),
            ),
          if (shares.isNotEmpty)
            Panel(
              title: t('readiness'),
              rows: [
                for (final share in shares)
                  ShareFold(
                    share,
                    metric: Metric.from(figures[share.key]),
                    companies: companies,
                    link: link,
                  ),
              ],
            ),
          FigureStrip(
            title: t('whatIsOwed'),
            figures: [
              for (final (key, label, tone) in _duties)
                if (figures[key] != null)
                  StripFigure(
                    t(label),
                    Metric.from(figures[key]),
                    kind: MetricKind.count,
                    tone: toneColor(context, tone),
                    note: key == 'obligations_due_soon'
                        ? t('dueSoonWindow', {
                            'days': formatsOf(context).count(meta['due_soon_days'] as num? ?? 30),
                          })
                        : null,
                  ),
            ],
          ),
          if (companies.isNotEmpty) CompaniesOwing(companies, link: link),
          if (amounts.isNotEmpty)
            Panel(
              title: t('amounts'),
              // A year of every company's books is behind these, so they are kept between readings.
              note: switch (mapOf(mapOf(figures['tax_recorded'])['meta'])['worked_out_at']) {
                final String at => t('workedOutAt', {
                  'when': isolated(formatsOf(context).dateTime(at)),
                }),
                _ => null,
              },
              rows: [
                for (final amount in amounts)
                  AmountFold(
                    amount,
                    metric: Metric.from(figures[amount.key]),
                    companies: companies,
                    link: link,
                    onParts: onParts,
                  ),
              ],
            ),
          WorkInHand(figures, link: link),
          PlacesInScope(
            places: rowsOf(data['places']),
            uncovered: rowsOf(scope['jurisdictions_without_a_pack']),
            coverage: mapOf(data['coverage_by_kind']),
            onPlace: onPlace,
          ),
          if (missing.isNotEmpty) NotMeasured(missing),
          ExplainNotes([
            meta['coverage_note'],
            meta['score_note'],
            saidOf(strings, mapOf(score.meta['method'])['how_this_was_measured']),
            meta['legal_cost_note'],
          ]),
        ],
      ],
    );
  }

  /// The share of duties shown to be met, and what it was counted over.
  Widget _lead(BuildContext context, Strings strings, Metric score, Json scope) {
    final small = Theme.of(context).textTheme.bodySmall;
    final formats = formatsOf(context);
    final over = score.meta;
    int of(String key) => (over[key] as num?)?.toInt() ?? 0;
    String t(String key, Map<String, Object?> args) => strings('legal.tower.$key', args);

    return LeadFigure(
      label: strings('legal.tower.scoreLabel'),
      metric: score,
      kind: MetricKind.percent,
      statement: score.isAvailable ? null : strings('legal.tower.scoreUnknown'),
      answer: [
        if (!score.isAvailable)
          ProseText(
            score.reasonText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
                strings('metric.unavailable'),
            style: small,
          ),
        if (link(LegalModule.status.address) case final open?)
          LinkText(strings('legal.tower.everyDuty'), onTap: open),
      ],
      scope: [
        for (final line in [
          if (over['denominator'] != null)
            t('scoreDenominator', {
              'counted': formats.count(of('numerator')),
              'total': formats.count(of('denominator')),
            }),
          if (of('excluded_applicability_unknown') case final n when n > 0)
            t('excludedUnknown', {'n': formats.count(n)}),
          if (of('excluded_not_applicable') case final n when n > 0)
            t('excludedNotApplicable', {'n': formats.count(n)}),
          if (of('uncovered') case final n when n > 0) strings.plural('legal.tower.onNoRule', n),
          if ((scope['jurisdictions'] as num? ?? 0) > 0)
            t('placesWithRules', {
              'covered': formats.count(scope['jurisdictions_covered'] as num?),
              'total': formats.count(scope['jurisdictions'] as num?),
            }),
          if (data['as_of'] case final String day)
            t('asOfLine', {'date': isolated(formats.date(day))}),
        ])
          ProseText(line, style: small?.copyWith(color: PremierColors.of(context).subtle)),
      ],
    );
  }
}
