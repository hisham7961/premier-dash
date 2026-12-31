/// The checks a business runs on itself: which worked when they were last tested, and what a test found wrong.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'compliance_dates.dart' show farOff;
import 'compliance_pieces.dart';

/// The checks the business runs on itself. How many failed when they were last tested leads, or what share worked where the
/// server can say it, over a lane for each check with its tests in the order of their days. What a test found wrong and nobody
/// has put right grips into it, the most pressing first, where it is dealt with.
///
/// A control whose definition is not complete is counted neither as working nor as failing, and the
/// page says which part is missing.
class ControlsPanel extends StatelessWidget {
  const ControlsPanel(this.desk, {super.key});

  final ComplianceDesk desk;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    called: Strings.of(context)('legal.compliance.control.title'),
    load: desk.repository.controls,
    panel: true,
    rows: 4,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final rows = rowsOf(answer['data']);
      final meta = mapOf(answer['meta']);
      final words = mapOf(meta['words']);
      final faults = [
        for (final row in rows)
          for (final one in rowsOf(row['exceptions']))
            if (one['state'] != 'closed') (row, one),
      ]..sort((a, b) => _order(a.$2).compareTo(_order(b.$2)));
      final first = faults.firstOrNull;
      final unfinished = rows.where((row) => row['complete'] != true).length;
      if (rows.isEmpty) return _first(context, mapOf(answer['meta']), words);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ...gripped(
            context,
            above: (grip) => _lead(context, rows, meta, words, grip),
            below: first == null
                ? null
                : (grip) =>
                      _FaultWaits(desk, first.$1, first.$2, words, all: faults.length, grip: grip),
          ),
          RowPanel(
            title: strings('legal.compliance.control.title'),
            about: unfinished == 0
                ? null
                : strings.plural('legal.compliance.control.unfinished', unfinished),
            beside: desk.mayWrite
                ? addsTo(strings('legal.compliance.addTo'), () => _add(context, words))
                : null,
            children: [
              for (final control in rows)
                _Control(
                  desk,
                  control,
                  words,
                  waits: first == null ? null : first.$2['id'],
                  key: ValueKey(control['id']),
                ),
            ],
          ),
        ],
      );
    },
  );

  Future<void> _add(BuildContext context, Json words) {
    final strings = Strings.of(context);

    return desk.ask(
      context,
      title: strings('legal.compliance.control.add'),
      questions: controlQuestions(strings, words),
      save: (sent) => desk.repository.addControl({
        ...sent,
        'required_evidence': sent['required_evidence'] ?? const <String>[],
      }),
    );
  }

  /// Before the first check: that nobody knows whether anything works, what a check is, and the act that begins it.
  Widget _first(BuildContext context, Json meta, Json words) {
    final strings = Strings.of(context);
    final share = Metric.from(meta['coverage']);

    return PartLead(
      title: strings('legal.compliance.control.working'),
      answer: LeadWord(strings('legal.applies.columns.unknown')),
      beneath: [
        SmallWords([
          share.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
          strings.plural('legal.compliance.control.openFaults', 0),
        ]),
        Builder(
          builder: (context) => ProseText(
            strings('legal.compliance.control.none'),
            style: context.type.bodyMedium,
          ),
        ),
        if (desk.mayWrite)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(
              strings('legal.compliance.control.add'),
              kind: ActKind.main,
              onPressed: () => _add(context, words),
            ),
          ),
      ],
    );
  }

  /// Past its day first, then the nearest.
  static String _order(Json fault) =>
      '${fault['overdue'] == true ? 0 : 1}${fault['target_date'] ?? '9'}';

  Widget _lead(BuildContext context, List<Json> rows, Json meta, Json words, Cuts? grip) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('legal.compliance.control.$key', args);
    final share = Metric.from(meta['coverage']);
    Object? lastOf(Json row) => rowsOf(row['tests']).firstOrNull?['result'];
    final failed = rows.where((row) => lastOf(row) == 'ineffective').length;
    final tested = rows.where((row) => lastOf(row) != null).length;
    final isCounted = !share.isAvailable;
    final lanes = [
      for (final isFailed in const [true, false])
        for (final row in rows)
          if ((lastOf(row) == 'ineffective') == isFailed) row,
    ];

    return PartLead(
      title: word(
        !isCounted
            ? 'working'
            : failed > 0
            ? 'failedLast'
            : 'testedOnce',
      ),
      grip: grip,
      answer: isCounted
          ? LeadCount(
              failed > 0 ? failed : tested,
              of: word('ofAll', {'n': formatsOf(context).count(rows.length)}),
            )
          : Figure(share, kind: MetricKind.percent, size: FigureSize.lead),
      beneath: [
        SmallWords([
          if (isCounted) '${word('working')}: ${strings('metric.unavailable')}',
          if (!share.isAvailable)
            share.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
          if (!isCounted)
            strings.plural('legal.compliance.control.defined', rows.length),
        ]),
        for (final row in lanes.take(6))
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              NameAndFigure(
                least: 0,
                way: Directionality.of(context),
                children: [
                  Builder(
                    builder: (context) => ProseText(
                      isolated(said(strings, row, 'title')),
                      style: context.type.titleSmall,
                    ),
                  ),
                  SmallWords([
                    lastOf(row) == null
                        ? word('neverTested')
                        : wordFor(strings, words['results'], lastOf(row)),
                  ]),
                ],
              ),
              ExcludeSemantics(
                child: InHue(
                  (hues) => hues.teal,
                  child: Directionality(
                    // Its tests run with the days, from left to right.
                    textDirection: TextDirection.ltr,
                    child: WayMarks([
                      for (final test in rowsOf(row['tests']).take(6).toList().reversed)
                        switch (test['result']) {
                          'effective' => 'done',
                          'ineffective' => 'failed',
                          _ => 'open',
                        },
                      if (lastOf(row) == null) 'open',
                    ], high: 24),
                  ),
                ),
              ),
            ],
          ),
      ],
      foot: faultless(strings, rows),
    );
  }

  /// That nothing a test found is open, where that is so.
  static String? faultless(Strings strings, List<Json> rows) =>
      rows.any((row) => rowsOf(row['exceptions']).any((one) => one['state'] != 'closed'))
      ? null
      : strings.plural('legal.compliance.control.openFaults', 0);
}

