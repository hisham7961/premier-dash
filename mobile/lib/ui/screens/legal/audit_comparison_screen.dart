/// A legal entity's past periods, each against the approved rules of its own dates: a tax, or what
/// the law of each year asked for.
///
/// Not the checks on the books, and kept apart from them: those ask whether a company's records
/// agree with each other, and this asks what the law said a past period should have come to.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'audit_duties_screen.dart';
import 'audit_period_finding.dart';
import 'audit_pieces.dart';
import '../../kit/sheet.dart' show openBareSheet;

/// What was compared and how long its periods are, when the entity was formed, and the first record
/// held of it.
List<String> _basis(Strings strings, Formats formats, AuditRow run) => [
  strings('legal.audit.law.subject.${run['subject']}'),
  strings('legal.audit.law.by.${run['period_frequency']}'),
  run['formation_on_record'] == null
      ? strings('legal.audit.law.noFormation')
      : strings('legal.audit.law.formation', {
          'date': formats.date('${run['formation_on_record']}'),
        }),
  run['earliest_mirrored_document'] == null
      ? strings('legal.audit.years.noRecord')
      : strings('legal.audit.years.earliest', {
          'date': formats.date('${run['earliest_mirrored_document']}'),
        }),
];

/// What could not be compared leads where there is any, and then what every period is held against.
String _answered(Strings strings, AuditRow counts) =>
    [?notComparedLine(strings, counts), strings('legal.audit.law.leadNote')].join(' ');

String? _range(Formats formats, AuditRow run) {
  final scope = mapOf(run['scope']);

  return formats.range('${scope['from']}', '${scope['to']}');
}

/// The comparisons that were made, the latest leading.
class AuditComparisons extends StatelessWidget {
  const AuditComparisons({super.key, required this.books, required this.answer});

  final AuditBooks books;
  final Map<String, dynamic> answer;

  Future<void> _compare(BuildContext context) async {
    final begun = await openBareSheet<int>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => _StartSheet(books: books),
    );
    if (begun != null && context.mounted) _open(context, begun, going: true);
  }

  /// What a comparison came to while it was open is what the list says of it afterwards.
  Future<void> _open(BuildContext context, int run, {bool going = false}) async {
    await openPage<void>(context, AuditComparisonScreen(books: books, run: run, going: going));
    if (context.mounted) await askAgain(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    final meta = mapOf(answer['meta']);
    final runs = rowsOf(answer['data']);
    final latest = runs.firstOrNull;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        AuditLead(
          label: strings('legal.audit.law.lead'),
          count: countOf(mapOf(latest?['period_counts'])['examined']),
          statement: latest == null ? strings('legal.audit.law.never') : null,
          said: latest == null
              ? strings('legal.audit.law.neverBody')
              : _answered(strings, mapOf(latest['period_counts'])),
          days: latest == null ? null : _range(formats, latest),
          lines: latest == null ? const [] : _basis(strings, formats, latest),
          actions: [
            if (mapOf(meta['may'])['run'] == true)
              AuditButton(
                strings('legal.audit.law.compare'),
                primary: latest == null,
                onPressed: () => _compare(context),
              ),
          ],
        ),
        const AuditStanding(),
        if (runs.isNotEmpty)
          AuditList(
            title: strings('legal.audit.law.runs'),
            rows: [
              for (final run in runs)
                AuditRowTile(
                  title: strings('legal.audit.law.subject.${run['subject']}'),
                  onTap: () => _open(context, countOf(run['id'])),
                  children: [
                    Text(_range(formats, run) ?? '', style: theme.textTheme.bodySmall),
                    Text(
                      strings('legal.audit.law.by.${run['period_frequency']}'),
                      style: theme.textTheme.bodySmall,
                    ),
                    for (final (label, count) in [
                      ('law.compared', 'examined'),
                      ('law.notCompared', 'not_checked'),
                      ('col.notReached', 'not_attempted'),
                    ])
                      if (count == 'examined' || countOf(mapOf(run['period_counts'])[count]) > 0)
                        Counted(
                          strings('legal.audit.$label'),
                          formats.count(countOf(mapOf(run['period_counts'])[count])),
                        ),
                    Counted(strings('legal.audit.law.opened'), formats.date('${run['opened_at']}')),
                  ],
                ),
            ],
          ),
        AuditNotes([_about(context, strings, meta)]),
      ],
    );
  }
}

