/// What needs you — ما يستحق الانتباه.
///
/// The same six detectors the web dashboard runs, read through the same endpoint, in the
/// same order. Nothing is computed here: a finding arrives with its title written, its
/// sentence written and its figures already carrying their units, because a handset that
/// formatted a dinar its own way would be a second opinion about money.
///
/// The screen's hardest job is the empty state. An empty list reads as "all is well", so
/// this page never shows one on its own: it says how many checks ran, how many finished,
/// which could not, and which this reader's role does not open. "Nothing found" and "we did
/// not look" are different sentences and both are written here.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/insights.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/sheet.dart';
import '../kit/signs.dart';
import '../widgets/figure_text.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';
import 'notice_pieces.dart' show accountLink;

class InsightsScreen extends StatefulWidget {
  const InsightsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<InsightsScreen> createState() => _InsightsScreenState();
}

class _InsightsScreenState extends State<InsightsScreen> {
  final _view = GlobalKey<AsyncViewState<InsightsAnswer>>();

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

  /// Files what the owner decided about a finding, or withdraws it when the same choice is
  /// pressed again.
  Future<void> _decide(Insight insight, String state) async {
    final isDone = insight.decision?.state == state
        ? await withdrawDecision(context, widget.auth, insight)
        : await fileDecision(context, widget.auth, insight, state);
    if (isDone && mounted) await _view.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('insights.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<InsightsAnswer>(
        key: _view,
        load: () => widget.auth.intelligence.insights(widget.filters.analyticsQuery),
        builder: (context, answer, state) =>
            _Body(answer: answer, auth: widget.auth, onDecide: _decide),
      ),
    );
  }
}

/// Files what the owner decided about a finding, and says so. True where it was taken.
///
/// What is stored is the finding's identity, never its figures — opening it next week
/// measures the period afresh. A follow-up may carry a date or not, and declining the date
/// files a follow-up without one rather than cancelling the decision.
Future<bool> fileDecision(
  BuildContext context,
  AuthController auth,
  Insight insight,
  String state, {
  VoidCallback? onUndo,
}) async {
  if (insight.periodStart == null || insight.periodEnd == null) return false;
  final strings = Strings.of(context);
  final messenger = ScaffoldMessenger.of(context);

  final followUp = state == 'follow_up' ? await _askForDate(context) : null;
  if (!context.mounted) return false;

  try {
    await auth.intelligence.decide(
      kind: insight.kind,
      subject: insight.subject,
      state: state,
      periodStart: insight.periodStart!,
      periodEnd: insight.periodEnd!,
      companies: insight.companyIds,
      followUpOn: followUp,
    );
    if (context.mounted) {
      toast(context, strings('insights.decision.filed.$state'), on: messenger, onUndo: onUndo);
    }

    return true;
  } on ApiException catch (cause) {
    if (context.mounted) toast(context, cause.message, on: messenger, isRefused: true);

    return false;
  }
}

/// Takes back what was decided about a finding, which is then found again the next time the checks run.
Future<bool> withdrawDecision(BuildContext context, AuthController auth, Insight insight) async {
  final strings = Strings.of(context);
  final messenger = ScaffoldMessenger.of(context);

  try {
    // Withdrawing needs the stored row's id, which a finding does not carry: the book is
    // asked for the row with this finding's own fingerprint.
    final book = await auth.intelligence.decisions();
    final row = book.decisions
        .where((candidate) => candidate.fingerprint == insight.fingerprint)
        .firstOrNull;
    if (row != null) await auth.intelligence.forget(row.id);
    if (context.mounted) toast(context, strings('insights.decision.withdrawn'), on: messenger);

    return true;
  } on ApiException catch (cause) {
    if (context.mounted) toast(context, cause.message, on: messenger, isRefused: true);

    return false;
  }
}

/// Asks for a date to come back on. An empty answer is a follow-up without one, which the
/// book sorts after the dated rows rather than treating as overdue.
Future<String?> _askForDate(BuildContext context) async {
  // The business day, for the same reason the decisions book uses it: `firstDate` is what
  // decides whether today itself can be picked, and a reader in a timezone ahead of the
  // business was offered a "today" the business has not reached.
  final today = Formats.toBusiness(DateTime.now());

  final chosen = await showDatePicker(
    context: context,
    initialDate: today.add(const Duration(days: 7)),
    firstDate: today,
    lastDate: DateTime(today.year + 2, today.month, today.day),
    helpText: Strings.of(context)('insights.decision.whenPrompt'),
  );

  if (chosen == null) return null;
  final month = '${chosen.month}'.padLeft(2, '0');
  final day = '${chosen.day}'.padLeft(2, '0');
  return '${chosen.year}-$month-$day';
}

