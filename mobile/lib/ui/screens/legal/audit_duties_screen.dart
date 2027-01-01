/// What the law of each past year asked a company for, beside what is on record: every year by its
/// counts, and one year duty by duty.
///
/// The years stand in one answer. The duties of a year are asked for when it is opened, because ten
/// years of monthly returns are more than one page can show.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart' show amidLine, amidLines;
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'area_pieces.dart' show gripped;
import 'audit_period_finding.dart';
import 'audit_pieces.dart';
import 'duty_pieces.dart' show LabelledDay, MissingPieces, linkerOf;

/// How a duty stands, as the fill of its cell: what wants a look has a hue, what nobody can tell is hatched, and what asks for
/// nothing is quiet. In the order of [dutyStands].
CellKind _kindOf(Strings strings, String stands) => CellKind(
  strings('legal.audit.law.stands.$stands'),
  isHatched: stands == 'not_settled',
  fill: switch (stands) {
    'nothing_on_record' => (hues) => hues.coral.hue,
    'not_met' => (hues) => hues.coral.lit,
    'after_its_day' => (hues) => hues.amber.hue,
    'on_record' => (hues) => hues.teal.hue,
    _ => null,
  },
);

/// What the law asked for, a cell for each duty in the column of its time.
class DutyCells extends StatelessWidget {
  const DutyCells._(this.columns, {required this.says});

  /// Year by year, and what is hatched is a year no rule or no record reaches.
  factory DutyCells.ofYears(
    Strings strings,
    Formats formats,
    AuditRow run,
    String Function(String key) name,
  ) => DutyCells._([
    for (final year in rowsOf(run['periods']))
      CellColumn(name('${year['key']}'), [
        for (final stands in dutyStands) countOf(mapOf(mapOf(year['compared'])['counts'])[stands]),
      ], isUnknown: year['state'] != 'examined'),
  ], says: strings('legal.audit.years.table'));

  /// Month by month of their last days, and those without a day apart.
  factory DutyCells.ofDays(Strings strings, Formats formats, List<AuditRow> duties, String says) {
    List<int> cells(Iterable<AuditRow> of) => [
      for (final stands in dutyStands) of.where((duty) => duty['stands'] == stands).length,
    ];
    final months = {
      for (final duty in duties)
        if (duty['due_on'] case final String day) day.substring(0, 7),
    }.toList()..sort();
    final undated = duties.where((duty) => duty['due_on'] == null).toList();
    final course = [
      if (months.isNotEmpty)
        for (
          var month = DateTime.parse('${months.first}-01');
          !month.isAfter(DateTime.parse('${months.last}-01'));
          month = DateTime(month.year, month.month + 1)
        )
          Formats.apiDate(month),
    ];

    return DutyCells._([
      for (final month in course)
        CellColumn(
          formats.bucketShort(month, 'month'),
          cells(duties.where((duty) => '${duty['due_on']}'.startsWith(month.substring(0, 7)))),
        ),
      if (undated.isNotEmpty)
        CellColumn(strings('legal.duty.noDate'), cells(undated), isApart: course.isNotEmpty),
    ], says: says);
  }

  final List<CellColumn> columns;
  final String says;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return CellStacks(
      columns,
      [for (final stands in dutyStands) _kindOf(strings, stands)],
      says: says,
      unknown: strings('legal.audit.law.notCompared'),
      counts: formatsOf(context).count,
    );
  }
}

/// The counts of a year or of a rule in words, what wants a look first.
String _countsIn(Strings strings, Formats formats, AuditRow counts, {int gaps = 0}) => amidLines([
  for (final stands in dutyStands)
    if (countOf(counts[stands]) case final many when many > 0)
      byItsNumber('${strings('legal.audit.law.stands.$stands')} ${isolated(formats.count(many))}'),
  if (gaps > 0)
    byItsNumber('${strings('legal.audit.law.notAsked')} ${isolated(formats.count(gaps))}'),
]).join(strings.isArabic ? '، ' : ', ');