Widget _about(
  BuildContext context,
  Strings strings,
  Map<String, dynamic> meta, {
  bool ofDuties = false,
}) => AuditNote(
  title: strings('legal.audit.about'),
  children: paragraphs(context, [
    if (ofDuties) strings('legal.audit.law.countsAsShown'),
    wordsOf(strings, meta, 'law_in_force_note'),
    wordsOf(strings, meta, 'not_an_audit_opinion'),
    wordsOf(strings, meta, 'source_is_read_only'),
  ]),
);

/// What to compare with the rules of its own time, and over which past periods.
class _StartSheet extends StatefulWidget {
  const _StartSheet({required this.books});

  final AuditBooks books;

  @override
  State<_StartSheet> createState() => _StartSheetState();
}

class _StartSheetState extends State<_StartSheet> with Acts {
  String _subject = comparedSubjects.first;
  String _frequency = 'quarter';
  String? _from;
  String _to = Formats.apiDate(DateTime.now());

  Future<void> _begin() async {
    int? made;
    await act(() async {
      final answer = await widget.books.calls.startComparison(
        subject: _subject,
        frequency: lengthsFor(_subject).isEmpty ? null : _frequency,
        to: _to,
        from: _from,
      );
      made = countOf(mapOf(answer['data'])['id']);
    });
    if (made != null && mounted) Navigator.of(context).pop(made);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final lengths = lengthsFor(_subject);

    return ActSheet(
      title: strings('legal.audit.law.compare'),
      body: strings('legal.audit.law.compareBody'),
      action: strings('legal.audit.law.compare'),
      busy: busy,
      refusals: refusals,
      onDone: _begin,
      children: [
        ChoiceMenu<String>(
          value: _subject,
          label: strings('legal.audit.law.what'),
          choices: [
            for (final subject in comparedSubjects)
              (subject, strings('legal.audit.law.subject.$subject')),
          ],
          onChanged: (subject) => setState(() => _subject = subject ?? _subject),
        ),
        if (goesOnAlone(_subject))
          ProseText(
            strings('legal.audit.law.goesOnAlone'),
            style: Theme.of(context).textTheme.bodySmall,
          ),
        if (lengths.isNotEmpty)
          ChoiceMenu<String>(
            value: _frequency,
            label: strings('legal.audit.law.frequency'),
            choices: [
              for (final length in lengths) (length, strings('legal.audit.law.by.$length')),
            ],
            onChanged: (length) => setState(() => _frequency = length ?? _frequency),
          ),
        DayField(
          label: strings('legal.audit.law.from'),
          value: _from,
          hint: strings('legal.audit.law.fromHint'),
          to: todayHere(),
          onChanged: (day) => setState(() => _from = day),
        ),
        DayField(
          label: strings('legal.audit.law.to'),
          value: _to,
          required: true,
          to: todayHere(),
          onChanged: (day) => setState(() => _to = day ?? _to),
        ),
      ],
    );
  }
}

/// One comparison: what differed or is not on record, and which periods could not be compared and why.
class AuditComparisonScreen extends StatelessWidget {
  const AuditComparisonScreen({
    super.key,
    required this.books,
    required this.run,
    this.going = false,
  });

  final AuditBooks books;
  final int run;

  /// Straight from being asked for, so it carries on without being told to. Opened any other way,
  /// it waits for somebody to say so.
  final bool going;

  @override
  Widget build(BuildContext context) => AuditRecordPage(
    title: Strings.of(context)('legal.audit.view.periods'),
    kind: 'law',
    panel: true,
    load: () => books.calls.comparison(run),
    builder: (context, answer) => _Comparison(
      books: books,
      run: mapOf(answer['data']),
      meta: mapOf(answer['meta']),
      going: going,
    ),
  );
}

/// Said by the periods themselves, each with its reason, under what was not compared.
const _saidByThePeriods = ['period_precedes_mirrored_history', 'period_precedes_formation'];

class _Comparison extends StatefulWidget {
  const _Comparison({
    required this.books,
    required this.run,
    required this.meta,
    required this.going,
  });

  final AuditBooks books;
  final AuditRow run;
  final Map<String, dynamic> meta;
  final bool going;

  @override
  State<_Comparison> createState() => _ComparisonState();
}

class _ComparisonState extends State<_Comparison> with Acts {
  /// How far it has got since the page last asked.
  Map<String, dynamic>? _reached;

  bool get _mayRun => mapOf(widget.meta['may'])['run'] == true;

