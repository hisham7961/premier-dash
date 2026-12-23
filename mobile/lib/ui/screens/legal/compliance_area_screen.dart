/// One area of the business's duties: whether it applies here, what has to be shown for it, the
/// registers that show it, and what is asked, by who asks.
///
/// Every area of both workspaces is this page. What it draws follows what the server says the area
/// has, so one declared on the server needs nothing here.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_lists.dart';
import 'compliance_panels.dart';
import 'compliance_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';

class ComplianceAreaScreen extends StatefulWidget {
  const ComplianceAreaScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.workspace,
    required this.area,
    this.name,
  });

  final AuthController auth;
  final FiltersController filters;
  final LegalModule workspace;

  /// The area's key, as the server knows it.
  final String area;

  /// Its name, where whoever opened the page had it. An alert has only the key.
  final String? name;

  @override
  State<ComplianceAreaScreen> createState() => _ComplianceAreaScreenState();
}

class _ComplianceAreaScreenState extends State<ComplianceAreaScreen> {
  String? _name;

  /// One area answers for a filing period, which only its answer tells.
  bool _dated = false;

  Future<Json> _load(ComplianceDesk desk) async {
    final answer = await desk.repository.area(widget.area);
    if (!mounted) return answer;

    final area = mapOf(answer['data']);
    final name = said(Strings.of(context), area);
    final dated = hasPanel(area, 'invoice_readiness');
    if (name != _name || dated != _dated) {
      setState(() {
        _name = name;
        _dated = dated;
      });
    }

    return answer;
  }

  @override
  Widget build(BuildContext context) => LegalPage(
    module: widget.workspace,
    title: _name ?? widget.name ?? Strings.of(context)('legal.modules.${widget.workspace.name}'),
    auth: widget.auth,
    filters: widget.filters,
    entity: true,
    period: _dated,
    regions: (context, subject) {
      final desk = ComplianceDesk(
        auth: widget.auth,
        filters: widget.filters,
        workspace: widget.workspace,
        entity: subject.entity,
      );

      return [
        AsyncSection<Json>(
          load: () => _load(desk),
          rows: 5,
          builder: (context, answer) =>
              _Area(desk: desk, answer: answer, period: _dated ? subject.period : null),
        ),
      ];
    },
  );
}

class _Area extends StatelessWidget {
  const _Area({required this.desk, required this.answer, required this.period});

  final ComplianceDesk desk;
  final Json answer;
  final FilingPeriod? period;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final area = mapOf(answer['data']);
    final key = '${area['key']}';
    final tool = isTool(area);
    final registers = rowsOf(area['registers']);
    final used = [
      for (final kind in registers)
        if (countOf(kind['live']) + countOf(kind['ended']) > 0) kind,
    ];
    // An answer that a part of the page above already asks for is not also offered as an empty
    // register.
    final unused = [
      for (final kind in registers)
        if (!used.contains(kind) &&
            !(kind['key'] == 'regime_determination' && hasPanel(area, 'regime')))
          kind,
    ];

    const apart = EdgeInsets.only(top: 14);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 2),
              child: ProseText(
                said(strings, area, 'about'),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            ),
            if (!tool) Padding(padding: apart, child: _AppliesHere(desk, area)),
            // An area without dates leaves no gap where they would have been.
            AsyncSection<Json>(
              load: () => desk.repository.due(area: key),
              rows: 1,
              builder: (context, due) => switch (rowsOf(due['data'])) {
                [] => const SizedBox.shrink(),
                final items => Padding(padding: apart, child: DueCard(desk, items, named: false)),
              },
            ),
            // Nor does one whose law reads as it did.
            if (!tool && hasPanel(area, 'changes')) LawChanged(desk, area),
          ],
        ),
        for (final panel in listOf(area['panels']))
          if (tool || panel != 'changes')
            ?compliancePanel(
              '$panel',
              desk: desk,
              area: area,
              meta: mapOf(answer['meta']),
              period: period,
            ),
        for (final kind in used) RegisterCard(desk, kind, area: area, key: ValueKey(kind['key'])),
        if (unused.isNotEmpty)
          RowsCard(
            title: strings(
              used.isEmpty ? 'legal.compliance.registers' : 'legal.compliance.otherRegisters',
            ),
            rows: [
              for (final kind in unused)
                RowTile(
                  title: said(strings, kind, 'plural'),
                  lines: [
                    said(strings, kind, 'about'),
                    if (!desk.mayWrite) strings('legal.compliance.noEntries'),
                  ],
                  action: desk.mayWrite
                      ? (
                          strings('legal.compliance.addTo'),
                          () => addEntry(context, desk, kind, registers: registers),
                        )
                      : null,
                ),
            ],
          ),
        if (!tool) ...[
          _Asked(desk, area),
          ExplainNotes([
            said(strings, answer['meta'], 'absence_note'),
          ], title: strings('legal.compliance.howToRead')),
        ],
      ],
    );
  }
}

