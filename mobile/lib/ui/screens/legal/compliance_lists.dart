/// The lists the compliance pages have in common, what falls due and what is asked, and where a
/// line of either opens.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart' show Urgency;
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_area_screen.dart';
import 'compliance_pieces.dart';
import 'compliance_record_screen.dart';
import 'compliance_requirement_screen.dart';
import 'each_company.dart';

// ─── Where things open ───

/// One area of the workspace. [area] is anything that carries its `key`, and its names if known.
Future<void> openArea(BuildContext context, ComplianceDesk desk, Json area) {
  final name = said(Strings.of(context), area);

  return desk.open(
    context,
    ComplianceAreaScreen(
      auth: desk.auth,
      filters: desk.filters,
      workspace: desk.workspace,
      area: '${area['key']}',
      name: name.isEmpty ? null : name,
    ),
  );
}

/// One entry of a register. [area] is the name of the area it is in, for the head of its page.
Future<void> openEntry(BuildContext context, ComplianceDesk desk, Object? id, {String? area}) =>
    desk.open(context, ComplianceEntryScreen(desk: desk, id: idOf(id), area: area));

Future<void> openRequirement(
  BuildContext context,
  ComplianceDesk desk,
  Object? id, {
  String? area,
}) => desk.open(context, ComplianceRequirementScreen(desk: desk, id: idOf(id), area: area));

// ─── What falls due ───

/// What falls due, soonest first: entries that run out, reviews, tests, hearings and steps of a
/// workflow in one list, each opening where it can be dealt with.
class DueCard extends StatelessWidget {
  const DueCard(
    this.desk,
    this.items, {
    super.key,
    this.named = true,
    this.most = 5,
    this.meta = const {},
  });

  final ComplianceDesk desk;
  final List<Json> items;

  /// What came with them, for what a country or an activity left out.
  final Json meta;

  /// The dates come from several areas, so each says which.
  final bool named;
  final int most;

  @override
  Widget build(BuildContext context) => FirstFew(
    count: items.length,
    most: most,
    builder: (context, shown, more) => RowsCard(
      title: Strings.of(context)('legal.compliance.due.title'),
      rows: [for (final item in items.take(shown)) _row(context, item)],
      foot: [
        ...more,
        for (final note in namesNone(context, meta))
          ProseText(note, style: Theme.of(context).textTheme.bodySmall),
      ],
    ),
  );

