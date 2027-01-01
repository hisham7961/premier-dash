/// What is left of one closing: what the books themselves still need, the steps, what other people were
/// asked for, and what it may be closed without.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'closing_advice.dart';
import 'closing_exceptions.dart';
import 'common_asks.dart' show today;
import 'compliance_pieces.dart' show StateChip;
import 'market_pieces.dart' show NothingYet, RecordRow;
import 'paper_pieces.dart';
import 'signing_pieces.dart' show askOver;
import 'work_pieces.dart';

class ClosingWork extends StatelessWidget {
  const ClosingWork({super.key, required this.desk, required this.one, required this.onFigures});

  final Desk desk;
  final Json one;

  /// Shows the checks behind what the books need.
  final VoidCallback onFigures;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final readiness = mapOf(one['readiness']);
    final books = heldByTheBooks(readiness);
    final since = rowsOf(readiness['noticed_since_approval']);
    String said(String key) => strings('legal.closing.work.$key');
    Widget reason(Json hold) =>
        NothingYet(inLanguage(strings, hold['detail'], hold['detail_ar']) ?? '');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (books.isNotEmpty)
          Panel(
            title: said('books'),
            note: said('booksNote'),
            rows: [for (final hold in books) reason(hold)],
            foot: LinkText(said('seeChecks'), onTap: onFigures),
          ),
        if (since.isNotEmpty)
          Panel(title: said('since'), rows: [for (final hold in since) reason(hold)]),
        _Steps(desk: desk, one: one, onFigures: onFigures),
        _Missing(desk: desk, one: one),
        if (ClosingAdvice.isThere(one)) ClosingAdvice(desk: desk, one: one),
        if (ClosingExceptions.isThere(one)) ClosingExceptions(desk: desk, one: one),
      ],
    );
  }
}

class _Steps extends StatelessWidget {
  const _Steps({required this.desk, required this.one, required this.onFigures});

  final Desk desk;
  final Json one;
  final VoidCallback onFigures;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final count = formatsOf(context).count;
    final checklist = mapOf(mapOf(one['readiness'])['checklist']);
    final steps = rowsOf(checklist['items']);
    final retired = rowsOf(checklist['retired']);

    final done = [
      for (final step in steps)
        if (step['complete'] == true) step,
    ];
    final open = [
      for (final step in steps)
        if (step['complete'] != true) step,
    ];
    final acts = ClosingActs(context, desk, one);
    String did(Json step) => strings('legal.closing.work.doneBy', {
      'name': named(step['completed_by']),
      'date': isolated(formatsOf(context).date('${step['completed_at'] ?? ''}')),
    });
    final all = {for (final step in done) did(step)};
    // Done by one person on one day, they say so once.
    final once = all.length == 1 ? all.single : null;

    return Tile(
      title: strings('legal.closing.work.checklist'),
      about: [
        strings('legal.closing.work.progress', {
          'done': isolated(count(done.length)),
          'all': isolated(count(steps.length)),
        }),
        if (open.isEmpty) ?once,
      ].join('\n'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          InHue(
            (hues) => hues.teal,
            child: Dots(done: done.length, of: steps.length),
          ),
          for (final step in open) _Step(step, acts: acts, onFigures: onFigures),
          if (open.isEmpty)
            for (final step in done)
              _Step(step, acts: acts, onFigures: onFigures, isSaidOnce: once != null)
          else if (done.isNotEmpty)
            FoldRow(
              name: strings('legal.closing.work.done'),
              about: once,
              figureText: count(done.length),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final step in done)
                    _Step(step, acts: acts, onFigures: onFigures, isSaidOnce: once != null),
                ],
              ),
            ),
          if (retired.isNotEmpty)
            FoldRow(
              name: strings('legal.closing.work.retired'),
              figureText: count(retired.length),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  for (final step in retired)
                    ProseText(
                      inLanguage(strings, step['label'], step['label_ar']) ?? '${step['key']}',
                      style: context.type.bodyMedium,
                    ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// One step: whether it is done, by whom, and what shows it. Pressing it marks it as done, or takes
/// that back. One the checks still speak against leads to them instead.
class _Step extends StatelessWidget {
  const _Step(this.step, {required this.acts, required this.onFigures, this.isSaidOnce = false});

  /// Who did it and when stands once over all of them.
  final bool isSaidOnce;

  final Json step;
  final ClosingActs acts;
  final VoidCallback onFigures;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final small = theme.textTheme.bodySmall;
    final done = step['complete'] == true;
    final may = listOf(mapOf(acts.one['may'])['steps']).contains(step['key']);
    final held = mapOrNull(step['held_by']);

    return PanelRow(
      onTap: may && (done || held == null)
          ? () => askOver(context, done ? acts.undo(step) : acts.complete(step))
          : null,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(
              padding: const EdgeInsets.only(top: 1),
              child: Icon(
                done ? Signs.checkCircle : Signs.circle,
                size: 20,
                color: done ? colors.positive : colors.muted,
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 3,
                children: [
                  Text(
                    inLanguage(strings, step['label'], step['label_ar']) ?? '',
                    style: theme.textTheme.titleMedium?.copyWith(fontSize: TypeStep.two),
                  ),
                  if (!done || !isSaidOnce)
                    ProseText(
                      done
                          ? strings('legal.closing.work.doneBy', {
                              'name': named(step['completed_by']),
                              'date': isolated(
                                formatsOf(context).date('${step['completed_at'] ?? ''}'),
                              ),
                            })
                          : inLanguage(strings, step['evidence'], step['evidence_ar']) ?? '',
                      style: small,
                    ),
                  if (step['evidence_reference'] case final reference?)
                    ProseText(
                      strings('legal.closing.work.evidence', {'what': named(reference)}),
                      style: small,
                    ),
                  if (step['note'] case final note? when '$note'.trim().isNotEmpty)
                    QuoteText('$note'),
                  if (!done && step['blocking'] != true)
                    ProseText(strings('legal.closing.work.optional'), style: small),
                  if (held != null)
                    SaidText((
                      text: strings('legal.closing.work.heldBy', {
                        'what': inLanguage(strings, held['detail'], held['detail_ar']) ?? '',
                      }),
                      tone: Urgency.danger,
                    )),
                  if (may && !done && held != null)
                    LinkText(strings('legal.closing.work.seeChecks'), onTap: onFigures),
                ],
              ),
            ),
          ],
        ),
      ],
    );
  }
}

