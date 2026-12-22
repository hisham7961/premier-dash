/// The decisions somebody is thinking about: what each one is, where, and whether it became a plan.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/planning_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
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
  final _list = GlobalKey<_ScenariosState>();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final scenarios = ScenarioRepository(widget.auth.api);

    return LegalPage(
      module: LegalModule.simulator,
      title: strings('legal.scenario.title'),
      auth: widget.auth,
      filters: widget.filters,
      floatingAction: widget.auth.user?.can('legal.manage_entities') ?? false
          ? FloatingActionButton.extended(
              onPressed: () => _list.currentState?.start(),
              icon: const Icon(Icons.add_rounded),
              label: Text(strings('legal.scenario.start')),
            )
          : null,
      regions: (context, _) => [
        AsyncSection<(List<Json>, Json)>(
          load: () => bothOf(scenarios.all(), scenarios.kinds()),
          rows: 4,
          builder: (context, read) => _Scenarios(
            read.$1,
            key: _list,
            catalogue: read.$2,
            auth: widget.auth,
            filters: widget.filters,
          ),
        ),
      ],
    );
  }
}

class _Scenarios extends StatefulWidget {
  const _Scenarios(
    this.scenarios, {
    super.key,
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
        title: strings('legal.scenario.compare'),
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        if (widget.scenarios.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: StateBlock(
              state: LoadState.empty,
              title: strings('legal.scenario.none'),
              body: strings(
                _can('legal.manage_entities')
                    ? 'legal.scenario.noneNote'
                    : 'legal.scenario.noneShared',
              ),
            ),
          )
        else ...[
          ProseText(strings('legal.scenario.subtitle'), style: theme.textTheme.bodyMedium),
          // Above the rows: a long list would leave it out of sight.
          if (widget.scenarios.length > 1)
            ActRow([
              RecordAct(strings('legal.scenario.compare'), () async {
                await _compare();

                return null;
              }),
            ]),
          Panel(
            title: strings('legal.scenario.many'),
            rows: [
              for (final one in widget.scenarios) _Scenario(one, onTap: () => _read(one['id'])),
            ],
          ),
        ],
        if (_can('finance.view_simulations'))
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              ProseText(strings('legal.scenario.financeOnly'), style: theme.textTheme.bodySmall),
              LinkText(
                strings('legal.scenario.openWhatIf'),
                onTap: () => openPage<void>(
                  context,
                  WhatIfScreen(auth: widget.auth, filters: widget.filters),
                ),
              ),
            ],
          ),
      ],
    );
  }
}

class _Scenario extends StatelessWidget {
  const _Scenario(this.scenario, {required this.onTap});

  final Json scenario;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final standing = standingOf(scenario);
    final workedOut = scenario['last_run_at'];

    return PanelRow(
      onTap: onTap,
      children: [
        Text(
          written('${scenario['name']}'),
          style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
        ),
        Text(wordsOf(strings, scenario, 'scenario_type_label') ?? '', style: small),
        Text(
          together(strings, [
            // One about nobody on file yet is told apart by its places.
            if (scenario['is_about_a_prospect'] != true) aboutWhom(strings, scenario),
            placesOf(strings, scenario),
          ]),
          style: theme.textTheme.bodyMedium,
        ),
        FigureRow(
          start: Text(
            together(strings, [
              workedOut == null
                  ? strings('legal.scenario.notWorkedOut')
                  : strings('legal.scenario.workedOutOn', {'date': dayOf(strings, workedOut)}),
              if (scenario['is_mine'] != true)
                strings('legal.scenario.writtenBy', {'name': named(scenario['author'])}),
            ]),
            style: small,
          ),
          // Most are drafts, and a word on every row is one nobody reads.
          end: standing == 'not_asked' ? const SizedBox.shrink() : StandingChip(standing),
        ),
      ],
    );
  }
}