/// The years that were compared, the latest first, each with how its duties stand.
class DutyYears extends StatelessWidget {
  const DutyYears({super.key, required this.books, required this.run, this.grip});

  final AuditBooks books;
  final AuditRow run;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final name = periodNames(strings, formats, run);
    final years = [
      for (final year in rowsOf(run['periods']).reversed)
        if (year['state'] == 'examined') year,
    ];

    /// The counts of a year, but for those of an only one: the drawing over it has said them.
    String saidOfYear(AuditRow compared) {
      final counts = mapOf(compared['counts']);
      final isDrawn = years.length == 1 && counts.values.any((count) => countOf(count) > 0);
      final gaps = countOf(compared['gaps']);

      return isDrawn && gaps == 0
          ? ''
          : switch (_countsIn(strings, formats, isDrawn ? const {} : counts, gaps: gaps)) {
              '' => strings('legal.audit.law.askedNone'),
              final said => said,
            };
    }

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          BesideGrip(grip, child: Headline(strings('legal.audit.years.table'))),
          for (final year in years)
            EntryRow(
              name: name('${year['key']}'),
              about: switch (saidOfYear(mapOf(year['compared']))) {
                '' => null,
                final said => said,
              },
              goesOn: true,
              onTap: () => openPage<void>(
                context,
                AuditDutiesScreen(
                  books: books,
                  run: countOf(run['id']),
                  year: '${year['key']}',
                  name: name('${year['key']}'),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// One past year: every duty the law of that time asked for, by when, and what is on record of it.
class AuditDutiesScreen extends StatelessWidget {
  const AuditDutiesScreen({
    super.key,
    required this.books,
    required this.run,
    required this.year,
    this.name,
  });

  final AuditBooks books;
  final int run;

  /// As the comparison names it.
  final String year;

  /// What the reader calls it, where whoever opened it has that in hand.
  final String? name;

  @override
  Widget build(BuildContext context) => AuditRecordPage(
    title: Strings.of(context)('legal.audit.law.asked', {'year': name ?? year}),
    kind: 'law',
    panel: true,
    hasSides: true,
    load: () => books.calls.comparison(run, period: year),
    builder: (context, answer) => _Year(books: books, answer: answer, year: year),
  );
}

class _Year extends StatelessWidget {
  const _Year({required this.books, required this.answer, required this.year});

  final AuditBooks books;
  final Map<String, dynamic> answer;
  final String year;

  /// Why nothing is listed: the year was not reached or not compared, or its rules asked for nothing.
  static String _nothing(Strings strings, AuditRow? period) => switch (period?['state']) {
    'not_attempted' => strings('legal.audit.law.noneYet'),
    _ => wordsOf(strings, period ?? const {}, 'reason') ?? strings('legal.audit.law.askedNone'),
  };

  /// What nobody has told the platform, once, however many duties turn on it.
  static List<AuditRow> _missing(List<AuditRow> rules) => {
    for (final rule in rules)
      for (final duty in rowsOf(rule['duties']))
        for (final piece in rowsOf(duty['missing']))
          [
            piece['stops'],
            piece['input'],
            mapOf(piece['why'])['code'],
            piece['country'],
            piece['state'],
          ].join('|'): piece,
  }.values.toList();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final run = mapOf(answer['data']);
    final name = periodNames(strings, formats, run);
    final opened = mapOf(run['opened']);
    final rules = rowsOf(opened['rules']);
    final gaps = rowsOf(opened['gaps']);
    final missing = _missing(rules);
    final link = linkerOf(context, books.desk);
    final period = rowsOf(run['periods']).where((one) => one['key'] == year).firstOrNull;
    final duties = [for (final rule in rules) ...rowsOf(rule['duties'])];

    // Why a duty has no day is said once under the rows, where it is the same for all that have none.
    String? noDay(AuditRow duty) => saidOf(strings, duty['no_date']);
    final undated = [
      for (final duty in duties)
        if (duty['due_on'] == null && noDay(duty) != null) duty,
    ];
    final sharedNoDay = undated.length > 1 ? saidByAll(undated, noDay) : null;

    final wanted = [
      for (final rule in rules)
        if (listOf(rule['finding_ids']).isNotEmpty) rule,
    ];
    final others = [
      for (final rule in rules)
        if (listOf(rule['finding_ids']).isEmpty) rule,
    ];
    Widget rows(String title, List<AuditRow> of, Cuts? grip, {String? foot}) => Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          BesideGrip(grip, child: Headline(title)),
          for (final rule in of)
            _RuleRow(
              rule,
              found: _foundOf(run, rule),
              link: link,
              isNoDaySaid: sharedNoDay != null,
              isOpen: of.length == 1,
              year: name(year),
              onOpen: (finding) => openPeriodFinding(
                context,
                books: books,
                finding: finding,
                name: name,
                mayAsk: mapOf(mapOf(answer['meta'])['may'])['act'] == true,
              ),
            ),
          if (foot != null) ProseText(foot, style: context.type.bodySmall),
        ],
      ),
    );
    final without = sharedNoDay == null
        ? null
        : '${strings('legal.duty.noDate')}: ${amidLine(sharedNoDay)}';

    final pieces = [
      if (wanted.isNotEmpty)
        (Cuts? grip) => rows(strings('legal.audit.found'), wanted, grip, foot: without),
      if (others.isNotEmpty)
        (Cuts? grip) => rows(
          strings(wanted.isEmpty ? 'legal.audit.law.subject.duties' : 'legal.audit.law.rest'),
          others,
          grip,
          foot: wanted.isEmpty ? without : null,
        ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: gripped(
        context,
        above: (grip) => _YearLead(
          duties,
          instead: rules.isEmpty ? _nothing(strings, period) : null,
          grip: grip,
        ),
        below: pieces.firstOrNull,
        beneath: [
          for (final piece in pieces.skip(1)) piece(null),
          if (missing.isNotEmpty)
            MissingPieces(
              missing,
              title: strings('legal.duty.needed'),
              note: strings('legal.audit.law.neededNote'),
              link: link,
            ),
          if (gaps.isNotEmpty)
            RowPanel(
              title: strings('legal.audit.law.notAsked'),
              children: [
                for (final gap in gaps)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: Space.two),
                    child: ProseText(saidOf(strings, gap) ?? '', style: context.type.bodyMedium),
                  ),
              ],
            ),
          HowLookedAt(
            days: switch (period) {
              {'start': final String from, 'end': final String to} => formats.range(from, to),
              _ => name(year),
            },
            lines: [
              // What this reader is not shown of the year.
              for (final one in rowsOf(run['withheld'])) ?wordsOf(strings, one, 'reason'),
            ],
            about: [
              strings('legal.audit.law.countsAsShown'),
              wordsOf(strings, mapOf(answer['meta']), 'law_in_force_note'),
            ],
          ),
        ],
      ),
    );
  }

  /// What was found about the duties of one rule. Each says on its own page what to do.
  static List<AuditRow> _foundOf(AuditRow run, AuditRow rule) {
    final about = listOf(rule['finding_ids']).map(countOf);

    return [
      for (final finding in rowsOf(run['findings']))
        if (about.contains(countOf(finding['id']))) finding,
    ];
  }
}

