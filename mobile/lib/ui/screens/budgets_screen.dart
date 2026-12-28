/// Budgets — الموازنات. V3 §37 on the handset.
///
/// Two columns of one row: what you planned, against what the ledger recorded. The screen's
/// only real job is keeping the two from being read as the same kind of number, so:
///
///  - The plan is labelled as the owner's own, never as an accounting figure, and the
///    server's standing sentence about that is printed, not tucked away.
///  - "Expected by today" is straight-line — what share of the period has passed — and is
///    badged as the estimate it is, beside the plan rather than in place of it.
///  - A year shows how many of its periods carry a plan at all, because a year with one month
///    budgeted is being compared against one month.
///  - Over and under are not good and bad. A figure you SPEND against is favourable when it
///    is under; one you EARN against is favourable when it is over. The server decides which,
///    and the screen prints the word as well as the colour.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/budgets.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/signs.dart';
import '../widgets/metrics.dart';
import '../widgets/motion.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';
import 'legal/legal_links.dart';
import '../kit/mark.dart';

class BudgetsScreen extends StatefulWidget {
  const BudgetsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<BudgetsScreen> createState() => _BudgetsScreenState();
}

class _BudgetsScreenState extends State<BudgetsScreen> {
  final _view = GlobalKey<AsyncViewState<BudgetBook>>();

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

  void _reload() => _view.currentState?.refresh();

  bool get _mayOpenLegalCosts => [
    'finance.view_expenses',
    'legal.view_financial_exposure',
  ].every((one) => widget.auth.user?.can(one) ?? false);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: Text(strings('budgets.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<BudgetBook>(
        key: _view,
        load: () => widget.auth.targets.budgets(widget.filters.analyticsQuery),
        builder: (context, book, state) => _Body(
          book: book,
          opens: (link) => legalLink(context, link, auth: widget.auth, filters: widget.filters),
          // The page on which the one for legal and compliance costs is set and changed.
          legalCosts: _mayOpenLegalCosts
              ? legalLink(
                  context,
                  '/legal/controls/legal_cost_forecast',
                  auth: widget.auth,
                  filters: widget.filters,
                )
              : null,
        ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({required this.book, required this.opens, this.legalCosts});

  final BudgetBook book;

  /// Leads to an address of this app. Null where it is not this reader's.
  final VoidCallback? Function(String link) opens;

  /// Opens the page of legal costs. Null for whoever may not open it.
  final VoidCallback? legalCosts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.muted);

    if (book.rows.isEmpty) {
      return ListView(
        children: [
          StateBlock(
            state: LoadState.empty,
            title: strings('budgets.emptyTitle'),
            body: strings('budgets.emptyBody'),
          ),
          if (legalCosts != null)
            Center(
              child: TextButton(onPressed: legalCosts, child: Text(strings('budgets.legalCosts'))),
            ),
        ],
      );
    }

    return ListView(
      padding: pageRoom(context),
      children: [
        Text(strings('budgets.subtitle'), style: small),

        // The sentence that keeps a plan from being read as a record. First, not last.
        for (final warning in book.warnings)
          if (warning.text(arabic) case final String sentence) ...[
            const SizedBox(height: 10),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                UprightIcon(Signs.info, size: 15, color: colors.subtle),
                const SizedBox(width: 6),
                Expanded(child: Text(sentence, style: small)),
              ],
            ),
          ],

        const SizedBox(height: 14),
        for (final (index, row) in book.rows.indexed)
          PanelReveal(
            index: index,
            child: Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: _Budget(
                row: row,
                opens: opens,
                onOpen: row.subject.isLegalCosts ? legalCosts : null,
              ),
            ),
          ),

        if (book.syncedAt != null) ...[
          const SizedBox(height: 4),
          Text(strings('budgets.synced', {'at': formats.dateTime(book.syncedAt!)}), style: small),
        ],
      ],
    );
  }
}

class _Budget extends StatelessWidget {
  const _Budget({required this.row, required this.opens, this.onOpen});

  final BudgetRow row;
  final VoidCallback? Function(String link) opens;

  /// Opens the page it is set on.
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(row.subject.measureText(arabic), style: theme.textTheme.titleSmall),
          const SizedBox(height: 2),
          Row(
            children: [
              Expanded(
                child: Text(
                  row.subject.subjectText(arabic),
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
              ),
              Text(
                strings.or('budgets.periodType.${row.subject.periodType}', row.subject.periodType),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ],
          ),

          for (final period in row.periods) ...[
            const SizedBox(height: 12),
            _Period(period: period, opens: opens),
          ],

          if (row.year case final BudgetYear year) ...[
            const SizedBox(height: 14),
            Divider(height: 1, color: colors.subtle.withValues(alpha: 0.25)),
            const SizedBox(height: 12),
            _Year(year: year),
          ],
          if (onOpen case final open?)
            TextButton(onPressed: open, child: Text(strings('budgets.legalCosts'))),
        ],
      ),
    );
  }
}

/// One period, read as a plan and a measurement side by side.
class _Period extends StatelessWidget {
  const _Period({required this.period, required this.opens});

  final BudgetPeriod period;
  final VoidCallback? Function(String link) opens;