  /// The server carries it by itself. The tax on sales goes forward only from this page.
  bool get _isCarried => widget.run['is_carried'] == true;
  bool get _waits => widget.run['waits_for_somebody'] == true;

  Map<String, dynamic> get _now => _reached ?? widget.run;
  Map<String, dynamic> get _counts => mapOf(_now['period_counts']);
  int get _left => countOf(_counts['not_attempted']);
  bool get _unfinished => _now['state'] == 'open' && _left > 0;

  @override
  void initState() {
    super.initState();
    if (widget.going && !_isCarried && _mayRun && _unfinished) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _carryOn());
    }
  }

  /// It goes forward a few periods at a time, and only while this page is open. What the server
  /// carries is put back to work, and goes on without the page.
  Future<void> _carryOn() async {
    if (!mounted) return;

    await act(() async {
      if (_isCarried) {
        await widget.books.calls.continueComparison(countOf(widget.run['id']));

        return;
      }
      while (mounted && _unfinished) {
        final answer = await widget.books.calls.continueComparison(countOf(widget.run['id']));
        if (mounted) setState(() => _reached = mapOf(answer['data']));
      }
    });
    if (!mounted) return;

    await askAgain(context);
    if (mounted) setState(() => _reached = null);
  }

  /// Who sees to it that it goes on, and how long it takes, of one that no page carries.
  String? _meanwhile(Strings strings) => _isCarried
      ? [
          strings(_waits ? 'legal.audit.law.waits' : 'legal.audit.law.goesOnAlone'),
          ...timeLines(strings, widget.run),
        ].join(' ')
      : null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final total = countOf(_counts['total']);
    final settled = total - _left;
    final examined = countOf(_counts['examined']);
    final ofDuties = widget.run['subject'] == 'duties';
    final name = periodNames(strings, formats, widget.run);

    final findings = [
      for (final finding in rowsOf(widget.run['findings']))
        if (!_saidByThePeriods.contains(finding['finding_type'])) finding,
    ];
    final closed = findings.where((one) => one['figures_state'] == 'not_permitted').firstOrNull;
    final notCompared = ReasonGroup.of(strings, rowsOf(widget.run['not_checked']));
    final shared = saidByAll(findings, (finding) => _kindOf(strings, finding));
    final overAll = [
      if (shared != null) strings('legal.audit.each', {'said': shared}),
      if (closed != null) ?wordsOf(strings, closed, 'figures_reason'),
    ].join(' ');

    // Whose tax a line is about and of which place, where the comparison is about more than one.
    final taxes = taxesOf(widget.run);
    final several = {
      for (final line in taxes)
        '${mapOf(line['company'])['id']}/${mapOf(line['jurisdiction'])['id']}',
    }.length;
    String aboutOf(AuditRow line) => several < 2
        ? ''
        : formats.facts([
            mapOf(line['company'])['name'] as String?,
            wordsOf(strings, mapOf(line['jurisdiction']), 'name'),
          ]);
    AuditRow lineOf(AuditRow finding) {
      final evidence = rowsOf(finding['evidence']).firstOrNull ?? const {};

      return taxes
              .where(
                (line) =>
                    listOf(finding['affected_periods']).contains(line['period']) &&
                    mapOf(line['company'])['id'] == evidence['company_id'] &&
                    mapOf(line['jurisdiction'])['id'] == evidence['jurisdiction_id'],
              )
              .firstOrNull ??
          const {};
    }

    final rest = ReasonGroup.of(strings, [
      for (final line in taxes)
        if (restOf(strings, line) case final why?) {...line, 'reason': why, 'reason_ar': why},
    ]);
    final keptBack = [
      for (final one in rowsOf(widget.run['withheld']))
        if (one['what'] != 'finding_figures' || closed == null) ?wordsOf(strings, one, 'reason'),
    ];
    final standing = standingOf(widget.run);
    final colors = PremierColors.of(context);
    // What stands in place of a count of duties while no year was read: a nought would be an answer.
    final instead = !ofDuties || examined > 0
        ? null
        : (_unfinished ? null : notComparedLine(strings, _counts)) ??
              strings('legal.audit.law.noneYet');

    final page = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (_unfinished)
          RunProgress(
            said: strings('legal.audit.law.progress', {
              'done': formats.count(settled),
              'total': formats.count(total),
            }),
            percent: total == 0 ? 0 : 100 * settled / total,
            last: _meanwhile(strings),
            action: _mayRun && (!_isCarried || _waits) ? strings('legal.audit.law.carryOn') : null,
            onAct: busy ? null : _carryOn,
          ),
        if (refusals.isNotEmpty) RefusalNote(refusals),
        AuditLead(
          label: strings(ofDuties ? 'legal.audit.law.nothingShown' : 'legal.audit.law.lead'),
          count: ofDuties ? standing['nothing_on_record'] ?? 0 : examined,
          statement: instead,
          said: instead == null || _unfinished
              ? _answered(strings, _counts)
              : strings('legal.audit.law.leadNote'),
          days: _range(formats, widget.run),
          lines: [
            ..._basis(strings, formats, widget.run),
            if (_isCarried && widget.run['state'] != 'open') ...timeLines(strings, widget.run),
          ],
        ),
        if (ofDuties && examined > 0)
          FigureStrip(
            figures: [
              for (final stands in ['not_met', 'after_its_day', 'not_settled', 'on_record'])
                StripFigure(
                  strings('legal.audit.law.stands.$stands'),
                  Metric(state: MetricState.ok, raw: standing[stands] ?? 0),
                  kind: MetricKind.count,
                  tone: stands == 'on_record' ? null : standsTone(colors, stands),
                ),
            ],
          ),
        const AuditStanding(),
        if (ofDuties) ...[
          if (examined > 0) DutyYears(books: widget.books, run: widget.run),
        ]
        // Where nothing could be compared, that no difference was found would be no answer.
        else if (findings.isNotEmpty || examined > 0)
          AuditList(
            title: strings('legal.audit.found'),
            note: overAll.isEmpty ? null : overAll,
            empty: strings('legal.audit.law.foundNone'),
            rows: [
              for (final finding in findings)
                _Difference(
                  finding: finding,
                  name: name,
                  about: aboutOf(lineOf(finding)),
                  saidAbove: shared != null,
                  onTap: () => openPeriodFinding(
                    context,
                    books: widget.books,
                    finding: finding,
                    name: name,
                    mayAsk: mapOf(widget.meta['may'])['act'] == true,
                  ),
                ),
            ],
          ),
        if (rest.isNotEmpty)
          AuditList(
            title: strings('legal.audit.law.rest'),
            note: strings('legal.audit.law.restNote'),
            rows: [
              for (final group in rest)
                ReasonRow(
                  names: [
                    for (final line in group.rows)
                      formats.facts([name('${line['period']}'), aboutOf(line)]),
                  ],
                  reason: group.reason,
                ),
            ],
          ),
        for (final why in keptBack) ProseText(why, style: Theme.of(context).textTheme.bodySmall),
        if (notCompared.isNotEmpty)
          AuditList(
            title: strings('legal.audit.law.notComparedTitle'),
            note: strings('legal.audit.notMadeBody'),
            rows: [
              for (final group in notCompared)
                ReasonRow(
                  names: [for (final period in group.rows) name('${period['period_key']}')],
                  reason: group.reason,
                ),
            ],
          ),
        AuditNotes([_about(context, strings, widget.meta, ofDuties: ofDuties)]),
      ],
    );

    return Following(going: _isCarried && widget.run['state'] == 'open' && !_waits, child: page);
  }
}

String _kindOf(Strings strings, AuditRow finding) =>
    strings('legal.audit.law.type.${finding['finding_type']}');

/// One period in the list: what was found about it, and the figures side by side.
class _Difference extends StatelessWidget {
  const _Difference({
    required this.finding,
    required this.name,
    required this.about,
    required this.saidAbove,
    required this.onTap,
  });

  final AuditRow finding;
  final String Function(String key) name;

  /// Whose tax it is and of which place, where the comparison is about more than one.
  final String about;

  /// What was found stands over the list, because it is the same for every period in it.
  final bool saidAbove;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final figures = mapOf(finding['figures']);

    return AuditRowTile(
      title: periodsOf(formatsOf(context), finding, name),
      onTap: onTap,
      children: [
        if (about.isNotEmpty) Text(about, style: theme.textTheme.bodySmall),
        if (!saidAbove) ProseText(_kindOf(strings, finding), style: theme.textTheme.bodyMedium),
        for (final (figure, label) in comparedFigures)
          if (figures[figure] != null)
            Wrap(
              spacing: 5,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(strings('legal.audit.$label'), style: theme.textTheme.bodySmall),
                moneyOf(finding, figure, theme.textTheme.labelLarge),
              ],
            ),
      ],
    );
  }
}
