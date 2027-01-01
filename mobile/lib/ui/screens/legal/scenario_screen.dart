/// One scenario: what a decision would bring, what was supposed to say so, and what is still not
/// known.
///
/// Nothing here has happened. The page says so once, at its head, and nothing on it can be filed,
/// paid or written into a company's record.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/planning_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../cash_flow_screen.dart';
import 'act_sheet.dart';
import 'expansion_words.dart' show dayOf, wordsOf;
import 'form_asks.dart';
import 'legal_modules.dart';
import 'legal_rates.dart' show ContestedRules;
import 'paper_pieces.dart';
import 'place_parts.dart';
import 'scenario_effect.dart';
import 'scenario_forms.dart';
import 'scenario_lead.dart';
import 'scenario_parts.dart';
import 'scenario_tables.dart';
import 'scenario_words.dart';

class ScenarioScreen extends StatelessWidget {
  const ScenarioScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.run,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// An earlier time it was worked out, to show what it said then.
  final int? run;

  ScenarioRepository get _scenarios => ScenarioRepository(auth.api);

  bool _can(String permission) => auth.user?.can(permission) ?? false;

  bool get _seesTheBooks => _can('finance.view') && _can('finance.view_simulations');

  bool _mayWrite(Json scenario) =>
      run == null &&
      _can('legal.manage_entities') &&
      (_seesTheBooks || !isFromTheBooks('${scenario['scenario_type']}'));

  bool _mayEdit(Json scenario) => _mayWrite(scenario) && scenario['may_edit'] == true;

  /// Changes the question, or keeps a [copy] of it as a new one.
  Future<Object?> _write(
    BuildContext context,
    Json catalogue,
    Json scenario, {
    bool copy = false,
  }) async {
    final kind = '${scenario['scenario_type']}';
    final made = await sheetOf(
      context,
      () => scenarioChoices(auth.api, kind),
      (choices) => scenarioSheet(
        Strings.of(context),
        auth.api,
        catalogue,
        choices,
        kind: kind,
        currency: filters.currency,
        scenario: scenario,
        copy: copy,
      ),
    );

    return switch (made) {
      null => null,
      {'id': final Object other} when idOf(other) != id => {'id': other},
      _ => true,
    };
  }

  Future<Object?> _askToday(Json scenario) async {
    await _scenarios.save(restated(scenario, asOf: today()));

    return true;
  }

  Future<Object?> _adopt(Json scenario) async {
    await _scenarios.adopt(id, mapOf(scenario['adoption'])['approval_id']);

    return true;
  }

  RecordAct _answer(BuildContext context, Json scenario, Json answer, String words) {
    final questions = answerable(answer);

    return RecordAct(
      words,
      () => sheetOf(
        context,
        () => answerChoices(auth.api, questions),
        (offered) => answerSheet(
          Strings.of(context),
          auth.api,
          offered,
          scenario: scenario,
          questions: questions,
        ),
      ),
    );
  }

