/// The closing of one period: how it stands and what comes next, then everything it stands on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart' show Decimal;
import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show InWindow;
import 'closing_acts.dart';
import 'closing_figures.dart';
import 'closing_past.dart';
import 'closing_signing.dart';
import 'closing_work.dart';
import 'law_pieces.dart' show IfAny;
import 'paper_pieces.dart';

const _views = ['work', 'figures', 'documents', 'signing', 'history'];

class ClosingPeriodScreen extends StatelessWidget {
  const ClosingPeriodScreen({super.key, required this.desk, required this.id, this.view});

  final Desk desk;
  final int id;

  /// The part of it to open on, as an address names it.
  final String? view;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.closing.title'),
      load: () => desk.closing.period(id),
      words: () async => const {},
      notFound: (
        title: strings('legal.closing.notHere'),
        body: strings('legal.closing.notHereBody'),
      ),
      open: (other) => ClosingPeriodScreen(desk: desk, id: other),
      hasSides: true,
      regions: (context, one, _) {
        final disclaimer = mapOf(mapOf(one['readiness'])['disclaimer']);
        final caution = inLanguage(strings, disclaimer['en'], disclaimer['ar']);
        Widget lead(Cuts? grip) => _Standing(one, grip: grip);
        final acts = ClosingActs(context, desk, one);
        // A period that is signed waits for nobody: without an act there is no turn to speak of.
        final turn = _Turn.isThere(acts) ? (Cuts? grip) => _Turn(acts, grip: grip) : null;

        return [
          // In a window what is known of the period stands under whichever of the two is the shorter.
          InWindow(
            (isWide) => isWide
                ? Gripping(above: lead, below: turn, beneath: [_Known(one)])
                : HeldTogether(above: lead, below: turn),
          ),
          InWindow(
            (isWide) => _Parts(
              desk: desk,
              one: one,
              start: view,
              known: isWide
                  ? caution == null
                        ? null
                        : Tile(child: ProseText(caution, style: context.type.bodySmall))
                  : _Known(one, caution: caution),
            ),
          ),
        ];
      },
    );
  }
}

String _dayIn(BuildContext context, Object? on) => isolated(formatsOf(context).date('${on ?? ''}'));

/// How the closing stands and why, over the three parts of it with who holds each.
class _Standing extends StatelessWidget {
  const _Standing(this.one, {this.grip});

  final Json one;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final readiness = mapOf(one['readiness']);
    final waiting = mapOrNull(one['waiting']);
    final said = _Said(strings, one, (on) => _dayIn(context, on));
    // What holds it is counted in the piece under it.
    final why = waiting != null
        ? said.asked(waiting)
        : readiness['state'] == 'blocked'
        ? null
        : said.why();

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(
              periodName(strings, one),
              about: inLanguage(strings, one['company'], one['company_ar']),
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Text(
                  strings('legal.closing.state.${standingName(readiness)}'),
                  style: FigureSize.high
                      .words(context)
                      .copyWith(
                        color: switch (readinessSignal(readiness['state'])) {
                          Signal.danger => context.hues.coral.ink,
                          Signal.positive => context.hues.teal.ink,
                          _ => null,
                        },
                      ),
                ),
                for (final words in [?why, ...said.notes()])
                  ProseText(words, style: context.type.bodyMedium),
              ],
            ),
            _Way(one),
            AboveGrip(grip),
          ],
        ),
      ),
    );
  }
}

/// The three parts of a closing in their order: whole where one is done, on the signal where it stands now. Under each who did it, who was
/// named for it, or how many could do it.
class _Way extends StatelessWidget {
  const _Way(this.one);

  final Json one;

