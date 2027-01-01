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

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'compliance_dates.dart';
import 'compliance_every.dart';
import 'compliance_lists.dart';
import 'compliance_panels.dart';
import 'compliance_pieces.dart';
import 'compliance_register.dart';
import 'each_company.dart' show namesNone;
import 'law_pieces.dart' show IfAny;
import 'legal_modules.dart';
import 'scenario_words.dart' show liesIn;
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
  Future<AreaOfEvery> _held(ComplianceDesk desk, Map<String, String> view) async {
    final found = await AreaOfEvery.read(desk, widget.area, view);
    _head(found.area, dated: false);

    return found;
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

  Widget _notHere(BuildContext context) {
    final strings = Strings.of(context);

    return StateBlock(
      state: LoadState.empty,
      title: strings('legal.guardrail.notHere'),
      body: strings('legal.place.notHereBody'),
    );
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
          AsyncSection<AreaOfEvery>(
            load: () => _held(desk, subject.view),
            rows: 5,
            panel: true,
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
        AsyncSection<Json?>(
          load: () async {
            try {
              return await _load(desk);
            } on ApiException catch (cause) {
              // An area nobody knows by this key is not there on a second try either.
              if (cause.status == 404) return null;
              rethrow;
            }
          },
          rows: 5,
          panel: true,
          builder: (context, answer) => answer == null
              ? _notHere(context)
              : _Area(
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

/// The parts that lead their area, and every way to work.
const _opens = {
  'screening',
  'controls',
  'invoice_readiness',
  'cases',
  'workflows',
  'knowledge',
  'reports',
  'cost',
  'evidence',
};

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

    Widget? panelOf(Object? panel) => compliancePanel(
      '$panel',
      desk: desk,
      area: area,
      meta: mapOf(answer['meta']),
      period: period,
    );
    // An area whose own matter is more than whether it applies opens with that matter, as on the web.
    final opens = listOf(area['panels']).where(_opens.contains).firstOrNull;
    final opening = opens == null ? null : panelOf(opens);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ?opening,
        if (!tool)
          // Its dates are drawn in the piece that says whether it applies, so both come together.
          AsyncSection<Json>(
            called: Strings.of(context)('legal.compliance.appliesHere'),
            load: () => desk.repository.due(area: key, view: view),
            rows: 6,
            panel: true,
            builder: (context, due) => _lead(context, area, due, leads: opening == null),
          ),
        // An area whose law reads as it did says nothing of it.
        if (!tool && hasPanel(area, 'changes')) LawChanged(desk, area),
        for (final panel in listOf(area['panels']))
          if (panel != opens && (tool || panel != 'changes')) ?panelOf(panel),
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
          Tile(
            padding: EdgeInsets.symmetric(horizontal: Tile.room.left),
            child: FoldRow(
              name: strings(
                used.isEmpty ? 'legal.compliance.registers' : 'legal.compliance.otherRegisters',
              ),
              about: liesIn(strings, [for (final kind in unused) said(strings, kind, 'plural')]),
              isOpen: used.isEmpty,
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final kind in unused) ...[
                    EntryRow(
                      name: said(strings, kind, 'plural'),
                      about: [
                        said(strings, kind, 'about'),
                        if (!desk.mayWrite) strings('legal.compliance.noEntries'),
                      ].join('\n'),
                    ),
                    if (desk.mayWrite)
                      Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: Act(
                          strings('legal.compliance.addTo'),
                          onPressed: () => addEntry(context, desk, kind, registers: registers),
                        ),
                      ),
                  ],
                ],
              ),
            ),
          ),
        if (!tool) _Asked(desk, area, view: view),
        // What the area is for, and how its answer is to be taken: the same on every visit.
        ExplainNotes([
          said(strings, area, 'about'),
          if (!tool) said(strings, answer['meta'], 'absence_note'),
        ], title: strings('legal.compliance.howToRead')),
      ],
    );
  }

  /// Whether it applies and why, over everything that has a day in it; what has passed or comes next grips into it.
  Widget _lead(BuildContext context, Json area, Json answer, {required bool leads}) {
    final strings = Strings.of(context);
    final state = applicabilityOf(area);
    final items = rowsOf(answer['data']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ...duesUnder(
          context,
          desk,
          items,
          named: false,
          notes: leftOutOfDues(context, mapOf(answer['meta'])),
          lead: (grip) => Tile(
            title: strings('legal.compliance.appliesHere'),
            rank: leads ? Rank.lead : Rank.usual,
            grip: grip,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  if (leads)
                    LeadWord(strings(appliesKey(state, planned: desk.planned)))
                  else
                    Text(
                      strings(appliesKey(state, planned: desk.planned)),
                      style: FigureSize.head.style(context),
                    ),
                  ProseText(
                    said(strings, area['applicability'], 'basis'),
                    style: context.type.bodySmall,
                  ),
                  if (items.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: Space.three),
                      child: DuesDrawn(items, grip: grip, leads: false),
                    )
                  else
                    for (final note in leftOutOfDues(context, mapOf(answer['meta'])))
                      ProseText(note, style: context.type.bodySmall),
                ],
              ),
            ),
          ),
        ),
        if (area['external_source_state'] case final Map<dynamic, dynamic> source)
          StateLine([Caution(title: said(strings, source, 'detail'))]),
        if (_ByCountry.any(area)) _ByCountry(desk, area),
        if (view.isNotEmpty)
          ProseText(strings('legal.compliance.wholeCompany'), style: context.type.bodySmall),
      ],
    );
  }
}

/// Whether the duty reaches a place or an activity, line by line, for whoever doubts the answer over it.
class _ByCountry extends StatelessWidget {
  const _ByCountry(this.desk, this.area);

  final ComplianceDesk desk;
  final Json area;

  static bool any(Json area) =>
      rowsOf(area['applicability_lines']).isNotEmpty || _uncovered(area).isNotEmpty;

  /// Where each market has a line of its own on the page, what is not covered is said there.
  static List<Json> _uncovered(Json area) => [
    if (area['follows_the_market'] != true)
      for (final one in rowsOf(area['coverage']))
        if (one['state'] != 'covered') one,
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String why(Json line) => said(strings, line, 'basis');
    final lines = rowsOf(area['applicability_lines']);
    final shared = sharedReasons(lines, why);

    return Tile(
      padding: EdgeInsets.symmetric(horizontal: Tile.room.left),
      child: FoldRow(
        name: strings('legal.compliance.byCountry'),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final reason in [
              ...shared,
              for (final one in _uncovered(area))
                strings('legal.compliance.coverage.${one['state']}', {
                  'place': said(strings, one['jurisdiction'], 'name'),
                  'drafts': '${one['drafts']}',
                }),
            ])
              Padding(
                padding: const EdgeInsets.only(bottom: Space.two),
                child: ProseText(reason, style: context.type.bodySmall),
              ),
            for (final line in lines)
              EntryRow(
                name: together(strings, [
                  said(strings, line, 'jurisdiction'),
                  said(strings, line, 'activity'),
                ]),
                about: shared.contains(why(line)) ? null : why(line).ifAny,
                figureText: strings(appliesKey('${line['state']}', planned: desk.planned)),
              ),
          ],
        ),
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
    called: Strings.of(context)('legal.compliance.asked'),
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
