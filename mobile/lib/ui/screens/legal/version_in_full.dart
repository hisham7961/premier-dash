/// One version of a subject, in the parts that answer: what it waits for, what is in it, what it changes and what came of
/// trying it out.
library;

import 'dart:convert';

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart' show SectionedPage;
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart' show LeadCount, SmallWords;
import 'choosing.dart' show chooseOne;
import 'forms_of_company.dart';
import 'law_pieces.dart';
import 'legal_modules.dart';
import 'paper_pieces.dart';
import 'rule_pairs.dart';
import 'searched_list.dart' show bringIntoView;
import 'version_acts.dart';
import 'version_effect.dart';

class VersionInFull extends StatelessWidget {
  const VersionInFull({
    super.key,
    required this.desk,
    required this.subject,
    required this.detail,
    required this.held,
    required this.rule,
    required this.others,
    required this.onAgainst,
    required this.done,
    this.grip,
  });

  final Desk desk;
  final Json subject;
  final Json detail;

  /// The version as the subject lists it, with who withdrew it and why.
  final Json held;

  /// The rule a link was about: its row is brought into view.
  final int? rule;

  /// What it can be held against: every other version of the subject.
  final List<Json> others;
  final ValueChanged<int> onAgainst;
  final Future<void> Function(Object answer) done;
  final Cuts? grip;

  Json get _version => mapOf(detail['version']);
  List<Json> get _rules => rowsOf(detail['rules']);
  bool get _isLive => held['is_active'] == true;

