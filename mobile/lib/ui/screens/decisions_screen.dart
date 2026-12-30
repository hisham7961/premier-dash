/// My decisions — قراراتي. V3 §29 on the handset.
///
/// The findings an owner saved or gave themselves a date for. What is kept is the finding's
/// identity, not its figures, and the screen says so in the server's own words: opening one
/// measures the period again, so nothing here is a stale copy of a number.
///
/// The dated follow-ups come first, one at a time and the soonest before the others: those are
/// the only ones that ask for something. A follow-up with no date sits after them rather than
/// among them, because "come back to this sometime" is not "you are late".
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/decisions.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart' show ProseText, ScreenTitle, isolated;
import '../widgets/states.dart';
import 'insights_screen.dart';

class DecisionsScreen extends StatefulWidget {
  const DecisionsScreen({super.key, required this.auth, this.filters, this.today});

  /// Whose figures and which days the findings are read under, for the way there from an empty book.
  final FiltersController? filters;

  final AuthController auth;

  /// Injected by the tests so "overdue" is a fixed question rather than a question about the
  /// day the suite happens to run.
  final DateTime? today;

  @override
  State<DecisionsScreen> createState() => _DecisionsScreenState();
}

class _DecisionsScreenState extends State<DecisionsScreen> {
  final _view = GlobalKey<AsyncViewState<DecisionBook>>();

  /// The findings as they stand now, which is where one is kept from and where a kept one is looked at again.
  VoidCallback? get _findings => switch (widget.filters) {
    final filters? when widget.auth.opensPage('insights') => () async {
      await openPage<void>(context, InsightsScreen(auth: widget.auth, filters: filters));
      if (mounted) await _view.currentState?.refresh();
    },
    _ => null,
  };

  /// True where the server has forgotten it.
  Future<bool> _forget(SavedDecision decision) async {
    final strings = Strings.of(context);
    try {
      await widget.auth.intelligence.forget(decision.id);
      if (!mounted) return false;
      toast(context, strings('decisions.removed'));
      await _view.currentState?.refresh();

      return true;
    } on ApiException catch (cause) {
      if (mounted) toast(context, cause.message);

      return false;
    }
  }

  void _open(SavedDecision decision) {
    final strings = Strings.of(context);
    openSheet<void>(
      context,
      title: strings.or('insights.kind.${decision.kind}', decision.kind),
      about: decision.subjectName,
      fits: true,
      builder: (sheet) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          if (decision.note case final note?) ProseText(note, style: sheet.type.bodyLarge),
          Pairs([
            if (_period(decision) case final period?) (strings('targets.period'), period),
            if (decision.isFollowUp) (strings('decisions.followUp'), _when(decision)),
          ]),
          Act(
            strings('decisions.forget'),
            sign: Signs.trash,
            harms: true,
            isWide: true,
            onPressed: () {
              Navigator.of(sheet).pop();
              _forget(decision);
            },
          ),
        ],
      ),
    );
  }

  Formats get _formats => Formats(Strings.of(context).locale.languageCode);

  // The business day, not the handset's. A reader in London at 22:00 is already on tomorrow by their phone's clock, and
  // whether a decision is late is a fact about the business, not about where the phone is.
  DateTime get _today => widget.today ?? Formats.toBusiness(DateTime.now());

  /// A date in a word: overdue, due, or never due at all.
  String _when(SavedDecision one) => switch ((one.hasDate, one.isOverdue(_today))) {
    (false, _) => Strings.of(context)('decisions.noDate'),
    (true, true) => Strings.of(context)('decisions.overdue', {'on': _formats.date(one.followUpOn)}),
    (true, false) => Strings.of(context)('decisions.due', {'on': _formats.date(one.followUpOn)}),
  };

  // Each end in a first-strong isolate, never a left-to-right one: the month name is already in the reader's language,
  // and forcing the run left to right throws the day number past the year.
  String? _period(SavedDecision one) => one.periodStart == null || one.periodEnd == null
      ? null
      : '${isolated(_formats.date(one.periodStart))} – ${isolated(_formats.date(one.periodEnd))}';

  Widget _row(SavedDecision one) {
    final strings = Strings.of(context);
    final isLate = one.isOverdue(_today);

    return EntryRow(
      name: strings.or('insights.kind.${one.kind}', one.kind),
      about: [?one.subjectName, ?(one.note ?? _period(one))].join('\n'),
      state: one.isFollowUp && one.hasDate
          ? NewsMark(_when(one), news: isLate ? News.critical : News.calm)
          : null,
      goesOn: true,
      onTap: () => _open(one),
    );
  }

  @override
  Widget build(BuildContext context) => CenterLight(
    HouseCenter.overview,
    child: Scaffold(
      appBar: HeadBar(title: ScreenTitle(Strings.of(context)('decisions.title'))),
      body: AsyncView<DecisionBook>(
        key: _view,
        skeleton: const PageShape(),
        load: widget.auth.intelligence.decisions,
        builder: (context, book, state) => _page(context, book),
      ),
    ),
  );

  Widget _page(BuildContext context, DecisionBook book) {
    final strings = Strings.of(context);
    final dated = [
      for (final one in book.followUps)
        if (one.hasDate) one,
    ];
    final undated = [
      for (final one in book.followUps)
        if (!one.hasDate) one,
    ];

    return PageBody(
      hasSides: true,
      cautions: [
        // What is kept and what is measured afresh.
        if (book.decisions.isNotEmpty)
          Caution(
            title: strings('decisions.kept'),
            sign: Signs.history,
            news: News.calm,
            body: strings('decisions.subtitle'),
            points: [?book.noteText(strings.isArabic)],
          ),
      ],
      pieces: [
        if (book.decisions.isEmpty)
          LeadWords(
            strings('decisions.emptyTitle'),
            name: strings('decisions.followUp'),
            about: strings('decisions.emptyBody'),
            // They are kept from the findings, and the way there is the one act of an empty book.
            act: _findings == null
                ? null
                : Act(
                    strings('insights.title'),
                    kind: ActKind.main,
                    after: Signs.onward,
                    onPressed: _findings,
                  ),
          )
        else
          Sides([
            // What asks for something, one at a time and the soonest first.
            if (dated.isNotEmpty)
              Matters(
                key: ValueKey(dated.map((one) => one.id).join(',')),
                // The others are rows under it, each with its day.
                [
                  for (final one in dated.take(1))
                    Matter(
                      key: one.id,
                      kind: _when(one),
                      what: strings.or('insights.kind.${one.kind}', one.kind),
                      why: [
                        ?one.note,
                        _formats.facts([one.subjectName, _period(one)]),
                      ].where((line) => line.isNotEmpty).join('\n'),
                      no: Answer(
                        strings('decisions.forget'),
                        Signs.trash,
                        () => _forget(one),
                        harms: true,
                      ),
                      onOpen: _findings,
                    ),
                ],
                title: strings('decisions.followUp'),
                emptySays: strings('decisions.emptyTitle'),
              ),
            if (dated.length > 1)
              Tile(child: ShortList([for (final one in dated.skip(1)) _row(one)], first: 6)),
            if (undated.isNotEmpty)
              Aside(
                Tile(
                  title: strings('decisions.followUp'),
                  about: strings('decisions.noDate'),
                  child: ShortList([for (final one in undated) _row(one)], first: 6),
                ),
              ),
            if (book.saved.isNotEmpty)
              Aside(
                Tile(
                  title: strings('decisions.saved'),
                  child: ShortList([for (final one in book.saved) _row(one)], first: 6),
                ),
              ),
          ]),
      ],
    );
  }
}
