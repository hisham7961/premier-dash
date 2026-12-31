/// The two pieces a case file opens with: the next day a case has to be answered by, over the days of all of them, and
/// those whose day has passed.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show daysBetween, howFar;
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'case_acts.dart' show caseKind, caseName, heardBy;
import 'case_rows.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'each_company.dart';
import 'form_asks.dart' show today;
import 'paper_pieces.dart' show Desk;

/// Its last day, in words from today. That it has passed is the server's to say, and is said beside it.
String? farOf(Strings strings, Json one) => switch (one['action_deadline']) {
  final String day => howFar(strings, daysBetween(today(), day)),
  _ => null,
};

/// The next day somebody has to be answered by, and every other one on a line under it. A finger on a day puts what is
/// due on it in its place.
class NextDayOfCases extends StatelessWidget {
  const NextDayOfCases(
    this.open, {
    super.key,
    required this.desk,
    required this.onOpen,
    required this.hasNothing,
    this.nothing,
    this.counts = const {},
    this.grip,
  });

  /// The open cases, by the day each has to be answered.
  final List<Json> open;
  final Desk desk;
  final ValueChanged<Json> onOpen;

  /// Whether no case is open at all, and what is said then where there is more to say than that.
  final bool hasNothing;
  final String? nothing;

  /// What was counted of one company. Empty where they are of several, each of which has its own.
  final Json counts;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final dated = [
      for (final one in open)
        if (one['action_deadline'] != null) one,
    ];
    final beside = [
      for (final (name, count) in const [
        ('openCases', 'open'),
        ('withoutDeadline', 'no_deadline'),
        ('proposals', 'proposals'),
      ])
        if (counts[count] case final num many when many > 0)
          '${strings('legal.case.$name')}: ${formatsOf(context).count(many)}',
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (dated.isEmpty) ...[
              Headline(strings(hasNothing ? 'legal.case.openCases' : 'legal.case.nextDeadline')),
              Text(
                hasNothing
                    ? nothing ?? strings('legal.case.nothingOpen')
                    : strings('legal.case.noDeadlines'),
                style: FigureSize.high.style(context),
              ),
              SmallWords([strings('legal.case.nothingOpenNote')]),
            ] else
              _days(context, dated),
            if (grip != null)
              AboveGrip(grip, child: beside.isEmpty ? null : SmallWords(beside))
            else if (beside.isNotEmpty)
              SmallWords(beside),
          ],
        ),
      ),
    );
  }

  Widget _days(BuildContext context, List<Json> dated) {
    final strings = Strings.of(context);
    final now = DateTime.parse(today());
    String on(int days) =>
        formatsOf(context)
            .date(DateTime(now.year, now.month, now.day + days).toIso8601String().substring(0, 10));
    final cases = {
      for (final one in dated)
        DueDay(
          caseName(strings, one),
          daysBetween(today(), '${one['action_deadline']}'),
          says: farOf(strings, one)!,
        ): one,
    };
    final next = dated.where((one) => one['is_overdue'] != true).firstOrNull ?? dated.first;

    return DueDays(
      cases.keys.toList(),
      says: strings('legal.case.nextDate'),
      today: strings('legal.when.today'),
      starts: on,
      ends: on,
      tells: (context, named) => _Named(
        [for (final one in named) cases[one]!],
        isNext: named.any((one) => identical(cases[one], next)),
        desk: desk,
        onOpen: onOpen,
      ),
    );
  }
}

/// What is due on the day that is looked at: how far off it is, the day itself, and the way to the case.
class _Named extends StatelessWidget {
  const _Named(this.cases, {required this.isNext, required this.desk, required this.onOpen});

  static const _most = 2;

  final List<Json> cases;
  final bool isNext;
  final Desk desk;
  final ValueChanged<Json> onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final first = cases.first;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Headline(
          strings(
            first['is_overdue'] == true
                ? 'legal.case.passedDeadline'
                : isNext
                ? 'legal.case.nextDeadline'
                : 'legal.case.deadline',
          ),
        ),
        const SizedBox(height: Space.two),
        LeadWord(farOf(strings, first)!),
        Text(
          isolated(formatsOf(context).date('${first['action_deadline']}')),
          style: context.type.bodyMedium,
        ),
        for (final one in cases.take(_most))
          EntryRow(
            name: caseName(strings, one),
            about: [
              ?desk.whose(strings, one),
              '${caseKind(strings, one)}: ${strings('legal.risk.caseStage.${one['stage']}')}',
              heardBy(strings, one),
              if (one['action_deadline'] != first['action_deadline']) farOf(strings, one)!,
            ].join('\n'),
            goesOn: true,
            onTap: () => onOpen(one),
          ),
        if (cases.length > _most)
          SmallWords([
            strings('legal.case.moreNear', {'n': formatsOf(context).count(cases.length - _most)}),
          ]),
      ],
    );
  }
}

/// The open cases whose last day has passed: how long ago, and what each of them is.
class LateCases extends StatelessWidget {
  const LateCases(
    this.late, {
    super.key,
    required this.count,
    required this.desk,
    required this.onOpen,
    required this.onAll,
    this.grip,
  });

  /// How many are named here. The rest stand in the register.
  static const most = 2;

  final List<Json> late;

  /// How many the server counted. Null where they are of several companies.
  final int? count;
  final Desk desk;
  final ValueChanged<Json> onOpen;
  final VoidCallback onAll;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shown = late.take(most).toList();
    final all = count ?? late.length;

    return Tile(
      block: (hues) => hues.coral,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.case.late'))),
            for (final (at, one) in shown.indexed) ...[
              if (at == 0) ...[
                Text(farOf(strings, one) ?? '', style: FigureSize.high.style(context)),
                Text(
                  isolated(formatsOf(context).date('${one['action_deadline']}')),
                  style: context.type.bodyMedium,
                ),
              ],
              CaseFileRow(one, desk: desk, onOpen: onOpen, isDaySaid: at == 0),
            ],
            if (all > shown.length)
              LeadsOn.more(
                strings('legal.risk.showAll', {'n': formatsOf(context).count(all)}),
                onAll,
              ),
          ],
        ),
      ),
    );
  }
}
