/// One process of a company. How is it meant to go, how long may it take, and what does it wait for? Its steps stand on
/// one road with the agreed time as a light along it, and what somebody has to do grips in under it. Then what is agreed
/// besides, what the process should come to, what could be behind it, and every other process there is.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/agreed_work_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/states.dart';
import '../../legal/choosing.dart' show chooseOne;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'process_acts.dart';
import 'process_parts.dart';
import 'way_agreed.dart';

class ProcessesScreen extends StatefulWidget {
  const ProcessesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `process`, as a link named it.
  final Map<String, String> start;

  @override
  State<ProcessesScreen> createState() => _ProcessesScreenState();
}

class _ProcessesScreenState extends State<ProcessesScreen> {
  late String? _process = widget.start['process'];

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.processes',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = AgreedWorkRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 6,
          panel: true,
          load: desk.all,
          builder: (context, told) => _told(context, told, desk, subject.companies.first['id']),
        ),
      ];
    },
  );

  void _open(BuildContext context, String key) {
    setState(() => _process = key);
    // The one that was pressed stands at the head of the page.
    if (Scrollable.maybeOf(context, axis: Axis.vertical) case final page?) {
      page.position.jumpTo(0);
    }
  }

  Widget _told(BuildContext context, Json told, AgreedWorkRepository desk, Object? company) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    final processes = rowsOf(told['processes']);
    final closed = told['closed'] as int? ?? 0;
    if (processes.isEmpty) {
      final bring = closed > 0
          ? null
          : enterpriseLink(
              context,
              '/enterprise/integrations/files',
              auth: widget.auth,
              filters: widget.filters,
            );

      return LeadWords(
        t(closed > 0 ? 'allClosed' : 'none'),
        name: t('pages.processes'),
        act: bring == null ? null : Act(t('bring'), kind: ActKind.main, onPressed: bring),
      );
    }

    // One a link named and that is not there is not swapped for another in silence.
    final its = _process == null
        ? processes.first
        : processes.where((one) => one['key'] == _process).firstOrNull;
    final others = _EveryProcess(
      told,
      chosen: its?['key'],
      closed: closed,
      onOpen: (key) => _open(context, key),
    );
    if (its == null) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Tile(
            child: Blank(
              title: t('notThere'),
              act: Act(t('showFirst'), onPressed: () => setState(() => _process = null)),
            ),
          ),
          others,
        ],
      );
    }

    final acts = told['may_improve'] == true ? ProcessActs(strings, desk, told) : null;
    final targets = [
      for (final one in rowsOf(told['targets']))
        if (one['process'] == its['key']) one,
    ];
    final thoughts = [
      for (final one in rowsOf(told['thoughts']))
        if (mapOf(one['process'])['key'] == its['key']) one,
    ];
    final next = awaitedBy(its, targets, thoughts);
    final stands = its['stands'] != null;
    Object? onLead(String kind) => next?.kind == kind ? next!.one!['id'] : null;
    final hasTarget = targets.any((one) => const ['approved', 'proposed'].contains(one['state']));
    final hasOpen = thoughts.any((one) => one['state'] == 'open');
    final tellsTargets = targets.any((one) => one['id'] != onLead('target'));
    final tellsThoughts = thoughts.any((one) => one['id'] != onLead('thought'));
    Widget lead(Cuts? grip) => _Lead(
      its,
      key: ValueKey(its['key']),
      grip: grip,
      onChoose: processes.length < 2 ? null : () => _choose(context, told),
      runs: enterpriseLink(
        context,
        '/enterprise/excellence?view=excellence.process&entity=$company&process=${Uri.encodeQueryComponent('${its['key']}')}',
        auth: widget.auth,
        filters: widget.filters,
      ),
    );
    Widget waits(Cuts? grip) => ProcessNext(
      its,
      next!,
      acts: acts,
      approvals: approvalsLink(context, company, auth: widget.auth, filters: widget.filters),
      grip: grip,
    );

    return Sides.led([
      if (next == null)
        lead(null)
      else if (Gripping.isFor(context))
        Gripping(above: lead, below: waits)
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), waits(null)],
        ),
      if (stands && its['waits'] != null) WhatWouldChange(its),
      if (stands || its['waits'] != null || rowsOf(its['before']).isNotEmpty)
        AgreedNow(its, acts: acts),
      if (tellsTargets)
        ProcessTargets(
          targets,
          process: its,
          measures: rowsOf(told['measures']),
          acts: hasTarget ? acts : null,
          onLead: onLead('target'),
        ),
      if (tellsThoughts)
        ProcessThoughts(
          thoughts,
          process: its,
          acts: hasOpen ? acts : null,
          onLead: onLead('thought'),
        ),
      if ([
            if (!hasTarget || !tellsTargets)
              _begin(context, hasTarget ? 'targetsSay' : 'aim.none', acts?.aim(its)),
            if (!hasOpen || !tellsThoughts)
              _begin(context, hasOpen ? 'thoughtsSay' : 'think.none', acts?.think(its)),
          ]
          case final rows when rows.isNotEmpty)
        RowPanel(children: rows),
      if (processes.length > 1 || closed > 0) others,
    ]);
  }

  /// What has nothing to show yet, or has it all on the signal, is one line, and the press that begins another.
  EntryRow _begin(BuildContext context, String says, PageAct? act) => EntryRow(
    lead: act == null ? null : const SignMark(Signs.add),
    name: act?.label ?? workSay(Strings.of(context), says),
    about: act == null ? null : workSay(Strings.of(context), says),
    onTap: act == null ? null : () => act.form!(context),
  );

  Future<void> _choose(BuildContext context, Json told) async {
    final strings = Strings.of(context);
    final picked = await chooseOne(
      context,
      title: workSay(strings, 'every'),
      chosen: _process ?? '${rowsOf(told['processes']).first['key']}',
      choices: [
        for (final one in rowsOf(told['processes']))
          ('${one['key']}', saidIn(strings, one['name']), writtenOf(context, told, one)),
      ],
    );
    if (picked != null && context.mounted) _open(context, picked.$1);
  }
}

