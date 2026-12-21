/// The Global Legal Control Tower on a handset — V4 §4, and §3's landing view for the Legal &
/// Compliance Center.
///
/// The rule that governs every pixel here is §4's: **no coverage means unknown, not 100%
/// compliance.** The server holds that in the type — the score arrives `unavailable` with
/// `no_legal_coverage` where nothing is covered, and `estimated` where part of the scope is — and
/// this screen's only job is not to undo it. A widget that reads a figure's value without
/// branching on its state draws an empty string where the platform means "not measured", which is
/// a clean bill of health rendered in whitespace. Every figure here goes through [Metric].
///
/// ## Why the score is the one large figure, and why that is right when it says Unknown
///
/// The design standard asks for hierarchy by weight: one figure answers the screen's question and
/// is set large and alone. Here that figure will frequently read "Unknown", and **that is the
/// point**. An owner opening this on a tenant with no published pack should see, in the largest
/// type on the screen, that the platform is not claiming anything. A grid of equal tiles would
/// bury that sentence among twenty-two others.
///
/// Beside it the denominator is written out rather than implied: how many obligations were
/// counted, how many excluded and why. A percentage whose population is a mystery is not a figure
/// anybody can act on.
///
/// ## Why the unmeasured figures are collected rather than scattered
///
/// Six of the twenty-three cannot be measured yet. Spread through the screen as tiles reading
/// "Not measured" they would look like six failures of this screen; collected under one quiet
/// heading that says so once, they read as what they are — the part of §4 that is not built.
/// Omitting them is worse than either, because a figure absent from a dashboard reads as zero.
///
/// ## What this screen does not send
///
/// Only the company selection. §4's figures are as-at-now by definition — an obligation is overdue
/// today or it is not — so the shared filter's period, currency and tax basis say nothing about
/// them, and the range is deliberately not shown in the bar above. See [LegalRepository].
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'legal_modules.dart';

/// The groups, in the order an owner reads them: what needs them, what is owed, then the work.
///
/// Each entry is the server's own key for the figure and this app's key for its name. The two
/// lists are deliberately the same shape as the web's, in the same order, so a reader who has
/// learned one client has learned the other — and so a figure added to §4 is added in one place
/// on each side rather than being drawn by one and silently dropped by the other.
const _needsYou = <(String, String)>[
  ('obligations_in_breach', 'inBreach'),
  ('obligations_overdue', 'overdue'),
  ('approvals_pending', 'approvalsPending'),
  ('source_changes_to_review', 'sourceChanges'),
];

const _owed = <(String, String)>[
  ('obligations_on_record', 'onRecord'),
  ('obligations_applicable', 'applicable'),
  ('obligations_compliant', 'compliant'),
  ('obligations_at_risk', 'atRisk'),
  ('obligations_due_soon', 'dueSoon'),
  ('obligations_applicability_unknown', 'applicabilityUnknown'),
  ('obligations_compliance_unknown', 'complianceUnknown'),
  ('obligations_not_applicable', 'notApplicable'),
];

const _work = <(String, String)>[
  ('tasks_open', 'tasksOpen'),
  ('tasks_blocked', 'tasksBlocked'),
];

const _scope = <(String, String)>[
  ('legal_entities_live', 'entities'),
  ('coverage', 'coverage'),
];

const _notMeasured = <(String, String)>[
  ('estimated_tax_liability', 'taxLiability'),
  ('potential_penalty_exposure', 'penaltyExposure'),
  ('legal_cost_forecast', 'costForecast'),
  ('cases_open', 'casesOpen'),
  ('audit_readiness', 'auditReadiness'),
  ('legal_health', 'legalHealth'),
];

class ControlTowerScreen extends StatefulWidget {
  const ControlTowerScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ControlTowerScreen> createState() => _ControlTowerScreenState();
}

