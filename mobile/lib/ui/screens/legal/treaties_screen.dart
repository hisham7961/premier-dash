/// Which pairs of countries somebody has looked at for a treaty, and the treaties on record.
///
/// A pair with nothing on record is one nobody has looked at. The page never says that two
/// countries have no treaty, and one that is recorded and not yet in force is told apart from both.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../data/legal_choices.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../state/legal_scope.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'common_asks.dart' show entitiesInView;
import 'compliance_pieces.dart' show StateChip;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'treaty_acts.dart';
import 'treaty_screen.dart';

typedef _Known = ({List<Json> places, int? home, Json register});

class TreatiesScreen extends StatelessWidget {
  const TreatiesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  /// Seen from the country of the entity the center is looking at. An entity can sit in a part of a
  /// country, and a treaty binds the whole of it.
  Future<_Known> _load() async {
    final [
      places as List<Json>,
      entities as List<Json>,
      register as Json,
    ] = await Future.wait<Object>([
      LegalChoices(auth.api).places(),
      entitiesInView(auth, filters),
      TreatiesRepository(auth.api).treaties(),
    ]);
    final country = mapOf(filters.legal.entityIn(entities)?['jurisdiction'])['country_code'];
    final home = places
        .where((place) => place['level'] == 'country' && place['country_code'] == country)
        .firstOrNull;

    return (places: places, home: home == null ? null : idOf(home['id']), register: register);
  }

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.crossBorder,
    // An adviser from outside reads it as part of what they have of the law, not of its trade abroad.
    page: auth.fromOutside ? 'legal.rules' : 'legal.treaties',
    title: Strings.of(context)('legal.crossBorder.tabs.treaties'),
    auth: auth,
    filters: filters,
    regions: (context, _) => [
      AsyncSection<_Known>(
        load: _load,
        rows: 6,
        panel: true,
        builder: (context, known) => _Treaties(known, auth: auth, filters: filters),
      ),
    ],
  );
}

class _Treaties extends StatefulWidget {
  const _Treaties(this.known, {required this.auth, required this.filters});

  final _Known known;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<_Treaties> createState() => _TreatiesState();
}

class _TreatiesState extends State<_Treaties> {
  LegalScope get _scope => widget.filters.legal;

  /// The country the center is looking at. A treaty binds the whole of one, so a part of a country
  /// stands for it.
  int? get _chosen {
    var place = widget.known.places.where((one) => one['id'] == _scope.place).firstOrNull;
    while (place != null && place['level'] != 'country') {
      final above = place['parent_id'];
      place = widget.known.places.where((one) => one['id'] == above).firstOrNull;
    }

    return place == null ? null : idOf(place['id']);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final countries = countriesOnRecord(strings, widget.known.places);
    final from = _chosen ?? widget.known.home;
    final register = widget.known.register;
    final meta = mapOf(register['meta']);
    final treaties = rowsOf(register['data']);
    String said(String key) => strings('legal.crossBorder.treaty.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ChoiceMenu<String>(
          label: said('seenFrom'),
          value: from == null ? null : '$from',
          choices: [for (final (id, name, _) in countries) (id, name)],
          onChanged: (id) => _scope.choosePlace(id == null ? null : int.parse(id)),
        ),
        if (from != null)
          AsyncSection<Json>(
            key: ValueKey(from),
            load: () => TreatiesRepository(widget.auth.api).coverage(from),
            rows: 4,
            panel: true,
            builder: _pairs,
          ),
        Panel(
          title: said('register'),
          note: treaties.isEmpty ? null : inLanguage(strings, meta['note'], meta['note_ar']),
          rows: [
            if (treaties.isEmpty) NothingYet(said('none')),
            for (final treaty in treaties)
              RecordRow(
                title: named(titleOf(strings, treaty)),
                lines: [
                  together(strings, [
                    for (final country in rowsOf(treaty['countries'])) nameOf(strings, country),
                  ]),
                ],
                // The version that counts is the one in force, or else the one nearest to it.
                end: switch (standingVersion(treaty)) {
                  final version? => StateChip(
                    strings('legal.crossBorder.treaty.versionState.${version['state']}'),
                    versionSignal(version['state']),
                  ),
                  null => null,
                },
                onTap: () => openAndReturn(
                  context,
                  TreatyScreen(auth: widget.auth, filters: widget.filters, id: idOf(treaty['id'])),
                ),
              ),
          ],
          foot: widget.auth.may('legal.manage_jurisdictions')
              ? ActRow([
                  TreatyActs(context, widget.auth).record(),
                ], done: (_) => SectionedPage.refresh(context))
              : null,
        ),
      ],
    );
  }

  Widget _pairs(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final meta = mapOf(answer['meta']);
    final pairs = rowsOf(answer['data']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: strings('legal.crossBorder.treaty.lead'),
          metric: counted(mapOf(meta['counts'])['in_force']),
          kind: MetricKind.count,
          scope: [
            for (final line in [
              strings.plural('legal.crossBorder.treaty.outOf', pairs.length),
              inLanguage(strings, meta['note'], meta['note_ar']) ?? '',
            ])
              if (line.isNotEmpty) ProseText(line, style: theme.textTheme.bodySmall),
          ],
        ),
        if (pairs.isNotEmpty)
          Panel(
            title: strings('legal.crossBorder.treaty.coverage'),
            rows: [
              for (final pair in pairs)
                RecordRow(
                  title: nameOf(strings, pair['country']) ?? '',
                  lines: [
                    for (final treaty in rowsOf(pair['treaties'])) named(titleOf(strings, treaty)),
                  ],
                  // Most pairs are ones nobody has looked at, so that is said quietly.
                  end: pair['coverage'] == 'none_on_record'
                      ? Text(
                          strings('legal.crossBorder.treaty.state.none_on_record'),
                          style: theme.textTheme.bodyMedium?.copyWith(
                            color: PremierColors.of(context).muted,
                          ),
                        )
                      : StateChip(
                          strings('legal.crossBorder.treaty.state.${pair['coverage']}'),
                          treatySignal(pair['coverage']),
                        ),
                ),
            ],
          ),
      ],
    );
  }
}
