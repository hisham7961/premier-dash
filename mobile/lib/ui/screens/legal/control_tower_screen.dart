/// How the group stands with the law today: the share of duties shown to be met with what is known to be wrong
/// gripping into it, what wants somebody, and beneath them what each company owes and what the rules reach.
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
import '../../kit/kit.dart' show Cuts, Gripping;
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

    final found = mapOf(data['confirmed_critical']);
    Widget lead([Cuts? grip]) => _lead(context, strings, score, grip);
    Widget? wrong([Cuts? grip]) => (found['count'] ?? 0) == 0
        ? null
        : ConfirmedFindings(found, link: link, named: true, grip: grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (nobody) ...[
          ?wrong(),
          StateBlock(
            state: LoadState.empty,
            title: t('emptyTitle'),
            body: viewed ? strings('legal.view.nothing') : t('emptyBody'),
          ),
        ] else ...[
          // One of ninety-eight says nothing about the breach it left out: what is known to be wrong stands in the share
          // itself, and never further down.
          if (wrong() == null)
            lead()
          else if (Gripping.isFor(context))
            Gripping(above: lead, below: (grip) => wrong(grip)!, deep: 66)
          else ...[
            lead(),
            wrong()!,
          ],
          NeedsYou(
            today: mapOrNull(data['today']),
            attention: mapOrNull(data['attention']),
            link: link,
          ),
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
            subtitle: switch (_leftOut(context, strings, score, scope)) {
              [] => null,
              final lines => lines.join('\n'),
            },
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

  /// The share of duties shown to be met, and how many of how many it is.
  Widget _lead(BuildContext context, Strings strings, Metric score, Cuts? grip) {
    final small = Theme.of(context).textTheme.bodySmall;

    return LeadFigure(
      label: strings('legal.tower.scoreLabel'),
      metric: score,
      kind: MetricKind.percent,
      grip: grip,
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
        if (score.meta['denominator'] != null)
          ProseText(
            strings('legal.tower.scoreDenominator', {
              'counted': formatsOf(context).count(_count(score, 'numerator')),
              'total': formatsOf(context).count(_count(score, 'denominator')),
            }),
            style: small,
          ),
        if (data['as_of'] case final String day)
          ProseText(
            strings('legal.tower.asOfLine', {'date': isolated(formatsOf(context).date(day))}),
            style: small?.copyWith(color: PremierColors.of(context).subtle),
          ),
      ],
    );
  }

  static int _count(Metric score, String key) => (score.meta[key] as num?)?.toInt() ?? 0;

  /// What the share leaves out and what the rules reach: read after it, and not over what waits.
  List<String> _leftOut(BuildContext context, Strings strings, Metric score, Json scope) {
    final formats = formatsOf(context);
    String t(String key, Map<String, Object?> args) => strings('legal.tower.$key', args);

    return [
      if (_count(score, 'excluded_applicability_unknown') case final n when n > 0)
        t('excludedUnknown', {'n': formats.count(n)}),
      if (_count(score, 'excluded_not_applicable') case final n when n > 0)
        t('excludedNotApplicable', {'n': formats.count(n)}),
      if (_count(score, 'uncovered') case final n when n > 0)
        strings.plural('legal.tower.onNoRule', n),
      if ((scope['jurisdictions'] as num? ?? 0) > 0)
        t('placesWithRules', {
          'covered': formats.count(scope['jurisdictions_covered'] as num?),
          'total': formats.count(scope['jurisdictions'] as num?),
        }),
    ];
  }
}