class _ControlTowerScreenState extends State<ControlTowerScreen> {
  final _view = GlobalKey<AsyncViewState<Map<String, dynamic>>>();

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  /// A score drawn for the previous selection, sitting above the new company's name, is the most
  /// confidently wrong thing this screen could show — so a change in the shared company filter
  /// re-reads rather than leaving the figures where they were.
  void _reload() => _view.currentState?.refresh();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(strings('legal.title'))),
      body: AsyncView<Map<String, dynamic>>(
        key: _view,
        skeleton: const PanelSkeleton(rows: 5),
        load: () => LegalRepository(
          widget.auth.api,
        ).controlTower(companies: widget.filters.companyIds.toList()),
        builder: (context, payload, state) => _Body(
          auth: widget.auth,
          filters: widget.filters,
          data: mapOf(payload['data']),
          meta: mapOf(payload['meta']),
        ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.auth,
    required this.filters,
    required this.data,
    required this.meta,
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, dynamic> data;
  final Map<String, dynamic> meta;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    final figures = mapOf(data['figures']);
    final scope = mapOf(data['scope']);
    final uncovered = listOf(scope['jurisdictions_without_a_pack']);

    Metric figure(String key) => Metric.from(figures[key]);

    List<Widget> tiles(List<(String, String)> group) => [
      for (final (key, label) in group)
        MetricTile(label: strings('legal.tower.$label'), metric: figure(key), dense: true),
    ];

    final entities = figure('legal_entities_live');

    // Nothing in scope is not an empty score; it is a different screen. A tower drawn over no
    // legal entity would read as a business with nothing to comply with.
    if (entities.isAvailable && (entities.count ?? 0) == 0) {
      return StateBlock(
        state: LoadState.empty,
        title: strings('legal.tower.emptyTitle'),
        body: strings('legal.tower.emptyBody'),
      );
    }

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
      children: [
        // §3: one main-menu entry, one workspace, the modules inside it. The strip draws nothing
        // while only one is reachable.
        LegalModuleStrip(current: LegalModule.overview, auth: auth, filters: filters),
        _Score(score: figure('compliance_score')),
        const SizedBox(height: 18),

        _Group(title: strings('legal.tower.needsYou'), children: tiles(_needsYou)),
        const SizedBox(height: 14),
        _Group(title: strings('legal.tower.whatIsOwed'), children: tiles(_owed)),
        const SizedBox(height: 14),
        _Group(title: strings('legal.tower.workInHand'), children: tiles(_work)),
        const SizedBox(height: 14),
        _Group(title: strings('legal.tower.scope'), children: tiles(_scope)),
        const SizedBox(height: 14),

        // Not tiles. Six tiles all reading "Not measured" look like six faults of this screen;
        // one heading that says it once reads as the part of §4 that is not built. Omitting them
        // would be worse again: a figure missing from a dashboard reads as a figure that is zero.
        SectionCard(
          title: strings('legal.tower.notMeasured'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final (key, label) in _notMeasured)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 4),
                  child: Row(
                    children: [
                      Expanded(
                        child: Text(
                          strings('legal.tower.$label'),
                          style: theme.textTheme.bodyMedium,
                        ),
                      ),
                      // The server's own reason for each, which is more specific than any
                      // sentence this file could compose.
                      Flexible(
                        child: Text(
                          Metric.from(figures[key]).reasonText(
                                strings.isArabic,
                                strings.or,
                                strings('metric.unavailable'),
                              ) ??
                              strings('metric.unavailable'),
                          textAlign: TextAlign.end,
                          style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                        ),
                      ),
                    ],
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(height: 14),

        SectionCard(
          title: strings('legal.tower.uncovered'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                uncovered.isEmpty
                    ? strings('legal.tower.noUncovered')
                    : strings('legal.tower.uncoveredBody'),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
              if (uncovered.isNotEmpty) ...[
                const SizedBox(height: 10),
                Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: [
                    for (final row in uncovered.whereType<Map>())
                      StatusChip(
                        '${row['name'] ?? row['country_code'] ?? '—'}',
                        tone: colors.muted,
                      ),
                  ],
                ),
              ],
            ],
          ),
        ),

        if (data['as_of'] != null) ...[
          const SizedBox(height: 14),
          Text(
            // One key with its figure in it, never two fragments the layout puts in order:
            // Arabic and English do not order this sentence the same way.
            isolateFiguresInProse(
              strings('legal.tower.asOfLine', {'date': formats.date('${data['as_of']}')}),
            ),
            textAlign: TextAlign.center,
            style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
          ),
        ],
      ],
    );
  }
}