  static bool _isAsked(Json answer) =>
      rowsOf(answer['open_questions']).any((one) => one['answerable'] != false);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return SupposedFigures(
      child: RecordPage<Json>(
        title: strings('legal.scenario.title'),
        load: () => switch (run) {
          final past? => _scenarios.run(id, past),
          null => _scenarios.outcome(id),
        },
        words: _scenarios.kinds,
        notFound: (
          title: strings('legal.scenario.notHere'),
          body: strings('legal.scenario.notHereBody'),
        ),
        open: (other) => ScenarioScreen(auth: auth, filters: filters, id: other),
        regions: _regions,
      ),
    );
  }

  List<Widget> _regions(BuildContext context, Json record, Json catalogue) {
    final strings = Strings.of(context);
    final scenario = mapOf(record['scenario']);
    final answer = mapOrNull(record['answer']);
    final past = mapOrNull(record['run']);
    final problems = rowsOf(record['problems']);
    final isMine = scenario['is_mine'] == true;
    final question = ActRow([
      if (_mayEdit(scenario))
        RecordAct(
          strings('legal.scenario.form.change'),
          () => _write(context, catalogue, scenario),
        ),
      if (_mayWrite(scenario))
        RecordAct(
          strings(isMine ? 'legal.scenario.form.copy' : 'legal.scenario.form.copyTheirs'),
          () => _write(context, catalogue, scenario, copy: true),
          quiet: _mayEdit(scenario),
        ),
    ]);

    return [
      RecordHead(
        title: '${scenario['name']}',
        lines: [
          wordsOf(strings, scenario, 'scenario_type_label'),
          if (scenario['description'] case final note?) written('$note'),
        ],
      ),
      if (past != null) _Past(past, problems: problems, reproduced: record['reproduced']),
      if (past == null && problems.isNotEmpty)
        _Blocked(this, scenario, problems, question: question),
      if (answer != null)
        ..._answered(
          context,
          Reading(
            strings,
            scenario: scenario,
            answer: answer,
            catalogue: catalogue,
            places: rowsOf(record['places']),
          ),
          past,
        ),
      if (answer == null) ...[
        if (isMine && run == null) _Plan(this, scenario),
        if (run == null && scenario['last_run_at'] != null)
          Tile(padding: _folds, child: _Runs(this, scenario)),
      ],
      if (answer != null)
        ExplainNotes([
          wordsOf(strings, answer, 'basis'),
          whyNot(strings, mapOf(answer['optimization'])['coverage']),
          wordsOf(strings, scenario, 'planning_note'),
          wordsOf(strings, mapOf(catalogue['meta']), 'note'),
        ]),
    ];
  }

  List<Widget> _answered(BuildContext context, Reading reading, Json? past) {
    final Reading(:strings, :scenario, :answer) = reading;
    final lead = mapOf(answer['headline']);
    // Why the figure the page leads with is missing is said there, and once.
    final said = lead['figure'] == null ? null : whyNot(strings, lead['figure']);
    final nothing = whyNoFigures(reading);
    final duties = dutiesOf(reading);
    final (:tables, :notes) = ifDifferent(reading);
    final asked = questionsAsked(reading.rows('open_questions'));
    final does = whatItDoes(reading);
    final figures = scenarioTables(reading);
    final beside = [
      for (final one in rowsOf(lead['beside']))
        StripFigure(reading.words(one, 'label') ?? '', Metric.from(one['figure'])),
    ];
    final drawn = {for (final bar in barsOf(reading)) (bar.metric.currency, '${bar.metric.raw}')};
    bool isDrawn(ScenarioTable table) =>
        drawn.isNotEmpty &&
        table.rows.every(
          (row) => switch (row.beside) {
            FigureCell(:final metric) => drawn.contains((metric.currency, '${metric.raw}')),
            _ => false,
          },
        );
    final mayEdit = _mayEdit(scenario);
    final standing = run == null ? standingOf(scenario) : null;
    final mayAnswer = mayEdit && _isAsked(answer);
    final hasPlan = scenario['is_mine'] == true && run == null;
    // One thing waits on the signal: the plan once it was agreed to, then what the rules ask, then asking for approval.
    final isPlanNext = hasPlan && mayEdit && (standing == 'approved' || !mayAnswer);
    final plan = hasPlan
        ? (Cuts? grip) =>
              _Plan(this, scenario, grip: grip, isNext: isPlanNext && standing != 'waiting')
        : null;
    final questions = asked.isEmpty
        ? null
        : (Cuts? grip) => _StillAsked(
            asked,
            grip: grip,
            isNext: mayAnswer && standing != 'approved',
            answer: mayAnswer
                ? _answer(
                    context,
                    scenario,
                    answer,
                    strings(
                      const ['not_asked', 'rejected'].contains(standing)
                          ? 'legal.scenario.answer.all'
                          : 'legal.scenario.answer.title',
                    ),
                  )
                : null,
          );
    final waits = [if (isPlanNext) ?plan, ?questions, if (!isPlanNext) ?plan];
    final change = mayEdit
        ? RecordAct(
            strings('legal.scenario.form.change'),
            () => _write(context, reading.catalogue, scenario),
          )
        : null;
    final instead = mayEdit && listOf(answer['assumed_answers']).isNotEmpty
        ? _answer(context, scenario, answer, strings('legal.scenario.answer.instead'))
        : null;
    final isKept = run == null && scenario['last_run_at'] != null;

    return [
      Sides([
        if (waits.isNotEmpty && Gripping.isFor(context))
          Gripping(
            above: (grip) => ScenarioLead(reading, grip: grip),
            below: (grip) => waits.first(grip),
          )
        else ...[
          ScenarioLead(reading),
          if (waits.isNotEmpty) waits.first(null),
        ],
        for (final one in waits.skip(1)) one(null),
        Aside(
          WhatWasSupposed(
            reading,
            acts: ActRow([
              if (does.unknown.isEmpty) change,
              if (instead != null) RecordAct(instead.label, instead.work, quiet: true),
              if (_mayWrite(scenario))
                RecordAct(
                  strings(
                    scenario['is_mine'] == true
                        ? 'legal.scenario.form.copy'
                        : 'legal.scenario.form.copyTheirs',
                  ),
                  () => _write(context, reading.catalogue, scenario, copy: true),
                  quiet: mayEdit,
                ),
            ]),
          ),
        ),
        if (does.unknown.isNotEmpty) Aside(NotKnownYet(does.unknown, change: change)),
        // Unless the drawing, the table right beneath or one made for them holds them.
        if (drawn.isEmpty &&
            !areSaidIn(
              [?does.tables.firstOrNull, ...figures],
              [for (final one in beside) one.metric],
            ))
          Aside(FigureStrip(figures: beside)),
        if (nothing != null && nothing != said)
          ProseText(nothing, style: Theme.of(context).textTheme.bodySmall),
        // What holds for all of them stands at the foot of the last, and not on the ground between two pieces.
        for (final (at, table) in does.tables.indexed)
          ScenarioPanel(
            reading,
            table,
            said: said,
            more: does.notes.isEmpty || at < does.tables.length - 1 ? null : SaidOfAll(does.notes),
          ),
        if (does.tables.isEmpty && does.notes.isNotEmpty) SaidOfAll(does.notes),
        for (final one in differences(reading)) WhatDiffers(reading, one),
        for (final table in figures)
          if (!isDrawn(table)) ScenarioPanel(reading, table, said: said),
        if (listOf(answer['contested_rules']).isNotEmpty) ContestedRules(answer['contested_rules']),
        Aside(
          Tile(
            padding: _folds,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // What the drawing shows already, with the rate of each and who bears it.
                for (final table in figures)
                  if (isDrawn(table))
                    PartOfPlace(
                      name: table.title,
                      stands: liesIn(strings, [for (final row in table.rows) row.what]),
                      child: ScenarioPanel(reading, table, said: said),
                    ),
                if (duties.asked.isNotEmpty || duties.ruledOut.isNotEmpty)
                  PartOfPlace(
                    name: strings('legal.scenario.duties'),
                    stands: countsOf(strings, [
                      for (final one in duties.asked)
                        strings('legal.scenario.applies.${one['applies']}'),
                      for (final _ in duties.ruledOut) strings('legal.scenario.applies.no'),
                    ]),
                    child: DutiesAsked(reading, asked: duties.asked, ruledOut: duties.ruledOut),
                  ),
                if (duties.silences.isNotEmpty)
                  PartOfPlace(
                    name: strings('legal.scenario.noRule'),
                    child: NoRuleSays(duties.silences),
                  ),
                if (listOf(answer['outflows']).isNotEmpty)
                  PartOfPlace(
                    name: strings('legal.scenario.costs'),
                    stands: liesIn(strings, [
                      for (final one in reading.rows('outflows')) reading.words(one, 'label'),
                    ]),
                    child: CostsAndDates(
                      reading,
                      // The statement works the scenario out as it stands, which an earlier answer may not be.
                      onCashFlow: run == null && _can('finance.view')
                          ? () => openPage<void>(
                              context,
                              CashFlowScreen(auth: auth, filters: filters, legalScenario: id),
                            )
                          : null,
                    ),
                  ),
                if (listOf(answer['risks']).isNotEmpty)
                  PartOfPlace(
                    name: strings('legal.scenario.risks'),
                    stands: countsOf(strings, [
                      for (final one in reading.rows('risks'))
                        strings('legal.risk.severity.${one['severity']}'),
                    ]),
                    child: WhatCouldGoWrong(reading),
                  ),
                if (tables.isNotEmpty || notes.isNotEmpty)
                  PartOfPlace(
                    name: strings('legal.scenario.different.title'),
                    stands: liesIn(strings, [for (final table in tables) table.title]),
                    child: IfDifferent(reading, tables: tables, notes: notes, said: said),
                  ),
                if (listOf(mapOf(answer['optimization'])['options']).isNotEmpty)
                  PartOfPlace(
                    name: strings('legal.scenario.reliefs.title'),
                    stands: liesIn(strings, [
                      for (final one in rowsOf(mapOf(answer['optimization'])['options']))
                        reading.titleOf(one),
                    ]),
                    child: Reliefs(reading),
                  ),
                if (listOf(answer['researched']).isNotEmpty)
                  PartOfPlace(
                    name: strings('legal.scenario.findings.title'),
                    stands: liesIn(strings, [
                      for (final one in reading.rows('researched')) reading.titleOf(one),
                    ]),
                    child: Findings(reading),
                  ),
                if (isKept) _Runs(this, scenario),
                if (past != null) _RestedOn(past),
              ],
            ),
          ),
        ),
      ]),
    ];
  }

  static const _folds = EdgeInsets.symmetric(vertical: Space.two);
}

