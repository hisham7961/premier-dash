/// A company from the decision to form it to the day it is struck off: the work under way step by
/// step, what it still has to end, whose business passed to whom, and everything that happened.
///
/// Following the work forms and closes nothing by itself: a registrar does. What a person may do
/// about each of these is in `company_life_acts.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_changes.dart';
import 'company_forms.dart';
import 'company_life_acts.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'decision_acts.dart' show writeAndOpen;
import 'decision_screen.dart';
import 'paper_pieces.dart';

/// `meta` holds the work that could be opened, and `passed` the whole answer about takeovers.
typedef _Read = ({Json life, Json meta, Json passed, Json timeline});

class CompanyLifeScreen extends StatelessWidget {
  const CompanyLifeScreen({super.key, required this.desk, this.onWritten});

  final CompanyDesk desk;

  /// Asks the page this one was opened from again, once something was written.
  final Future<void> Function()? onWritten;

  Future<_Read> _load() async {
    final (life, passed, timeline) = (
      desk.record.lifecycle(),
      desk.record.successions(),
      desk.record.timeline(),
    );
    await Future.wait([life, passed, timeline]);

    return (
      life: mapOf((await life)['data']),
      meta: mapOf((await life)['meta']),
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
        bool isOpen(String kind) =>
            cases.any((one) => one['kind'] == kind && one['state'] == 'open');
        final isClosing = read.life['status'] == 'liquidating' || isOpen('dissolution');
        final inTheWay = rowsOf(mapOf(read.life['closing'])['registrations']);

        // The page beneath still calls it planned for a moment after it was entered as registered.
        final isPlanned = read.life['kind'] == 'planned';
        final next = isPlanned ? 'incorporation' : 'dissolution';
        final plan = desk.mayWrite && read.life['status'] != 'dissolved' && !isOpen(next)
            ? rowsOf(read.meta['plans']).where((plan) => plan['kind'] == next).firstOrNull
            : null;

        final forms = RecordForms(desk);
        final requests = rowsOf(read.life['bank_openings']);
        Future<void> written() => Future.wait([SectionedPage.refresh(context), ?onWritten?.call()]);

        return [
          if (mapOrNull(read.life['formation']) case final formation?)
            _Forming(forms, formation, mapOf(read.meta['note']), onWritten: written),
          for (final one in cases)
            if (one['state'] == 'open')
              CasePanel(forms, one, requests: requests, onWritten: written),
          if (plan != null && isPlanned) _Start(forms, plan, onWritten: written),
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
          _Timeline(desk, read.timeline, onWritten: written),
          // What was corrected is the company's own business, and is not shown to who advises it.
          if (!desk.auth.fromOutside) ChangesPanel(desk, onWritten: written),
          if (!isPlanned) _Passed(forms, read.passed, onWritten: written),
          for (final one in cases)
            if (one['state'] != 'open')
              CasePanel(forms, one, requests: requests, onWritten: written),
          // Few companies are ever closed, so the way to start on it comes last.
          if (plan != null && !isPlanned)
            _Start(forms, plan, note: mapOf(read.meta['note']), onWritten: written),
        ];
      },
    );
  }
}

/// Work that nobody has started on yet, and the way to start.
class _Start extends StatelessWidget {
  const _Start(this.forms, this.plan, {required this.onWritten, this.note = const {}});

  final RecordForms forms;

  /// A row of `plans`: the kind of work, and the steps it can take.
  final Json plan;
  final Json note;
  final Future<void> Function() onWritten;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Panel(
      title: nameOf(strings, plan) ?? '',
      rows: [
        PanelRow(
          children: [
            ProseText(
              [
                strings('legal.lifecycle.open.${plan['kind']}'),
                textIn(strings, note),
              ].join(' ').trim(),
            ),
          ],
        ),
      ],
      foot: ActRow([
        RecordAct(strings('legal.lifecycle.open.action'), () => forms.openWork(context, plan)),
      ], done: (_) => onWritten()),
    );
  }
}

/// What a planned company still needs before it can be entered as one that exists.
class _Forming extends StatelessWidget {
  const _Forming(this.forms, this.formation, this.note, {required this.onWritten});

  final RecordForms forms;
  final Json formation;

  /// That following the work forms nothing by itself.
  final Json note;
  final Future<void> Function() onWritten;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final decision = mapOrNull(formation['decision']);
    final act = switch (formation['ready']) {
      true => RecordAct(
        strings('legal.lifecycle.promote.action'),
        () => forms.promote(context, mapOrNull(formation['proof'])),
        primary: true,
      ),
      _ when decision == null => RecordAct(
        strings('legal.lifecycle.writeDecision'),
        () => writeAndOpen(context, forms, kinds: const ['incorporation']),
      ),
      _ => null,
    };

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
            if (decision != null && forms.desk.auth.opensPage('legal.decision'))
              LinkText(
                strings('legal.decision.open'),
                onTap: () => openPage<void>(
                  context,
                  DecisionScreen(desk: forms.desk, id: idOf(decision['id']), onWritten: onWritten),
                ),
              ),
          ],
        ),
      ],
      foot: act == null || !forms.desk.mayWrite ? null : ActRow([act], done: (_) => onWritten()),
    );
  }
}

/// Forming a company, or closing it, step by step: who has each step, what shows that it was done,
/// and what it waits for.
class CasePanel extends StatelessWidget {
  const CasePanel(
    this.forms,
    this.one, {
    super.key,
    required this.requests,
    required this.onWritten,
  });

  final RecordForms forms;

  /// A row of `cases` from `/legal/entities/{id}/lifecycle`.
  final Json one;

