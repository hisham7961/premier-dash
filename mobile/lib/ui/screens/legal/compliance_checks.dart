/// The checks a business runs: names compared with sanctions lists, and its own controls.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart';
import 'decided_likenesses.dart';

/// Names of this entity compared with sanctions lists somebody uploaded.
///
/// No line here can say "clear". A comparison says which list it used and how old that list was; a
/// likeness is a name on a list that a person still has to look at; and a name nothing was compared
/// with is reported as not compared.
class ScreeningPanel extends StatelessWidget {
  const ScreeningPanel(this.desk, {super.key});

  final ComplianceDesk desk;

  /// How alike two spellings are, sent as a share of one and read as a per cent.
  static String _alike(Object? share) {
    final part = Decimal.tryParse(share);
    if (part == null) return '—';
    final (whole, hundredths) = part.roundTo(2).split();

    return figureRun('${int.parse('$whole$hundredths')}', percent: true);
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: desk.repository.screenings,
    panel: true,
    rows: 4,
    builder: (context, answer) => _screen(context, rowsOf(answer['data']), mapOf(answer['meta'])),
  );

  Widget _screen(BuildContext context, List<Json> runs, Json meta) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final words = mapOf(meta['words']);
    final position = Metric.from(meta['position']);
    final searched = countOf(position.meta['runs_that_searched_a_dated_list']);
    final unsearched = countOf(position.meta['runs_that_reached_no_usable_list']);
    final onFile = countOf(meta['on_file']);

    /// Likenesses that wait for a person, before the history of what was compared.
    final waiting = [
      for (final run in runs)
        for (final match in rowsOf(run['matches']))
          if (match['adjudication'] == 'pending') (run, match),
    ];

    String listNamed(Object? list) => listCalled(strings, formats, list);
    final decisions = rowsOf(meta['decisions']);
    final listed = countOf(meta['listed']);

