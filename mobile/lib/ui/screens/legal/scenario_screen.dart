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
import 'scenario_effect.dart';
import 'scenario_forms.dart';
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

  /// What stands between the question and a plan. Answering one more question undoes an approval
  /// that was asked for, so it is no longer what the page is waiting for.
  RecordAct? _next(BuildContext context, Json record) {
    final strings = Strings.of(context);
    final scenario = mapOf(record['scenario']);
    if (!_mayEdit(scenario)) return null;

    final answer = mapOrNull(record['answer']);
    final RecordAct? next = switch (standingOf(scenario)) {
      'blocked' => RecordAct(strings('legal.scenario.askToday'), () => _askToday(scenario)),
      'approved' => RecordAct(strings('legal.scenario.plan.adopt'), () => _adopt(scenario)),
      'not_asked' || 'rejected' when answer != null && _isAsked(answer) => _answer(
        context,
        scenario,
        answer,
        strings('legal.scenario.answer.all'),
      ),
      _ => null,
    };

    return next == null ? null : RecordAct(next.label, next.work, primary: true);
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
        next: (context, record, _) => _next(context, record),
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
      if (past == null && problems.isNotEmpty) ...[
        NoteBox(
          tone: Urgency.warning,
          title: strings('legal.scenario.blocked'),
          lines: [
            for (final problem in problems) ?inLanguage(strings, problem['en'], problem['ar']),
            if (_mayEdit(scenario)) strings('legal.scenario.askTodayMeans'),
          ],
        ),
        question,
      ],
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
          question,
        ),
      if (isMine && run == null) _Plan(this, scenario),
      if (run == null && scenario['last_run_at'] != null) _Runs(this, scenario),
      if (past != null) _RestedOn(past),
      if (answer != null)
        ExplainNotes([
          wordsOf(strings, answer, 'basis'),
          whyNot(strings, mapOf(answer['optimization'])['coverage']),
          wordsOf(strings, scenario, 'planning_note'),
          wordsOf(strings, mapOf(catalogue['meta']), 'note'),
        ]),
    ];
  }

  List<Widget> _answered(BuildContext context, Reading reading, Widget question) {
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

    return [
      _Lead(
        reading,
        standing: run == null ? standingOf(scenario) : null,
        question: question,
        instead: _mayEdit(scenario) && listOf(answer['assumed_answers']).isNotEmpty
            ? _answer(context, scenario, answer, strings('legal.scenario.answer.instead'))
            : null,
      ),
      // Unless the table right beneath holds them, or one made for them.
      if (!areSaidIn(
        [?does.tables.firstOrNull, ...figures],
        [for (final one in beside) one.metric],
      ))
        FigureStrip(figures: beside),
      if (nothing != null && nothing != said)
        ProseText(nothing, style: Theme.of(context).textTheme.bodySmall),
      for (final table in does.tables) ScenarioPanel(reading, table, said: said),
      if (does.unknown.isNotEmpty)
        NotKnownYet(
          does.unknown,
          change: _mayEdit(scenario)
              ? RecordAct(
                  strings('legal.scenario.form.change'),
                  () => _write(context, reading.catalogue, scenario),
                )
              : null,
        ),
      if (does.notes.isNotEmpty) SaidOfAll(does.notes),
      for (final one in differences(reading)) WhatDiffers(reading, one),
      for (final table in figures) ScenarioPanel(reading, table, said: said),
      if (listOf(answer['contested_rules']).isNotEmpty) ContestedRules(answer['contested_rules']),
      if (asked.isNotEmpty)
        _StillAsked(
          asked,
          // Where the bar at the foot of the page does not hold it already.
          answer:
              _mayEdit(scenario) &&
                  _isAsked(answer) &&
                  !const ['not_asked', 'rejected'].contains(standingOf(scenario))
              ? _answer(context, scenario, answer, strings('legal.scenario.answer.title'))
              : null,
        ),
      if (duties.asked.isNotEmpty || duties.ruledOut.isNotEmpty)
        DutiesAsked(reading, asked: duties.asked, ruledOut: duties.ruledOut),
      if (duties.silences.isNotEmpty) NoRuleSays(duties.silences),
      if (listOf(answer['outflows']).isNotEmpty)
        CostsAndDates(
          reading,
          // The statement works the scenario out as it stands, which an earlier answer may not be.
          onCashFlow: run == null && _can('finance.view')
              ? () => openPage<void>(
                  context,
                  CashFlowScreen(auth: auth, filters: filters, legalScenario: id),
                )
              : null,
        ),
      if (listOf(answer['risks']).isNotEmpty) WhatCouldGoWrong(reading),
      if (tables.isNotEmpty || notes.isNotEmpty)
        IfDifferent(reading, tables: tables, notes: notes, said: said),
      if (listOf(mapOf(answer['optimization'])['options']).isNotEmpty) Reliefs(reading),
      if (listOf(answer['researched']).isNotEmpty) Findings(reading),
    ];
  }
}

