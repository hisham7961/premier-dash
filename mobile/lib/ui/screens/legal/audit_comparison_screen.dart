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
import '../../../models/papers.dart' show amidLine, amidLines;
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';

import 'act_sheet.dart' show showSheet;
import 'area_pieces.dart' show gripped;
import 'audit_duties_screen.dart';
import 'audit_period_finding.dart';
import 'audit_pieces.dart';

/// How long its periods are, when the entity was formed, and the first record held of it: how far back anybody can compare.
List<String> _basis(Strings strings, Formats formats, AuditRow run) => [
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

String _subjectOf(Strings strings, AuditRow run) =>
    strings('legal.audit.law.subject.${run['subject']}');

String? _range(Formats formats, AuditRow run) {
  final scope = mapOf(run['scope']);

  return formats.range('${scope['from']}', '${scope['to']}');
}

/// What a period of a comparison is called in the key of its drawing.
Map<PeriodIs, String> _periodNames(Strings strings) => {
  PeriodIs.compared: strings('legal.audit.law.compared'),
  PeriodIs.notCompared: strings('legal.audit.law.notCompared'),
  PeriodIs.waits: strings('legal.audit.col.notReached'),
};

/// The comparisons that were made, the latest leading.
class AuditComparisons extends StatelessWidget {
  const AuditComparisons({super.key, required this.books, required this.answer});

  final AuditBooks books;
  final Map<String, dynamic> answer;

  Future<void> _compare(BuildContext context) async {
    final begun = await showSheet<int>(context, _StartSheet(books: books));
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
    final meta = mapOf(answer['meta']);
    final runs = rowsOf(answer['data']);
    final latest = runs.firstOrNull;
    final mayRun = mapOf(meta['may'])['run'] == true;

    if (latest == null) {
      return Tile(
        rank: Rank.lead,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              Blank(
                title: strings('legal.audit.law.never'),
                body: strings('legal.audit.law.neverBody'),
                sign: Signs.paper,
                act: mayRun
                    ? Act(
                        strings('legal.audit.law.compare'),
                        kind: ActKind.main,
                        onPressed: () => _compare(context),
                      )
                    : null,
              ),
              const AuditStanding(),
            ],
          ),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: gripped(
        context,
        above: (grip) =>
            _LatestLead(latest, grip: grip, onOpen: () => _open(context, countOf(latest['id']))),
        below: (grip) =>
            _RunRows(runs, grip: grip, onOpen: (run) => _open(context, countOf(run['id']))),
        beneath: [
          HowLookedAt(
            days: _range(formats, latest),
            lines: [..._basis(strings, formats, latest), strings('legal.audit.law.leadNote')],
            about: _about(strings, meta),
            acts: [
              if (mayRun)
                AuditButton(strings('legal.audit.law.compare'), onPressed: () => _compare(context)),
            ],
          ),
        ],
      ),
    );
  }
}

List<String?> _about(Strings strings, Map<String, dynamic> meta, {bool ofDuties = false}) => [
  if (ofDuties) strings('legal.audit.law.countsAsShown'),
  wordsOf(strings, meta, 'law_in_force_note'),
  wordsOf(strings, meta, 'not_an_audit_opinion'),
  wordsOf(strings, meta, 'source_is_read_only'),
];

/// The latest comparison: how many periods it reached an answer for, a block for each of them, and why the others have none.
class _LatestLead extends StatelessWidget {
  const _LatestLead(this.run, {required this.onOpen, this.grip});

  final AuditRow run;
  final VoidCallback onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final counts = mapOf(run['period_counts']);

    return Tile(
      title: strings('legal.audit.law.lead'),
      rank: Rank.lead,
      grip: grip,
      onOpen: (_) => onOpen(),
      openSays: _subjectOf(strings, run),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Text(
                formats.count(countOf(counts['examined'])),
                style: FigureSize.lead.style(context),
              ),
            ),
            _Blocks(counts),
            AboveGrip(
              grip,
              child: switch (notComparedLine(strings, counts)) {
                null => null,
                final why => ProseText(why, style: context.type.bodyMedium),
              },
            ),
          ],
        ),
      ),
    );
  }
}

/// The periods of a comparison of which only the counts are known: compared, not compared, still to come.
class _Blocks extends StatelessWidget {
  const _Blocks(this.counts);

