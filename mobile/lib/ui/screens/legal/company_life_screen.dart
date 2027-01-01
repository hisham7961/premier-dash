/// A company from the decision to form it to the day it is struck off: the work under way step by
/// step, what it still has to end, whose business passed to whom, and everything that happened.
///
/// Following the work forms and closes nothing by itself: a registrar does. What a person may do
/// about each of these is in `company_life_acts.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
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
import 'law_pieces.dart' show IfAny;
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

        final open = [
          for (final one in cases)
            if (one['state'] == 'open') one,
        ];
        final closed = [
          for (final one in cases)
            if (one['state'] != 'open') one,
        ];
        final passed = isPlanned ? null : _passed(context, forms, read.passed, written);

        return [
          // The work that is open leads, with the step it waits at. Without any, what happened to it does.
          if (open.isNotEmpty) ...[
            CaseLead(forms, open.first, requests: requests, onWritten: written),
            for (final one in open.skip(1))
              CasePanel(forms, one, requests: requests, onWritten: written),
          ],
          if (mapOrNull(read.life['formation']) case final formation?)
            _Forming(forms, formation, mapOf(read.meta['note']), onWritten: written),
          if (plan != null && isPlanned) _Start(forms, plan, onWritten: written),
          // What a closing waits for is worth reading only while somebody is closing the company.
          if (isClosing && inTheWay.isNotEmpty)
            RowPanel(
              title: strings('legal.lifecycle.inTheWay'),
              about: strings('legal.lifecycle.inTheWayBody'),
              children: [
                for (final one in inTheWay)
                  EntryRow(
                    name: isolated(nameOf(strings, one['kind_name']) ?? ''),
                    about: isolated('${one['number'] ?? ''}').ifAny,
                  ),
              ],
            ),
          _Timeline(desk, read.timeline, leads: open.isEmpty, onWritten: written),
          if (passed != null && !passed.isBare) passed,
          for (final one in closed) CasePanel(forms, one, requests: requests, onWritten: written),
          RowPanel(
            children: [
              // What was corrected is the company's own business, and is not shown to who advises it.
              if (!desk.auth.fromOutside)
                FoldRow(
                  name: strings('legal.changes.title'),
                  within: (context) => ChangesPanel(desk, onWritten: written),
                ),
              if (passed != null && passed.isBare) passed.line(),
              // Few companies are ever closed, so the way to start on it comes last.
              if (plan != null && !isPlanned)
                FoldRow(
                  name: nameOf(strings, plan) ?? '',
                  within: (context) =>
                      _StartWork(forms, plan, note: mapOf(read.meta['note']), onWritten: written),
                ),
            ],
          ),
        ];
      },
    );
  }
}

/// Work that nobody has started on yet, and the way to start.
class _Start extends StatelessWidget {
  const _Start(this.forms, this.plan, {required this.onWritten});

  final RecordForms forms;

  /// A row of `plans`: the kind of work, and the steps it can take.
  final Json plan;
  final Future<void> Function() onWritten;

  @override
  Widget build(BuildContext context) => Tile(
    title: nameOf(Strings.of(context), plan) ?? '',
    child: _StartWork(forms, plan, onWritten: onWritten),
  );
}

/// What such work is, and the act that opens it.
class _StartWork extends StatelessWidget {
  const _StartWork(this.forms, this.plan, {required this.onWritten, this.note = const {}});