class _Body extends StatelessWidget {
  const _Body({required this.answer, required this.auth, required this.onDecide});

  final InsightsAnswer answer;
  final AuthController auth;
  final Future<void> Function(Insight, String) onDecide;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    if (answer.noCompanies) {
      return ListView(
        padding: const EdgeInsets.all(24),
        children: [
          const SizedBox(height: 60),
          StateBlock(state: LoadState.forbidden, title: strings('insights.noCompanies')),
        ],
      );
    }

    return ListView(
      padding: pageRoom(context),
      children: [
        Text(
          strings('insights.subtitle'),
          style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
        ),
        const SizedBox(height: 10),

        // What was looked at, before what was found: it is the frame the findings sit in.
        Wrap(
          spacing: Space.two,
          runSpacing: 4,
          children: [
            Text(
              strings.plural('insights.ranChecks', answer.ran),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
            if (answer.urgent > 0)
              Text(
                strings.plural('insights.urgentCount', answer.urgent),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                  color: PremierColors.of(context).negative,
                  fontWeight: FontWeight.w500,
                ),
              ),
            if (answer.notable > 0)
              Text(
                strings.plural('insights.notableCount', answer.notable),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
          ],
        ),
        const SizedBox(height: 12),

        if (answer.quiet) ...[
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: StateBlock(
              state: LoadState.empty,
              title: answer.unavailable.isEmpty
                  ? strings('insights.quietTitle')
                  : strings('insights.quietPartialTitle'),
              body: strings.plural('insights.quietBody', answer.completed, {
                'n': '${answer.completed}',
              }),
            ),
          ),
        ],

        for (final insight in answer.insights) ...[
          _Finding(insight: insight, auth: auth, onDecide: onDecide),
          const SizedBox(height: 10),
        ],

        // What could not be checked. Never folded away: its absence is what lets an empty
        // list read as reassurance.
        if (answer.unavailable.isNotEmpty || answer.withheld.isNotEmpty)
          SectionCard(
            title: strings('insights.notCheckedTitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final gap in answer.unavailable)
                  _Gap(kind: gap.kind, why: gap.explain(strings.locale.languageCode)),
                for (final kind in answer.withheld)
                  _Gap(kind: kind, why: strings('insights.notPermitted'), muted: true),
              ],
            ),
          ),
      ],
    );
  }
}

class _Gap extends StatelessWidget {
  const _Gap({required this.kind, required this.why, this.muted = false});

  final String kind;
  final String why;
  final bool muted;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            strings.or('insights.kind.$kind', kind),
            style: Theme.of(context).textTheme.labelLarge
                ?.copyWith(color: muted ? colors.muted : colors.text),
          ),
          const SizedBox(height: 2),
          Text(why, style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted)),
        ],
      ),
    );
  }
}

class _Finding extends StatefulWidget {
  const _Finding({required this.insight, required this.auth, required this.onDecide});

  final Insight insight;
  final AuthController auth;
  final Future<void> Function(Insight, String) onDecide;

  @override
  State<_Finding> createState() => _FindingState();
}

/// Figure keys the card does not print, kept in step with `PLUMBING` in `InsightsPage.vue`
/// so the two screens show the owner the same rows.
const _notForTheCard = {
  'customer_id', 'metric', 'grain', 'sort', 'view', 'direction', //
  'basis', 'scenario', 'chain', 'spread_basis',
};

class _FindingState extends State<_Finding> {
  bool _method = false;