/// A question that cannot be answered as it stands: why, and gripping into it the way to ask it again.
class _Blocked extends StatelessWidget {
  const _Blocked(this.page, this.scenario, this.problems, {required this.question});

  final ScenarioScreen page;
  final Json scenario;
  final List<Json> problems;
  final Widget question;

  @override
  Widget build(BuildContext context) {
    final mayEdit = page._mayEdit(scenario);

    return mayEdit && Gripping.isFor(context)
        ? Gripping(above: (grip) => _why(context, grip), below: (grip) => _again(context, grip))
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [_why(context, null), if (mayEdit) _again(context, null)],
          );
  }

  Widget _why(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('legal.scenario.blocked'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            for (final problem in problems)
              if (inLanguage(strings, problem['en'], problem['ar']) case final why?)
                ProseText(why, style: context.type.titleMedium),
            FractionallySizedBox(
              widthFactor: grip == null ? 1 : 0.46,
              alignment: AlignmentDirectional.centerStart,
              child: question,
            ),
          ],
        ),
      ),
    );
  }

  Widget _again(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.scenario.plan.askAgain'))),
            ProseText(strings('legal.scenario.askTodayMeans'), style: context.type.bodyMedium),
            ActRow([
              RecordAct(
                strings('legal.scenario.askToday'),
                () => page._askToday(scenario),
                primary: true,
              ),
            ]),
          ],
        ),
      ),
    );
  }
}