  final AuditRow counts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final names = _periodNames(strings);
    final each = {
      PeriodIs.compared: countOf(counts['examined']),
      PeriodIs.notCompared: countOf(counts['not_checked']),
      PeriodIs.waits: countOf(counts['not_attempted']),
    };

    return InHue(
      (hues) => hues.sky,
      child: PastPeriods(
        [
          for (final MapEntry(key: how, value: count) in each.entries)
            for (var n = 0; n < count; n++) PastPeriod('', how),
        ],
        says: [
          for (final MapEntry(key: how, value: count) in each.entries)
            if (count > 0) '${names[how]} ${formatsOf(context).count(count)}',
        ].join(strings.isArabic ? '، ' : ', '),
        names: names,
      ),
    );
  }
}

/// Every comparison that was made, the latest first. What the lead has drawn of the latest is not counted here again.
class _RunRows extends StatelessWidget {
  const _RunRows(this.runs, {required this.onOpen, this.grip});

  final List<AuditRow> runs;
  final void Function(AuditRow run) onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String counted(AuditRow run) => amidLines([
      for (final (label, count) in [
        ('law.compared', 'examined'),
        ('law.notCompared', 'not_checked'),
        ('col.notReached', 'not_attempted'),
      ])
        if (countOf(mapOf(run['period_counts'])[count]) case final many
            when many > 0 || count == 'examined')
          '${strings('legal.audit.$label')} ${isolated(formats.count(many))}',
    ]).join(strings.isArabic ? '، ' : ', ');

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          BesideGrip(grip, child: Headline(strings('legal.audit.law.runs'))),
          for (final run in runs)
            EntryRow(
              name: _subjectOf(strings, run),
              about: [
                _range(formats, run) ?? '',
                amidLine(strings('legal.audit.law.by.${run['period_frequency']}')),
              ].join(strings.isArabic ? '، ' : ', '),
              beneath: Padding(
                padding: const EdgeInsets.only(top: Space.one),
                child: ProseText(
                  amidLines([
                    if (run != runs.first) counted(run),
                    '${strings('legal.audit.law.opened')} '
                        '${isolated(formats.date(formats.dayOn(run['opened_at'])))}',
                  ]).join(strings.isArabic ? '، ' : ', '),
                  style: context.type.bodySmall,
                ),
              ),
              goesOn: true,
              onTap: () => onOpen(run),
            ),
        ],
      ),
    );
  }
}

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

  /// From a day that is asked for, and not from the day the entity was formed.
  bool _isFromDay = false;

  Future<void> _begin() async {
    int? made;
    await act(() async {
      final answer = await widget.books.calls.startComparison(
        subject: _subject,
        frequency: lengthsFor(_subject).isEmpty ? null : _frequency,
        to: _to,
        from: _isFromDay ? _from : null,
      );
      made = countOf(mapOf(answer['data'])['id']);
    });
    if (made != null && mounted) Navigator.of(context).pop(made);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final lengths = lengthsFor(_subject);
    Widget named(String name, List<Widget> choices) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(name, style: context.type.titleSmall),
        ...choices,
      ],
    );

    return ActSheet(
      title: strings('legal.audit.law.compare'),
      follows: strings('legal.audit.law.compareBody'),
      action: strings('legal.audit.law.compare'),
      busy: busy,
      refusals: refusals,
      onDone: _isFromDay && _from == null ? null : _begin,
      children: [
        named(strings('legal.audit.law.what'), [
          for (final subject in comparedSubjects)
            ChoiceRow(
              strings('legal.audit.law.subject.$subject'),
              // Said under the one that is chosen: it goes on without this page.
              about: subject == _subject && goesOnAlone(subject)
                  ? strings('legal.audit.law.goesOnAlone')
                  : null,
              isChosen: subject == _subject,
              onTap: () => setState(() => _subject = subject),
            ),
        ]),
        if (lengths.isNotEmpty)
          named(strings('legal.audit.law.frequency'), [
            for (final length in lengths)
              ChoiceRow(
                strings('legal.audit.law.by.$length'),
                isChosen: _frequency == length,
                onTap: () => setState(() => _frequency = length),
              ),
          ]),
        named(strings('legal.audit.law.from'), [
          ChoiceRow(
            strings('legal.audit.law.fromFormed'),
            isChosen: !_isFromDay,
            onTap: () => setState(() => _isFromDay = false),
          ),
          ChoiceRow(
            strings('legal.audit.years.fromDay'),
            isChosen: _isFromDay,
            onTap: () => setState(() => _isFromDay = true),
          ),
          if (_isFromDay)
            DayField(
              label: strings('legal.audit.law.from'),
              value: _from,
              required: true,
              to: todayHere(),
              onChanged: (day) => setState(() => _from = day),
            ),
        ]),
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
    hasSides: true,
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
    // What stands in place of a count of duties while no year was read: a nought would be an answer.
    final instead = !ofDuties || examined > 0
        ? null
        : (_unfinished ? null : notComparedLine(strings, _counts)) ??
              strings('legal.audit.law.noneYet');

    final left = [
      if (notCompared.isNotEmpty)
        (Cuts? grip) => _Reasons(
          title: strings('legal.audit.law.notComparedTitle'),
          note: strings('legal.audit.notMadeBody'),
          grip: grip,
          rows: [
            for (final group in notCompared)
              ([for (final period in group.rows) name('${period['period_key']}')], group.reason),
          ],
        ),
    ];
    final answers = [
      if (ofDuties) ...[
        if (examined > 0)
          (Cuts? grip) => DutyYears(books: widget.books, run: widget.run, grip: grip),
      ]
      // Where nothing could be compared, that no difference was found would be no answer.
      else if (findings.isNotEmpty || examined > 0)
        (Cuts? grip) => _Found(
          findings,
          name: name,
          aboutOf: (finding) => aboutOf(lineOf(finding)),
          withheld: closed == null ? null : wordsOf(strings, closed, 'figures_reason'),
          grip: grip,
          onOpen: (finding) => openPeriodFinding(
            context,
            books: widget.books,
            finding: finding,
            name: name,
            mayAsk: mapOf(widget.meta['may'])['act'] == true,
          ),
        ),
      if (rest.isNotEmpty)
        (Cuts? grip) => _Reasons(
          title: strings('legal.audit.law.rest'),
          note: strings('legal.audit.law.restNote'),
          grip: grip,
          rows: [
            for (final group in rest)
              (
                [
                  for (final line in group.rows)
                    formats.facts([name('${line['period']}'), aboutOf(line)]),
                ],
                group.reason,
              ),
          ],
        ),
      ...left,
    ];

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
        ...gripped(
          context,
          above: (grip) => _ComparisonLead(
            widget.run,
            counts: _counts,
            findings: findings,
            name: name,
            instead: instead,
            isUnderWay: _unfinished,
            grip: grip,
          ),
          below: answers.firstOrNull,
          beneath: [
            for (final piece in answers.skip(1)) piece(null),
            HowLookedAt(
              days: _range(formats, widget.run),
              lines: [
                ..._basis(strings, formats, widget.run),
                strings('legal.audit.law.leadNote'),
                if (_isCarried && widget.run['state'] != 'open') ...timeLines(strings, widget.run),
                ...keptBack,
              ],
              about: _about(strings, widget.meta, ofDuties: ofDuties),
            ),
          ],
        ),
      ],
    );

    return Following(going: _isCarried && widget.run['state'] == 'open' && !_waits, child: page);
  }
}