  /// Not a `const` map: a budget status tone answers to the theme.
  /// Met and on track are what a budget is supposed to do, so they are words and no more. The two that are
  /// not are the reason anybody opens this screen.
  static News _newsOf(String status) => switch (status) {
    'at_risk' => News.watch,
    'over' => News.critical,
    _ => News.calm,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.muted);
    final share = switch (period.share?.raw) {
      null => null,
      final said => '$said',
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                // First-strong, not left-to-right: see targets_screen.dart.
                '${isolated(formats.date(period.window.start ?? ''))}'
                ' – '
                '${isolated(formats.date(period.window.end ?? ''))}',
                style: small,
              ),
            ),
            NewsMark(
              strings.or('budgets.status.${period.status}', period.status),
              news: _newsOf(period.status),
            ),
          ],
        ),
        const SizedBox(height: 8),

        MetricGrid(
          children: [
            MetricTile(label: strings('budgets.planned'), metric: period.budget, dense: true),
            MetricTile(label: strings('budgets.actual'), metric: period.actual, dense: true),
            MetricTile(
              label: strings('budgets.variance'),
              metric: period.variance,
              verdict: period.favourable,
              dense: true,
            ),
            if (period.expectedToDate != null)
              MetricTile(
                label: strings('budgets.expectedToDate'),
                metric: period.expectedToDate!,
                dense: true,
              ),
          ],
        ),

        const SizedBox(height: 10),
        if (share != null) ...[
          ProgressBar(
            percent: double.tryParse(share) ?? 0,
            // The bar may carry the colour even where the words do not: a bar is read by its length and
            // its colour alone, and there is no plain way for it to say "over".
            tone: period.status == 'met' || period.status == 'on_track'
                ? PremierColors.of(context).brand
                : _newsOf(period.status).of(context.shades),
          ),
          const SizedBox(height: 6),
          FigureFade(
            value: share,
            child: Text(strings('budgets.ofPlan', {'percent': share}), style: small),
          ),
        ],

        if (!period.window.isComplete && period.window.daysTotal > 0) ...[
          const SizedBox(height: 4),
          Text(
            strings('budgets.daysElapsed', {
              'elapsed': period.window.daysElapsed,
              'total': period.window.daysTotal,
            }),
            style: small,
          ),
        ] else if (period.window.isComplete) ...[
          const SizedBox(height: 4),
          Text(strings('budgets.periodComplete'), style: small),
        ],

        // The measurement's own caveat — a gross profit computed over the costed lines says so
        // here, where the figure is, rather than in a definitions page.
        if (period.actual.basisIn(arabic) case final String basis) ...[
          const SizedBox(height: 6),
          Text(basis, style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle)),
        ],
        if (period.expectedToDate?.basisIn(arabic) case final String basis) ...[
          const SizedBox(height: 4),
          Text(basis, style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle)),
        ],

        if (period.version case final BudgetVersionOf version) ...[
          const SizedBox(height: 6),
          Text(switch (version.approvedAt) {
            final String at => strings('budgets.version', {
              'number': version.number,
              'day': isolated(formats.date(at.substring(0, 10))),
            }),
            null => strings('budgets.versionWasThere', {'number': version.number}),
          }, style: small),
          if (opens(version.link) case final open?)
            TextButton(onPressed: open, child: Text(strings('budgets.versions'))),
        ],
        if (period.note case final String note) ...[
          const SizedBox(height: 6),
          Text(note, style: small),
        ],
      ],
    );
  }
}

/// The year behind the periods, and the honest caveat about how much of it is budgeted.
class _Year extends StatelessWidget {
  const _Year({required this.year});

  final BudgetYear year;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.muted);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          strings('budgets.yearTitle', {'year': year.fiscalYear}),
          style: theme.textTheme.titleSmall,
        ),
        const SizedBox(height: 2),
        Text(
          strings('budgets.yearSubtitle', {
            'periods': year.periodsBudgeted,
            'elapsed': year.daysElapsed,
            'total': year.daysTotal,
          }),
          style: small,
        ),
        const SizedBox(height: 10),

        MetricGrid(
          children: [
            if (year.budget != null)
              MetricTile(label: strings('budgets.yearPlanned'), metric: year.budget!, dense: true),
            if (year.actualToDate != null)
              MetricTile(
                label: strings('budgets.yearActual'),
                metric: year.actualToDate!,
                dense: true,
              ),
            if (year.forecast != null)
              MetricTile(
                label: strings('budgets.yearForecast'),
                metric: year.forecast!,
                dense: true,
              ),
            if (year.forecastVariance != null)
              MetricTile(
                label: strings('budgets.yearForecastVariance'),
                metric: year.forecastVariance!,
                verdict: year.forecastFavourable,
                dense: true,
              ),
          ],
        ),

        // Why 644% of plan is not a triumph: one month's plan against a year of trading.
        if (year.periodsBudgeted > 0) ...[
          const SizedBox(height: 8),
          Text(strings('budgets.yearPartial'), style: small),
        ],
        if (year.forecast?.basisIn(arabic) case final String basis) ...[
          const SizedBox(height: 6),
          Text(basis, style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle)),
        ],
      ],
    );
  }
}
