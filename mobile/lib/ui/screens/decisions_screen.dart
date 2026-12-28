/// My decisions — قراراتي. V3 §29 on the handset.
///
/// The findings an owner saved or gave themselves a date for. What is kept is the finding's
/// identity, not its figures, and the screen says so in the server's own words: opening one
/// measures the period again, so nothing here is a stale copy of a number.
///
/// Two orderings that are not cosmetic. The dated follow-ups come first, soonest first, with
/// the overdue ones marked — those are the only rows on the screen that are asking for
/// something today. A follow-up with no date sits after them rather than among them, because
/// "come back to this sometime" is not "you are late".
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/decisions.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/signs.dart';
import '../widgets/motion.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';

class DecisionsScreen extends StatefulWidget {
  const DecisionsScreen({super.key, required this.auth, this.today});

  final AuthController auth;

  /// Injected by the tests so "overdue" is a fixed question rather than a question about the
  /// day the suite happens to run.
  final DateTime? today;

  @override
  State<DecisionsScreen> createState() => _DecisionsScreenState();
}

class _DecisionsScreenState extends State<DecisionsScreen> {
  final _view = GlobalKey<AsyncViewState<DecisionBook>>();

  Future<void> _forget(SavedDecision decision) async {
    final strings = Strings.of(context);
    final messenger = ScaffoldMessenger.of(context);

    try {
      await widget.auth.intelligence.forget(decision.id);
      if (!mounted) return;
      messenger.showSnackBar(SnackBar(content: Text(strings('decisions.removed'))));
      await _view.currentState?.refresh();
    } on ApiException catch (cause) {
      if (!mounted) return;
      messenger.showSnackBar(SnackBar(content: Text(cause.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: Text(strings('decisions.title'))),
      body: AsyncView<DecisionBook>(
        key: _view,
        load: widget.auth.intelligence.decisions,
        builder: (context, book, state) =>
            // The business day, not the handset's. A reader in London at 22:00 is already on
            // tomorrow by their phone's clock, so a follow-up due tomorrow was marked
            // overdue — and a reader west of the business is told the opposite. The business
            // timezone is the one the server resolves "today" in, and whether a decision is
            // late is a fact about the business, not about where the phone is.
            _Body(
              book: book,
              today: widget.today ?? Formats.toBusiness(DateTime.now()),
              onForget: _forget,
            ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({required this.book, required this.today, required this.onForget});

  final DecisionBook book;
  final DateTime today;
  final Future<void> Function(SavedDecision) onForget;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.muted);

    if (book.decisions.isEmpty) {
      return StateBlock(
        state: LoadState.empty,
        title: strings('decisions.emptyTitle'),
        body: strings('decisions.emptyBody'),
      );
    }

    final followUps = book.followUps;
    final saved = book.saved;

    return ListView(
      padding: pageRoom(context),
      children: [
        Text(strings('decisions.subtitle'), style: small),

        // The server's own sentence about what is kept and what is measured afresh.
        if (book.noteText(arabic) case final String note) ...[
          const SizedBox(height: 10),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              UprightIcon(Signs.history, size: 15, color: colors.subtle),
              const SizedBox(width: 6),
              Expanded(child: Text(note, style: small)),
            ],
          ),
        ],

        // The rows that are asking for something today, before the rows that are not.
        if (followUps.isNotEmpty) ...[
          const SizedBox(height: 18),
          Text(strings('decisions.followUp'), style: theme.textTheme.titleSmall),
          const SizedBox(height: 8),
          for (final (index, decision) in followUps.indexed)
            PanelReveal(
              index: index,
              child: Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: _Decision(decision: decision, today: today, onForget: onForget),
              ),
            ),
        ],

        if (saved.isNotEmpty) ...[
          const SizedBox(height: 14),
          Text(strings('decisions.saved'), style: theme.textTheme.titleSmall),
          const SizedBox(height: 8),
          for (final (index, decision) in saved.indexed)
            PanelReveal(
              index: index,
              child: Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: _Decision(decision: decision, today: today, onForget: onForget),
              ),
            ),
        ],
      ],
    );
  }
}

class _Decision extends StatelessWidget {
  const _Decision({required this.decision, required this.today, required this.onForget});

  final SavedDecision decision;
  final DateTime today;
  final Future<void> Function(SavedDecision) onForget;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.muted);
    final overdue = decision.isOverdue(today);

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // The chip carries a whole date, so it takes its own line as soon as the two stop
          // fitting rather than pushing the heading off the edge.
          FigureRow(
            start: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  strings.or('insights.kind.${decision.kind}', decision.kind),
                  style: theme.textTheme.titleSmall,
                ),
                if (decision.subjectName case final String name) ...[
                  const SizedBox(height: 2),
                  Text(name, style: small),
                ],
              ],
            ),
            // A date in a word as well as a colour: overdue, due, or never due at all.
            end: decision.isFollowUp
                ? StatusChip(
                    switch ((decision.hasDate, overdue)) {
                      (false, _) => strings('decisions.noDate'),
                      (true, true) => strings('decisions.overdue', {
                        'on': formats.date(decision.followUpOn!),
                      }),
                      (true, false) => strings('decisions.due', {
                        'on': formats.date(decision.followUpOn!),
                      }),
                    },
                    tone: switch ((decision.hasDate, overdue)) {
                      (false, _) => colors.muted,
                      (true, true) => PremierColors.of(context).negative,
                      (true, false) => PremierColors.of(context).info,
                    },
                  )
                : StatusChip(strings('decisions.saved'), tone: PremierColors.of(context).brand),
          ),

          if (decision.note case final String note) ...[
            const SizedBox(height: 8),
            Text(note, style: theme.textTheme.bodyMedium),
          ],

          if (decision.periodStart != null && decision.periodEnd != null) ...[
            const SizedBox(height: 8),
            Text(
              // Each end in a first-strong isolate, never a left-to-right one: the
              // month name is already in the reader's language, and forcing the run left
              // to right throws the day number past the year. See targets_screen.dart.
              '${isolated(formats.date(decision.periodStart!))}'
              ' – '
              '${isolated(formats.date(decision.periodEnd!))}',
              style: small,
            ),
          ],

          const SizedBox(height: 8),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: TextButton(
              onPressed: () => onForget(decision),
              child: Text(strings('decisions.forget')),
            ),
          ),
        ],
      ),
    );
  }
}
