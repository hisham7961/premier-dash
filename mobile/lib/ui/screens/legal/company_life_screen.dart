/// A company from the decision to form it to the day it is struck off: the work under way step by
/// step, what it still has to end, whose business passed to whom, and everything that happened.
///
/// Read-only on a phone. A step is finished at a desk, with the document that shows it at hand.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'decision_screen.dart';
import 'paper_pieces.dart';

typedef _Read = ({Json life, Json note, List<Json> passed, Json timeline});

class CompanyLifeScreen extends StatelessWidget {
  const CompanyLifeScreen({super.key, required this.desk});

  final CompanyDesk desk;

  Future<_Read> _load() async {
    final (life, passed, timeline) = (
      desk.record.lifecycle(),
      desk.record.successions(),
      desk.record.timeline(),
    );
    await Future.wait([life, passed, timeline]);

    return (
      life: mapOf((await life)['data']),
      note: mapOf(mapOf((await life)['meta'])['note']),
      passed: await passed,
      timeline: await timeline,
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return CompanyPage<_Read>(
      desk: desk,
      title: strings('legal.parts.lifecycle'),
      load: _load,
      regions: (context, read) {
        final cases = rowsOf(read.life['cases']);
        final isClosing =
            read.life['status'] == 'liquidating' ||
            cases.any((one) => one['kind'] == 'dissolution' && one['state'] == 'open');
        final inTheWay = rowsOf(mapOf(read.life['closing'])['registrations']);

        return [
          if (mapOrNull(read.life['formation']) case final formation?)
            _Forming(desk, formation, read.note),
          for (final one in cases)
            if (one['state'] == 'open') CasePanel(one),
          // What a closing waits for is worth reading only while somebody is closing the company.
          if (isClosing && inTheWay.isNotEmpty)
            Panel(
              title: strings('legal.lifecycle.inTheWay'),
              note: strings('legal.lifecycle.inTheWayBody'),
              rows: [
                for (final one in inTheWay)
                  PanelRow(
                    children: [
                      FigureRow(
                        start: Text(
                          isolated(nameOf(strings, one['kind_name']) ?? ''),
                          style: Theme.of(context).textTheme.titleSmall,
                        ),
                        end: Text(isolated('${one['number'] ?? ''}')),
                      ),
                    ],
                  ),
              ],
            ),
          _Timeline(desk, read.timeline),
          if (!desk.isPlanned) _Passed(read.passed),
          for (final one in cases)
            if (one['state'] != 'open') CasePanel(one),
        ];
      },
    );
  }
}

/// What a planned company still needs before it can be entered as one that exists.
class _Forming extends StatelessWidget {
  const _Forming(this.desk, this.formation, this.note);

  final CompanyDesk desk;
  final Json formation;

  /// That following the work forms nothing by itself.
  final Json note;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final decision = mapOrNull(formation['decision']);

    return Panel(
      title: strings('legal.lifecycle.formation'),
      note: textIn(strings, note),
      rows: [
        PanelRow(
          children: [
            if (formation['ready'] == true)
              ProseText(strings('legal.lifecycle.readyToRegister'))
            else
              for (final reason in rowsOf(formation['reasons'])) ProseText(textIn(strings, reason)),
            if (decision != null)
              LinkText(
                strings('legal.decision.open'),
                onTap: () =>
                    openPage<void>(context, DecisionScreen(desk: desk, id: idOf(decision['id']))),
              ),
          ],
        ),
      ],
    );
  }
}

/// Forming a company, or closing it, step by step: who has each step, what shows that it was done,
/// and what it waits for.
class CasePanel extends StatelessWidget {
  const CasePanel(this.one, {super.key});

  /// A row of `cases` from `/legal/entities/{id}/lifecycle`.
  final Json one;

  static const _marks = <String, Mark>{
    'done': Mark.good,
    'refused': Mark.bad,
    'blocked': Mark.bad,
    'in_progress': Mark.info,
    'awaiting_proof': Mark.warning,
  };

