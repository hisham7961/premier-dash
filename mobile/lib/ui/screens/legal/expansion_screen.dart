/// The studies of where to open next: what each one is about, and the places it compares.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/planning_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'expansion_forms.dart';
import 'expansion_study_screen.dart';
import 'expansion_words.dart';
import 'form_asks.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';

class ExpansionScreen extends StatefulWidget {
  const ExpansionScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ExpansionScreen> createState() => _ExpansionScreenState();
}

class _ExpansionScreenState extends State<ExpansionScreen> {
  final _list = GlobalKey<_StudiesState>();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.expansion,
      title: strings('legal.expansion.title'),
      auth: widget.auth,
      filters: widget.filters,
      floatingAction: widget.auth.user?.can('legal.manage_entities') ?? false
          ? FloatingActionButton.extended(
              onPressed: () => _list.currentState?.start(),
              icon: const Icon(Icons.add_rounded),
              label: Text(strings('legal.expansion.start')),
            )
          : null,
      regions: (context, _) => [
        AsyncSection<List<Json>>(
          load: ExpansionRepository(widget.auth.api).studies,
          rows: 4,
          builder: (context, studies) =>
              _Studies(studies, key: _list, auth: widget.auth, filters: widget.filters),
        ),
      ],
    );
  }
}

class _Studies extends StatefulWidget {
  const _Studies(this.studies, {super.key, required this.auth, required this.filters});

  final List<Json> studies;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<_Studies> createState() => _StudiesState();
}

class _StudiesState extends State<_Studies> with Acts {
  Future<void> _read(Object? id) async {
    await openPage<void>(
      context,
      ExpansionStudyScreen(auth: widget.auth, filters: widget.filters, id: idOf(id)),
    );
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<void> start() async {
    Object? made;
    final asked = await act(() async {
      made = await sheetOf(
        context,
        () => studyChoices(widget.auth.api),
        (choices) => studySheet(
          Strings.of(context),
          widget.auth.api,
          choices,
          currency: widget.filters.currency,
        ),
      );
    });
    if (!mounted) return;
    if (!asked) return sayDone(context, refusals.first);
    if (made case {'id': final Object id}) await _read(id);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final scope = widget.filters.legal;

    if (widget.studies.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          title: strings('legal.expansion.none.studies'),
          body: strings('legal.expansion.none.studiesNote'),
        ),
      );
    }

    // The places some study compares, and no others: one that opens an empty list is no choice.
    final places = {
      for (final study in widget.studies)
        for (final place in rowsOf(study['places'])) idOf(place['id']): place,
    };
    final chosen = scope.placeIn(places.keys);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        ProseText(
          strings('legal.expansion.subtitle'),
          style: Theme.of(context).textTheme.bodyMedium,
        ),
        if (places.length > 1)
          ChoiceMenu<int?>(
            key: ValueKey(chosen),
            label: strings('legal.expansion.form.place'),
            value: chosen,
            choices: [
              (null, strings('legal.expansion.everyPlace')),
              for (final MapEntry(key: id, value: place) in places.entries)
                (id, isolated(placeName(strings, place))),
            ],
            onChanged: scope.choosePlace,
          ),
        Panel(
          title: strings('legal.expansion.studies'),
          rows: [
            for (final study in widget.studies)
              if (chosen == null ||
                  rowsOf(study['places']).any((place) => idOf(place['id']) == chosen))
                _Study(study, onTap: () => _read(study['id'])),
          ],
        ),
      ],
    );
  }
}

class _Study extends StatelessWidget {
  const _Study(this.study, {required this.onTap});

  final Json study;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final places = rowsOf(study['places']);
    final without = places.where((place) => place['is_covered'] != true).length;
    final version = (study['version'] as num?)?.toInt() ?? 1;

    return PanelRow(
      onTap: onTap,
      children: [
        Text(
          written(wordsOf(strings, study, 'title') ?? ''),
          style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
        ),
        Text(aboutOf(strings, study), style: small),
        Text(
          namesOf(strings, [for (final place in places) wordsOf(strings, place, 'name')]),
          style: theme.textTheme.bodyMedium,
        ),
        if (without == places.length)
          Text(strings('legal.expansion.noneCovered'), style: small)
        else if (without > 0)
          Text(strings.plural('legal.expansion.placesWithout', without), style: small),
        Text(
          together(strings, [
            dayOf(strings, study['recorded_at']),
            if (study['author'] != null) named(study['author']),
            if (version > 1) strings('legal.expansion.version', {'n': isolated('$version')}),
          ]),
          style: small,
        ),
      ],
    );
  }
}
