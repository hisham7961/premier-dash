/// The front page of a compliance workspace: what has already fallen due, what applies here, and
/// what the business is asked for, by who asks.
///
/// Controls and digital technology are this one page over two lists of areas, and the server says
/// which areas those are.
///
/// Over every company the reader may open it is what is asked of each of them, and the way to their
/// registers. What falls due and which areas apply are worked out for one company at a time.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'compliance_dates.dart';
import 'compliance_lists.dart';
import 'compliance_pieces.dart';
import 'each_company.dart';
import 'law_pieces.dart' show IfAny;
import 'legal_modules.dart';
import 'legal_page.dart';

class ComplianceScreen extends StatelessWidget {
  const ComplianceScreen({
    super.key,
    required this.workspace,
    required this.auth,
    required this.filters,
  });

  /// [LegalModule.controls] or [LegalModule.technology].
  final LegalModule workspace;
  final AuthController auth;
  final FiltersController filters;

  /// How far ahead the dates are read.
  static const _within = 90;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: workspace,
    title: Strings.of(context)('legal.modules.${workspace.name}'),
    auth: auth,
    filters: filters,
    entity: true,
    several: true,
    follows: const {ViewPart.place, ViewPart.activity, ViewPart.form},
    regions: (context, subject) {
      final view = subject.view;
      if (subject.every) {
        final desk = ComplianceDesk.ofEvery(auth: auth, filters: filters, workspace: workspace);

        return [
          RequirementsOfEvery(desk, workspace: workspace.name, view: view),
          AsyncSection<Json>(
            load: () => desk.repository.areas(workspace.name),
            rows: 5,
            builder: (context, answer) => _registers(context, desk, answer),
          ),
        ];
      }

      final desk = ComplianceDesk(
        auth: auth,
        filters: filters,
        workspace: workspace,
        entity: subject.entity,
      );

      return [
        AsyncSection<Json>(
          called: Strings.of(context)('legal.compliance.due.title'),
          load: () =>
              desk.repository.due(workspace: workspace.name, withinDays: _within, view: view),
          panel: true,
          builder: (context, answer) => _due(context, desk, answer),
        ),
        AsyncSection<Json>(
          called: Strings.of(context)('legal.compliance.duties'),
          load: () => desk.repository.areas(workspace.name),
          rows: 5,
          builder: (context, answer) => _areas(context, desk, answer, view),
        ),
      ];
    },
  );

  /// The areas that keep registers, each opened over every company.
  Widget _registers(BuildContext context, ComplianceDesk desk, Json answer) {
    final strings = Strings.of(context);
    final duties = [
      for (final area in rowsOf(mapOf(answer['data'])['modules']))
        if (!isTool(area)) area,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (duties.isNotEmpty) _links(context, desk, 'legal.compliance.registers', duties),
        ProseText(strings('legal.compliance.oneByOne'), style: context.type.bodySmall),
        _notes(strings, answer),
      ],
    );
  }

  /// Areas by name, each with what it is about. Those their reader may not open say so once.
  Widget _links(BuildContext context, ComplianceDesk desk, String title, List<Json> areas) {
    final strings = Strings.of(context);
    final closed = [
      for (final area in areas)
        if (area['permitted'] != true) said(strings, area),
    ];

    return RowPanel(
      title: strings(title),
      foot: closed.isEmpty ? null : _shut(context, strings, closed),
      children: [
        for (final area in areas)
          if (area['permitted'] == true)
            EntryRow(
              name: said(strings, area),
              about: said(strings, area, 'about').ifAny,
              goesOn: true,
              onTap: () => openArea(context, desk, area),
            ),
      ],
    );
  }

  Widget _notes(Strings strings, Json answer) => ExplainNotes([
    said(strings, answer['meta'], 'applicability_note'),
    said(strings, answer['meta'], 'absence_note'),
  ], title: strings('legal.compliance.howToRead'));

  Widget _due(BuildContext context, ComplianceDesk desk, Json answer) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    final items = rowsOf(answer['data']);
    final notes = leftOutOfDues(context, meta);

    if (items.isEmpty) {
      return LeadWords(
        strings('legal.compliance.due.none'),
        name: strings('legal.compliance.due.title'),
        about: notes.join('\n').ifAny,
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: duesUnder(
        context,
        desk,
        items,
        notes: notes,
        lead: (grip) => Tile(
          title: strings('legal.compliance.due.title'),
          rank: Rank.lead,
          grip: grip,
          child: DuesDrawn(items, grip: grip),
        ),
      ),
    );
  }

  Widget _areas(BuildContext context, ComplianceDesk desk, Json answer, Map<String, String> view) {
    final strings = Strings.of(context);
    final areas = rowsOf(mapOf(answer['data'])['modules']);
    final duties = [
      for (final area in areas)
        if (!isTool(area)) area,
    ];
    final tools = [
      for (final area in areas)
        if (isTool(area)) area,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (duties.isNotEmpty) _Applies(desk, duties, isNarrowed: view.isNotEmpty),
        AsyncSection<Json>(
          called: Strings.of(context)('legal.compliance.asked'),
          load: () => desk.repository.requirements(workspace: workspace.name, view: view),
          builder: (context, answer) => RequirementsCard(
            desk,
            rowsOf(answer['data']),
            words: mapOf(mapOf(answer['meta'])['words']),
            empty: nothingAsked(strings, whyNothingAsked(duties, planned: desk.planned), view),
            notes: namesNone(context, mapOf(answer['meta'])),
            // Several areas on one page, so each requirement says which it is in.
            named: true,
          ),
        ),
        if (tools.isNotEmpty) _links(context, desk, 'legal.compliance.tools', tools),
        _notes(strings, answer),
      ],
    );
  }
}