/// Whether one duty reaches this entity, in the sentence that decided it.
///
/// Country by country and activity by activity is folded away: a reader wants the answer first, and
/// whoever doubts it wants every line.
class _AppliesHere extends StatelessWidget {
  const _AppliesHere(this.desk, this.area);

  final ComplianceDesk desk;
  final Json area;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final state = applicabilityOf(area);
    String why(Json line) => said(strings, line, 'basis');

    final lines = rowsOf(area['applicability_lines']);
    final shared = sharedReasons(lines, why);
    // Where each market has a line of its own on the page, what is not covered is said there.
    final uncovered = [
      if (area['follows_the_market'] != true)
        for (final one in rowsOf(area['coverage']))
          if (one['state'] != 'covered') one,
    ];

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 8,
              children: [
                StateChip(
                  strings(appliesKey(state, planned: desk.planned)),
                  signalOf(state == 'unknown' ? 'undecided' : state),
                ),
                ProseText(said(strings, area['applicability'], 'basis'), style: text.bodyMedium),
                if (area['external_source_state'] case final Map<dynamic, dynamic> source)
                  ProseText(said(strings, source, 'detail'), style: text.bodySmall),
              ],
            ),
          ),
          if (lines.isNotEmpty || uncovered.isNotEmpty) ...[
            const Divider(),
            Folded(
              title: strings('legal.compliance.byCountry'),
              children: [
                for (final line in lines)
                  FactRow(
                    together(strings, [said(strings, line, 'jurisdiction'), line['activity']]),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          strings(appliesKey('${line['state']}', planned: desk.planned)),
                          style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
                        ),
                        if (!shared.contains(why(line)))
                          ProseText(why(line), style: text.bodySmall),
                      ],
                    ),
                  ),
                for (final reason in [
                  ...shared,
                  for (final one in uncovered)
                    strings('legal.compliance.coverage.${one['state']}', {
                      'place': said(strings, one['jurisdiction'], 'name'),
                      'drafts': '${one['drafts']}',
                    }),
                ]) ...[const SizedBox(height: 6), ProseText(reason, style: text.bodySmall)],
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// What is asked in this area, with a way to write more of it down.
class _Asked extends StatelessWidget {
  const _Asked(this.desk, this.area);

  final ComplianceDesk desk;
  final Json area;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: () => desk.repository.requirements(area: '${area['key']}', withEnded: true),
    builder: (context, answer) {
      final strings = Strings.of(context);
      final words = mapOf(mapOf(answer['meta'])['words']);
      final rows = rowsOf(answer['data']);
      final nothing = whyNothingAsked([area], planned: desk.planned);
      // An approved rule nobody has worked through is what such a page waits for, so that is the
      // button on it and not one of the things behind another.
      final waiting = rows.isEmpty && nothing == 'notDrawnUp';

      return RequirementsCard(
        desk,
        rows,
        words: words,
        nothing: nothing,
        totals: rowsOf(mapOf(area['requirements'])['by_source']),
        open: true,
        head: [
          if (desk.mayWrite)
            ActBar(
              desk,
              first: waiting ? _askTheRules(strings) : null,
              others: [
                PageAct.asking(
                  strings('legal.compliance.requirement.add'),
                  (context) => desk.ask(
                    context,
                    title: strings('legal.compliance.requirement.add'),
                    note: strings('legal.compliance.requirement.addNote'),
                    questions: requirementQuestions(strings, words),
                    save: (sent) =>
                        desk.repository.addRequirement({'module_key': area['key'], ...sent}),
                  ),
                ),
                // A company that does not exist yet has no rules to ask.
                if (!waiting && !desk.planned) _askTheRules(strings),
              ],
            ),
        ],
      );
    },
  );

  /// Works out again what the approved rules ask, and says what came of it.
  PageAct _askTheRules(Strings strings) =>
      PageAct(strings('legal.compliance.requirement.askTheRules'), (_) async {
        final found = mapOf((await desk.repository.askTheRules())['data']);
        final [added, changed, retired] = [
          for (final key in const ['added', 'changed', 'retired']) countOf(found[key]),
        ];

        return added + changed + retired == 0
            ? strings('legal.compliance.requirement.nothingNew')
            : strings('legal.compliance.requirement.asked', {
                'added': added,
                'changed': changed,
                'retired': retired,
              });
      });
}

// ─── Registers ───