/// What the rules ask that nothing supposed answers.
class _StillAsked extends StatelessWidget {
  const _StillAsked(this.questions, {required this.answer, required this.isNext, this.grip});

  final List<Json> questions;
  final RecordAct? answer;

  /// It is what the page waits for.
  final bool isNext;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: isNext ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.scenario.openQuestions'))),
            for (final one in questionsRead(strings, questions))
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  ProseText(questionInWords(strings, one), style: context.type.titleMedium),
                  ProseText(askedBy(strings, one), style: context.type.bodySmall),
                  if (one['answerable'] == false)
                    if (wordsOf(strings, one, 'why_not') case final why?)
                      ProseText(why, style: context.type.bodySmall),
                ],
              ),
            ProseText(strings('legal.scenario.openQuestionsNote'), style: context.type.bodySmall),
            if (answer case final answer?)
              ActRow([RecordAct(answer.label, answer.work, primary: isNext)]),
          ],
        ),
      ),
    );
  }
}

// ─── Whether it is the plan ───

/// Put forward by its author, agreed to where every other approval is, and then adopted. Adopting
/// one says that it was chosen, and nothing about what the law requires.
class _Plan extends StatelessWidget {
  const _Plan(this.page, this.scenario, {this.isNext = false, this.grip});

  final ScenarioScreen page;
  final Json scenario;