  String _who(BuildContext context, Strings strings, Json part) {
    final did = [for (final row in rowsOf(part['done_by'])) row['name']];
    final isDone = part['state'] == 'done';

    if (did.isNotEmpty) {
      // One name of two is no approval yet, and is said as the first of them.
      return part['step'] == 'approve' && !isDone
          ? strings('legal.closing.parts.first', {'names': someOf(strings, did)})
          : someOf(strings, did);
    }
    // What is behind the period waits for nobody: who could have done it is no answer to who did.
    if (isDone) return strings('legal.closing.parts.state.done');
    if (part['named'] case final name?) return named(name);
    final could = listOf(part['could']).length;

    return could == 0
        ? strings('legal.closing.turn.nobody')
        : strings('legal.closing.parts.open', {'n': isolated(formatsOf(context).count(could))});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final parts = rowsOf(one['steps']);
    Widget part(Json row) => Semantics(
      label: row['state'] == 'now' ? null : strings('legal.closing.parts.state.${row['state']}'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          Text.rich(
            TextSpan(
              text: strings('legal.closing.parts.${row['step']}'),
              children: [
                // The stretch on the signal is not the only one to say it.
                if (row['state'] == 'now')
                  TextSpan(
                    text: '  ${strings('legal.closing.parts.state.now')}',
                    style: context.type.bodySmall?.copyWith(color: context.hues.lime.ink),
                  ),
              ],
            ),
            style: context.type.titleSmall,
          ),
          NameText(
            _who(context, strings, row),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
        ],
      ),
    );

    return InHue(
      (hues) => hues.teal,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            WayMarks([
              for (final row in parts)
                switch (row['state']) {
                  'done' => 'done',
                  'now' => 'now',
                  _ => 'open',
                },
            ]),
            if (Gripping.isFor(context))
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [for (final row in parts) Expanded(child: part(row))],
              )
            else
              for (final row in parts) part(row),
          ],
        ),
      ),
    );
  }
}

/// What comes next: the act that is this reader's with what follows from it, else what holds the period, and whose turn it is.
class _Turn extends StatelessWidget {
  const _Turn(this.acts, {this.grip});

  static bool isThere(ClosingActs acts) =>
      acts.one['next'] != null ||
      acts.next != null ||
      acts.others.isNotEmpty ||
      rowsOf(mapOf(acts.one['readiness'])['holding_the_close']).isNotEmpty;

  final ClosingActs acts;
  final Cuts? grip;

  /// What the page calls each thing that can hold a close.
  static const _kinds = {
    'checklist_item_outstanding': 'work.checklist',
    'missing_data_unanswered': 'missing.title',
    'adviser_request_unanswered': 'advice.title',
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final one = acts.one;
    final next = acts.next;
    final others = acts.others;
    final turn = mapOrNull(one['next']);
    final whose = listOf(turn?['who']);
    // Where this reader has the next act, that leads, and what still holds the period stands in its parts.
    final holds = next == null
        ? rowsOf(mapOf(one['readiness'])['holding_the_close'])
        : const <Json>[];
    final kinds = <String, int>{};
    for (final hold in holds) {
      kinds.update(_kinds['${hold['reason']}'] ?? 'work.books', (n) => n + 1, ifAbsent: () => 1);
    }
    final who = turn == null
        ? null
        : whose.isEmpty
        ? strings('legal.closing.turn.nobody')
        : someOf(strings, whose);
    final what = turn == null
        ? null
        : strings('legal.closing.turn.${whose.isEmpty ? 'nobodyNote' : turn['act']}');

    return Tile(
      rank: next == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              // A signed period is nobody's turn: what opening it again takes stands over that act.
              child: turn == null && holds.isEmpty
                  ? ProseText(
                      strings('legal.closing.signing.reopenBody'),
                      style: context.type.bodyMedium,
                    )
                  : Headline(
                      strings(holds.isEmpty ? 'legal.closing.turn.label' : 'legal.closing.holds'),
                    ),
            ),
            if (holds.isEmpty && who != null) ProseText(who, style: context.type.titleSmall),
            if (holds.isNotEmpty) ...[
              Text(
                strings.plural('legal.closing.why.holding', holds.length),
                style: FigureSize.head.words(context),
              ),
              InHue(
                (hues) => hues.coral,
                child: Bars([
                  for (final MapEntry(:key, :value) in kinds.entries)
                    Bar(strings('legal.closing.$key'), Decimal.tryParse('$value')),
                ], most: holds.length.toDouble()),
              ),
            ] else if (what != null)
              Text(what, style: FigureSize.head.words(context)),
            if (holds.isNotEmpty && who != null)
              ProseText(
                whose.isEmpty
                    ? '${strings('legal.closing.turn.label')}: $who\n$what'
                    : together(strings, [
                        '${strings('legal.closing.turn.label')}: $who',
                        amidLine(what),
                      ]),
                style: context.type.bodyMedium,
              ),
            if (next != null || others.isNotEmpty)
              ActRow([?next, ...others], done: (_) => RecordPage.of(context).again()),
          ],
        ),
      ),
    );
  }
}