/// How many periods were compared, and each of them in its order: what is on record beside what its rule gives. Of the duties of
/// past years, how many have nothing on record, and every duty as a cell in the column of its year.
class _ComparisonLead extends StatelessWidget {
  const _ComparisonLead(
    this.run, {
    required this.counts,
    required this.findings,
    required this.name,
    required this.instead,
    required this.isUnderWay,
    this.grip,
  });

  final AuditRow run;
  final AuditRow counts;
  final List<AuditRow> findings;
  final String Function(String key) name;

  /// Said in place of a count that would be no answer.
  final String? instead;
  final bool isUnderWay;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final ofDuties = run['subject'] == 'duties';
    final why = instead == null || isUnderWay ? notComparedLine(strings, counts) : null;
    final periods = rowsOf(run['periods']);
    final isDrawn = instead == null && (periods.isNotEmpty || countOf(counts['total']) > 0);

    return Tile(
      title: strings(ofDuties ? 'legal.audit.law.nothingShown' : 'legal.audit.law.lead'),
      about: ofDuties ? null : _subjectOf(strings, run),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (instead case final words?)
              Text(words, style: FigureSize.high.words(context))
            else
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Text(
                  formats.count(
                    ofDuties
                        ? standingOf(run)['nothing_on_record'] ?? 0
                        : countOf(counts['examined']),
                  ),
                  style: FigureSize.lead.style(context),
                ),
              ),
            if (isDrawn)
              if (ofDuties)
                DutyCells.ofYears(strings, formats, run, name)
              else if (periods.isEmpty)
                _Blocks(counts)
              else
                _beside(context, strings, periods),
            AboveGrip(
              grip,
              child: why == null ? null : ProseText(why, style: context.type.bodyMedium),
            ),
          ],
        ),
      ),
    );
  }

  Widget _beside(BuildContext context, Strings strings, List<AuditRow> periods) {
    final names = _periodNames(strings);

    return InHue(
      (hues) => hues.sky,
      child: PastPeriods(
        [for (final period in periods) _periodOf(context, strings, names, period)],
        says: strings('legal.audit.law.lead'),
        names: names,
        sides: (strings('legal.audit.col.recorded'), strings('legal.audit.col.byRule')),
      ),
    );
  }

  PastPeriod _periodOf(
    BuildContext context,
    Strings strings,
    Map<PeriodIs, String> names,
    AuditRow period,
  ) {
    final how = switch (period['state']) {
      'examined' => PeriodIs.compared,
      'not_attempted' => PeriodIs.waits,
      _ => PeriodIs.notCompared,
    };
    final found = [
      for (final finding in findings)
        if (listOf(finding['affected_periods']).contains(period['key'])) finding,
    ];
    final pairs = [for (final finding in found) ?apartOf(finding)];

    return PastPeriod(
      name('${period['key']}'),
      how,
      // The amounts of a period, or what it came to where it has none.
      says: found.isEmpty
          ? names[how]!
          : [
              for (final finding in found)
                amountsOf(strings, formatsOf(context), finding) ??
                    kindOfPeriodFinding(strings, finding),
            ].join(' '),
      pairs: pairs,
    );
  }
}