  /// What the company asked its banks for: one that opened an account shows that a step was done.
  final List<Json> requests;
  final Future<void> Function() onWritten;

  bool get _isOpen => one['state'] == 'open';

  static const _marks = <String, Mark>{
    'done': Mark.good,
    'refused': Mark.bad,
    'blocked': Mark.bad,
    'in_progress': Mark.info,
    'awaiting_proof': Mark.warning,
  };

  static RecordRow _step(Strings strings, Json stage) {
    final task = mapOf(stage['task']);
    final settled = stage['is_settled'] == true;
    // Late is what matters about a step that is late, unless something holds it up.
    final late = task['is_late'] == true && !settled && stage['status'] != 'blocked';
    final due = dayIn(strings, task['due_on']);
    final bank = mapOrNull(stage['bank_opening']);
    final registration = mapOrNull(stage['registration']);
    final decision = mapOrNull(stage['decision']);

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
          value: paperName(strings, mapOrNull(stage['evidence'])),
        ),
        (
          label: strings('legal.record.decision'),
          value: decision == null ? null : decisionTitle(strings, decision),
        ),
        (
          label: strings('legal.record.registration.title'),
          value: registration == null ? null : registrationName(strings, registration),
        ),
        (
          label: strings('legal.lifecycle.bankRequest'),
          value: bank == null ? null : bankName(strings, bank),
        ),
        (label: strings('legal.lifecycle.saidBy'), value: stage['settled_by'] as String?),
        (label: strings('legal.shared.note'), value: stage['note'] as String?),
      ],
    );
  }

  /// What may be done about a step. Work that was given up stays as it was left; of any other, what
  /// was said about a finished step can still be corrected.
  List<RecordAct> _acts(BuildContext context, Strings strings, Json stage) {
    final isSettled = stage['is_settled'] == true;

    return [
      if (isSettled ? one['state'] != 'given_up' : _isOpen)
        RecordAct(
          strings(isSettled ? 'legal.lifecycle.correct' : 'legal.lifecycle.settle'),
          () => forms.endStep(context, stage, requests),
          primary: !isSettled,
          quiet: isSettled,
        ),
      if (_isOpen && !isSettled)
        RecordAct(
          strings(stage['task'] == null ? 'legal.lifecycle.assign' : 'legal.lifecycle.reassign'),
          () => forms.giveStep(context, stage),
        ),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final mayWrite = forms.desk.mayWrite;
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
        for (final stage in stages)
          RecordFold(
            _step(strings, stage),
            acts: mayWrite ? _acts(context, strings, stage) : const [],
            onWritten: onWritten,
          ),
      ],
      foot: mayWrite && _isOpen
          ? ActRow([
              RecordAct(
                strings('legal.lifecycle.giveUp'),
                () => forms.giveUpWork(context, one),
                quiet: true,
              ),
            ], done: (_) => onWritten())
          : null,
    );
  }
}

/// What happened to a company, the latest first. Nothing on it is ever taken off, and what was
/// withdrawn says so.
class _Timeline extends StatefulWidget {
  const _Timeline(this.desk, this.timeline, {required this.onWritten});

  final CompanyDesk desk;
  final Json timeline;
  final Future<void> Function() onWritten;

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
                child: Text(strings.plural('legal.timeline.more', events.length - _first)),
              ),
            )
          : null,
    );
  }

  Widget _event(BuildContext context, Json event) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final about = mapOf(event['about']);
    final act = about['type'] == 'act' ? about['id'] : event['act_id'];
    final withheld = event['masked'] == true || event['withheld'] == true;
    final title = withheld
        ? strings('legal.shared.withheld')
        : inLanguage(strings, event['title'], event['title_ar']);
    final over = const {'withdrawn', 'superseded'}.contains(event['record_state']);

    // A particular that was changed opens on what it says now and what it said before.
    if (mapOrNull(event['change']) case final change?) {
      final row = changeRow(strings, change);

      return RecordFold(
        RecordRow(
          record: change,
          name: nameOf(strings, event) ?? '',
          aside: dayIn(strings, event['on']),
          standing: row.standing,
          about: formats.list([
            for (final field in rowsOf(event['fields'])) isolated(nameOf(strings, field) ?? ''),
          ]),
          lines: row.lines,
        ),
        acts: waysFrom(context, widget.desk, change, onWritten: widget.onWritten),
      );
    }

    return PanelRow(
      onTap: act == null || !widget.desk.auth.opensPage('legal.decision')
          ? null
          : () => openPage<void>(
              context,
              DecisionScreen(desk: widget.desk, id: idOf(act), onWritten: widget.onWritten),
            ),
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
  const _Passed(this.forms, this.passed, {required this.onWritten});

  final RecordForms forms;

  /// The answer of `/legal/entities/{id}/successions`.
  final Json passed;
  final Future<void> Function() onWritten;

  static RecordRow _row(Strings strings, Json row) {
    final paid = mapOrNull(row['consideration']);
    final decision = mapOrNull(row['decision']);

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
          value: decision == null ? null : decisionTitle(strings, decision),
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
    final rows = rowsOf(passed['data']);
    final mayWrite = forms.desk.mayWrite;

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
      onWritten: onWritten,
      acts: (row) => [
        if (mayWrite)
          RecordAct(
            strings('legal.record.never.action'),
            () => forms.takeBackSuccession(context, row.record),
            quiet: true,
          ),
      ],
      // Both are companies on this platform, so there is nothing to choose where this is the only one.
      foot: mayWrite && forms.desk.companies.length > 1
          ? RecordAct(
              strings('legal.succession.add'),
              () => forms.succeed(context, rowsOf(mapOf(passed['meta'])['structures'])),
            )
          : null,
    );
  }
}