/// The way it is meant to go, or as it runs where nothing was agreed, and the time it may take. A press on one of the
/// agreed times, or on a step, moves the light to the part it is for.
class _Lead extends StatefulWidget {
  const _Lead(
    this.process, {
    super.key,
    required this.grip,
    required this.onChoose,
    required this.runs,
  });

  final Json process;
  final Cuts? grip;
  final VoidCallback? onChoose;

  /// The way to how it runs, where the reader may go there.
  final VoidCallback? runs;

  @override
  State<_Lead> createState() => _LeadState();
}

class _LeadState extends State<_Lead> {
  int _time = 0;

  /// The shortest of the times that the step is in.
  void _at(List<AgreedTime> times, int step) {
    final at = times.lastIndexWhere(
      (one) => step >= one.from && step <= one.to || step >= one.to && step <= one.from,
    );
    if (at >= 0) setState(() => _time = at);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => workSay(strings, key);
    final _Lead(:process, :grip, :onChoose, :runs) = widget;
    final stands = mapOrNull(process['stands']);
    final way = AgreedWay.of(strings, process, stands ?? mapOrNull(process['waits']));
    final lit = way.times.isEmpty ? null : way.times[_time.clamp(0, way.times.length - 1)];
    final name = saidIn(strings, process['name']);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.teal,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                t(
                  stands != null
                      ? 'meantToGo'
                      : process['waits'] != null
                      ? 'proposed'
                      : 'asItRuns',
                ),
                style: context.type.bodyMedium,
              ),
              _NamePick(name, onTap: onChoose),
              if (lit != null) ...[
                const SizedBox(height: Space.two),
                // A figure and its word stay on one line, however large the letters are.
                MediaQuery.withClampedTextScaling(
                  maxScaleFactor: 1.25,
                  child: Text(hoursSaid(context, lit.hours), style: FigureSize.lead.words(context)),
                ),
                Text(
                  [
                    way.spanOf(strings, lit),
                    amidLine(t('agree.by.${lit.isWorking ? 'working_hours' : 'hours'}')),
                  ].join(strings.isArabic ? '، ' : ', '),
                  style: context.type.bodyMedium,
                ),
              ],
              const SizedBox(height: Space.five),
              WayAgreed(
                way,
                holds: stands != null,
                lit: lit,
                onStep: way.times.length < 2 ? null : (step) => _at(way.times, step),
              ),
              if (way.between.any((one) => one != null)) ...[
                const SizedBox(height: Space.three),
                WhatPasses(way),
              ],
              if (way.times.length > 1) ...[
                const SizedBox(height: Space.three),
                ScopeLine([
                  for (final (at, one) in way.times.indexed)
                    Choice(
                      '${way.spanOf(strings, one)}: ${hoursSaid(context, one.hours)}',
                      isOn: identical(one, lit),
                      onChange: (_) => setState(() => _time = at),
                    ),
                ]),
              ],
              AboveGrip(
                grip,
                child: runs == null
                    ? null
                    : Padding(
                        padding: const EdgeInsets.only(top: Space.two),
                        child: Align(
                          alignment: AlignmentDirectional.centerStart,
                          child: WordLink.on(t('howItRuns'), onPressed: runs),
                        ),
                      ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The name of the process, and with a press on it every other one.
class _NamePick extends StatelessWidget {
  const _NamePick(this.name, {required this.onTap});

  final String name;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: onTap != null,
    hint: onTap == null ? null : workSay(Strings.of(context), 'every'),
    child: InkWell(
      key: const ValueKey('process'),
      onTap: onTap,
      borderRadius: BorderRadius.circular(Corner.small),
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 48),
        child: Row(
          spacing: Space.two,
          children: [
            Flexible(child: NameText(name, style: context.type.headlineSmall)),
            if (onTap != null) Icon(Signs.upDown, size: 20, color: context.shades.text2),
          ],
        ),
      ),
    ),
  );
}