    /// What was said the last time these two were compared, for whoever is asked again.
    List<String> lastTime(Json match) => switch (mapOrNull(match['before'])) {
      final before? => [
        strings('legal.compliance.screening.lastTime', {
          'decision': kept(wordFor(strings, words['adjudications'], before['adjudication'])),
          'name': kept(before['decided_by']),
          'when': formats.dateTime('${before['decided_at']}'),
          'reason': kept(before['reason']),
        }),
        if (before['marked'] == true) strings('legal.compliance.screening.stillMarked'),
      ],
      null => const [],
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        LeadFigure(
          label: strings('legal.compliance.screening.waiting'),
          // With nothing compared there is no count to print: a nought would read as "nothing found".
          metric: position.isAvailable
              ? Metric(state: MetricState.ok, raw: '${waiting.length}')
              : position,
          kind: MetricKind.count,
          answer: [
            if (desk.mayWrite)
              ActBar(
                desk,
                first: onFile > 0
                    ? PageAct(
                        strings.plural('legal.compliance.screening.compareAll', onFile),
                        (_) async => _came(
                          strings,
                          await desk.repository.screen({'everybody_on_file': true}),
                        ),
                      )
                    : null,
                others: [
                  PageAct.asking(
                    strings('legal.compliance.screening.compareOne'),
                    (context) => desk.ask(
                      context,
                      title: strings('legal.compliance.screening.compareOne'),
                      note: strings('legal.compliance.screening.compareNote'),
                      action: strings('legal.compliance.screening.compare'),
                      questions: screeningQuestions(strings, words),
                      save: desk.repository.screen,
                      done: (answer) => _came(strings, answer),
                    ),
                  ),
                ],
              ),
          ],
          scope: [
            if (listed > 0)
              ProseText(
                strings.plural('legal.compliance.screening.listed', listed),
                style: small?.copyWith(
                  color: PremierColors.of(context).text,
                  fontWeight: FontWeight.w600,
                ),
              ),
            if (searched > 0)
              ProseText(
                strings.plural('legal.compliance.screening.searched', searched),
                style: small,
              ),
            if (unsearched > 0)
              ProseText(
                strings.plural('legal.compliance.screening.notSearched', unsearched),
                style: small,
              ),
            ProseText(strings('legal.compliance.screening.neverClear'), style: small),
          ],
        ),
        if (waiting.isNotEmpty)
          RowsCard(
            title: strings('legal.compliance.screening.toDecide'),
            rows: [
              for (final (run, match) in waiting)
                RowTile(
                  title: isolated('${run['subject_label']}'),
                  lines: [
                    // One person can be both an owner and a director, and is decided about as each.
                    wordFor(strings, words['subject_kinds'], run['subject_kind']),
                    strings('legal.compliance.countOf', {
                      'what': strings('legal.compliance.screening.onTheList'),
                      'n': together(strings, [match['name_on_list'], match['reference']]),
                    }),
                    strings('legal.compliance.countOf', {
                      'what': strings('legal.compliance.screening.likeness'),
                      'n': _alike(match['likeness']),
                    }),
                    listNamed(run['list']),
                    ...lastTime(match),
                  ],
                  children: [
                    if (desk.can('legal.approve_actions'))
                      ActBar(
                        desk,
                        others: [
                          PageAct.asking(
                            strings('legal.compliance.screening.decide'),
                            (context) => desk.ask(
                              context,
                              title: strings('legal.compliance.screening.decideTitle'),
                              note: [
                                strings('legal.compliance.screening.decideNote', {
                                  'name': isolated('${run['subject_label']}'),
                                  'listed': isolated('${match['name_on_list']}'),
                                }),
                                strings('legal.compliance.screening.follows'),
                              ].join(' '),
                              questions: matchQuestions(
                                strings,
                                words,
                                opensRisk: desk.mayWrite && match['open_risk_id'] == null,
                              ),
                              save: (sent) => desk.repository.decideMatch(idOf(match['id']), sent),
                            ),
                          ),
                        ],
                      ),
                  ],
                ),
            ],
          ),
        if (decisions.isNotEmpty) DecidedLikenesses(desk, decisions, words),
        FirstFew(
          count: runs.length,
          most: 6,
          builder: (context, shown, more) => RowsCard(
            title: strings('legal.compliance.screening.history'),
            empty: strings('legal.compliance.screening.noRuns'),
            rows: [
              for (final run in runs.take(shown))
                RowTile(
                  title: isolated('${run['subject_label']}'),
                  chips: [
                    StateChip(
                      wordFor(strings, words['outcomes'], run['outcome']),
                      run['outcome'] == 'blocked' ? Signal.warning : signalOf(run['outcome']),
                    ),
                    Text(
                      wordFor(strings, words['subject_kinds'], run['subject_kind']),
                      style: small,
                    ),
                  ],
                  lines: [
                    run['potential_matches'] == null
                        ? strings('legal.compliance.screening.notCompared')
                        : strings('legal.compliance.countOf', {
                            'what': strings('legal.compliance.screening.similar'),
                            'n': formats.count(countOf(run['potential_matches'])),
                          }),
                    said(strings, run, 'because'),
                    together(strings, [
                      listNamed(run['list']),
                      formats.dateTime('${run['ran_at']}'),
                    ]),
                  ],
                ),
            ],
            foot: more,
          ),
        ),
        RowsCard(
          title: strings('legal.compliance.screening.lists'),
          note: desk.can('legal.manage_settings')
              ? strings('legal.compliance.screening.listsAtADesk')
              : null,
          empty: strings('legal.compliance.screening.noLists'),
          rows: [
            for (final list in rowsOf(meta['lists']))
              RowTile(
                title: isolated(said(strings, list, 'publisher')),
                chips: [
                  StateChip(
                    strings(
                      list['usable'] == true
                          ? 'legal.compliance.screening.usable'
                          : 'legal.compliance.screening.cannotBeUsed',
                    ),
                    list['usable'] == true ? Signal.positive : Signal.warning,
                  ),
                ],
                lines: [
                  together(strings, [
                    list['published_on'] == null
                        ? strings('legal.compliance.screening.undatedList')
                        : formats.date('${list['published_on']}'),
                    strings('legal.compliance.countOf', {
                      'what': strings('legal.compliance.screening.names'),
                      'n': formats.count(countOf(list['names'])),
                    }),
                  ]),
                  said(strings, list, 'because'),
                ],
              ),
          ],
        ),
        ExplainNotes([
          strings('legal.compliance.screening.howCompared', {
            'likeness': _alike(meta['likeness_from']),
          }),
        ], title: strings('legal.compliance.screening.howTitle')),
      ],
    );
  }

  /// What a comparison came to, in one line. A name nobody found is never called clear.
  static String _came(Strings strings, Json answer) {
    final data = answer['data'];
    final compared = [
      for (final run in data is List ? rowsOf(data) : [mapOf(data)])
        if (run['potential_matches'] != null) run,
    ];
    if (compared.isEmpty) return strings('legal.compliance.screening.nothingCompared');

    final found = compared.fold(0, (sum, run) => sum + countOf(run['potential_matches']));

    return found > 0
        ? strings.plural('legal.compliance.screening.found', found)
        : strings('legal.compliance.screening.noneFound');
  }
}