  final RecordForms forms;
  final Json plan;
  final Json note;
  final Future<void> Function() onWritten;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        ProseText(
          [strings('legal.lifecycle.open.${plan['kind']}'), textIn(strings, note)].join(' ').trim(),
          style: context.type.bodyMedium,
        ),
        ActRow([
          RecordAct(strings('legal.lifecycle.open.action'), () => forms.openWork(context, plan)),
        ], done: (_) => onWritten()),
        const SizedBox(height: Space.one),
      ],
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

    return Tile(
      title: strings('legal.lifecycle.formation'),
      about: textIn(strings, note),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (formation['ready'] == true)
              ProseText(strings('legal.lifecycle.readyToRegister'), style: context.type.bodyLarge)
            else
              for (final reason in rowsOf(formation['reasons']))
                ProseText(textIn(strings, reason), style: context.type.bodyLarge),
            if (decision != null && forms.desk.auth.opensPage('legal.decision'))
              WordLink.on(
                strings('legal.decision.open'),
                onPressed: () => openPage<void>(
                  context,
                  DecisionScreen(desk: forms.desk, id: idOf(decision['id']), onWritten: onWritten),
                ),
              ),
            if (act != null && forms.desk.mayWrite) ActRow([act], done: (_) => onWritten()),
          ],
        ),
      ),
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

  /// [isPlain]: how it stands is said for several steps together, over them.
  static RecordRow _step(Strings strings, Json stage, {bool isPlain = false}) {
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
      standing: isPlain
          ? null
          : late
          ? (label: strings('legal.lifecycle.late'), mark: Mark.bad)
          : (
              label: nameOf(strings, stage['status_name']) ?? '',
              mark: _marks[stage['status']] ?? Mark.none,
            ),
      about: isPlain
          ? null
          : settled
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

  /// How far it came, a stretch a step.
  Widget way() => InHue(
    (hues) => hues.sky,
    child: Builder(
      builder: (context) => WayMarks([
        for (final stage in rowsOf(one['stages']))
          stage['is_settled'] == true
              ? 'done'
              : _isOpen && stage['id'] == one['next']
              ? 'now'
              : 'open',
      ]),
    ),
  );

  /// A step nobody has begun, that nobody has and that has no day.
  static bool _isFree(Json stage) {
    final task = mapOf(stage['task']);

    return stage['status'] == 'waiting' && task['owner'] == null && task['due_on'] == null;
  }

  int get _free => rowsOf(one['stages']).where(_isFree).length;

  /// What several steps ahead have in common, said once for all of them.
  String? ahead(BuildContext context) {
    if (_free < 2) return null;
    final strings = Strings.of(context);
    final first = rowsOf(one['stages']).firstWhere(_isFree);

    return '${together(strings, amidLines([nameOf(strings, first['status_name']) ?? '', strings('legal.lifecycle.nobody')]))}: '
        '${isolated(formatsOf(context).count(_free))}';
  }

  /// Its steps, each a row that opens on what shows that it was done and what may be done about it.
  List<Widget> steps(BuildContext context, {bool leavesNext = false}) {
    final strings = Strings.of(context);

    return [
      for (final stage in rowsOf(one['stages']))
        RecordFold(
          _step(strings, stage, isPlain: _free > 1 && _isFree(stage)),
          acts: [
            if (forms.desk.mayWrite)
              for (final act in _acts(context, strings, stage))
                // The step it waits at is settled where it is named, over the steps.
                if (!(leavesNext && act.primary && stage['id'] == one['next'])) act,
          ],
          onWritten: onWritten,
        ),
    ];
  }

  Widget? giveUp(BuildContext context) => forms.desk.mayWrite && _isOpen
      ? ActRow([
          RecordAct(
            Strings.of(context)('legal.lifecycle.giveUp'),
            () => forms.giveUpWork(context, one),
            quiet: true,
          ),
        ], done: (_) => onWritten())
      : null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final closed = dayIn(strings, one['closed_on']);
    final note = (one['closing_note'] ?? one['note']) as String?;

    return RowPanel(
      title: nameOf(strings, one) ?? '',
      about: [
        together(strings, [
          strings('legal.lifecycle.stepsDone', {
            'n': one['finished'],
            'all': rowsOf(one['stages']).length,
          }),
          strings('legal.lifecycle.since', {'on': dayIn(strings, one['opened_on'])}),
          if (closed != null) '${nameOf(strings, one['state_name'])} $closed',
        ]),
        ?ahead(context),
      ].join('\n'),
      foot: giveUp(context),
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.three),
          child: way(),
        ),
        if (note != null) Text(isolated(note), style: context.type.bodyMedium),
        ...steps(context),
      ],
    );
  }
}

/// The work that is open: how far it came, and gripping into it the step it waits at, with whoever has it and the act that
/// settles it. A step that is late stands on coral.
class CaseLead extends StatelessWidget {
  const CaseLead(
    this.forms,
    this.one, {
    super.key,
    required this.requests,
    required this.onWritten,
  });