  static String? _decision(Strings strings, Json? act) =>
      act == null ? null : decisionTitle(strings, act);

  static RecordRow _step(Strings strings, Json stage) {
    final task = mapOf(stage['task']);
    final settled = stage['is_settled'] == true;
    // Late is what matters about a step that is late, unless something holds it up.
    final late = task['is_late'] == true && !settled && stage['status'] != 'blocked';
    final due = dayIn(strings, task['due_on']);
    final bank = mapOrNull(stage['bank_opening']);
    final registration = mapOrNull(stage['registration']);
    final paper = mapOrNull(stage['evidence']);

    return RecordRow(
      record: stage,
      name: nameOf(strings, stage) ?? '',
      standing: late
          ? (label: strings('legal.lifecycle.late'), mark: Mark.bad)
          : (
              label: nameOf(strings, stage['status_name']) ?? '',
              mark: _marks[stage['status']] ?? Mark.none,
            ),
      about: settled
          ? strings('legal.lifecycle.endedOn', {'on': dayIn(strings, stage['settled_on'])})
          : together(strings, [
              task['owner'] == null ? strings('legal.lifecycle.nobody') : named(task['owner']),
              if (due != null)
                strings(
                  task['is_late'] == true ? 'legal.lifecycle.wasDue' : 'legal.lifecycle.dueOn',
                  {'on': due},
                ),
            ]),
      lines: [
        (label: strings('legal.lifecycle.shownBy'), value: textIn(strings, stage['needs'])),
        (
          label: strings('legal.lifecycle.waitsFor'),
          value: together(strings, [
            for (final before in rowsOf(stage['waits_for'])) nameOf(strings, before),
          ]),
        ),
        if (!settled)
          (label: strings('legal.lifecycle.stoppedBy'), value: task['blocked_reason'] as String?),
        (
          label: strings('legal.record.paper'),
          value: paper?['title_masked'] == true
              ? strings('legal.record.paperWithheld')
              : inLanguage(strings, paper?['title'], paper?['title_ar']),
        ),
        (
          label: strings('legal.record.decision'),
          value: _decision(strings, mapOrNull(stage['decision'])),
        ),
        (
          label: strings('legal.record.registration.title'),
          value: registration == null
              ? null
              : together(strings, [
                  nameOf(strings, registration['kind_name']),
                  registration['number'] as String?,
                ]),
        ),
        (
          label: strings('legal.lifecycle.bankRequest'),
          value: bank == null
              ? null
              : bank['masked'] == true
              ? strings('legal.bank.nameWithheld')
              : bank['bank_name'] as String?,
        ),
        (label: strings('legal.lifecycle.saidBy'), value: stage['settled_by'] as String?),
        (label: strings('legal.shared.note'), value: stage['note'] as String?),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final stages = rowsOf(one['stages']);
    final closed = dayIn(strings, one['closed_on']);
    final note = (one['closing_note'] ?? one['note']) as String?;

    return Panel(
      title: nameOf(strings, one) ?? '',
      note: together(strings, [
        strings('legal.lifecycle.stepsDone', {'n': one['finished'], 'all': stages.length}),
        strings('legal.lifecycle.since', {'on': dayIn(strings, one['opened_on'])}),
        if (closed != null) '${nameOf(strings, one['state_name'])} $closed',
      ]),
      rows: [
        if (note != null)
          PanelRow(children: [Text(isolated(note), style: Theme.of(context).textTheme.bodyMedium)]),
        for (final stage in stages) RecordFold(_step(strings, stage)),
      ],
    );
  }
}

/// What happened to a company, the latest first. Nothing on it is ever taken off, and what was
/// withdrawn says so.
class _Timeline extends StatefulWidget {
  const _Timeline(this.desk, this.timeline);

  final CompanyDesk desk;
  final Json timeline;

  @override
  State<_Timeline> createState() => _TimelineState();
}

class _TimelineState extends State<_Timeline> {
  /// How many the page opens with. The rest is asked for.
  static const _first = 10;

  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final data = mapOf(widget.timeline['data']);
    final meta = mapOf(widget.timeline['meta']);
    final events = [...rowsOf(data['events']), ...rowsOf(data['undated'])];
    final (shown, total) = (meta['shown'] as num? ?? 0, meta['total'] as num? ?? 0);

    return Panel(
      title: strings('legal.timeline.title'),
      rows: [
        if (events.isEmpty) SaidInstead(strings('legal.timeline.none')),
        for (final event in _all ? events : events.take(_first)) _event(context, event),
        if (saidOf(strings, meta['taxes_withheld_because']) case final why?)
          SaidInstead(strings('legal.timeline.taxesLeftOut', {'why': why})),
        if (_all && total > shown)
          SaidInstead(
            strings('legal.timeline.cut', {
              'shown': formats.count(shown),
              'total': formats.count(total),
            }),
          ),
      ],
      foot: !_all && events.length > _first
          ? Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton(
                style: TextButton.styleFrom(
                  minimumSize: const Size(48, 44),
                  padding: EdgeInsets.zero,
                ),
                onPressed: () => setState(() => _all = true),
                child: Text(
                  strings('legal.timeline.more', {'n': formats.count(events.length - _first)}),
                ),
              ),
            )
          : null,
    );
  }