  /// The one in force has nothing left to do and stands with its day on the piece above: what it holds comes at once.
  bool get _leadsWithRules => _isLive && mapOf(detail['path'])['next'] == null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = VersionActs(context, desk, subject, detail);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (_leadsWithRules)
          _inIt(context, strings, acts, grip)
        else ...[
          _stands(context, strings, acts),
          _inIt(context, strings, acts),
        ],
        if (rowsOf(detail['forms_of_company']) case final forms when forms.isNotEmpty)
          Panel(
            title: strings('legal.place.form.title'),
            rows: formRows(context, desk, forms, inForce: false),
          ),
        if (mapOrNull(detail['compared_with']) case final other?)
          _Changes(
            desk: desk,
            changes: rowsOf(detail['changes']),
            other: other,
            onChoose: others.length > 1 ? () => _choose(context, strings, other) : null,
          )
        else if (others.isNotEmpty)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(
              strings('legal.law.compareWith'),
              onPressed: () => _choose(context, strings),
            ),
          ),
        _Tried(
          desk: desk,
          run: mapOrNull(detail['tried_out']),
          act: acts.mayWrite && _rules.isNotEmpty
              ? ActRow([
                  // The next step of a version is taken above, on the signal; the same act is quiet here.
                  acts.tryOut(again: mapOrNull(detail['tried_out']) != null, isNext: false),
                ], done: done)
              : null,
        ),
        if (subject['test_only'] != true && _rules.isNotEmpty)
          VersionEffect(desk: desk, subject: idOf(subject['id']), version: idOf(_version['id'])),
        RulePairs(desk: desk, subject: idOf(subject['id']), rules: _rules, done: done),
      ],
    );
  }

  /// How it stands. One on its way says how far it has come and what is next, on the signal for whoever takes that step.
  Widget _stands(BuildContext context, Strings strings, VersionActs acts) {
    final path = mapOf(detail['path']);
    final steps = rowsOf(path['steps']);
    final next = mapOrNull(path['next']);
    final mine = next != null && (desk.auth.user?.can('${next['permission']}') ?? false);
    final act = mine ? acts.steps[next['step']] : null;
    final day = _version['effective_from'] == null
        ? strings('legal.law.noDay')
        : daysCovered(strings, _version['effective_from'], _version['effective_to']);
    final withdrawnAt = held['withdrawn_at'] as String?;
    final word = withdrawnAt == null ? saidOf(strings, _version['worded']) : null;
    final stands = word == null ? day : together(strings, [word, amidLine(day)]);
    final stepsDone = _stepsDone(strings, steps);

    return Tile(
      rank: act == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                strings('legal.law.pathOf', {'name': named(_version['version_label'])}),
              ),
            ),
            if (next != null) ...[
              Text(saidOf(strings, next) ?? '', style: FigureSize.head.words(context)),
              Semantics(
                label: stepsDone,
                child: WayMarks([for (final step in steps) '${step['state']}']),
              ),
              SmallWords([whoseStep(strings, next, mine: mine), stands]),
            ] else
              Text(stands, style: context.type.titleMedium),
            if (withdrawnAt != null)
              SmallWords([
                strings('legal.law.withdrawnOn', {
                  'date': isolated(formatsOf(context).date(withdrawnAt)),
                }),
                isolated('${held['withdrawal_reason'] ?? ''}'),
              ]),
            if (_version['status_note'] case final String note) SmallWords([isolated(note)]),
            if (inLanguage(strings, _version['summary'], _version['summary_ar']) case final told?)
              ProseText(told, style: context.type.bodyMedium),
            if (next?['step'] == 'approved' && !desk.fromOutside)
              WordLink.on(
                strings('legal.shared.openApprovals'),
                onPressed: () async {
                  await openPage<void>(
                    context,
                    LegalModule.approvals.screen(desk.auth, desk.filters),
                  );
                  if (context.mounted) await SectionedPage.refresh(context);
                },
              ),
            ActRow([act, ...acts.others(inForce: _isLive)], done: done),
            if (steps.isNotEmpty) _Way(steps: steps, stands: stepsDone),
          ],
        ),
      ),
    );
  }

  /// What is in it. What holds for all of its rules is said once over them, and each says what is its own.
  Widget _inIt(BuildContext context, Strings strings, VersionActs acts, [Cuts? grip]) {
    // Of most of them where every one says something, or of none.
    String? shared(String? Function(Json rule) of) {
      final said = [for (final one in _rules) of(one)];
      if (said.length < 2 || said.contains(null)) return null;
      int times(String? words) => said.where((one) => one == words).length;
      final most = said.reduce((one, other) => times(other) > times(one) ? other : one);

      return times(most) * 2 > said.length ? most : null;
    }

    String? stands(Json rule) => _isLive && mapOf(rule['standing'])['code'] == 'active'
        ? null
        : saidOf(strings, rule['standing']);
    String? next(Json rule) => saidOf(strings, rule['next']);
    final (allStand, allNext) = (shared(stands), shared(next));
    String? own(String? said, String? shared) => said == shared ? null : said;

    final rows = [
      if (_rules.isEmpty) Blank(room: Room.row, title: strings('legal.law.noRulesInIt')),
      for (final one in _rules)
        _InView(
          isAsked: rule != null && idOf(one['rule_id']) == rule,
          child: _rule(
            context,
            strings,
            one,
            stands: own(stands(one), allStand),
            next: own(next(one), allNext),
          ),
        ),
    ];
    final write = acts.mayWrite
        ? Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(
              strings('legal.law.writeRule'),
              onPressed: () async {
                await acts.writeRule();
                if (context.mounted) await done(true);
              },
            ),
          )
        : null;
    if (!_leadsWithRules) {
      return RowPanel(
        title: strings('legal.place.rules'),
        about: [?allStand, ?allNext].join('\n').ifAny,
        foot: write,
        children: rows,
      );
    }

    final steps = rowsOf(mapOf(detail['path'])['steps']);
    final notes = [
      if (_version['status_note'] case final String note) isolated(note),
      inLanguage(strings, _version['summary'], _version['summary_ar']),
    ].nonNulls.toList();

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Headline(strings('legal.place.rules'))),
          if (notes.isNotEmpty) SmallWords(notes),
          if (allStand != null || allNext != null) SmallWords([allStand, allNext]),
          Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows),
          ?write,
          if (steps.isNotEmpty) _Way(steps: steps, stands: _stepsDone(strings, steps)),
          ActRow(acts.others(inForce: true), done: done),
        ],
      ),
    );
  }

  String _stepsDone(Strings strings, List<Json> steps) => strings('legal.law.stepsDone', {
    'n': '${steps.where((one) => one['state'] == 'done').length}',
    'all': '${steps.length}',
  });

  Widget _rule(BuildContext context, Strings strings, Json rule, {String? stands, String? next}) {
    final cases = (rule['cases'] as num?)?.toInt() ?? 0;
    final open = intoRule(context, desk, rule['version_id']);

    return EntryRow(
      name: isolated(titleIn(strings, rule) ?? ''),
      about: [
        together(strings, [
          saidOf(strings, rule['kind']),
          cases > 0 ? strings.plural('legal.law.cases', cases) : strings('legal.law.noCasesYet'),
        ]),
        ?next,
      ].join('\n'),
      state: rule['provenance'] == 'ai_proposed'
          ? NewsMark(
              strings('legal.law.byModel', {'sure': '${sureness(rule['confidence'])}%'}),
              news: News.watch,
            )
          : null,
      figure: stands == null ? null : NewsMark(stands, isQuiet: true),
      goesOn: open != null,
      onTap: open,
    );
  }

  Future<void> _choose(BuildContext context, Strings strings, [Json? now]) async {
    final chosen = await chooseOne(
      context,
      title: strings('legal.law.compareWith'),
      chosen: now == null ? null : '${now['id']}',
      choices: [
        for (final one in others) ('${one['id']}', versionLine(strings, one), null as String?),
      ],
    );
    if (chosen != null) onAgainst(int.parse(chosen.$1));
  }
}