  final RecordForms forms;
  final Json one;
  final List<Json> requests;
  final Future<void> Function() onWritten;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final panel = CasePanel(forms, one, requests: requests, onWritten: onWritten);
    final next = rowsOf(one['stages']).where((stage) => stage['id'] == one['next']).firstOrNull;
    Widget lead([Cuts? grip]) => _lead(panel, grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (next != null && Gripping.isFor(context))
          Gripping(above: lead, below: (grip) => _next(panel, next, grip))
        else ...[
          lead(),
          if (next != null) _next(panel, next),
        ],
        RowPanel(
          title: strings('legal.lifecycle.steps'),
          about: panel.ahead(context),
          foot: panel.giveUp(context),
          children: panel.steps(context, leavesNext: true),
        ),
      ],
    );
  }

  Widget _lead(CasePanel panel, [Cuts? grip]) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);
        final quiet = context.type.bodyMedium?.copyWith(color: context.shades.text3);
        final foot = [
          atStart(strings('legal.lifecycle.since', {'on': dayIn(strings, one['opened_on'])})),
          if (one['note'] case final String note) isolated(note),
        ].join('\n');

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Headline(nameOf(strings, one) ?? ''),
            const SizedBox(height: Space.three),
            Text(strings('legal.lifecycle.stepsFinished'), style: quiet),
            Text.rich(
              TextSpan(
                children: [
                  TextSpan(
                    text: formats.count((one['finished'] as num?) ?? 0),
                    style: FigureSize.hero.style(context),
                  ),
                  TextSpan(
                    text:
                        '  ${strings('legal.lifecycle.ofSteps', {'all': formats.count(rowsOf(one['stages']).length)})}',
                    style: quiet,
                  ),
                ],
              ),
            ),
            const SizedBox(height: Space.three),
            panel.way(),
            const SizedBox(height: Space.three),
            ProseText(foot, style: context.type.bodySmall),
            if (grip != null) AboveGrip(grip),
          ],
        );
      },
    ),
  );

  Widget _next(CasePanel panel, Json next, [Cuts? grip]) {
    final late = mapOf(next['task'])['is_late'] == true;
    final acts = forms.desk.mayWrite;

    return Tile(
      rank: !late && acts ? Rank.signal : Rank.usual,
      block: late
          ? (hues) => hues.coral
          : acts
          ? null
          : (hues) => hues.sky,
      grip: grip,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);
          final step = CasePanel._step(strings, next);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              BesideGrip(
                grip,
                child: Headline(
                  late ? strings('legal.lifecycle.late') : strings('legal.folder.nextStep'),
                ),
              ),
              Text(
                isolated(step.name),
                style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.four, height: 1.3),
              ),
              if (step.about case final about?) ProseText(about, style: context.type.bodyMedium),
              if (acts)
                Padding(
                  padding: const EdgeInsets.only(top: Space.two),
                  child: ActRow([
                    for (final act in panel._acts(context, strings, next))
                      if (act.primary) act,
                  ], done: (_) => onWritten()),
                ),
            ],
          );
        },
      ),
    );
  }
}

/// What happened to a company, the latest first. Nothing on it is ever taken off, and what was withdrawn says so.
///
/// Where nothing is open it leads: what happened last, over every day on which something did.
class _Timeline extends StatefulWidget {
  const _Timeline(this.desk, this.timeline, {required this.onWritten, required this.leads});

  final CompanyDesk desk;
  final Json timeline;
  final bool leads;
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
    final data = mapOf(widget.timeline['data']);
    final dated = rowsOf(data['events']);
    final events = [...dated, ...rowsOf(data['undated'])];
    final leads = widget.leads && dated.isNotEmpty;
    if (!leads) return _list(context, strings, events);

    // One event alone is the lead. What opens on what it was, and what is left out of the list, still want the list.
    final hasMore =
        events.length > 1 ||
        events.first['change'] != null ||
        mapOf(widget.timeline['meta'])['taxes_withheld_because'] != null;

