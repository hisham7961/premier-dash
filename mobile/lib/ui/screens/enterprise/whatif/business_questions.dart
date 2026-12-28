/// The questions of the connectivity center on the what-if page: which one, about which company, and what was kept.
/// Nothing is drawn while the center is off or for whoever may not try one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../data/enterprise/what_if_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, inLanguage, rowsOf;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show RowsCard;
import 'kept_screen.dart';
import 'question_screen.dart';
import 'what_if_parts.dart';

/// Opens the question or the kept one that an address of the web names, `/what-if?model=commerce&companies=7`. Null
/// where it names neither or this reader may not try one.
Widget? questionAt(Uri address, AuthController auth, FiltersController filters) {
  final said = address.queryParameters;
  final companies = [for (final one in (said['companies'] ?? '').split(',')) ?int.tryParse(one)];
  if (address.path != '/what-if' || companies.isEmpty || !mayTry(auth)) return null;

  return switch ((said['model'], int.tryParse(said['scenario'] ?? ''))) {
    (_, final int id) => KeptScenarioScreen(
      auth: auth,
      filters: filters,
      id: id,
      companies: companies,
    ),
    (final String model, _) => QuestionScreen(
      auth: auth,
      filters: filters,
      model: model,
      companies: companies,
    ),
    _ => null,
  };
}

bool mayTry(AuthController auth) => auth.user?.can('enterprise.simulate') ?? false;

class BusinessQuestions extends StatefulWidget {
  const BusinessQuestions({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<BusinessQuestions> createState() => _BusinessQuestionsState();
}

class _BusinessQuestionsState extends State<BusinessQuestions> with Acts {
  int? _company;
  int _asked = 0;
  final Set<int> _chosen = {};
  List<Json> _beside = const [];

  WhatIfModelsRepository _desk(int company) =>
      WhatIfModelsRepository(EnterpriseDesk.ofCompanies(widget.auth.api, [company]));

  Future<({List<Json> companies, Json told})> _load() async {
    final center = await EnterpriseCenterRepository(widget.auth.api).center();
    final companies = [
      if (center['is_on'] == true)
        for (final one in rowsOf(center['companies']))
          if (one['is_on'] == true && one['closed'] == null) one,
    ];
    if (companies.isEmpty) return (companies: companies, told: const <String, dynamic>{});
    final chosen = companies.any((one) => one['id'] == _company)
        ? _company!
        : idOf(
            (companies
                    .where((one) => listOf(one['books']).any(widget.filters.companyIds.contains))
                    .firstOrNull ??
                companies.first)['id'],
          );
    final told = await _desk(chosen).all();
    _company = chosen;

    return (companies: companies, told: told);
  }

  Future<void> _open(Widget page) async {
    await openPage<void>(context, page);
    // Something may have been kept or taken away there.
    if (mounted) setState(() => _asked++);
  }

  Future<void> _compare() async {
    await act(() async {
      final told = await _desk(_company!).compare(_chosen);
      if (mounted) setState(() => _beside = rowsOf(told['blocks']));
    });
  }

  @override
  Widget build(BuildContext context) => !mayTry(widget.auth)
      ? const SizedBox.shrink()
      : AsyncSection<({List<Json> companies, Json told})>(
          key: ValueKey('$_asked $_company'),
          title: whatIfSay(Strings.of(context), 'question'),
          load: _load,
          builder: (context, value) => value.companies.isEmpty
              ? const SizedBox.shrink()
              : _told(context, value.companies, value.told),
        );

  Widget _told(BuildContext context, List<Json> companies, Json told) {
    final strings = Strings.of(context);
    final scenarios = rowsOf(told['scenarios']);
    final company = _company!;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (companies.length > 1)
          ChoiceField(
            label: whatIfSay(strings, 'company'),
            value: '$company',
            required: true,
            choices: [
              for (final one in companies)
                ('${one['id']}', inLanguage(strings, one['name'], one['name_ar']) ?? '', null),
            ],
            onChanged: (value) => setState(() {
              _company = int.tryParse('$value') ?? company;
              _chosen.clear();
              _beside = const [];
            }),
          ),
        RowsCard(
          title: whatIfSay(strings, 'question'),
          rows: [
            for (final one in rowsOf(told['models']))
              ListTile(
                contentPadding: const EdgeInsets.symmetric(horizontal: 16),
                title: ProseText(saidIn(strings, one['title'])),
                subtitle: ProseText(saidIn(strings, one['about'])),
                trailing: const Icon(Signs.onward),
                onTap: () => _open(
                  QuestionScreen(
                    auth: widget.auth,
                    filters: widget.filters,
                    model: '${one['key']}',
                    // The group is asked for as a whole.
                    companies: one['takes_scenarios'] == true
                        ? [for (final its in companies) idOf(its['id'])]
                        : [company],
                    scenarios: scenarios,
                  ),
                ),
              ),
          ],
        ),
        RowsCard(
          title: whatIfSay(strings, 'scenarios'),
          note: scenarios.length > 1 ? whatIfSay(strings, 'compareHow') : null,
          empty: whatIfSay(strings, 'none'),
          rows: [
            for (final one in scenarios)
              ListTile(
                contentPadding: const EdgeInsets.symmetric(horizontal: 16),
                leading: scenarios.length < 2
                    ? null
                    : Checkbox(
                        semanticLabel: whatIfSay(strings, 'chosen', {'name': '${one['name']}'}),
                        value: _chosen.contains(one['id']),
                        onChanged: one['is_open'] != true
                            ? null
                            : (on) => setState(() {
                                on == true
                                    ? _chosen.add(idOf(one['id']))
                                    : _chosen.remove(one['id']);
                                _beside = const [];
                              }),
                      ),
                title: ProseText('${one['name']}'),
                subtitle: ProseText(aboutKept(strings, one)),
                onTap: () => _open(
                  KeptScenarioScreen(
                    auth: widget.auth,
                    filters: widget.filters,
                    id: idOf(one['id']),
                    companies: [company],
                  ),
                ),
              ),
          ],
          foot: [
            RefusalNote(refusals),
            if (scenarios.length > 1)
              OutlinedButton(
                onPressed: busy || !mayCompare(_chosen, scenarios) ? null : _compare,
                child: Text(whatIfSay(strings, 'compare')),
              ),
          ],
        ),
        if (_beside.isNotEmpty) ToldBlocks(_beside, auth: widget.auth, filters: widget.filters),
        ProseText(whatIfSay(strings, 'finance'), style: Theme.of(context).textTheme.titleMedium),
      ],
    );
  }
}