/// Every step of its way, each with who took it and when, folded under how many of them are done.
class _Way extends StatefulWidget {
  const _Way({required this.steps, required this.stands});

  final List<Json> steps;
  final String stands;

  @override
  State<_Way> createState() => _WayState();
}

class _WayState extends State<_Way> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) => Unfold(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Semantics(
          expanded: _isOpen,
          child: EntryRow(
            name: widget.stands,
            way: _isOpen ? Signs.up : Signs.down,
            onTap: () => setState(() => _isOpen = !_isOpen),
          ),
        ),
        if (_isOpen) StepsTaken(widget.steps),
      ],
    ),
  );
}

/// A row, and the one a link was about scrolled to and marked once it is drawn.
class _InView extends StatefulWidget {
  const _InView({required this.isAsked, required this.child});

  final bool isAsked;
  final Widget child;

  @override
  State<_InView> createState() => _InViewState();
}

class _InViewState extends State<_InView> {
  final GlobalKey _row = GlobalKey();

  @override
  void initState() {
    super.initState();
    if (widget.isAsked) bringIntoView(_row);
  }

  @override
  Widget build(BuildContext context) => KeyedSubtree(
    key: _row,
    child: widget.isAsked
        ? ColoredBox(color: Ground.raised(context), child: widget.child)
        : widget.child,
  );
}

/// What this version says that the one it is held against does not, rule by rule and in words.
class _Changes extends StatelessWidget {
  const _Changes({required this.desk, required this.changes, required this.other, this.onChoose});

  final Desk desk;
  final List<Json> changes;
  final Json other;

  /// Picks another version to hold it against. Null where there is no other.
  final VoidCallback? onChoose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final moved = [
      for (final row in changes)
        if (_codeOf(row) != 'same') row,
    ];
    final codes = {for (final row in moved) _codeOf(row)};
    final same = changes.length - moved.length;
    final alike = _alike(moved);

    return RowPanel(
      title: strings('legal.law.whatChanges'),
      about: '${strings('legal.law.heldAgainst')} ${named(other['version_label'])}',
      foot: (moved.isNotEmpty && same > 0) || alike.isNotEmpty || onChoose != null
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.two,
              children: [
                if (alike.isNotEmpty) ...[
                  Text(strings('legal.law.inEveryChanged'), style: context.type.titleSmall),
                  DifferenceLines(alike),
                ],
                if (moved.isNotEmpty && same > 0)
                  ProseText(
                    strings.plural('legal.law.sameRules', same),
                    style: context.type.bodySmall,
                  ),
                if (onChoose case final choose?)
                  WordLink.on(strings('legal.law.compareWith'), onPressed: choose),
              ],
            )
          : null,
      children: [
        if (moved.isEmpty) Blank(room: Room.row, title: strings('legal.law.saysTheSame')),
        // What several rules share is said once over them.
        for (final (at, code) in codes.indexed)
          ...() {
            final rows = [
              for (final row in moved)
                if (_codeOf(row) == code) row,
            ];

            return [
              if (rows.length > 1)
                Padding(
                  padding: EdgeInsets.only(top: at == 0 ? Space.two : Space.five),
                  child: _said(strings, rows.first),
                ),
              for (final row in rows) _row(context, strings, row, alike, saysHow: rows.length == 1),
            ];
          }(),
      ],
    );
  }

  /// What differs in the same way in every rule that says something else than before. It is told once, under them.
  static List<Json> _alike(List<Json> moved) {
    final told = [
      for (final row in moved)
        if (rowsOf(row['differs']) case final lines when lines.isNotEmpty) lines,
    ];

    return told.length < 2
        ? const []
        : [
            for (final line in told.first)
              if (told.every((lines) => lines.any((one) => _isSame(one, line)))) line,
          ];
  }

  static bool _isSame(Json one, Json other) => jsonEncode(one) == jsonEncode(other);

  static Object? _codeOf(Json row) => mapOf(row['change'])['code'];

  static Widget _said(Strings strings, Json row) => NewsMark(
    saidOf(strings, row['change']) ?? '',
    news: _codeOf(row) == 'removed' ? News.watch : News.calm,
    isQuiet: true,
  );

  Widget _row(
    BuildContext context,
    Strings strings,
    Json row,
    List<Json> alike, {
    required bool saysHow,
  }) {
    final open = intoRule(context, desk, row['version_id'] ?? row['was_version_id']);
    final own = [
      for (final line in rowsOf(row['differs']))
        if (!alike.any((one) => _isSame(one, line))) line,
    ];

    return EntryRow(
      name: isolated(titleIn(strings, row) ?? ''),
      about: saidOf(strings, row['kind']),
      figure: saysHow ? _said(strings, row) : null,
      beneath: own.isEmpty
          ? null
          : Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: DifferenceLines(own),
            ),
      goesOn: open != null,
      onTap: open,
    );
  }
}