// ─── The answer, and what was supposed to reach it ───

class _Lead extends StatelessWidget {
  const _Lead(
    this.reading, {
    required this.standing,
    required this.question,
    required this.instead,
  });

  final Reading reading;

  /// Null on an earlier answer, which stands nowhere now.
  final String? standing;

  /// Changes the question, or copies it.
  final Widget question;

  /// Gives the figure a rule was given for want of a better one.
  final RecordAct? instead;

  @override
  Widget build(BuildContext context) {
    final Reading(:strings, :answer, :formats) = reading;
    final theme = Theme.of(context);
    final lead = mapOf(answer['headline']);
    final unread = reading.rows('answers_nobody_asked_for');
    final notes = [
      for (final one in reading.rows('taken_as')) ?inLanguage(strings, one['en'], one['ar']),
      if (unread.isNotEmpty)
        strings('legal.scenario.unasked', {
          'answers': formats.list([for (final one in unread) named(reading.words(one, 'label'))]),
        }),
    ];

    return LeadFigure(
      label: reading.words(lead, 'label') ?? '',
      metric: Metric.from(lead['figure']),
      verdict: reading.words(lead, 'statement'),
      answer: [
        for (final one in rowsOf(lead['also']))
          if (inLanguage(strings, one['en'], one['ar']) case final words?)
            ProseText(
              words,
              style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurface),
            ),
        // An approved relief is listed further down and in no figure: whether it applies is for a
        // person to decide.
        if (listOf(mapOf(answer['optimization'])['options']).isNotEmpty)
          ProseText(
            strings('legal.scenario.reliefs.notTakenOff'),
            style: theme.textTheme.bodySmall,
          ),
        Wrap(
          spacing: 8,
          runSpacing: 6,
          children: [
            StatusChip(strings('legal.scenario.simulated'), tone: Tone.note.of(context)),
            if (standing case final now? when now != 'not_asked') StandingChip(now),
          ],
        ),
        ProseText(strings('legal.scenario.supposedNote'), style: theme.textTheme.bodySmall),
      ],
      scope: [
        for (final (label, says) in _facts(reading)) Fact(label, says),
        for (final note in notes)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: ProseText(note, style: theme.textTheme.bodySmall),
          ),
        if (instead != null) ActRow([RecordAct(instead!.label, instead!.work, quiet: true)]),
        Padding(padding: const EdgeInsets.only(top: 8), child: question),
      ],
    );
  }

  static List<(String label, String says)> _facts(Reading reading) {
    final Reading(:strings, :scenario, :formats) = reading;
    final supposed = reading.rows('assumptions');
    final changes = supposed.where((one) => one['kind'] == 'change');
    final currency = supposed.where((one) => one['kind'] == 'currency').firstOrNull?['value'];
    // Said with each amount, where there is one.
    final hasAmounts = supposed.any(
      (one) => const ['decimal', 'bands', 'amounts_by_jurisdiction'].contains(one['kind']),
    );

    return [
      for (final (label, says) in [
        (strings('legal.scenario.about'), aboutWhom(strings, scenario)),
        (strings('legal.scenario.where'), placesOf(strings, scenario)),
        (
          strings('legal.scenario.supposed'),
          formats.list([for (final one in changes) changeInWords(strings, one)]),
        ),
        for (final one in supposed)
          if (one['kind'] != 'change' && (one['kind'] != 'currency' || !hasAmounts))
            (
              reading.words(one, 'label') ?? '',
              supposedInWords(
                strings,
                one,
                currency: currency,
                placeOf: reading.placeOf,
                companyOf: reading.companyOf,
              ),
            ),
        for (final one in questionsAsked(reading.rows('answered')))
          (questionInWords(strings, one), answerInWords(strings, one)),
        (strings('legal.scenario.rulesOn'), dayOf(strings, reading.answer['as_of'])),
      ])
        if (says.isNotEmpty) (label, says),
    ];
  }
}