/// How many duties of the year have nothing on record, and every duty as a cell in the month of its last day.
class _YearLead extends StatelessWidget {
  const _YearLead(this.duties, {this.instead, this.grip});

  final List<AuditRow> duties;

  /// Said where the year holds no duty at all.
  final String? instead;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final nothing = duties.where((duty) => duty['stands'] == 'nothing_on_record').length;

    return Tile(
      title: strings('legal.audit.law.nothingShown'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (instead case final why?)
              Text(why, style: FigureSize.high.words(context))
            else ...[
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Text(formats.count(nothing), style: FigureSize.lead.style(context)),
              ),
              DutyCells.ofDays(strings, formats, duties, strings('legal.audit.law.subject.duties')),
            ],
            AboveGrip(
              grip,
              // That it is not on record is not that it was missed: never left to a fold.
              child: ProseText(strings('legal.audit.law.notAMiss'), style: context.type.bodyMedium),
            ),
          ],
        ),
      ),
    );
  }
}

/// What one rule asked for: whose law it is, how its duties stand, and under it each of them with its days. A rule of a single
/// duty says it in its own line.
class _RuleRow extends StatelessWidget {
  const _RuleRow(
    this.rule, {
    required this.found,
    required this.link,
    required this.isNoDaySaid,
    required this.onOpen,
    required this.year,
    this.isOpen = false,
  });

