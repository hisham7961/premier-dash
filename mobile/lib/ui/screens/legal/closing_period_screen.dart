/// The closing of one period: how it stands and what comes next, then everything it stands on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'closing_figures.dart';
import 'closing_signing.dart';
import 'closing_work.dart';
import 'market_pieces.dart' show StandingLead;
import 'paper_pieces.dart';

const _views = ['work', 'figures', 'documents', 'signing'];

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
          RecordHead(title: periodName(strings, one), lines: ['${one['company']}']),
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

/// How the closing stands and why, in one sentence.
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
    final chain = rowsOf(approval['chain']);
    final waiting = mapOrNull(one['waiting']);
    final holds = listOf(readiness['holding_the_close']).length;
    final state = '${readiness['state']}';
    final others = ClosingActs(context, desk, one).others;

    String day(Object? on) => isolated(formats.date('${on ?? ''}'));
    String why(String key, [Json? args]) => strings('legal.closing.why.$key', args);
    Json by(Json? row, [String who = 'decided_by', String when = 'decided_at']) => {
      'name': named(row?[who]),
      'date': day(row?[when]),
    };
    String holding() => strings.plural('legal.closing.why.holding', holds);

    // The approval a later change undid, which is no longer the one that stands.
    final undone = chain
        .where((row) => '${row['operation']}'.endsWith('approve') && row['status'] == 'approved')
        .firstOrNull;
    final last = chain.firstOrNull;
    final filing = mapOrNull(one['next_filing']);

    return StandingLead(
      label: strings('legal.closing.state.label'),
      standing: strings('legal.closing.state.$state'),
      signal: readinessSignal(state),
      why: waiting != null
          ? why(
              waiting['stage'] == 'review' ? 'askedReview' : 'askedApproval',
              by(waiting, 'requested_by', 'requested_at'),
            )
          : switch (state) {
              'blocked' => holding(),
              'ready_for_review' => why('ready'),
              'review_recorded' => why('reviewed', by(mapOf(approval['standing']))),
              'approval_recorded' => why('approved', by(mapOf(approval['standing']))),
              'approval_invalidated' => why('invalidated', by(undone ?? last)),
              _ => null,
            },
      notes: [
        if (waiting?['overtaken'] == true) why('overtaken'),
        if (waiting != null && state == 'blocked') holding(),
        if (waiting == null && last?['status'] == 'rejected')
          why('sentBack', {...by(last), 'reason': named(last?['note'])}),
        if (one['status'] != 'approved' && one['reopened_at'] != null)
          why('reopened', {'date': day(one['reopened_at']), 'reason': named(one['reopen_reason'])}),
      ],
      facts: [
        if (filing != null)
          Fact(
            strings('legal.closing.filing'),
            day(filing['due_on']),
            note: inLanguage(strings, filing['title'], filing['title_ar']),
          ),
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
              : strings('legal.closing.openedBy', by(one, 'opened_by', 'opened_at')),
        ),
        if (others.isNotEmpty) ActRow(others),
      ],
    );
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
      spacing: 14,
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
          _ => ClosingWork(desk: widget.desk, one: widget.one, onFigures: () => _show('figures')),
        },
      ],
    );
  }
}