  Widget _row(BuildContext context, Json item) {
    final strings = Strings.of(context);
    final area = said(strings, item, 'module_label');
    final owner = mapOf(item['owner'])['name'];

    return RowTile(
      title: isolated(said(strings, item, 'title')),
      children: [
        DateDue(
          '${item['due_on']}',
          what: said(strings, item, 'event'),
          days: countOf(item['days_left']),
        ),
        ProseText(
          together(strings, [
            if (named) area,
            if (item['set_by_law'] == true && item['subject'] != 'record')
              strings('legal.compliance.due.setByLaw'),
            // Beside the name of an area a person needs no word to be known by.
            if (named)
              owner ?? strings('legal.compliance.nobody')
            else
              strings('legal.compliance.ownedBy', {
                'name': owner == null ? strings('legal.compliance.nobody') : isolated('$owner'),
              }),
          ]),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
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

// ─── What is asked ───

/// Said where nothing is asked: [why] that is, as the last part of its key, or that what the page is
/// narrowed to left nothing.
String nothingAsked(Strings strings, String why, Map<String, String> view) =>
    strings(view.isEmpty ? 'legal.compliance.requirement.$why' : 'legal.view.nothing');

/// Where the requirements stand, as a choice of what a list of them shows.
Widget standingMenu(Strings strings, Json words, String status, ValueChanged<String> onChanged) =>
    ChoiceMenu<String>(
      label: strings('legal.compliance.report.status'),
      value: status,
      choices: [
        ('', strings('legal.compliance.report.every')),
        for (final one in rowsOf(words['statuses'])) ('${one['value']}', said(strings, one)),
      ],
      onChanged: (status) => onChanged(status ?? ''),
    );

/// What is asked of the business, in one group for each kind of thing that asks: the law, a
/// contract, a platform's rules, a policy of its own, guidance. The groups are never added up. Nor
/// is what is asked of one company added to what is asked of another: over several, each line names
/// its own and a group has no count.
class RequirementsCard extends StatefulWidget {
  const RequirementsCard(
    this.desk,
    this.requirements, {
    super.key,
    required this.words,
    this.empty,
    this.totals,
    this.named = false,
    this.open = false,
    this.head = const [],
    this.foot = const [],
    this.notes = const [],
  });

  final ComplianceDesk desk;
  final List<Json> requirements;

  /// The closed lists of words that came with them.
  final Json words;

  /// Said where there are none, where that is more than that nobody wrote one down.
  final String? empty;

  /// How many of each group stand where, as the server counts them.
  final List<Json>? totals;

  /// They come from several areas, so each says which.
  final bool named;

  /// Whether the groups start open.
  final bool open;

  /// What stands over the groups: what may be done about the whole list, and what narrows it.
  final List<Widget> head;

  /// What stands under them: the way to the rest, and what has to be said about them.
  final List<Widget> foot;
  final List<String> notes;

  @override
  State<RequirementsCard> createState() => _RequirementsCardState();
}

class _RequirementsCardState extends State<RequirementsCard> {
  String _status = '';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final all = widget.requirements;
    final listed = _status.isEmpty
        ? all
        : [
            for (final row in all)
              if (row['status'] == _status) row,
          ];

    return RowsCard(
      title: strings(
        widget.desk.every ? 'legal.compliance.requirement.whoAsks' : 'legal.compliance.asked',
      ),
      note: all.isEmpty ? null : strings('legal.compliance.askedApart'),
      head: [
        ...widget.head,
        // A list that is read at a glance needs nothing to narrow it. One that arrives in parts is
        // narrowed where it is asked for.
        if (widget.open && !widget.desk.every && all.length > 6)
          standingMenu(strings, widget.words, _status, (status) {
            setState(() => _status = status);
          }),
      ],
      empty: all.isEmpty
          ? widget.empty ?? strings('legal.compliance.requirement.none')
          : strings('legal.compliance.requirement.noneOfStatus'),
      rows: [
        for (final group in SourceGroup.of(listed, widget.words, totals: widget.totals))
          _group(context, strings, group),
      ],
      foot: [
        ...widget.foot,
        for (final note in widget.notes)
          ProseText(note, style: Theme.of(context).textTheme.bodySmall),
      ],
    );
  }

  Widget _group(BuildContext context, Strings strings, SourceGroup group) {
    return Folded(
      key: ValueKey(group.source['value']),
      title: said(strings, group.source),
      open: widget.open,
      flush: true,
      subtitle: widget.desk.every
          ? null
          : ProseText(
              standingWords(strings, formatsOf(context), group, rowsOf(widget.words['statuses'])),
              style: Theme.of(context).textTheme.bodySmall,
            ),
      children: [
        for (final row in group.rows) ...[const Divider(), _row(context, strings, row)],
        if (group.ended > 0) ...[
          const Divider(),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
            child: ProseText(
              strings.plural('legal.compliance.requirement.ended', group.ended),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ),
        ],
      ],
    );
  }

  Widget _row(BuildContext context, Strings strings, Json row) {
    final ended = row['retired_at'] != null;
    final undecided = row['applicability'] == 'undecided';
    final area = said(strings, row, 'module_label');

    return RowTile(
      title: isolated(said(strings, row, 'title')),
      company: widget.desk.center.whose(strings, row),
      quiet: ended,
      chips: [requirementChip(strings, row)],
      lines: [
        together(strings, [
          if (widget.named) area,
          originOf(strings, widget.words, row),
          said(strings, row['jurisdiction'], 'name'),
        ]),
        if (undecided) ...[
          said(strings, row, 'applicability_reason'),
          said(strings, row, 'missing_facts'),
        ] else
          said(strings, row, 'status_reason'),
      ],
      children: [
        if (row['due_on'] case final String on when !ended)
          DateDue(on, what: strings('legal.compliance.date.due_on')),
        if (mapOf(row['owner'])['name'] case final owner?)
          Text(
            strings('legal.compliance.ownedBy', {'name': isolated('$owner')}),
            style: Theme.of(context).textTheme.bodySmall,
          ),
      ],
      onTap: () => widget.desk.openUnder(
        context,
        row,
        (desk) => ComplianceRequirementScreen(desk: desk, id: idOf(row['id']), area: area),
        title: area,
      ),
    );
  }
}

/// What is asked of every company the reader may open: how each of them stands, and then what is
/// asked, by who asks, each line naming the company it is asked of.
class RequirementsOfEvery extends StatefulWidget {
  const RequirementsOfEvery(this.desk, {super.key, this.workspace, this.area, required this.view});

  final ComplianceDesk desk;

  /// All the areas of a workspace, or the one [area].
  final String? workspace;
  final String? area;

  /// The country, the activity and the legal form the page is narrowed to.
  final Map<String, String> view;

  @override
  State<RequirementsOfEvery> createState() => _RequirementsOfEveryState();
}

class _RequirementsOfEveryState extends State<RequirementsOfEvery> {
  final _section = GlobalKey<AsyncSectionState<Json>>();
  String _status = '';
  int _most = 50;

  /// Asks for others. The ones on screen stay until those arrive.
  void _ask(VoidCallback change) {
    setState(change);
    _section.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: _section,
    load: () => widget.desk.repository.requirements(
      workspace: widget.workspace,
      area: widget.area,
      status: _status.isEmpty ? null : _status,
      most: _most,
      view: widget.view,
    ),
    rows: 4,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final meta = mapOf(answer['meta']);
      final words = mapOf(meta['words']);
      final rows = rowsOf(answer['data']);
      final total = countOf(meta['total']);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          EachCompany(
            meta,
            title: strings('legal.compliance.askedOfEvery'),
            desk: widget.desk.center,
            figures: [
              for (final (status, tone) in const [
                ('not_met', Urgency.danger),
                ('needs_review', Urgency.warning),
                ('unknown', null),
                ('met', null),
              ])
                (
                  label: wordFor(strings, words['statuses'], status),
                  count: (counts) => mapOf(counts['by_status'])[status],
                  tone: tone,
                ),
            ],
          ),
          RequirementsCard(
            widget.desk,
            rows,
            words: words,
            empty: _status.isEmpty
                ? nothingAsked(strings, 'noneOfEvery', widget.view)
                : strings('legal.compliance.requirement.noneOfStatus'),
            // The areas of a workspace share the list, so each requirement says which it is in.
            named: widget.area == null,
            open: true,
            head: [
              if (total > 6 || _status.isNotEmpty)
                standingMenu(strings, words, _status, (status) => _ask(() => _status = status)),
            ],
            foot: restOf(
              context,
              shown: rows.length,
              total: total,
              onMore: () => _ask(() => _most += 50),
            ),
            notes: namesNone(context, meta),
          ),
        ],
      );
    },
  );
}

/// How much of one kind of source has been met, and where the rest of it stands.
String standingWords(Strings strings, Formats formats, SourceGroup group, List<Json> statuses) =>
    together(strings, [
      if (group.owed > 0)
        strings('legal.compliance.requirement.metOf', {
          'met': formats.count(group.met),
          'of': formats.count(group.owed),
        }),
      for (final MapEntry(key: status, value: n) in group.byStatus.entries)
        if (status != 'met' && n > 0)
          strings('legal.compliance.countOf', {
            'what': wordFor(strings, statuses, status),
            'n': formats.count(n),
          }),
    ]);

/// Where one requirement stands: no longer asked, not known to apply, or how it was judged.
StateChip requirementChip(Strings strings, Json row) {
  if (row['retired_at'] != null) {
    return StateChip(strings('legal.compliance.requirement.noLongerAsked'), Signal.none);
  }

  return row['applicability'] == 'applies'
      ? StateChip(said(strings, row, 'status_label'), signalOf(row['status']))
      : StateChip(said(strings, row, 'applicability_label'), signalOf(row['applicability']));
}