  /// It is what the page waits for.
  final bool isNext;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final plan = mapOf(scenario['adoption']);
    final state = plan['state'];
    final isPlan = state == 'adopted';

    return Tile(
      rank: isNext ? Rank.signal : Rank.usual,
      block: isPlan ? (hues) => hues.teal : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.scenario.plan.title'))),
            ProseText(
              strings('legal.scenario.plan.$state', {
                'by': plan['decided_by'] == null
                    ? strings('legal.scenario.plan.somebody')
                    : named(plan['decided_by']),
                'date': plan['decided_at'] == null
                    ? ''
                    : isolated(formatsOf(context).dateTime('${plan['decided_at']}')),
              }),
              style: context.type.titleMedium,
            ),
            if (state == 'waiting')
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(
                  strings('legal.scenario.plan.openApprovals'),
                  onPressed: () => openPage<void>(
                    context,
                    LegalModule.approvals.screen(page.auth, page.filters),
                  ),
                ),
              ),
            if (page._mayEdit(scenario)) ..._acts(context, state),
          ],
        ),
      ),
    );
  }

  List<Widget> _acts(BuildContext context, Object? state) {
    final strings = Strings.of(context);

    return [
      if (scenario['runnable'] == true && state == 'approved')
        ActRow([
          RecordAct(
            strings('legal.scenario.plan.adopt'),
            () => page._adopt(scenario),
            primary: isNext,
          ),
        ]),
      if (scenario['runnable'] == true && (state == 'not_asked' || state == 'rejected'))
        ActRow([
          RecordAct(
            strings(
              state == 'rejected' ? 'legal.scenario.plan.askAgain' : 'legal.scenario.plan.ask',
            ),
            () async {
              await page._scenarios.ask(page.id);

              return true;
            },
            primary: isNext,
          ),
        ]),
      ActRow([
        RecordAct.asking(
          strings('legal.scenario.plan.remove'),
          () => FormSheet(
            title: strings('legal.scenario.plan.remove'),
            about: named(scenario['name']),
            body: strings('legal.scenario.plan.removeNote', {'name': named(scenario['name'])}),
            action: strings('legal.scenario.plan.remove'),
            danger: true,
            send: (_) async {
              await page._scenarios.remove(page.id);

              return true;
            },
          ),
          quiet: true,
        ),
      ], done: (_) async => Navigator.of(context).pop()),
    ];
  }
}

// ─── When it was worked out ───

/// Opening a scenario is itself a run, and the books change daily: the last few are what somebody
/// comes back for.
class _Runs extends StatelessWidget {
  const _Runs(this.page, this.scenario);

  final ScenarioScreen page;
  final Json scenario;

  static const _shown = 3;