String _nameOf(Strings strings, Object? who) =>
    who == null ? strings('legal.compliance.nobody') : isolated('$who');

/// What can be done about a fault, and why its tester does not close it.
List<Widget> _remedy(ComplianceDesk desk, Strings strings, Json fault, {required bool leads}) {
  if (!desk.mayWrite) return const [];
  String word(String key) => strings('legal.compliance.control.$key');
  final plan = PageAct.asking(
    word('planRemedy'),
    (context) => desk.ask(
      context,
      title: word('planRemedy'),
      about: said(strings, fault, 'description'),
      questions: remedyQuestions(strings),
      held: remedyHeld(fault),
      save: (sent) => desk.repository.planRemedy(idOf(fault['id']), sent),
    ),
  );
  final close = fault['may_close'] == true
      ? PageAct.asking(
          word('closeFault'),
          (context) => desk.ask(
            context,
            title: word('closeFault'),
            about: said(strings, fault, 'description'),
            note: word('closeNote'),
            questions: closureQuestions(strings),
            save: (sent) => desk.repository.closeException(idOf(fault['id']), sent),
          ),
        )
      : null;

  return [
    ActBar(first: leads ? plan : null, others: [if (!leads) plan, ?close]),
    if (close == null) SmallWords([word('notByTester')]),
  ];
}

/// How grave it is, how far it is dealt with and by when, on one line.
String _standingOf(BuildContext context, Json words, Json fault) {
  final strings = Strings.of(context);
  String word(String key, [Map<String, Object?>? args]) =>
      strings('legal.compliance.control.$key', args);
  final due = fault['target_date'] as String?;

  return together(strings, [
    word('severityOf', {'severity': wordFor(strings, words['severities'], fault['severity'])}),
    wordFor(strings, words['exception_states'], fault['state']),
    if (due != null && fault['state'] != 'closed')
      '${word('target')} ${isolated(formatsOf(context).date(due))}',
    if (fault['overdue'] == true) word('late'),
  ]);
}

/// The fault that presses most: on lime for whoever may deal with it.
class _FaultWaits extends StatelessWidget {
  const _FaultWaits(
    this.desk,
    this.control,
    this.fault,
    this.words, {
    required this.all,
    this.grip,
  });

  final ComplianceDesk desk;
  final Json control;
  final Json fault;
  final Json words;

  /// How many are open, this one among them.
  final int all;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final due = fault['target_date'] as String?;

