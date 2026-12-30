/// What falls due in a compliance workspace or in one of its areas: drawn on one line of days, and as rows that open where
/// each is dealt with.
library;

import 'package:material_ui/material_ui.dart';

import '../../../models/json.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_lists.dart';
import 'compliance_pieces.dart';
import 'each_company.dart';

/// How far a day is, in words: "in 11 days", "3 days ago".
String farOff(Strings strings, int days) => switch (days) {
  0 => strings('legal.compliance.due.today'),
  < 0 => strings.plural('legal.compliance.due.daysAgo', -days),
  _ => strings.plural('legal.compliance.due.inDays', days),
};

/// The day of the business decides it, so the server's word is taken and nothing is counted here.
bool hasPassed(Json item) => item['overdue'] == true;

/// Everything that has a day, on the line of days.
class DuesDrawn extends StatelessWidget {
  const DuesDrawn(this.items, {super.key, this.grip, this.leads = true});

  final List<Json> items;

  /// What grips into the piece it stands in: the drawing ends above it, and beside it is how many are still to come.
  final Cuts? grip;

  /// Whether the day that is named is what the piece leads with.
  final bool leads;

  /// How far ahead the dates are read, unless it is asked for otherwise.
  static const _within = 90;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final now = DateTime.now();
    String on(int days) => formats.date(now.add(Duration(days: days)).toIso8601String());

    final coming = items.length - items.where(hasPassed).length;
    final drawing = DueDays(
      [
        for (final item in items)
          DueDay(
            isolated(said(strings, item, 'title')),
            countOf(item['days_left']),
            says: farOff(strings, countOf(item['days_left'])),
          ),
      ],
      says: strings('legal.compliance.due.title'),
      today: strings('legal.shared.today'),
      starts: on,
      ends: on,
      leads: leads,
    );
    final more = coming == 0 || coming == items.length
        ? null
        : ProseText(
            strings.plural('legal.compliance.due.coming', coming, {'days': _within}),
            style: context.type.bodySmall,
          );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        drawing,
        if (grip == null)
          ?more
        else
          ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 48),
            child: FractionallySizedBox(
              widthFactor: 0.46,
              alignment: AlignmentDirectional.topStart,
              child: more,
            ),
          ),
      ],
    );
  }
}

/// Things that fall due, the nearest first. What has passed stands on coral, with how many they are.
class DueCard extends StatelessWidget {
  const DueCard(
    this.desk,
    this.items, {
    super.key,
    this.named = true,
    this.most = 4,
    this.grip,
    this.isLate = false,
    this.notes = const [],
  });

  final ComplianceDesk desk;
  final List<Json> items;

  /// Whether each says which area it is in. On the page of one area that is said already.
  final bool named;
  final int most;
  final Cuts? grip;

  /// Their days have passed.
  final bool isLate;

  /// What the list leaves out.
  final List<String> notes;

  @override
  Widget build(BuildContext context) => Tile(
    block: isLate ? (hues) => hues.coral : null,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Semantics(
                header: true,
                child: Headline(
                  strings('legal.compliance.due.${isLate ? 'passed' : 'next'}'),
                  beside: isLate
                      ? null
                      : Text(
                          formatsOf(context).count(items.length),
                          style: context.type.titleSmall,
                        ),
                ),
              ),
            ),
            if (isLate)
              Text(formatsOf(context).count(items.length), style: FigureSize.lead.style(context)),
            ShortList([for (final item in items) _row(context, strings, item)], first: most),
            for (final note in notes) ProseText(note, style: context.type.bodySmall),
          ],
        );
      },
    ),
  );

  Widget _row(BuildContext context, Strings strings, Json item) {
    final area = said(strings, item, 'module_label');
    final owner = mapOf(item['owner'])['name'];

    return EntryRow(
      name: isolated(said(strings, item, 'title')),
      about: together(strings, [
        '${said(strings, item, 'event')} ${isolated(formatsOf(context).date('${item['due_on']}'))}',
        if (item['set_by_law'] == true && item['subject'] != 'record')
          strings('legal.compliance.due.setByLaw'),
        if (named) area,
        owner ?? strings('legal.compliance.nobody'),
      ]),
      figureText: farOff(strings, countOf(item['days_left'])),
      onTap: () => switch (item['subject']) {
        'record' => openEntry(context, desk, item['subject_id'], area: area),
        'requirement' => openRequirement(context, desk, item['subject_id'], area: area),
        // A test, a hearing or a step is dealt with on the page of its area.
        _ => openArea(context, desk, {
          'key': item['module'],
          'label': item['module_label'],
          'label_ar': item['module_label_ar'],
        }),
      },
    );
  }
}

/// The piece that leads with what falls due gripping into it, and what comes after that.
List<Widget> duesUnder(
  BuildContext context,
  ComplianceDesk desk,
  List<Json> items, {
  required Widget Function(Cuts? grip) lead,
  bool named = true,
  List<String> notes = const [],
}) {
  final late = items.where(hasPassed).toList();
  final ahead = [
    for (final item in items)
      if (!hasPassed(item)) item,
  ];
  if (items.isEmpty) return [lead(null)];

  final isBoth = late.isNotEmpty && ahead.isNotEmpty;
  DueCard first(Cuts? grip) => DueCard(
    desk,
    late.isEmpty ? ahead : late,
    isLate: late.isNotEmpty,
    named: named,
    grip: grip,
    notes: isBoth ? const [] : notes,
  );

  return [
    if (Gripping.isFor(context))
      Gripping(above: lead, below: first)
    else ...[
      lead(null),
      first(null),
    ],
    if (isBoth) DueCard(desk, ahead, named: named, notes: notes),
  ];
}

/// What the dates of an answer do not count: what nobody confirmed, what the reader may not open, what names no country.
List<String> leftOutOfDues(BuildContext context, Json meta) {
  final strings = Strings.of(context);

  return [
    for (final (key, fact) in const [('notConfirmed', 'not_confirmed'), ('withheld', 'withheld')])
      if (countOf(meta[fact]) case final n when n > 0)
        strings.plural('legal.compliance.due.$key', n),
    ...namesNone(context, meta),
  ];
}