/// What was written about a process, in a line. Null where nothing was.
String? writtenOf(BuildContext context, Json told, Json one) {
  final strings = Strings.of(context);
  final stands = mapOrNull(one['stands']);
  final targets = [
    for (final its in rowsOf(told['targets']))
      if (its['process'] == one['key'] && const ['approved', 'proposed'].contains(its['state']))
        its,
  ].length;
  final thoughts = [
    for (final its in rowsOf(told['thoughts']))
      if (mapOf(its['process'])['key'] == one['key'] && its['state'] == 'open') its,
  ].length;
  final parts = [
    if (stands != null)
      workSay(strings, 'agreedSince', {'day': dayTold(context, stands['approved_at'])}),
    if (one['waits'] != null) workSay(strings, 'changeWaits'),
    if (targets > 0) strings.plural('enterprise.ops.targetsOf', targets),
    if (thoughts > 0) strings.plural('enterprise.ops.thoughtsOf', thoughts),
  ];

  return parts.isEmpty
      ? null
      : [
          parts.first,
          for (final part in parts.skip(1)) amidLine(part),
        ].join(strings.isArabic ? '، ' : ', ');
}

/// Every other process: those something was written about with what it was, and the rest by their names under one line.
class _EveryProcess extends StatelessWidget {
  const _EveryProcess(
    this.told, {
    required this.chosen,
    required this.closed,
    required this.onOpen,
  });

  final Json told;
  final Object? chosen;
  final int closed;
  final ValueChanged<String> onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final others = [
      for (final one in rowsOf(told['processes']))
        if (one['key'] != chosen) (one, writtenOf(context, told, one)),
    ];
    final unwritten = [
      for (final (one, said) in others)
        if (said == null) one,
    ];
    EntryRow row(Json one, String? said) => EntryRow(
      name: saidIn(strings, one['name']),
      about: said,
      goesOn: true,
      onTap: () => onOpen('${one['key']}'),
    );

    return RowPanel(
      title: workSay(strings, 'every'),
      foot: closed > 0
          ? Text(strings.plural('enterprise.ops.closed', closed), style: context.type.bodySmall)
          : null,
      children: [
        for (final (one, said) in others)
          if (said != null) row(one, said),
        if (unwritten.isNotEmpty)
          FoldRow(
            name: workSay(strings, 'unwrittenOnes'),
            figureText: '${unwritten.length}',
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final one in unwritten) row(one, null)],
            ),
          ),
      ],
    );
  }
}
