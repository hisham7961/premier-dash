/// What the law of each past year asked a company for, beside what is on record: every year by its
/// counts, and one year duty by duty.
///
/// The years stand in one answer. The duties of a year are asked for when it is opened, because ten
/// years of monthly returns are more than one page can show.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'audit_period_finding.dart';
import 'audit_pieces.dart';
import 'duty_pieces.dart' show LabelledDay, MissingPieces, linkerOf;
import 'paper_pieces.dart' show LinkText, Panel, PanelRow;

Color? standsTone(PremierColors colors, Object? stands) => switch (stands) {
  'nothing_on_record' || 'after_its_day' => colors.warning,
  'not_met' => colors.negative,
  'on_record' => colors.positive,
  _ => null,
};

/// The years that were compared, the latest first, each with how its duties stand.
class DutyYears extends StatelessWidget {
  const DutyYears({super.key, required this.books, required this.run});

  final AuditBooks books;
  final AuditRow run;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final name = periodNames(strings, formats, run);

    List<Widget> counted(AuditRow compared) {
      final counts = mapOf(compared['counts']);

      return [
        for (final stands in dutyStands)
          if (countOf(counts[stands]) case final many when many > 0)
            Counted(strings('legal.audit.law.stands.$stands'), formats.count(many)),
        if (countOf(compared['gaps']) case final many when many > 0)
          Counted(strings('legal.audit.law.notAsked'), formats.count(many)),
      ];
    }

    return AuditList(
      title: strings('legal.audit.years.table'),
      rows: [
        for (final year in rowsOf(run['periods']).reversed)
          if (year['state'] == 'examined')
            AuditRowTile(
              title: name('${year['key']}'),
              onTap: () => openPage<void>(
                context,
                AuditDutiesScreen(books: books, run: countOf(run['id']), year: '${year['key']}'),
              ),
              children: switch (counted(mapOf(year['compared']))) {
                [] => [
                  ProseText(
                    strings('legal.audit.law.askedNone'),
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ],
                final counts => counts,
              },
            ),
      ],
    );
  }
}

/// One past year: every duty the law of that time asked for, by when, and what is on record of it.
class AuditDutiesScreen extends StatelessWidget {
  const AuditDutiesScreen({super.key, required this.books, required this.run, required this.year});

  final AuditBooks books;
  final int run;

  /// As the comparison names it.
  final String year;

  @override
  Widget build(BuildContext context) => AuditRecordPage(
    title: Strings.of(context)('legal.audit.view.periods'),
    kind: 'law',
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
    final theme = Theme.of(context);
    final run = mapOf(answer['data']);
    final name = periodNames(strings, formats, run);
    final opened = mapOf(run['opened']);
    final rules = rowsOf(opened['rules']);
    final gaps = rowsOf(opened['gaps']);
    final missing = _missing(rules);
    final link = linkerOf(context, books.desk);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            ProseText(
              strings('legal.audit.law.asked', {'year': name(year)}),
              style: theme.textTheme.headlineSmall,
            ),
            const SizedBox(height: 4),
            ProseText(strings('legal.audit.law.notAMiss'), style: theme.textTheme.bodyMedium),
          ],
        ),
        const AuditStanding(),
        if (rules.isEmpty)
          SectionCard(
            child: ProseText(
              _nothing(
                strings,
                rowsOf(run['periods']).where((one) => one['key'] == year).firstOrNull,
              ),
              style: theme.textTheme.bodyMedium,
            ),
          ),
        for (final rule in rules)
          Panel(
            title: isolated(wordsOf(strings, rule, 'title') ?? ''),
            note: wordsOf(strings, mapOf(rule['jurisdiction']), 'name'),
            rows: [
              for (final duty in rowsOf(rule['duties'])) _duty(context, strings, duty, link: link),
            ],
            foot: _toDo(context, strings, run, rule, name),
          ),
        // What this reader is not shown of the year.
        for (final one in rowsOf(run['withheld']))
          if (wordsOf(strings, one, 'reason') case final why?)
            ProseText(why, style: theme.textTheme.bodySmall),
        if (gaps.isNotEmpty)
          AuditList(
            title: strings('legal.audit.law.notAsked'),
            rows: [
              for (final gap in gaps)
                PanelRow(
                  children: [
                    ProseText(saidOf(strings, gap) ?? '', style: theme.textTheme.bodyMedium),
                  ],
                ),
            ],
          ),
        if (missing.isNotEmpty)
          MissingPieces(
            missing,
            title: strings('legal.duty.needed'),
            note: strings('legal.audit.law.neededNote'),
            link: link,
          ),
      ],
    );
  }

  /// One duty: the days it was about or what it followed from, how it stands, and the two days that
  /// say whether it was in time.
  Widget _duty(
    BuildContext context,
    Strings strings,
    AuditRow duty, {
    required VoidCallback? Function(String address) link,
  }) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final due = duty['due_on'];
    final shown = duty['shown_on'];
    final about =
        saidOf(strings, duty['followed']) ??
        switch ((duty['from'], duty['to'])) {
          (final String from, final String to) => daysLabel(strings, formatsOf(context), from, to),
          _ => null,
        };

    return PanelRow(
      onTap: switch (duty['link']) {
        final String address => link(address),
        _ => null,
      },
      children: [
        if (about != null) ProseText(about, style: theme.textTheme.titleMedium),
        Wrap(
          spacing: 12,
          runSpacing: 4,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            StatusChip(
              strings('legal.audit.law.stands.${duty['stands']}'),
              tone: standsTone(PremierColors.of(context), duty['stands']),
            ),
            if (due is String)
              LabelledDay(strings('legal.duty.due'), due)
            else
              Text(strings('legal.duty.noDate'), style: theme.textTheme.bodyMedium),
            if (shown is String) LabelledDay(strings('legal.audit.law.shownOn'), shown),
          ],
        ),
        for (final why in [
          ?saidOf(strings, duty['reason']),
          if (due == null) ?saidOf(strings, duty['no_date']),
        ])
          ProseText(why, style: small),
      ],
    );
  }

  /// What was found about the duties of one rule. Each says on its own page what to do.
  Widget? _toDo(
    BuildContext context,
    Strings strings,
    AuditRow run,
    AuditRow rule,
    String Function(String key) name,
  ) {
    final about = listOf(rule['finding_ids']).map(countOf);
    final found = [
      for (final finding in rowsOf(run['findings']))
        if (about.contains(countOf(finding['id']))) finding,
    ];
    if (found.isEmpty) return null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (final finding in found)
          LinkText(
            strings('legal.audit.law.type.${finding['finding_type']}'),
            onTap: () => openPeriodFinding(
              context,
              books: books,
              finding: finding,
              name: name,
              mayAsk: mapOf(mapOf(answer['meta'])['may'])['act'] == true,
            ),
          ),
      ],
    );
  }
}