/// What somebody else has to send before the period can be closed, and what they answered.
///
/// Asked of a colleague, it is a task on their list. They answer it here themselves, whatever else they
/// may do on the period. What a bank or a supplier sends is written down by whoever prepares it.
class _Missing extends StatelessWidget {
  const _Missing({required this.desk, required this.one});

  final Desk desk;
  final Json one;

  /// What is still waited for comes first, the nearest day on top.
  static String _order(Json row) =>
      '${row['status'] == 'open' ? 0 : 1}${row['due_on'] ?? '9999-12-31'}';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = ClosingActs(context, desk, one);
    final may = mapOf(one['may'])['work'] == true;
    final rows = [...rowsOf(mapOf(one['readiness'])['missing_data'])]
      ..sort((a, b) => _order(a).compareTo(_order(b)));

    return Panel(
      title: strings('legal.closing.missing.title'),
      rows: [
        if (rows.isEmpty) NothingYet(strings('legal.closing.missing.none')),
        for (final row in rows) _question(context, strings, acts, row),
      ],
      foot: may ? ActRow([acts.askFor]) : null,
    );
  }

  Widget _question(BuildContext context, Strings strings, ClosingActs acts, Json row) {
    String said(String key, [Json? args]) => strings('legal.closing.missing.$key', args);
    String day(Object? on) => isolated(formatsOf(context).date('${on ?? ''}'));
    final open = row['status'] == 'open';
    final holds = open && row['blocking'] == true;
    final due = open ? row['due_on'] as String? : null;
    final late = due != null && due.compareTo(today) < 0;
    final title = inLanguage(strings, row['subject'], row['subject_ar']) ?? '';
    final work = mapOf(row['work']);
    final can = [...acts.settle(row), ?handOn(strings, desk.auth, work['hand_on'], title: title)];

    return RecordRow(
      title: title,
      end: StateChip(
        holds ? said('holds') : said('state.${row['status']}'),
        switch (row['status']) {
          'open' => holds ? Signal.danger : Signal.warning,
          'answered' => Signal.positive,
          _ => Signal.none,
        },
      ),
      lines: [
        said('neededFor', {
          'what': written(inLanguage(strings, row['affects'], row['affects_ar']) ?? ''),
        }),
        if (row['asked_of'] ?? row['requested_from'] case final who?)
          said('askedOf', {'who': named(who)}),
        if (work['stopped_because'] case final String why)
          strings('legal.inbox.stopped', {'reason': written(why)}),
        if (due != null && !late) said('neededBy', {'date': day(due)}),
        if (row['answered_by'] != null)
          said('recordedBy', {'name': named(row['answered_by']), 'date': day(row['answered_at'])}),
      ],
      children: [
        if (late) SaidText((text: said('late', {'date': day(due)}), tone: Urgency.danger)),
        if (saidOf(strings, row['why_not']) case final why?)
          SaidText((text: why, tone: Urgency.danger)),
        if (row['answer'] case final answer? when '$answer'.trim().isNotEmpty) QuoteText('$answer'),
        if (can.isNotEmpty) ActRow(can, done: (answer) => workDone(context, answer)),
      ],
    );
  }
}