  Future<void> Function()? _accountOf(BuildContext context, Insight insight) {
    final account = insight.query['connection'];

    return accountLink(
      context,
      account == null ? '${insight.route}' : '${insight.route}?connection=$account',
      widget.auth,
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final insight = widget.insight;

    final tone = switch (insight.severity) {
      'urgent' => PremierColors.of(context).negative,
      'notable' => PremierColors.of(context).warning,
      _ => colors.muted,
    };

    // The figures a reader reads, which is not every figure the finding carries. The rest are
    // the identifiers the drilldown needs, `direction`, the enum behind the arrow and the
    // title, and the names of how it was worked out, which the method says in a sentence:
    // 'unusually_low' and 'records_only' have no spelling in either dictionary and would print
    // as themselves. The payload keeps them for an export.
    final figures = insight.figures.where((f) => !_notForTheCard.contains(f.key)).toList();

    /// A day as every other day of the app is written, a severity in its word, and nothing for the rest.
    String? inWords(String value) => RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(value)
        ? Formats(strings.locale.languageCode).date(value)
        : const {'critical', 'high', 'medium', 'low'}.contains(value)
        ? strings('quality.severity.$value')
        : null;

    /*
     * A sentence the server composed, with its figures fenced off.
     *
     * The detectors isolate the money they write and do not isolate the percentages, so in
     * Arabic "نمت 129.9%" is drawn "نمت %129.9" — the sign at the wrong end of the number,
     * on a card whose own figure row, which is pinned left-to-right, shows the same value
     * the right way round. This puts the same U+2066/U+2069 pair the server uses around
     * whatever arrived without one; a figure that already has it is left as it came.
     *
     * Only where the card is actually laid out right to left. In English the characters
     * would be invisible to the eye and present in every string a reader copies out.
     */
    final rtl = Directionality.of(context) == TextDirection.rtl;
    String prose(String text) => rtl ? isolateFiguresInProse(text) : text;

    // A direction is an arrow and a word, never a colour on its own.
    final arrow = switch (insight.direction) {
      'up' => Signs.up,
      'down' => Signs.down,
      _ => Signs.remove,
    };

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              StatusChip(strings('insights.severity.${insight.severity}'), tone: tone),
              const SizedBox(width: 8),
              Flexible(
                child: Text(
                  strings.or('insights.kind.${insight.kind}', insight.kind),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                  overflow: TextOverflow.ellipsis,
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(
                arrow,
                size: 22,
                color: insight.direction == 'down'
                    ? PremierColors.of(context).negative
                    : PremierColors.of(context).positive,
              ),
              Expanded(
                child: Text(prose(insight.title), style: Theme.of(context).textTheme.titleMedium),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            prose(insight.body),
            style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: colors.muted),
          ),

          if (figures.isNotEmpty) ...[
            const SizedBox(height: 12),
            const Divider(height: 1),
            const SizedBox(height: 10),
            Wrap(
              spacing: 20,
              runSpacing: 10,
              children: [
                for (final figure in figures)
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        strings.or('insights.figure.${figure.key}', figure.key),
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                      ),
                      const SizedBox(height: 2),
                      // Left to right whichever way the page runs: without the isolation a
                      // currency code or a minus sign lands at the wrong end of the figure.
                      Directionality(
                        textDirection: inWords(figure.value) == null
                            ? TextDirection.ltr
                            : Directionality.of(context),
                        child: Text(
                          inWords(figure.value) ?? figure.value,
                          style: Theme.of(context).textTheme.titleSmall
                              ?.copyWith(fontFeatures: const [FontFeature.tabularFigures()]),
                        ),
                      ),
                    ],
                  ),
              ],
            ),
          ],

          const SizedBox(height: 6),
          Wrap(
            children: [
              // A finding about one Odoo account leads to that account.
              if (_accountOf(context, insight) case final follow?)
                TextButton(onPressed: follow, child: Text(strings('insights.look'))),
              TextButton(
                onPressed: () => setState(() => _method = !_method),
                child: Text(strings('insights.how')),
              ),
            ],
          ),
          if (_method)
            Text(
              prose(insight.method),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
            ),

          // What the owner decided. A finding is a computation; a decision is theirs, and the
          // same choice pressed again withdraws it. Only offered where the finding carries
          // the period and scope the server files a decision against.
          if (insight.periodStart != null && insight.periodEnd != null) ...[
            const SizedBox(height: 6),
            Wrap(
              spacing: 8,
              children: [
                for (final choice in ['saved', 'follow_up', 'dismissed'])
                  ChoiceChip(
                    label: Text(strings('insights.decision.$choice')),
                    selected: insight.decision?.state == choice,
                    onSelected: (_) => widget.onDecide(insight, choice),
                  ),
              ],
            ),
            if (insight.decision case final InsightDecision decided) ...[
              const SizedBox(height: 6),
              Text(
                strings.or('insights.decision.is.${decided.state}', decided.state),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
              ),
            ],
          ],
        ],
      ),
    );
  }
}