/// The checks the business runs on itself: which worked when they were last tested, and what a test
/// found wrong that nobody has put right yet.
///
/// A control whose definition is not complete is counted neither as working nor as failing, and the
/// page says which part is missing.
class ControlsPanel extends StatelessWidget {
  const ControlsPanel(this.desk, {super.key});

  final ComplianceDesk desk;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: desk.repository.controls,
    panel: true,
    rows: 4,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final small = Theme.of(context).textTheme.bodySmall;
      final rows = rowsOf(answer['data']);
      final meta = mapOf(answer['meta']);
      final words = mapOf(meta['words']);
      final unfinished = rows.where((row) => row['complete'] != true).length;
      final faults = [
        for (final row in rows)
          for (final one in rowsOf(row['exceptions']))
            if (one['state'] != 'closed') one,
      ].length;

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 14,
        children: [
          LeadFigure(
            label: strings('legal.compliance.control.working'),
            metric: Metric.from(meta['coverage']),
            kind: MetricKind.percent,
            scope: [
              ProseText(
                strings.plural('legal.compliance.control.defined', rows.length),
                style: small,
              ),
              if (unfinished > 0)
                ProseText(
                  strings.plural('legal.compliance.control.unfinished', unfinished),
                  style: small,
                ),
              ProseText(
                strings.plural('legal.compliance.control.openFaults', faults),
                style: faults > 0
                    ? small?.copyWith(
                        color: PremierColors.of(context).negative,
                        fontWeight: FontWeight.w600,
                      )
                    : small,
              ),
            ],
          ),
          RowsCard(
            title: strings('legal.compliance.control.title'),
            action: desk.mayWrite
                ? (
                    strings('legal.compliance.addTo'),
                    () => desk.ask(
                      context,
                      title: strings('legal.compliance.control.add'),
                      questions: controlQuestions(strings, words),
                      save: (sent) => desk.repository.addControl({
                        ...sent,
                        'required_evidence': sent['required_evidence'] ?? const <String>[],
                      }),
                    ),
                  )
                : null,
            empty: strings('legal.compliance.control.none'),
            rows: [
              for (final control in rows)
                _Control(desk, control, words, key: ValueKey(control['id'])),
            ],
          ),
        ],
      );
    },
  );
}

/// One control: how its last test came out, and folded away what it is for, its tests and what is
/// still wrong.
class _Control extends StatelessWidget {
  const _Control(this.desk, this.control, this.words, {super.key});

  final ComplianceDesk desk;
  final Json control;
  final Json words;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final text = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('legal.compliance.control.$key', args);

    final tests = rowsOf(control['tests']);
    final faults = rowsOf(control['exceptions']);
    final open = faults.where((one) => one['state'] != 'closed').length;
    final last = tests.firstOrNull;
    final missing = [
      for (final part in listOf(control['missing'])) wordFor(strings, words['parts'], part),
    ];
    final risk = mapOrNull(control['risk']);
    final answers = [
      said(strings, control['obligation'], 'title'),
      if (risk != null)
        risk['withheld'] == true ? word('riskWithheld') : said(strings, risk, 'title'),
    ].where((one) => one.isNotEmpty);