/// What is known of the period besides: the filing it is for, its version, who was named to review it, and who opened it.
class _Known extends StatelessWidget {
  const _Known(this.one, {this.caution});

  final Json one;
  final String? caution;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final filing = mapOrNull(one['next_filing']);
    final version = (one['version'] as num?)?.toInt() ?? 1;
    final reviewer = mapOrNull(mapOf(mapOf(one['readiness'])['approval'])['reviewer']);
    final opened = _dayIn(context, one['opened_at']);

    return RowPanel(
      foot: caution == null ? null : ProseText(caution!, style: context.type.bodySmall),
      children: [
        if (filing != null)
          EntryRow(
            name: strings('legal.closing.filing'),
            about: inLanguage(strings, filing['title'], filing['title_ar'])?.ifAny,
            figureText: _dayIn(context, filing['due_on']),
          ),
        if (version > 1)
          EntryRow(
            name: strings('legal.closing.versions.label'),
            figureText: formatsOf(context).count(version),
          ),
        EntryRow(
          name: strings('legal.closing.signing.reviewer'),
          about: reviewer == null
              ? strings('legal.closing.signing.nobody')
              : named(reviewer['name']),
        ),
        EntryRow(
          name: strings('legal.closing.opened'),
          about: one['opened_by'] == null
              ? opened
              : strings('legal.closing.openedBy', {
                  'name': named(one['opened_by']),
                  'date': opened,
                }),
        ),
      ],
    );
  }
}

/// How a period stands, in the sentences both clients say of it.
class _Said {
  _Said(this.strings, this.one, this.day)
    : readiness = mapOf(one['readiness']),
      waiting = mapOrNull(one['waiting']);

  final Strings strings;
  final Json one;
  final String Function(Object? on) day;
  final Json readiness;
  final Json? waiting;

  String _why(String key, [Json? args]) => strings('legal.closing.why.$key', args);
  String _typed(Object? words) => written('${words ?? ''}');

  Json _by(Json? row, [String who = 'decided_by', String when = 'decided_at']) => {
    'name': named(row?[who]),
    'date': day(row?[when]),
  };

  String _holding() =>
      strings.plural('legal.closing.why.holding', listOf(readiness['holding_the_close']).length);

  /// Who approved it: one name, or the two that a year takes.
  String _approvedBy(Json standing) => switch (mapOrNull(standing['second'])) {
    final second? => _why('approvedByTwo', {
      'name': named(standing['decided_by']),
      'other': named(second['decided_by']),
      'date': day(second['decided_at']),
    }),
    null => _why('approved', _by(standing)),
  };

  String? why() {
    final standing = mapOf(mapOf(readiness['approval'])['standing']);

    return switch (standingName(readiness)) {
      'blocked' => _holding(),
      'ready_for_review' => _why('ready'),
      'review_recorded' => _why('reviewed', _by(standing)),
      'approval_recorded' => _approvedBy(standing),
      'approval_invalidated' => _why('invalidated', _by(undoneBy(readiness))),
      'review_invalidated' => _why('reviewInvalidated', _by(undoneBy(readiness))),
      _ => null,
    };
  }

