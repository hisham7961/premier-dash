/// The decisions somebody is thinking about: what each one is, where, and whether it became a plan.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/planning_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../what_if_screen.dart';
import 'act_sheet.dart';
import 'expansion_words.dart' show dayOf, wordsOf;
import 'form_asks.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'scenario_compare_screen.dart';
import 'scenario_forms.dart';
import 'scenario_screen.dart';
import 'scenario_words.dart';
import 'searched_list.dart' show bothOf;

class SimulatorScreen extends StatefulWidget {
  const SimulatorScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<SimulatorScreen> createState() => _SimulatorScreenState();
}

class _SimulatorScreenState extends State<SimulatorScreen> {
  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final scenarios = ScenarioRepository(widget.auth.api);

    return LegalPage(
      module: LegalModule.simulator,
      title: strings('legal.scenario.title'),
      auth: widget.auth,
      filters: widget.filters,
      regions: (context, _) => [
        AsyncSection<(List<Json>, Json)>(
          load: () => bothOf(scenarios.all(), scenarios.kinds()),
          rows: 4,
          panel: true,
          builder: (context, read) =>
              _Scenarios(read.$1, catalogue: read.$2, auth: widget.auth, filters: widget.filters),
        ),
      ],
    );
  }
}

class _Scenarios extends StatefulWidget {
  const _Scenarios(
    this.scenarios, {
    required this.catalogue,
    required this.auth,
    required this.filters,
  });

  final List<Json> scenarios;

  /// `/legal/simulation-types`, whole.
  final Json catalogue;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<_Scenarios> createState() => _ScenariosState();
}

class _ScenariosState extends State<_Scenarios> with Acts {
  bool _can(String permission) => widget.auth.user?.can(permission) ?? false;

