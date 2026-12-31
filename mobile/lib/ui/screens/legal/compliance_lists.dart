/// The lists the compliance pages have in common, what falls due and what is asked, and where a
/// line of either opens.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart' show Urgency;
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_area_screen.dart';
import 'compliance_dates.dart';
import 'compliance_pieces.dart';
import 'compliance_record_screen.dart';
import 'compliance_requirement_screen.dart';
import 'each_company.dart';
import 'law_pieces.dart' show IfAny;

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

// ─── What is asked ───

/// Said where nothing is asked: [why] that is, as the last part of its key, or that what the page is
/// narrowed to left nothing.
String nothingAsked(Strings strings, String why, Map<String, String> view) =>
    strings(view.isEmpty ? 'legal.compliance.requirement.$why' : 'legal.view.nothing');

/// Where the requirements stand, as a choice of what a list of them shows.
Widget standingMenu(Strings strings, Json words, String status, ValueChanged<String> onChanged) =>
    Builder(
      builder: (context) => Align(
        alignment: AlignmentDirectional.centerStart,
        child: ScopePick(
          label: strings('legal.compliance.report.status'),
          value: status.isEmpty
              // Nothing is chosen, so the pill says what can be.
              ? strings('legal.compliance.report.status')
              : wordFor(strings, words['statuses'], status),
          onTap: () async {
            final chosen = await showChoiceSheet<String>(
              context,
              title: strings('legal.compliance.report.status'),
              value: status,
              choices: [
                ('', strings('legal.compliance.report.every'), null),
                for (final one in rowsOf(words['statuses']))
                  ('${one['value']}', said(strings, one), null),
              ],
            );
            if (chosen != null) onChanged(chosen);
          },
        ),
      ),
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
    this.narrows,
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

  /// What the list is narrowed by where it is asked for in parts: over its rows.
  final Widget? narrows;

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

    return Tile(
      title: strings(
        widget.desk.every ? 'legal.compliance.requirement.whoAsks' : 'legal.compliance.asked',
      ),
      about: all.isEmpty ? null : strings('legal.compliance.askedApart'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          // A list that is read at a glance needs nothing to narrow it. One that arrives in parts is
          // narrowed where it is asked for.
          if (widget.open && !widget.desk.every && all.length > 6)
            standingMenu(strings, widget.words, _status, (status) {
              setState(() => _status = status);
            }),
          ?widget.narrows,
          if (all.isEmpty)
            ProseText(
              widget.empty ?? strings('legal.compliance.requirement.none'),
              style: context.type.bodyMedium,
            )
          else if (listed.isEmpty)
            ProseText(
              strings('legal.compliance.requirement.noneOfStatus'),
              style: context.type.bodyMedium,
            )
          else
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final group in SourceGroup.of(listed, widget.words, totals: widget.totals))
                  _group(context, strings, group),
              ],
            ),
          ...widget.head,
          ...widget.foot,
          for (final note in widget.notes) ProseText(note, style: context.type.bodySmall),
        ],
      ),
    );
  }

  /// Who asks, with a dot for each thing asked: whole in the hue of its state, a ring where nobody has looked.
  Widget _group(BuildContext context, Strings strings, SourceGroup group) {
    final words = widget.desk.every
        ? null
        : standingWords(strings, formatsOf(context), group, rowsOf(widget.words['statuses']));
    // What every one of them would say the same is said once over them.
    final usual = _sameOf(group.rows, (row) => said(strings, row, 'status_reason'));
    final origin = _sameOf(group.rows, (row) => originOf(strings, widget.words, row));
    final place = _sameOf(group.rows, (row) => said(strings, row['jurisdiction'], 'name'));

    return FoldRow(
      key: ValueKey(group.source['value']),
      name: said(strings, group.source),
      about: words,
      isOpen: widget.open,
      beneath: widget.desk.every ? null : askedAsDots(group.byStatus, says: words ?? ''),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (together(strings, [origin, place, usual]).ifAny case final same?)
            ProseText(same, style: context.type.bodySmall),
          for (final row in group.rows)
            _row(
              context,
              strings,
              row,
              shared: {?usual, ?origin, ?place},
              most: _usualStatus(group),
            ),
          if (group.ended > 0)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: Space.two),
              child: ProseText(
                strings.plural('legal.compliance.requirement.ended', group.ended),
                style: context.type.bodySmall,
              ),
            ),
        ],
      ),
    );
  }

  static String? _sameOf(List<Json> rows, String Function(Json row) says) {
    final all = {for (final row in rows) says(row)};

    return rows.length > 1 && all.length == 1 ? all.single.ifAny : null;
  }

  /// The state nearly every row has: it is said over them, and only what differs says so on its row.
  static String? _usualStatus(SourceGroup group) {
    for (final MapEntry(key: status, value: n) in group.byStatus.entries) {
      if (n > 1 && n * 4 >= group.rows.length * 3) return status;
    }

    return null;
  }

  Widget _row(
    BuildContext context,
    Strings strings,
    Json row, {
    required Set<String> shared,
    String? most,
  }) {
    final ended = row['retired_at'] != null;
    final undecided = row['applicability'] == 'undecided';
    final area = said(strings, row, 'module_label');
    final due = ended ? null : row['due_on'] as String?;
    final owner = mapOf(row['owner'])['name'];
    final isUsual = !ended && row['applicability'] == 'applies' && row['status'] == most;

    return EntryRow(
      name: isolated(said(strings, row, 'title')),
      about: [
        together(strings, [
          widget.desk.center.whose(strings, row),
          if (widget.named) area,
          for (final part in [
            originOf(strings, widget.words, row),
            said(strings, row['jurisdiction'], 'name'),
          ])
            if (!shared.contains(part)) part,
          if (due != null)
            '${strings('legal.compliance.date.due_on')} ${isolated(formatsOf(context).date(due))}',
          if (owner != null) strings('legal.compliance.ownedBy', {'name': isolated('$owner')}),
        ]),
        if (undecided) ...[
          said(strings, row, 'applicability_reason'),
          said(strings, row, 'missing_facts'),
        ] else if (said(strings, row, 'status_reason') case final why when !shared.contains(why))
          why,
      ].where((line) => line.isNotEmpty).join('\n').ifAny,
      state: isUsual ? null : requirementMark(strings, row),
      figureText: due == null ? null : farOff(strings, daysUntil(due)),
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
  const RequirementsOfEvery(
    this.desk, {
    super.key,
    this.workspace,
    this.area,
    required this.view,
    this.first,
    this.isListAlone = false,
  });

  /// How many are read at first.
  static const opensOn = 50;

  final ComplianceDesk desk;

  /// The answer it opens with, where the page has asked for it already.
  final Json? first;

  /// The page has said over it what is asked of each company.
  final bool isListAlone;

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
  int _most = RequirementsOfEvery.opensOn;

  /// Asks for others. The ones on screen stay until those arrive.
  void _ask(VoidCallback change) {
    setState(change);
    _section.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: _section,
    initial: widget.first,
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
          if (!widget.isListAlone)
            EachCompany(
              meta,
              title: strings('legal.compliance.askedOfEvery'),
              desk: widget.desk.center,
              without: strings('legal.compliance.requirement.nothingHere'),
              drawn: (counts) => askedAsDots(mapOf(counts['by_status']), says: ''),
              figures: [
                for (final (status, tone) in const [
                  ('not_met', Urgency.danger),
                  ('blocked', Urgency.warning),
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
            open: rows.length <= 6,
            narrows: total > 6 || _status.isNotEmpty
                ? standingMenu(strings, words, _status, (status) => _ask(() => _status = status))
                : null,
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

const _drawn = <(String, HueStep Function(Spectrum))>[
  ('met', _teal),
  ('not_met', _coral),
  ('blocked', _coral),
  ('needs_review', _amber),
  ('unknown', _mute),
];
HueStep _teal(Spectrum hues) => hues.teal;
HueStep _coral(Spectrum hues) => hues.coral;
HueStep _amber(Spectrum hues) => hues.amber;
HueStep _mute(Spectrum hues) => hues.mute;

/// A dot for each thing that is asked: whole in the hue of its state, a ring where nobody has looked.
Widget askedAsDots(Map<String, Object?> byStatus, {required String says}) => CountDots(
  [for (final (status, hue) in _drawn) (status, countOf(byStatus[status] ?? 0), hue)],
  says: says,
  unsure: const {4},
);

/// Where one requirement stands: no longer asked, not known to apply, or how it was judged.
NewsMark requirementMark(Strings strings, Json row) {
  if (row['retired_at'] != null) {
    return NewsMark(strings('legal.compliance.requirement.noLongerAsked'), news: News.calm);
  }

  return row['applicability'] == 'applies'
      ? NewsMark(said(strings, row, 'status_label'), news: newsOf(row['status']))
      : NewsMark(said(strings, row, 'applicability_label'), news: newsOf(row['applicability']));
}

StateChip requirementChip(Strings strings, Json row) {
  if (row['retired_at'] != null) {
    return StateChip(strings('legal.compliance.requirement.noLongerAsked'), Signal.none);
  }

  return row['applicability'] == 'applies'
      ? StateChip(said(strings, row, 'status_label'), signalOf(row['status']))
      : StateChip(said(strings, row, 'applicability_label'), signalOf(row['applicability']));
}