Widget _shut(BuildContext context, Strings strings, List<String> closed) => ProseText(
  '${together(strings, closed)}. ${strings('legal.compliance.closed')}',
  style: context.type.bodySmall,
);

/// Which duties reach this entity, and what in each of them needs somebody.
///
/// All of them are one band by their answer, and pressed answer by answer. "Not known" is said as such: nobody having
/// looked at customs is not the business having no customs to deal with.
class _Applies extends StatefulWidget {
  const _Applies(this.desk, this.areas, {required this.isNarrowed});

  final ComplianceDesk desk;
  final List<Json> areas;

  /// Something was chosen over the page that this part does not follow.
  final bool isNarrowed;

  @override
  State<_Applies> createState() => _AppliesState();
}

class _AppliesState extends State<_Applies> {
  String? _chosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;
    String why(Json area) => said(strings, area['applicability'], 'basis');

    final closed = [
      for (final area in widget.areas)
        if (area['permitted'] != true) said(strings, area),
    ];
    final by = {
      for (final state in const ['applicable', 'unknown', 'not_applicable'])
        state: [
          for (final area in widget.areas)
            if (area['permitted'] == true && applicabilityOf(area) == state) area,
        ],
    };
    final states = [
      for (final MapEntry(key: state, value: areas) in by.entries)
        if (areas.isNotEmpty) state,
    ];
    final chosen = states.contains(_chosen) ? _chosen : states.firstOrNull;
    final here = [...?by[chosen]]..sort((a, b) => _pressing(b) - _pressing(a));
    final shared = sharedReasons(here, why);
    String nameOf(String state) => strings(appliesKey(state, planned: widget.desk.planned));

    return Tile(
      title: strings('legal.compliance.duties'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (states.length > 1) ...[
            Semantics(
              label: [for (final state in states) '${nameOf(state)}: ${by[state]!.length}']
                  .join(strings.isArabic ? '، ' : ', '),
              child: AnswerBand(
                applies: by['applicable']!.length,
                unknown: by['unknown']!.length,
                not: by['not_applicable']!.length,
                isLead: true,
              ),
            ),
            Segments<String>(
              choices: [
                for (final state in states)
                  (state, '${nameOf(state)} ${isolated('${by[state]!.length}')}'),
              ],
              chosen: chosen!,
              isWide: true,
              onChoose: (state) => setState(() => _chosen = state),
            ),
          ] else if (chosen != null)
            Text(nameOf(chosen), style: context.type.titleMedium),
          for (final reason in shared) ProseText(reason, style: small),
          ShortList(key: ValueKey(chosen), first: 6, [
            for (final area in here)
              _row(
                context,
                strings,
                area,
                // Why it applies stands on the page of the area, with the rule that says so.
                why: chosen == 'applicable' || shared.contains(why(area)) ? null : why(area),
              ),
          ]),
          if (closed.isNotEmpty) _shut(context, strings, closed),
          if (widget.isNarrowed) ProseText(strings('legal.compliance.wholeCompany'), style: small),
        ],
      ),
    );
  }

  /// How much the first thing it wants presses: [attentionOf] names the gravest first.
  static int _pressing(Json area) => switch (attentionOf(area).firstOrNull?.$1) {
    Signal.danger => 3,
    Signal.warning => 2,
    null => 0,
    _ => 1,
  };

  Widget _row(BuildContext context, Strings strings, Json area, {String? why}) {
    final wants = attentionOf(area);
    String words((Signal, String, int) one) =>
        strings.plural('legal.compliance.attention.${one.$2}', one.$3);
    final first = wants.firstOrNull;
    final isNews = first != null && first.$1 != Signal.info;

    return EntryRow(
      name: said(strings, area),
      about: [
        together(strings, [for (final one in wants.skip(isNews ? 1 : 0)) words(one)]),
        why ?? '',
      ].where((line) => line.isNotEmpty).join('\n').ifAny,
      state: isNews
          ? NewsMark(words(first), news: first.$1 == Signal.danger ? News.critical : News.watch)
          : null,
      goesOn: true,
      onTap: () => openArea(context, widget.desk, area),
    );
  }
}