  Future<void> _read(Object? id) async {
    await openPage<void>(
      context,
      ScenarioScreen(auth: widget.auth, filters: widget.filters, id: idOf(id)),
    );
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<void> start() async {
    final kind = await showSheet<String>(
      context,
      KindSheet(
        mapOf(widget.catalogue['data']),
        seesTheBooks: _can('finance.view') && _can('finance.view_simulations'),
      ),
    );
    if (kind == null) return;

    Object? made;
    final asked = await act(() async {
      made = await sheetOf(
        context,
        () => scenarioChoices(widget.auth.api, kind),
        (choices) => scenarioSheet(
          Strings.of(context),
          widget.auth.api,
          widget.catalogue,
          choices,
          kind: kind,
          currency: widget.filters.currency,
          company: switch (widget.filters.legal.entityIn(choices.companies)) {
            final company? => idOf(company['id']),
            null => null,
          },
        ),
      );
    });
    if (!mounted) return;
    if (!asked) return sayDone(context, refusals.first);
    if (made case {'id': final Object id}) await _read(id);
  }

  Future<void> _compare() async {
    final strings = Strings.of(context);
    final chosen = await showSheet<List<String>>(
      context,
      PickSheet(
        title: strings('legal.scenario.side.title'),
        note: strings('legal.scenario.chooseTwo'),
        action: strings('legal.scenario.compare'),
        least: 2,
        most: (mapOf(widget.catalogue['meta'])['comparison_limit'] as num?)?.toInt() ?? 5,
        choices: [
          for (final one in widget.scenarios)
            ('${one['id']}', '${one['name']}', wordsOf(strings, one, 'scenario_type_label')),
        ],
      ),
    );
    if (chosen == null || !mounted) return;

    await openPage<void>(
      context,
      ScenarioCompareScreen(
        auth: widget.auth,
        filters: widget.filters,
        ids: [for (final id in chosen) int.parse(id)],
      ),
    );
  }

  /// What was agreed to is one step from the plan; then what has to be asked again.
  Json? get _first => _can('legal.manage_entities')
      ? [
          for (final stage in const ['approved', 'blocked'])
            for (final one in widget.scenarios)
              if (one['may_edit'] == true && standingOf(one) == stage) one,
        ].firstOrNull
      : null;

  Future<Object?> _moveOn(Json scenario) async {
    final scenarios = ScenarioRepository(widget.auth.api);
    standingOf(scenario) == 'approved'
        ? await scenarios.adopt(idOf(scenario['id']), mapOf(scenario['adoption'])['approval_id'])
        : await scenarios.save(restated(scenario, asOf: today()));

    return true;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final first = _first;
    final plans = [
      for (final one in widget.scenarios)
        if (standingOf(one) == 'adopted') one,
    ];
    final others = [
      for (final one in widget.scenarios)
        if (one != first && !plans.contains(one)) one,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (widget.scenarios.isEmpty)
          Tile(
            rank: Rank.lead,
            child: Blank(
              sign: Signs.fork,
              room: Room.tile,
              title: strings('legal.scenario.none'),
              body: strings(
                _can('legal.manage_entities')
                    ? 'legal.scenario.noneNote'
                    : 'legal.scenario.noneShared',
              ),
              act: _can('legal.manage_entities')
                  ? Act(strings('legal.scenario.start'), kind: ActKind.main, onPressed: start)
                  : null,
            ),
          )
        else
          Sides([
            if (first != null && Gripping.isFor(context))
              Gripping(
                above: (grip) => _lead(context, first, grip),
                below: (grip) => _next(context, first, grip),
              )
            else ...[
              _lead(context, first, null),
              if (first != null) _next(context, first, null),
            ],
            if (plans.isNotEmpty) _plan(context, plans),
            if (others.isNotEmpty) Aside(_Others(others, onOpen: _read)),
          ]),
        if (_can('finance.view_simulations'))
          Tile(
            rank: Rank.quiet,
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: Space.one),
            child: EntryRow(
              name: strings('legal.scenario.openWhatIf'),
              about: strings('legal.scenario.financeOnly').replaceFirst(RegExp(r':$'), ''),
              goesOn: true,
              onTap: () =>
                  openPage<void>(context, WhatIfScreen(auth: widget.auth, filters: widget.filters)),
            ),
          ),
      ],
    );
  }

  /// Everything that is weighed, as far along its thread as its decision has come.
  Widget _lead(BuildContext context, Json? first, Cuts? grip) {
    final strings = Strings.of(context);
    final groups = [
      for (final group in threadsOfScenarios.keys)
        if (widget.scenarios.any((one) => groupOf(one['scenario_type']) == group)) group,
    ];
    final stages = [
      for (final aside in const ['blocked', 'rejected'])
        if (widget.scenarios.any((one) => standingOf(one) == aside)) aside,
      ...const ['not_asked', 'waiting', 'approved', 'adopted'],
    ];
    final waits = widget.scenarios.indexWhere((one) => standingOf(one) == 'waiting');

    return Tile(
      title: strings('legal.scenario.many'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Roads(
              [
                for (final one in widget.scenarios)
                  RoadBead(
                    written('${one['name']}'),
                    thread: groups.indexOf(groupOf(one['scenario_type'])),
                    stage: stages.indexOf(standingOf(one)),
                    onOpen: () => _read(one['id']),
                  ),
              ],
              threads: [
                for (final group in groups)
                  (strings('legal.scenario.group.$group'), threadsOfScenarios[group]!),
              ],
              stages: [
                for (final stage in stages)
                  (strings('legal.scenario.standing.$stage'), roadOf(stage)),
              ],
              opensOn: waits < 0 ? 0 : waits,
            ),
            FractionallySizedBox(
              widthFactor: grip == null ? 1 : 0.46,
              alignment: AlignmentDirectional.centerStart,
              child: ActRow([
                if (_can('legal.manage_entities'))
                  RecordAct(strings('legal.scenario.start'), () async {
                    await start();

                    return null;
                  }),
                if (widget.scenarios.length > 1)
                  RecordAct(strings('legal.scenario.compare'), () async {
                    await _compare();

                    return null;
                  }),
              ]),
            ),
          ],
        ),
      ),
    );
  }

  /// The one its author moves on with now.
  Widget _next(BuildContext context, Json scenario, Cuts? grip) {
    final strings = Strings.of(context);
    final isAgreed = standingOf(scenario) == 'approved';
    final problem = rowsOf(scenario['problems']).firstOrNull;

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(strings('legal.scenario.standing.${standingOf(scenario)}')),
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                NameText(written('${scenario['name']}'), style: context.type.titleLarge),
                Text(_toldOf(strings, scenario).join('\n'), style: context.type.bodyMedium),
              ],
            ),
            if (isAgreed)
              ProseText(_decided(strings, scenario), style: context.type.bodyMedium)
            else ...[
              if (inLanguage(strings, problem?['en'], problem?['ar']) case final why?)
                ProseText(why, style: context.type.bodyMedium),
              ProseText(strings('legal.scenario.askTodayMeans'), style: context.type.bodySmall),
            ],
            ActRow([
              RecordAct(
                strings(isAgreed ? 'legal.scenario.plan.adopt' : 'legal.scenario.askToday'),
                () => _moveOn(scenario),
                primary: true,
              ),
              RecordAct(strings('legal.scenario.open'), () async {
                await _read(scenario['id']);

                return null;
              }, quiet: true),
            ], done: (_) => SectionedPage.refresh(context)),
          ],
        ),
      ),
    );
  }

  /// What was chosen.
  Widget _plan(BuildContext context, List<Json> plans) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('legal.scenario.standing.adopted'),
      block: (hues) => hues.teal,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final one in plans)
              EntryRow(
                name: written('${one['name']}'),
                about: [
                  ..._toldOf(strings, one),
                  _workedOut(strings, _dayOf(strings, one)),
                  _decided(strings, one),
                ].where((line) => line.isNotEmpty).join('\n'),
                goesOn: true,
                onTap: () => _read(one['id']),
              ),
          ],
        ),
      ),
    );
  }

  String _decided(Strings strings, Json scenario) {
    final plan = mapOf(scenario['adoption']);

    return together(strings, [
      if (plan['decided_by'] case final by?) named(by),
      if (plan['decided_at'] case final at?) isolated(formatsOf(context).dateTime('$at')),
    ]);
  }
}

