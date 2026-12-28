/// One area of the business's duties: whether it applies here, what has to be shown for it, the
/// registers that show it, and what is asked, by who asks.
///
/// Every area of both workspaces is this page. What it draws follows what the server says the area
/// has, so one declared on the server needs nothing here.
///
/// The country and the activity the center is narrowed to narrow its registers, what is asked and
/// what falls due. Whether the area applies is worked out for the company as a whole.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'compliance_lists.dart';
import 'compliance_panels.dart';
import 'compliance_pieces.dart';
import 'compliance_register.dart';
import 'each_company.dart';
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
    final area = mapOf(answer['data']);
    _head(area, dated: hasPanel(area, 'invoice_readiness'));

    return answer;
  }

  /// The same of every company: what the area is, and how much each has on its registers.
  Future<Json> _held(ComplianceDesk desk, Map<String, String> view) async {
    final answer = await desk.repository.held(widget.area, view);
    _head(mapOf(mapOf(answer['meta'])['module']), dated: false);

    return answer;
  }

  void _head(Json area, {required bool dated}) {
    if (!mounted) return;

    final name = said(Strings.of(context), area);
    if (name == _name && dated == _dated) return;
    setState(() {
      _name = name;
      _dated = dated;
    });
  }

  @override
  Widget build(BuildContext context) => LegalPage(
    module: widget.workspace,
    title: _name ?? widget.name ?? Strings.of(context)('legal.modules.${widget.workspace.name}'),
    auth: widget.auth,
    filters: widget.filters,
    entity: true,
    several: true,
    period: _dated,
    follows: const {ViewPart.place, ViewPart.activity, ViewPart.form},
    regions: (context, subject) {
      if (subject.every) {
        final desk = ComplianceDesk.ofEvery(
          auth: widget.auth,
          filters: widget.filters,
          workspace: widget.workspace,
        );

        return [
          AsyncSection<Json>(
            load: () => _held(desk, subject.view),
            rows: 5,
            builder: (context, answer) => RegistersOfEvery(desk, answer, view: subject.view),
          ),
        ];
      }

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
          builder: (context, answer) => _Area(
            desk: desk,
            answer: answer,
            period: _dated ? subject.period : null,
            view: subject.view,
          ),
        ),
      ];
    },
  );
}

class _Area extends StatelessWidget {
  const _Area({required this.desk, required this.answer, required this.period, required this.view});

  final ComplianceDesk desk;
  final Json answer;
  final FilingPeriod? period;

  /// The country and the activity the page is narrowed to.
  final Map<String, String> view;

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
      spacing: Space.two,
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
            if (!tool && view.isNotEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(2, 8, 2, 0),
                child: ProseText(
                  strings('legal.compliance.wholeCompany'),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ),
            // An area without dates leaves no gap where they would have been.
            AsyncSection<Json>(
              load: () => desk.repository.due(area: key, view: view),
              rows: 1,
              builder: (context, due) => switch (rowsOf(due['data'])) {
                [] => LeftOut(mapOf(due['meta']), above: 10),
                final items => Padding(
                  padding: apart,
                  child: DueCard(desk, items, named: false, meta: mapOf(due['meta'])),
                ),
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
        for (final kind in used)
          RegisterCard(
            desk,
            kind,
            key: ValueKey(kind['key']),
            area: area,
            held: countOf(kind['live']) + countOf(kind['ended']),
            registers: registers,
            view: view,
          ),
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
          _Asked(desk, area, view: view),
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
                    together(strings, [
                      said(strings, line, 'jurisdiction'),
                      said(strings, line, 'activity'),
                    ]),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          strings(appliesKey('${line['state']}', planned: desk.planned)),
                          style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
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
  const _Asked(this.desk, this.area, {required this.view});

  final ComplianceDesk desk;
  final Json area;
  final Map<String, String> view;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: () => desk.repository.requirements(area: '${area['key']}', withEnded: true, view: view),
    builder: (context, answer) {
      final strings = Strings.of(context);
      final meta = mapOf(answer['meta']);
      final words = mapOf(meta['words']);
      final rows = rowsOf(answer['data']);
      final nothing = whyNothingAsked([area], planned: desk.planned);
      // An approved rule nobody has worked through is what such a page waits for, so that is the
      // button on it and not one of the things behind another.
      final waiting = view.isEmpty && rows.isEmpty && nothing == 'notDrawnUp';

      return RequirementsCard(
        desk,
        rows,
        words: words,
        empty: nothingAsked(strings, nothing, view),
        totals: rowsOf(meta['by_source']),
        notes: namesNone(context, meta),
        open: true,
        head: [
          if (desk.mayWrite)
            ActBar(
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