/// What was found, a period each: how far its amounts lie apart, and under its name the two of them.
class _Found extends StatelessWidget {
  const _Found(
    this.findings, {
    required this.name,
    required this.aboutOf,
    required this.onOpen,
    this.withheld,
    this.grip,
  });

  final List<AuditRow> findings;
  final String Function(String key) name;

  /// Whose tax it is and of which place, where the comparison is about more than one.
  final String Function(AuditRow finding) aboutOf;
  final void Function(AuditRow finding) onOpen;

  /// Why this reader is shown no amount of them.
  final String? withheld;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shared = saidByAll(findings, (finding) => kindOfPeriodFinding(strings, finding));

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          BesideGrip(grip, child: Headline(strings('legal.audit.found'))),
          if (findings.isEmpty)
            ProseText(strings('legal.audit.law.foundNone'), style: context.type.bodyMedium)
          else if (shared != null)
            ProseText(strings('legal.audit.each', {'said': shared}), style: context.type.bodySmall),
          for (final finding in findings)
            PeriodFindingRow(
              finding,
              name: periodsOf(formatsOf(context), finding, name),
              // What was found stands over the rows where it is the same for every period in them.
              about: [
                aboutOf(finding),
                if (shared == null) kindOfPeriodFinding(strings, finding),
              ].where((said) => said.isNotEmpty).toList(),
              onTap: () => onOpen(finding),
            ),
          if (withheld case final why?) ProseText(why, style: context.type.bodySmall),
        ],
      ),
    );
  }
}

/// Periods that share a reason, and the reason under their names.
class _Reasons extends StatelessWidget {
  const _Reasons({required this.title, required this.note, required this.rows, this.grip});

  final String title;
  final String note;
  final List<(List<String> names, String reason)> rows;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    grip: grip,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        BesideGrip(grip, child: Headline(title, about: note)),
        for (final (names, reason) in rows)
          EntryRow(name: formatsOf(context).list(names), about: reason),
      ],
    ),
  );
}