/// What is asked, about whom and where, and whose question it is where it is not the reader's own.
List<String> _toldOf(Strings strings, Json one) => [
  ?wordsOf(strings, one, 'scenario_type_label'),
  together(strings, [
    // One about nobody on file yet is told apart by its places.
    if (one['is_about_a_prospect'] != true) aboutWhom(strings, one),
    placesOf(strings, one),
  ]),
  if (one['is_mine'] != true) strings('legal.scenario.writtenBy', {'name': named(one['author'])}),
].where((line) => line.isNotEmpty).toList();

/// The day it was last worked out, or that nobody has yet.
String _workedOut(Strings strings, String? day) => day == null || day.isEmpty
    ? strings('legal.scenario.notWorkedOut')
    : strings('legal.scenario.workedOutOn', {'date': day});

String? _dayOf(Strings strings, Json one) =>
    one['last_run_at'] == null ? null : dayOf(strings, one['last_run_at']);

/// The rest of them, thread by thread as they hang above. What most of them share is said over them and not in each.
class _Others extends StatelessWidget {
  const _Others(this.scenarios, {required this.onOpen});

  final List<Json> scenarios;
  final void Function(Object? id) onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final days = <String, int>{};
    for (final one in scenarios) {
      days.update(_dayOf(strings, one) ?? '', (times) => times + 1, ifAbsent: () => 1);
    }
    final usual = days.entries.reduce((most, one) => one.value > most.value ? one : most).key;

    return RowPanel(
      title: strings('legal.scenario.weighed'),
      about: scenarios.length > 1 ? _workedOut(strings, usual) : null,
      children: [
        for (final group in threadsOfScenarios.keys)
          for (final one in scenarios)
            if (groupOf(one['scenario_type']) == group)
              _row(context, strings, one, group, [
                if (scenarios.length == 1 || (_dayOf(strings, one) ?? '') != usual)
                  _workedOut(strings, _dayOf(strings, one)),
              ]),
      ],
    );
  }

  Widget _row(BuildContext context, Strings strings, Json one, String group, List<String> day) {
    final standing = standingOf(one);

    return EntryRow(
      lead: RoadMark(
        threadsOfScenarios[group]!,
        lies: roadOf(standing),
        isDecided: standing != 'not_asked',
      ),
      name: written('${one['name']}'),
      about: [..._toldOf(strings, one), ...day].join('\n'),
      // Most are drafts, and a word on every row is one nobody reads.
      state: standing == 'not_asked' ? null : standingMark(strings, standing),
      goesOn: true,
      onTap: () => onOpen(one['id']),
    );
  }
}