  @override
  Widget build(BuildContext context) => PartOfPlace(
    name: Strings.of(context)('legal.scenario.runs.title'),
    stands: Strings.of(context)('legal.scenario.workedOutOn', {
      'date': dayOf(Strings.of(context), scenario['last_run_at']),
    }),
    child: _kept(),
  );

  Widget _kept() => AsyncSection<Json>(
    // Asked for again with each answer.
    key: ValueKey('runs/${scenario['last_run_at']}'),
    load: () => page._scenarios.runs(page.id),
    rows: 3,
    builder: (context, kept) {
      final strings = Strings.of(context);
      final runs = rowsOf(kept['data']);
      final earlier = runs.skip(_shown).toList();

      return Panel(
        title: strings('legal.scenario.runs.title'),
        rows: [for (final run in runs.take(_shown)) _row(context, run)],
        foot: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 4,
          children: [
            if (earlier.isNotEmpty)
              FoldedPart(
                title: strings.plural('legal.scenario.runs.earlier', earlier.length),
                inset: 0,
                children: [for (final run in earlier) _row(context, run)],
              ),
            if (wordsOf(strings, mapOf(kept['meta']), 'note') case final note?)
              ProseText(note, style: Theme.of(context).textTheme.bodySmall),
          ],
        ),
      );
    },
  );

  Widget _row(BuildContext context, Json run) {
    final strings = Strings.of(context);
    final times = (run['times'] as num?)?.toInt() ?? 1;

    return PanelRow(
      onTap: () => openPage<void>(
        context,
        ScenarioScreen(auth: page.auth, filters: page.filters, id: page.id, run: idOf(run['id'])),
      ),
      children: [
        ProseText(
          strings(times > 1 ? 'legal.scenario.runs.several' : 'legal.scenario.runs.once', {
            'date': isolated(formatsOf(context).dateTime('${run['last_ran_at']}')),
            'rules': dayOf(strings, run['as_of']),
            'times': strings.plural('legal.scenario.runs.times', times),
          }),
          style: Theme.of(context).textTheme.bodyLarge,
        ),
      ],
    );
  }
}

/// That this is what it said on another day, and whether it still comes to the same.
class _Past extends StatelessWidget {
  const _Past(this.run, {required this.problems, required this.reproduced});

  final Json run;
  final List<Json> problems;
  final Object? reproduced;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return NoteBox(
      tone: problems.isEmpty ? Urgency.info : Urgency.warning,
      title: strings('legal.scenario.runs.of', {
        'date': isolated(formatsOf(context).dateTime('${run['last_ran_at']}')),
      }),
      lines: [
        for (final problem in problems) ?inLanguage(strings, problem['en'], problem['ar']),
        if (problems.isEmpty)
          strings(switch (reproduced) {
            true => 'legal.scenario.runs.same',
            false => 'legal.scenario.runs.different',
            // Kept before an answer said what happens to the profit, so there is nothing to hold
            // it against word for word.
            _ => 'legal.scenario.runs.earlierForm',
          }),
      ],
      action: LinkText(
        strings('legal.scenario.runs.now'),
        onTap: () => Navigator.of(context).pop(),
      ),
    );
  }
}

/// The approved rules an earlier answer rests on, in the versions it was given with.
class _RestedOn extends StatelessWidget {
  const _RestedOn(this.run);

  final Json run;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rules = rowsOf(run['rule_versions']);
    if (rules.isEmpty) return const SizedBox.shrink();

    return PartOfPlace(
      name: strings.plural('legal.scenario.runs.rested', rules.length),
      child: Padding(
        padding: EdgeInsets.fromLTRB(Tile.room.left, 0, Tile.room.right, Space.three),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            for (final rule in rules)
              ProseText(
                strings('legal.scenario.runs.rule', {
                  'rule': named(wordsOf(strings, rule, 'title') ?? rule['rule_key']),
                  'pack': named(rule['pack']),
                  'version': isolated('${rule['pack_version']}'),
                }),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
          ],
        ),
      ),
    );
  }
}