  /// What is asked now, or which name of two is there already.
  String asked(Json request) {
    final by = _by(request, 'requested_by', 'requested_at');
    final first = _by(mapOrNull(request['first_signed']), 'by', 'at');

    return switch (request['stage']) {
      'review' => _why('askedReview', by),
      'second_approval' => _why('askedSecond', first),
      'reopening' => _why('askedReopening', {...by, 'reason': _typed(request['because'])}),
      'second_reopening' => _why('askedSecondReopening', first),
      _ => _why('askedApproval', by),
    };
  }

  /// What a reader has to know besides: why this one is not theirs, what was undone and by whom, what
  /// it is closed without, and why it is being worked on again.
  List<String> notes() {
    final refusal = waiting?['may_decide'] == true ? null : mapOrNull(waiting?['why_not']);
    final undone = waiting == null ? takenBackLast(readiness) : null;
    final last = chainOf(readiness).firstOrNull;
    final ended = readiness['state'] == 'approval_invalidated'
        ? mapOrNull(rowsOf(one['versions']).firstOrNull?['ended'])
        : null;
    final without = rowsOf(readiness['accepted_as_missing']).length;
    final wanted = rowsOf(readiness['exceptions']).where((row) => row['state'] == 'asked').length;

    return [
      if (waiting?['overtaken'] == true) _why('overtaken'),
      // Whose it is stands beside it.
      ?inLanguage(strings, refusal?['en'], refusal?['ar']),
      if (undone != null)
        _why('takenBack', {
          'name': named(mapOf(undone['taken_back'])['by']),
          'signer': named(undone['decided_by']),
          'date': day(mapOf(undone['taken_back'])['at']),
          'reason': _typed(mapOf(undone['taken_back'])['why']),
        }),
      if (ended?['because'] == 'exception_ended') ?inLanguage(strings, ended!['en'], ended['ar']),
      if (without > 0) strings.plural('legal.closing.why.accepted', without),
      if (wanted > 0) strings.plural('legal.closing.why.exceptionWaits', wanted),
      if (waiting != null && readiness['state'] == 'blocked') _holding(),
      if (waiting == null && last?['status'] == 'rejected' && coversTheFigures(last!))
        _why('sentBack', {..._by(last), 'reason': _typed(last['note'])}),
      if (one['status'] != 'approved' && one['reopened_at'] != null)
        _why('reopened', {'date': day(one['reopened_at']), 'reason': _typed(one['reopen_reason'])}),
    ];
  }
}

/// The parts of a closing, one at a time.
class _Parts extends StatefulWidget {
  const _Parts({required this.desk, required this.one, required this.known, this.start});

  final Desk desk;
  final Json one;

  /// Of every part alike: last on a phone, beside its rows in a window.
  final Widget? known;
  final String? start;

  @override
  State<_Parts> createState() => _PartsState();
}

class _PartsState extends State<_Parts> {
  late String _view = _views.contains(widget.start) ? widget.start! : _views.first;

  void _show(String view) => setState(() => _view = view);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (desk, one, beside) = (widget.desk, widget.one, [?widget.known]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // All five in sight: what waits may lie in the last of them.
        Semantics(
          container: true,
          label: strings('legal.closing.view.label'),
          child: Wrap(
            spacing: Space.one,
            runSpacing: Space.one,
            children: [
              for (final view in _views)
                Choice(
                  strings('legal.closing.view.$view'),
                  isOn: view == _view,
                  onChange: (_) => _show(view),
                ),
            ],
          ),
        ),
        switch (_view) {
          'figures' => ClosingFigures(desk: desk, one: one, beside: beside),
          'documents' => ClosingPapers(desk: desk, one: one, beside: beside),
          'signing' => ClosingSignatures(desk: desk, one: one, beside: beside),
          'history' => ClosingPast(desk: desk, one: one, beside: beside),
          _ => ClosingWork(desk: desk, one: one, onFigures: () => _show('figures'), beside: beside),
        },
      ],
    );
  }
}