    return Tile(
      rank: desk.mayWrite ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                strings('legal.folder.waits'),
                about: due == null ? null : farOff(strings, daysUntil(due)),
              ),
            ),
            ProseText(isolated(said(strings, control, 'title')), style: context.type.titleLarge),
            ProseText(
              isolated(said(strings, fault, 'description')),
              style: context.type.bodyMedium,
            ),
            SmallWords([
              _standingOf(context, words, fault),
              strings('legal.compliance.ownedBy', {
                'name': _nameOf(strings, mapOf(fault['owner'])['name']),
              }),
              if (fault['remediation_plan'] case final String plan) isolated(plan),
              strings.plural('legal.compliance.control.openFaults', all),
            ]),
            ..._remedy(desk, strings, fault, leads: true),
          ],
        ),
      ),
    );
  }
}

/// One control: how its last test came out, and folded away what it is for, its tests and what else is
/// still wrong.
class _Control extends StatelessWidget {
  const _Control(this.desk, this.control, this.words, {super.key, this.waits});

  final ComplianceDesk desk;
  final Json control;
  final Json words;

  /// The fault that stands over the list already.
  final Object? waits;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('legal.compliance.control.$key', args);

    final tests = rowsOf(control['tests']);
    final faults = [
      for (final one in rowsOf(control['exceptions']))
        if (one['id'] != waits || waits == null) one,
    ];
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

    return FoldRow(
      name: isolated(said(strings, control, 'title')),
      isOpen: faults.any((one) => one['state'] != 'closed'),
      state: last == null
          ? NewsMark(word('neverTested'))
          : NewsMark(
              wordFor(strings, words['results'], last['result']),
              news: newsOf(last['result']),
            ),
      about: [
        isolated('${control['control_key']}'),
        if (control['complete'] != true) word('incomplete'),
        if (missing.isNotEmpty)
          strings('legal.compliance.stillMissing', {'fields': formats.list(missing)}),
      ].join('\n'),
      within: (context) => Padding(
        padding: const EdgeInsets.only(bottom: Space.four),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Pairs([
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
                (
                  strings('legal.compliance.form.owner'),
                  '${mapOf(control['owner'])['name'] ?? ''}',
                ),
              ])
                if (value.isNotEmpty) (label, value),
            ]),
            for (final fault in faults) _fault(context, fault),
            if (tests.isNotEmpty) TimeLine([for (final test in tests) _test(context, test)]),
            if (desk.mayWrite)
              ActBar(
                others: [
                  PageAct.asking(
                    word('recordTest'),
                    (context) => desk.ask(
                      context,
                      title: word('recordTest'),
                      about: said(strings, control, 'title'),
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
        ),
      ),
    );
  }

  /// What else a test found wrong, and what is being done about it.
  Widget _fault(BuildContext context, Json fault) {
    final strings = Strings.of(context);
    final isClosed = fault['state'] == 'closed';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        NewsMark(
          _standingOf(context, words, fault),
          news: fault['overdue'] == true ? News.critical : newsOf(fault['state']),
        ),
        ProseText(isolated(said(strings, fault, 'description')), style: context.type.bodyMedium),
        SmallWords([
          if (fault['remediation_plan'] case final String plan) isolated(plan),
          if (isClosed)
            strings('legal.compliance.control.closedBy', {
              'name': _nameOf(strings, fault['closed_by']),
              'date': formatsOf(context).date('${fault['closed_at']}'),
            })
          else
            strings('legal.compliance.ownedBy', {
              'name': _nameOf(strings, mapOf(fault['owner'])['name']),
            }),
        ]),
        if (!isClosed) ..._remedy(desk, strings, fault, leads: false),
      ],
    );
  }

  Happening _test(BuildContext context, Json test) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final looked = [
      for (final one in rowsOf(test['examined']))
        if (one['what'] case final String what)
          isolated(what)
        else if (mapOrNull(one['document']) case final document?)
          document['withheld'] == true
              ? strings('legal.compliance.evidence.titleWithheld')
              : isolated(said(strings, document, 'title')),
    ];

    return Happening(
      formats.range(test['period_start'] as String?, test['period_end'] as String?) ?? '',
      wordFor(strings, words['results'], test['result']),
      about: [
        strings('legal.compliance.control.testedBy', {'name': _nameOf(strings, test['tested_by'])}),
        if (looked.isNotEmpty)
          strings('legal.compliance.control.lookedAt', {'what': formats.list(looked)}),
        if (test['note'] case final String note) isolated(note),
      ].join('\n'),
    );
  }
}