/// The one figure that answers this screen's question, set large and alone.
///
/// It reads "Unknown" more often than not, and the layout is built for that rather than around
/// it: an owner on a tenant with no published pack must see in the largest type here that nothing
/// is being claimed. The denominator and the exclusions are written underneath in whole sentences
/// — a percentage whose population is a mystery is not a figure anybody can act on.
class _Score extends StatelessWidget {
  const _Score({required this.score});

  final Metric score;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final meta = score.meta;

    String count(Object? value) => '${(value as num?)?.toInt() ?? 0}';

    // The server sends its own reason for an unavailable figure and its own basis for an
    // estimate. Either is more specific than a phrase composed here, so both are preferred.
    final note = score.state == MetricState.unavailable
        ? score.reasonText(strings.isArabic, strings.or, strings('metric.unavailable'))
        : score.state == MetricState.estimated
        ? (strings.isArabic ? (score.basisAr ?? score.basis) : score.basis)
        : null;

    final lines = <String>[
      strings('legal.tower.scoreDenominator', {
        'counted': count(meta['numerator']),
        'total': count(meta['denominator']),
      }),
      if ((meta['excluded_applicability_unknown'] as num?) != null &&
          (meta['excluded_applicability_unknown'] as num) > 0)
        strings('legal.tower.excludedUnknown', {
          'n': count(meta['excluded_applicability_unknown']),
        }),
      if ((meta['excluded_not_applicable'] as num?) != null &&
          (meta['excluded_not_applicable'] as num) > 0)
        strings('legal.tower.excludedNotApplicable', {
          'n': count(meta['excluded_not_applicable']),
        }),
    ];

    return SectionCard(
      title: strings('legal.tower.scoreLabel'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // `value` is never read without the state deciding first. Unknown is a word here, not
          // an empty space where a percentage would be — which is the whole of §4's rule, and
          // the one thing this screen exists not to undo.
          //
          // Through `MoneyText` with `percent: true` rather than a string built here: a
          // percentage is not money and its precision is a presentation choice, and the house
          // widget is where that distinction is already drawn. It also isolates the figure, so
          // the sign does not travel to the far end of an Arabic line.
          if (score.isAvailable)
            MoneyText(
              score.raw,
              percent: true,
              decimals: 2,
              style: theme.textTheme.displaySmall?.copyWith(
                fontWeight: FontWeight.w700,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            )
          else
            Text(
              strings('legal.tower.scoreUnknown'),
              style: theme.textTheme.displaySmall?.copyWith(
                fontWeight: FontWeight.w700,
                color: colors.muted,
              ),
            ),
          if (note != null && note.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(note, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
          ],
          const SizedBox(height: 10),
          for (final line in lines)
            Padding(
              padding: const EdgeInsets.only(bottom: 2),
              child: Text(
                isolateFiguresInProse(line),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
              ),
            ),
        ],
      ),
    );
  }
}

/// One bounded region per question, with a single quiet heading over it.
class _Group extends StatelessWidget {
  const _Group({required this.title, required this.children});

  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.only(bottom: 8, left: 2, right: 2),
          child: Text(
            title,
            style: theme.textTheme.bodySmall?.copyWith(
              color: colors.muted,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
        MetricGrid(children: children),
      ],
    );
  }
}