/// The last time the whole version was tried out: whether it still covers what the version says,
/// each case that came out wrong, and the rules nobody wrote a case for.
class _Tried extends StatelessWidget {
  const _Tried({required this.desk, required this.run, required this.act});

  final Desk desk;
  final Json? run;

  /// Trying it out again. Null for somebody who only reads it.
  final Widget? act;

  static int _n(Object? number) => (number as num?)?.toInt() ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final run = this.run;

    if (run == null) {
      return RowPanel(
        title: strings('legal.law.triedOut'),
        about: strings('legal.law.triedOutNote'),
        foot: act,
        children: [Blank(room: Room.row, title: strings('legal.law.neverTried'))],
      );
    }

    final verdict = run['is_current'] == true ? '${run['verdict']}' : 'outdated';
    final (right, wrong) = (_n(run['cases_passed']), _n(run['cases_failed']));
    final without = _n(run['rules_without_cases']);
    final when = strings('legal.law.byOn', {
      'name': named(run['ran_by']),
      'date': isolated(formats.dateTime('${run['ran_at'] ?? ''}')),
    });

    return RowPanel(
      title: strings('legal.law.triedOut'),
      foot: act,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.three),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              // It has the whole line: beside the name it would break that in large letters.
              NewsMark(
                strings('legal.law.verdict.$verdict'),
                news: switch (verdict) {
                  'passed' => News.good,
                  'failed' => News.critical,
                  _ => News.watch,
                },
              ),
              MergeSemantics(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(strings('legal.law.casesRight'), style: context.type.bodySmall),
                    LeadCount(
                      right,
                      of: '${strings('app.of')} ${isolated(formats.count(right + wrong))}',
                    ),
                  ],
                ),
              ),
              if (right + wrong > 0)
                InHue(
                  (hues) => hues.teal,
                  child: WayMarks([
                    for (var one = 0; one < right; one++) 'done',
                    for (var one = 0; one < wrong; one++) 'failed',
                  ]),
                ),
              SmallWords([
                strings('legal.law.pair', {'label': strings('legal.law.triedBy'), 'value': when}),
                if (without > 0)
                  strings('legal.law.pair', {
                    'label': strings('legal.law.withoutCases'),
                    'value': isolated(formats.count(without)),
                  }),
                strings('legal.law.triedOutNote'),
              ]),
            ],
          ),
        ),
        for (final rule in rowsOf(run['results']))
          if ([
                for (final one in rowsOf(rule['cases']))
                  if (one['passed'] != true) one,
              ]
              case final failed when failed.isNotEmpty)
            _wrong(context, strings, rule, failed),
      ],
    );
  }

  /// A rule that came out wrong, over the cases it did so in.
  Widget _wrong(BuildContext context, Strings strings, Json rule, List<Json> failed) {
    final open = intoRule(context, desk, rule['version_id']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(
          name: isolated(titleIn(strings, rule) ?? ''),
          about: strings.plural('legal.law.casesWrong', failed.length),
          goesOn: open != null,
          onTap: open,
        ),
        Padding(
          padding: const EdgeInsetsDirectional.only(start: Space.four),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [for (final one in failed) CaseRow(one)],
          ),
        ),
      ],
    );
  }
}