  final AuditRow rule;
  final List<AuditRow> found;
  final VoidCallback? Function(String address) link;
  final bool isNoDaySaid;
  final bool isOpen;

  /// What the page is called after: a duty of all of it does not say so again.
  final String year;
  final void Function(AuditRow finding) onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final title = isolated(wordsOf(strings, rule, 'title') ?? '');
    final place = wordsOf(strings, mapOf(rule['jurisdiction']), 'name');
    final duties = rowsOf(rule['duties']);
    final findings = [
      for (final finding in found)
        WordLink.on(kindOfPeriodFinding(strings, finding), onPressed: () => onOpen(finding)),
    ];

    if (duties case [final only]) {
      final open = _linkOf(only);

      return EntryRow(
        name: title,
        about: formats.facts([
          place,
          if (_aboutOf(strings, formats, only) case final days? when days != year) days,
        ]),
        beneath: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _DutyFacts(only, isNoDaySaid: isNoDaySaid),
            ...findings,
          ],
        ),
        goesOn: open != null,
        onTap: open,
      );
    }

    return FoldRow(
      name: title,
      about: [
        ?place,
        switch (_countsIn(strings, formats, mapOf(rule['counts']))) {
          final counts => place == null ? counts : amidLine(counts),
        },
      ].join(strings.isArabic ? '، ' : ', '),
      isOpen: isOpen,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final duty in duties)
            switch (_linkOf(duty)) {
              final open => EntryRow(
                name: _aboutOf(strings, formats, duty) ?? title,
                beneath: _DutyFacts(duty, isNoDaySaid: isNoDaySaid),
                goesOn: open != null,
                onTap: open,
              ),
            },
          // Words that lead on begin where the rows begin.
          for (final finding in findings)
            Align(alignment: AlignmentDirectional.centerStart, child: finding),
        ],
      ),
    );
  }

  VoidCallback? _linkOf(AuditRow duty) => switch (duty['link']) {
    final String address => link(address),
    _ => null,
  };

  /// The days a duty was about, or what it followed from.
  static String? _aboutOf(Strings strings, Formats formats, AuditRow duty) =>
      saidOf(strings, duty['followed']) ??
      switch ((duty['from'], duty['to'])) {
        (final String from, final String to) => daysLabel(strings, formats, from, to),
        _ => null,
      };
}

/// How one duty stands, and the two days that say whether it was in time.
class _DutyFacts extends StatelessWidget {
  const _DutyFacts(this.duty, {required this.isNoDaySaid});

  final AuditRow duty;
  final bool isNoDaySaid;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final due = duty['due_on'];
    final shown = duty['shown_on'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Wrap(
          spacing: Space.three,
          runSpacing: Space.one,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            CellName(_kindOf(strings, '${duty['stands']}')),
            if (due is String)
              LabelledDay(strings('legal.duty.due'), due)
            else
              Text(strings('legal.duty.noDate'), style: context.type.bodySmall),
            if (shown is String) LabelledDay(strings('legal.audit.law.shownOn'), shown),
          ],
        ),
        for (final why in [
          ?saidOf(strings, duty['reason']),
          if (due == null && !isNoDaySaid) ?saidOf(strings, duty['no_date']),
        ])
          ProseText(why, style: context.type.bodySmall),
      ],
    );
  }
}
