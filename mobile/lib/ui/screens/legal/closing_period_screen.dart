/// The closing of one period: how it stands and what comes next, then everything it stands on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'closing_figures.dart';
import 'closing_past.dart';
import 'closing_signing.dart';
import 'closing_work.dart';
import 'market_pieces.dart' show StandingLead;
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
      next: (context, one, _) => ClosingActs(context, desk, one).next,
      regions: (context, one, _) {
        final disclaimer = mapOf(mapOf(one['readiness'])['disclaimer']);

        return [
          RecordHead(
            title: periodName(strings, one),
            lines: [inLanguage(strings, one['company'], one['company_ar'])],
          ),
          _Standing(desk: desk, one: one),
          _Parts(desk: desk, one: one, start: view),
          ProseText(
            inLanguage(strings, disclaimer['en'], disclaimer['ar']) ?? '',
            style: Theme.of(context).textTheme.bodySmall,
          ),
        ];
      },
    );
  }
}

/// How the closing stands and why, in one sentence, and whose turn it is.
class _Standing extends StatelessWidget {
  const _Standing({required this.desk, required this.one});

  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final readiness = mapOf(one['readiness']);
    final approval = mapOf(readiness['approval']);
    final waiting = mapOrNull(one['waiting']);
    final state = '${readiness['state']}';
    final others = ClosingActs(context, desk, one).others;
    final turn = mapOrNull(one['next']);
    final whose = listOf(turn?['who']);
    final filing = mapOrNull(one['next_filing']);
    final version = (one['version'] as num?)?.toInt() ?? 1;
    String day(Object? on) => isolated(formats.date('${on ?? ''}'));
    final said = _Said(strings, one, day);

    return StandingLead(
      label: strings('legal.closing.state.label'),
      standing: strings('legal.closing.state.${standingName(readiness)}'),
      signal: readinessSignal(state),
      why: waiting == null ? said.why() : said.asked(waiting),
      notes: said.notes(),
      facts: [
        if (turn != null)
          Fact(
            strings('legal.closing.turn.label'),
            whose.isEmpty ? strings('legal.closing.turn.nobody') : someOf(strings, whose),
            note: strings('legal.closing.turn.${whose.isEmpty ? 'nobodyNote' : turn['act']}'),
          ),
        if (filing != null)
          Fact(
            strings('legal.closing.filing'),
            day(filing['due_on']),
            note: inLanguage(strings, filing['title'], filing['title_ar']),
          ),
        if (version > 1)
          Fact(strings('legal.closing.versions.label'), isolated(formats.count(version))),
        switch (mapOrNull(approval['reviewer'])) {
          final reviewer? => Fact(
            strings('legal.closing.signing.reviewer'),
            named(reviewer['name']),
          ),
          null => Fact(
            strings('legal.closing.signing.reviewer'),
            strings('legal.closing.signing.nobody'),
            quiet: true,
          ),
        },
        Fact(
          strings('legal.closing.opened'),
          one['opened_by'] == null
              ? day(one['opened_at'])
              : strings('legal.closing.openedBy', {
                  'name': named(one['opened_by']),
                  'date': day(one['opened_at']),
                }),
        ),
        if (others.isNotEmpty) ActRow(others),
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
  const _Parts({required this.desk, required this.one, this.start});

  final Desk desk;
  final Json one;
  final String? start;

  @override
  State<_Parts> createState() => _PartsState();
}

class _PartsState extends State<_Parts> {
  late String _view = _views.contains(widget.start) ? widget.start! : _views.first;

  void _show(String? view) {
    if (view != null) setState(() => _view = view);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ChoiceMenu<String>(
          // The menu keeps what it was opened with, and another part may have been chosen since.
          key: ValueKey(_view),
          value: _view,
          label: strings('legal.closing.view.label'),
          choices: [for (final view in _views) (view, strings('legal.closing.view.$view'))],
          onChanged: _show,
        ),
        switch (_view) {
          'figures' => ClosingFigures(desk: widget.desk, one: widget.one),
          'documents' => ClosingPapers(desk: widget.desk, one: widget.one),
          'signing' => ClosingSignatures(desk: widget.desk, one: widget.one),
          'history' => ClosingPast(desk: widget.desk, one: widget.one),
          _ => ClosingWork(desk: widget.desk, one: widget.one, onFigures: () => _show('figures')),
        },
      ],
    );
  }
}