    return Gripping.isFor(context) && hasMore
        ? Gripping(
            above: (grip) => _last(dated, grip),
            below: (grip) => _list(context, strings, events, grip: grip, isLed: true),
          )
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [_last(dated), if (hasMore) _list(context, strings, events, isLed: true)],
          );
  }

  Widget _last(List<Json> dated, [Cuts? grip]) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final last = dated.first;
        final days = [for (final event in dated) ?DateTime.tryParse('${event['on']}')]..sort();
        final formed = DateTime.tryParse('${widget.desk.company['formation_date']}');
        final from = formed != null && formed.isBefore(days.first) ? formed : days.first;
        final quiet = context.type.bodyMedium?.copyWith(color: context.shades.text3);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(dayIn(strings, last['on']) ?? '', style: quiet),
            const SizedBox(height: Space.one),
            Text(
              isolated(_title(strings, last) ?? nameOf(strings, last) ?? ''),
              style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.five, height: 1.25),
            ),
            if (_title(strings, last) != null) Text(nameOf(strings, last) ?? '', style: quiet),
            if (_event(strings, last).state case final state?)
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: state,
              ),
            const SizedBox(height: Space.five),
            LifeLine(
              from: from,
              to: Formats.toBusiness(DateTime.now()),
              happened: days,
              starts: dayIn(strings, isoDay(from))!,
              ends: strings('legal.shared.today'),
            ),
            if (_goesTo(last) case final go?) ...[
              const SizedBox(height: Space.two),
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(strings('legal.decision.open'), onPressed: go),
              ),
            ] else if (grip != null)
              const SizedBox(height: 48),
          ],
        );
      },
    ),
  );

  Widget _list(
    BuildContext context,
    Strings strings,
    List<Json> events, {
    Cuts? grip,
    bool isLed = false,
  }) {
    final formats = formatsOf(context);
    final meta = mapOf(widget.timeline['meta']);
    final (shown, total) = (meta['shown'] as num? ?? 0, meta['total'] as num? ?? 0);
    // What the lead says in full is not said again. A changed particular stays, because its line opens on what it was.
    final some = isLed && events.first['change'] == null ? events.skip(1).toList() : events;
    final few = isLed ? _first - 1 : _first;

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Headline(strings('legal.timeline.title'))),
          if (events.isEmpty)
            SaidInstead(strings('legal.timeline.none'))
          else if (some.isNotEmpty)
            TimeLine([for (final event in _all ? some : some.take(few)) _event(strings, event)]),
          if (saidOf(strings, meta['taxes_withheld_because']) case final why?)
            SaidInstead(strings('legal.timeline.taxesLeftOut', {'why': why})),
          if (_all && total > shown)
            SaidInstead(
              strings('legal.timeline.cut', {
                'shown': formats.count(shown),
                'total': formats.count(total),
              }),
            ),
          if (!_all && some.length > few)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink(
                strings.plural('legal.timeline.more', some.length - few),
                onPressed: () => setState(() => _all = true),
              ),
            ),
        ],
      ),
    );
  }

  static String? _title(Strings strings, Json event) =>
      event['masked'] == true || event['withheld'] == true
      ? strings('legal.shared.withheld')
      : inLanguage(strings, event['title'], event['title_ar']);

  /// The decision it is, or that it came of.
  VoidCallback? _goesTo(Json event) {
    final about = mapOf(event['about']);
    final act = about['type'] == 'act' ? about['id'] : event['act_id'];

    return act == null || !widget.desk.auth.opensPage('legal.decision')
        ? null
        : () => openPage<void>(
            context,
            DecisionScreen(desk: widget.desk, id: idOf(act), onWritten: widget.onWritten),
          );
  }

  Happening _event(Strings strings, Json event) {
    final day = dayIn(strings, event['on']) ?? strings('legal.timeline.noDate');
    final name = nameOf(strings, event) ?? '';

    // A particular that was changed opens on what it says now and what it said before.
    if (mapOrNull(event['change']) case final change?) {
      final row = changeRow(strings, change);

      return Happening(
        day,
        name,
        state: RecordFold.stateOf(row.standing),
        about: formatsOf(context).list([
          for (final field in rowsOf(event['fields'])) isolated(nameOf(strings, field) ?? ''),
        ]),
        onOpen: () => openSheet<void>(
          context,
          title: name,
          about: day,
          builder: (sheet) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Pairs([
                for (final line in row.lines)
                  if (line.value case final value? when value.isNotEmpty)
                    (line.label, isolated(value)),
              ]),
              ActRow(
                waysFrom(context, widget.desk, change, onWritten: widget.onWritten),
                done: (_) => widget.onWritten(),
              ),
            ],
          ),
        ),
      );
    }

    final title = _title(strings, event);
    final isOver = const {'withdrawn', 'superseded'}.contains(event['record_state']);

    return Happening(
      day,
      title == null ? name : isolated(title),
      about: title == null ? null : name,
      state: isOver
          ? NewsMark(strings('legal.governance.state.${event['record_state']}'), news: News.calm)
          : null,
      onOpen: _goesTo(event),
    );
  }
}

/// Whose business passed to whom. Each company keeps its own record. [passed] is the answer of
/// `/legal/entities/{id}/successions`.
RecordPanel _passed(
  BuildContext context,
  RecordForms forms,
  Json passed,
  Future<void> Function() onWritten,
) {
  final strings = Strings.of(context);
  final rows = rowsOf(passed['data']);
  final mayWrite = forms.desk.mayWrite;

  return RecordPanel(
    title: strings('legal.succession.title'),
    note: strings('legal.succession.body'),
    rows: [
      for (final row in rows)
        if (row['withdrawn_at'] == null) _succession(strings, row),
    ],
    earlier: [
      for (final row in rows)
        if (row['withdrawn_at'] != null) _succession(strings, row),
    ],
    empty: strings('legal.succession.none'),
    onWritten: onWritten,
    acts: (row) => [
      if (mayWrite)
        RecordAct(
          strings('legal.record.never.action'),
          () => forms.takeBackSuccession(context, row.record, about: isolated(row.name)),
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

RecordRow _succession(Strings strings, Json row) {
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
        value: together(strings, [for (final condition in listOf(row['conditions'])) '$condition']),
      ),
      (label: strings('legal.record.whyOver'), value: row['withdrawal_reason'] as String?),
    ],
  );
}
