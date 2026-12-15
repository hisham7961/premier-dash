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

import '../../l10n/strings.dart';
import '../../models/insights.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/figure_text.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';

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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(strings('insights.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<InsightsAnswer>(
        key: _view,
        load: () => widget.auth.intelligence.insights(widget.filters.analyticsQuery),
        builder: (context, answer, state) => _Body(answer: answer),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({required this.answer});

  final InsightsAnswer answer;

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
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
      children: [
        Text(
          strings('insights.subtitle'),
          style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
        ),
        const SizedBox(height: 10),

        // What was looked at, before what was found: it is the frame the findings sit in.
        Wrap(
          spacing: 14,
          runSpacing: 4,
          children: [
            Text(
              strings.plural('insights.ranChecks', answer.ran, {'n': '${answer.ran}'}),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
            if (answer.urgent > 0)
              Text(
                strings.plural('insights.urgentCount', answer.urgent, {'n': '${answer.urgent}'}),
                style: Theme.of(context).textTheme.bodySmall
                    ?.copyWith(color: Tone.negative, fontWeight: FontWeight.w700),
              ),
            if (answer.notable > 0)
              Text(
                strings.plural('insights.notableCount', answer.notable, {'n': '${answer.notable}'}),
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
          _Finding(insight: insight),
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
  const _Finding({required this.insight});

  final Insight insight;

  @override
  State<_Finding> createState() => _FindingState();
}

/// Figure keys the card does not print, kept in step with `PLUMBING` in `InsightsPage.vue`
/// so the two screens show the owner the same rows.
const _notForTheCard = {'customer_id', 'metric', 'grain', 'sort', 'view', 'direction'};

class _FindingState extends State<_Finding> {
  bool _method = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final insight = widget.insight;

    final tone = switch (insight.severity) {
      'urgent' => Tone.negative,
      'notable' => Tone.warning,
      _ => colors.muted,
    };

    // The figures a reader reads, which is not every figure the finding carries. The rest are
    // the identifiers the drilldown needs and `direction`, the enum behind the arrow and the
    // title: 'unusually_low' has no spelling in either dictionary and would print as itself,
    // under a label that would print as itself too. The payload keeps them for an export.
    final figures = insight.figures.where((f) => !_notForTheCard.contains(f.key)).toList();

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
      'up' => Icons.arrow_drop_up_rounded,
      'down' => Icons.arrow_drop_down_rounded,
      _ => Icons.remove_rounded,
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
                color: insight.direction == 'down' ? Tone.negative : Tone.positive,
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
                        textDirection: TextDirection.ltr,
                        child: Text(
                          figure.value,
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
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: TextButton(
              onPressed: () => setState(() => _method = !_method),
              child: Text(strings('insights.how')),
            ),
          ),
          if (_method)
            Text(
              prose(insight.method),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
        ],
      ),
    );
  }
}