/// What the rules ask that nothing supposed answers.
class _StillAsked extends StatelessWidget {
  const _StillAsked(this.questions, {required this.answer});

  final List<Json> questions;
  final RecordAct? answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Panel(
      title: strings('legal.scenario.openQuestions'),
      note: strings('legal.scenario.openQuestionsNote'),
      rows: [
        for (final one in questions)
          PanelRow(
            children: [
              Text(
                questionInWords(strings, one),
                style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
              ),
              ProseText(askedBy(strings, one), style: theme.textTheme.bodySmall),
              if (one['answerable'] == false)
                if (wordsOf(strings, one, 'why_not') case final why?)
                  ProseText(why, style: theme.textTheme.bodySmall),
            ],
          ),
      ],
      foot: answer == null ? null : ActRow([answer]),
    );
  }
}

// ─── Whether it is the plan ───

/// Put forward by its author, agreed to where every other approval is, and then adopted. Adopting
/// one says that it was chosen, and nothing about what the law requires.
class _Plan extends StatelessWidget {
  const _Plan(this.page, this.scenario);

  final ScenarioScreen page;
  final Json scenario;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final plan = mapOf(scenario['adoption']);
    final state = plan['state'];
    final mayEdit = page._mayEdit(scenario);

    return Panel(
      title: strings('legal.scenario.plan.title'),
      rows: [
        PanelRow(
          children: [
            ProseText(
              strings('legal.scenario.plan.$state', {
                'by': plan['decided_by'] == null
                    ? strings('legal.scenario.plan.somebody')
                    : named(plan['decided_by']),
                'date': plan['decided_at'] == null
                    ? ''
                    : isolated(formatsOf(context).dateTime('${plan['decided_at']}')),
              }),
              style: Theme.of(context).textTheme.bodyLarge,
            ),
            if (state == 'waiting')
              LinkText(
                strings('legal.scenario.plan.openApprovals'),
                onTap: () =>
                    openPage<void>(context, LegalModule.approvals.screen(page.auth, page.filters)),
              ),
          ],
        ),
      ],
      foot: mayEdit
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ActRow([
                  if (scenario['runnable'] == true && (state == 'not_asked' || state == 'rejected'))
                    RecordAct(
                      strings(
                        state == 'rejected'
                            ? 'legal.scenario.plan.askAgain'
                            : 'legal.scenario.plan.ask',
                      ),
                      () async {
                        await page._scenarios.ask(page.id);

                        return true;
                      },
                    ),
                ]),
                ActRow([
                  RecordAct.asking(
                    strings('legal.scenario.plan.remove'),
                    () => FormSheet(
                      title: strings('legal.scenario.plan.remove'),
                      body: strings('legal.scenario.plan.removeNote', {
                        'name': named(scenario['name']),
                      }),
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
              ],
            )
          : null,
    );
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
  Widget build(BuildContext context) => AsyncSection<Json>(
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

    return FoldedParts([
      (
        title: strings.plural('legal.scenario.runs.rested', rules.length),
        said: null,
        children: [
          for (final rule in rules)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: ProseText(
                strings('legal.scenario.runs.rule', {
                  'rule': named(wordsOf(strings, rule, 'title') ?? rule['rule_key']),
                  'pack': named(rule['pack']),
                  'version': isolated('${rule['pack_version']}'),
                }),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            ),
        ],
      ),
    ]);
  }
}