    return Folded(
      title: isolated(said(strings, control, 'title')),
      open: open > 0,
      subtitle: Padding(
        padding: const EdgeInsets.only(top: 5),
        child: Wrap(
          spacing: 8,
          runSpacing: 5,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            if (control['complete'] != true)
              StateChip(word('incomplete'), Signal.warning)
            else if (last == null)
              StateChip(word('neverTested'), Signal.info)
            else
              StateChip(
                wordFor(strings, words['results'], last['result']),
                signalOf(last['result']),
              ),
            Text(isolated('${control['control_key']}'), style: text.bodySmall),
          ],
        ),
      ),
      children: [
        if (missing.isNotEmpty)
          ProseText(
            strings('legal.compliance.stillMissing', {'fields': formats.list(missing)}),
            style: text.bodySmall?.copyWith(color: colors.warning),
          ),
        for (final (label, value) in [
          (word('objective'), said(strings, control, 'objective')),
          (word('answers'), formats.list([for (final one in answers) isolated(one)])),
          (
            word('requiredEvidenceShort'),
            formats.list([
              for (final one in listOf(control['required_evidence'])) isolated('$one'),
            ]),
          ),
          (
            word('frequency'),
            control['test_frequency'] == null
                ? ''
                : wordFor(strings, words['frequencies'], control['test_frequency']),
          ),
          (strings('legal.compliance.form.owner'), '${mapOf(control['owner'])['name'] ?? ''}'),
        ])
          if (value.isNotEmpty) FactRow(label, value: value),
        for (final fault in faults) _fault(context, fault),
        for (final test in tests) _test(context, test),
        if (desk.mayWrite) ...[
          const SizedBox(height: 8),
          ActBar(
            desk,
            others: [
              PageAct.asking(
                word('recordTest'),
                (context) => desk.ask(
                  context,
                  title: word('recordTest'),
                  note: said(strings, control, 'title'),
                  questions: controlTestQuestions(strings, words),
                  save: (sent) => desk.repository.recordTest(idOf(control['id']), sent),
                ),
              ),
              PageAct.asking(
                strings('legal.compliance.revise'),
                (context) => desk.ask(
                  context,
                  title: said(strings, control, 'title'),
                  questions: controlQuestions(strings, words, revising: true),
                  held: controlHeld(control),
                  save: (sent) => desk.repository.reviseControl(idOf(control['id']), sent),
                ),
              ),
            ],
          ),
        ],
      ],
    );
  }

  /// What a test found wrong, and what is being done about it.
  Widget _fault(BuildContext context, Json fault) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final text = Theme.of(context).textTheme;
    final closed = fault['state'] == 'closed';
    String word(String key, [Map<String, Object?>? args]) =>
        strings('legal.compliance.control.$key', args);
    String name(Object? who) => who == null ? strings('legal.compliance.nobody') : isolated('$who');

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 5,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 5,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              StateChip(
                wordFor(strings, words['exception_states'], fault['state']),
                signalOf(fault['state']),
              ),
              if (fault['overdue'] == true) StateChip(word('late'), Signal.danger),
              Text(
                word('severityOf', {
                  'severity': wordFor(strings, words['severities'], fault['severity']),
                }),
                style: text.bodySmall,
              ),
            ],
          ),
          ProseText(isolated(said(strings, fault, 'description')), style: text.bodyMedium),
          if (fault['remediation_plan'] case final String plan)
            ProseText(isolated(plan), style: text.bodySmall),
          if (closed)
            ProseText(
              word('closedBy', {
                'name': name(fault['closed_by']),
                'date': formats.date('${fault['closed_at']}'),
              }),
              style: text.bodySmall,
            )
          else ...[
            ProseText(
              strings('legal.compliance.ownedBy', {'name': name(mapOf(fault['owner'])['name'])}),
              style: text.bodySmall,
            ),
            if (fault['target_date'] case final String on) DateDue(on, what: word('target')),
            if (desk.mayWrite)
              ActBar(
                desk,
                others: [
                  PageAct.asking(
                    word('planRemedy'),
                    (context) => desk.ask(
                      context,
                      title: word('planRemedy'),
                      note: said(strings, fault, 'description'),
                      questions: remedyQuestions(strings),
                      held: remedyHeld(fault),
                      save: (sent) => desk.repository.planRemedy(idOf(fault['id']), sent),
                    ),
                  ),
                  if (fault['may_close'] == true)
                    PageAct.asking(
                      word('closeFault'),
                      (context) => desk.ask(
                        context,
                        title: word('closeFault'),
                        note: word('closeNote'),
                        questions: closureQuestions(strings),
                        save: (sent) => desk.repository.closeException(idOf(fault['id']), sent),
                      ),
                    ),
                ],
              ),
            if (desk.mayWrite && fault['may_close'] != true)
              ProseText(word('notByTester'), style: text.bodySmall),
          ],
        ],
      ),
    );
  }

  Widget _test(BuildContext context, Json test) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final text = Theme.of(context).textTheme;
    final looked = [
      for (final one in rowsOf(test['examined']))
        if (one['what'] case final String what)
          isolated(what)
        else if (mapOrNull(one['document']) case final document?)
          document['withheld'] == true
              ? strings('legal.compliance.evidence.titleWithheld')
              : isolated(said(strings, document, 'title')),
    ];

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 5,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              StateChip(
                wordFor(strings, words['results'], test['result']),
                signalOf(test['result']),
              ),
              Text(
                formats.range(test['period_start'] as String?, test['period_end'] as String?) ?? '',
                style: text.bodySmall,
              ),
            ],
          ),
          ProseText(
            strings('legal.compliance.control.testedBy', {
              'name': isolated('${test['tested_by'] ?? strings('legal.compliance.nobody')}'),
            }),
            style: text.bodySmall,
          ),
          if (looked.isNotEmpty)
            ProseText(
              strings('legal.compliance.control.lookedAt', {'what': formats.list(looked)}),
              style: text.bodySmall,
            ),
          if (test['note'] case final String note) ProseText(isolated(note), style: text.bodySmall),
        ],
      ),
    );
  }
}