/// Writes down a new entry of [kind]. [registers] are its neighbours, among which is the one it
/// belongs under, where somebody still has to say to which entry of that.
Future<void> addEntry(
  BuildContext context,
  ComplianceDesk desk,
  Json kind, {
  List<Json> registers = const [],
  int? parent,
}) {
  final strings = Strings.of(context);
  final under = registers.where((one) => one['key'] == kind['parent']).firstOrNull;

  return desk.ask(
    context,
    title: said(strings, kind),
    note: said(strings, kind, 'about'),
    questions: entryQuestions(strings, kind, under: under),
    save: (sent) => desk.repository.addRecord({
      'kind': kind['key'],
      'parent_record_id': ?parent,
      ...entryPayload(sent),
    }),
  );
}

/// One register: its entries, the ones that need somebody first, and a way to add another.
///
/// What is wrong with an entry stands under its name in the sentence the server found, because a
/// colour on a word says that something is wrong and never what.
class RegisterCard extends StatefulWidget {
  const RegisterCard(this.desk, this.kind, {super.key, required this.area});

  final ComplianceDesk desk;
  final Json kind;
  final Json area;

  @override
  State<RegisterCard> createState() => _RegisterCardState();
}

class _RegisterCardState extends State<RegisterCard> {
  final _section = GlobalKey<AsyncSectionState<Json>>();
  String _search = '';
  bool _ended = false;
  int _most = 25;
  Timer? _typing;

  @override
  void dispose() {
    _typing?.cancel();
    super.dispose();
  }

  /// Asks for other entries. The ones on screen stay until those arrive, and so does the field
  /// somebody is typing in.
  void _ask(VoidCallback change) {
    setState(change);
    _section.currentState?.refresh();
  }

  void _find(String written) {
    _typing?.cancel();
    _typing = Timer(const Duration(milliseconds: 300), () {
      if (mounted) _ask(() => _search = written.trim());
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final desk = widget.desk;
    final kind = widget.kind;
    // Only a register too long to read at a glance offers a search.
    final long = countOf(kind['live']) + countOf(kind['expired']) > 10;

    return AsyncSection<Json>(
      key: _section,
      load: () => desk.repository.records(
        '${kind['key']}',
        search: _search,
        withEnded: _ended,
        most: _most,
      ),
      builder: (context, answer) {
        final formats = formatsOf(context);
        final meta = mapOf(answer['meta']);
        final rows = rowsOf(answer['data']);
        final ended = countOf(meta['ended']);
        final total = countOf(meta['total']);

        return RowsCard(
          title: said(strings, kind, 'plural'),
          action: desk.mayWrite
              ? (
                  strings('legal.compliance.addTo'),
                  () => addEntry(context, desk, kind, registers: rowsOf(widget.area['registers'])),
                )
              : null,
          head: [if (long) WordsField(label: strings('legal.compliance.search'), onChanged: _find)],
          empty: strings(
            _search.isEmpty ? 'legal.compliance.noEntries' : 'legal.compliance.noMatch',
          ),
          rows: [for (final record in rows) _row(context, strings, record)],
          foot: [
            ...restOf(
              context,
              shown: rows.length,
              total: total,
              onMore: () => _ask(() => _most += 50),
            ),
            if (ended > 0)
              FootButton(
                _ended
                    ? strings('legal.compliance.hideEnded')
                    : strings('legal.compliance.showEnded', {'n': formats.count(ended)}),
                () => _ask(() => _ended = !_ended),
              ),
          ],
        );
      },
    );
  }

  Widget _row(BuildContext context, Strings strings, Json record) {
    final kind = widget.kind;
    final owner = mapOf(record['owner'])['name'];

    return RowTile(
      title: entryName(strings, kind, record),
      quiet: record['standing'] == 'ended',
      chips: [
        StateChip(said(strings, record, 'standing_label'), signalOf(record['standing'])),
        // What a register calls its own states, where that says more than that it is in use.
        if (!const ['active', 'retired', 'superseded'].contains(record['status']))
          Text(said(strings, record, 'status_label'), style: Theme.of(context).textTheme.bodySmall),
      ],
      lines: [
        ...wrongWith(strings, kind, record),
        referenceOf(strings, kind, record),
        if (record['names_people'] != true) entrySummary(strings, kind, record),
      ],
      children: [
        if (EntryDates.any(record)) EntryDates(record, kind),
        Text(
          strings('legal.compliance.ownedBy', {
            'name': owner == null ? strings('legal.compliance.nobody') : isolated('$owner'),
          }),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
      onTap: () => openEntry(context, widget.desk, record['id'], area: said(strings, widget.area)),
    );
  }
}