  Widget _event(BuildContext context, Json event) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final about = mapOf(event['about']);
    final act = about['type'] == 'act' ? about['id'] : event['act_id'];
    final withheld = event['masked'] == true || event['withheld'] == true;
    final title = withheld
        ? strings('legal.shared.withheld')
        : inLanguage(strings, event['title'], event['title_ar']);
    final over = const {'withdrawn', 'superseded'}.contains(event['record_state']);

    return PanelRow(
      onTap: act == null
          ? null
          : () => openPage<void>(context, DecisionScreen(desk: widget.desk, id: idOf(act))),
      children: [
        FigureRow(
          start: Text(nameOf(strings, event) ?? '', style: theme.textTheme.bodyMedium),
          end: Text(
            dayIn(strings, event['on']) ?? strings('legal.timeline.noDate'),
            style: theme.textTheme.bodySmall,
          ),
        ),
        if (title != null) Text(isolated(title), style: theme.textTheme.titleSmall),
        if (over)
          Text(
            strings('legal.governance.state.${event['record_state']}'),
            style: theme.textTheme.bodySmall,
          ),
      ],
    );
  }
}

/// Whose business passed to whom. Each company keeps its own record.
class _Passed extends StatelessWidget {
  const _Passed(this.rows);

  final List<Json> rows;

  static RecordRow _row(Strings strings, Json row) {
    final paid = mapOrNull(row['consideration']);

    return RecordRow(
      record: row,
      name: row['withheld'] == true
          ? strings('legal.succession.companyWithheld')
          : nameOf(strings, row['company']) ?? '',
      about: strings('legal.succession.was.${row['side']}', {
        'on': dayIn(strings, row['effective_on']),
      }),
      standing: (label: nameOf(strings, row['structure']) ?? '', mark: Mark.none),
      lines: [
        (label: strings('legal.succession.effect'), value: textIn(strings, row['effect'])),
        (
          label: strings('legal.record.decision'),
          value: CasePanel._decision(strings, mapOrNull(row['decision'])),
        ),
        (
          label: strings('legal.succession.consideration'),
          value: amountText(paid?['amount'], paid?['currency']),
        ),
        (
          label: strings('legal.succession.conditions'),
          value: together(strings, [
            for (final condition in listOf(row['conditions'])) '$condition',
          ]),
        ),
        (label: strings('legal.record.whyOver'), value: row['withdrawal_reason'] as String?),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPanel(
      title: strings('legal.succession.title'),
      note: strings('legal.succession.body'),
      rows: [
        for (final row in rows)
          if (row['withdrawn_at'] == null) _row(strings, row),
      ],
      earlier: [
        for (final row in rows)
          if (row['withdrawn_at'] != null) _row(strings, row),
      ],
      empty: strings('legal.succession.none'),
    );
  }
}
