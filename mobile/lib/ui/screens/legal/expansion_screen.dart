/// The studies of where to open next.
///
/// It leads with the places they ask about: how many of them can be compared at all, and which nobody has reviewed. A study
/// says nothing of such a place, so the one most studies wait for stands beside it with the way to its page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/planning_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show LeadCount, SmallWords, gripped;
import 'expansion_forms.dart';
import 'expansion_places.dart';
import 'expansion_study_screen.dart';
import 'expansion_words.dart';
import 'form_asks.dart';
import 'jurisdiction_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show Rights, openAndReturn;

class ExpansionScreen extends StatelessWidget {
  const ExpansionScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.expansion,
      title: strings('legal.expansion.title'),
      auth: auth,
      filters: filters,
      regions: (context, _) => [
        AsyncSection<List<Json>>(
          load: ExpansionRepository(auth.api).studies,
          rows: 4,
          builder: (context, studies) => _Studies(studies, auth: auth, filters: filters),
        ),
      ],
    );
  }
}

class _Studies extends StatefulWidget {
  const _Studies(this.studies, {required this.auth, required this.filters});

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

  bool get _mayStart => widget.auth.may('legal.manage_entities');
  bool get _mayReview => widget.auth.may('legal.manage_jurisdictions');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final scope = widget.filters.legal;

    if (widget.studies.isEmpty) {
      return Blank(
        sign: Signs.search,
        room: Room.page,
        title: strings('legal.expansion.none.studies'),
        body: strings('legal.expansion.none.studiesNote'),
        act: _mayStart
            ? Act(strings('legal.expansion.start'), kind: ActKind.main, onPressed: start)
            : null,
      );
    }

    // The places some study asks about, and no others: one that opens an empty list is no choice.
    final places = placesAskedIn(widget.studies);
    final chosen = scope.placeIn([for (final one in places) one.id]);
    final wanted = [
      for (final one in places)
        if (!isReviewed(one.place)) one,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ...gripped(
          context,
          above: (grip) =>
              _lead(context, places, chosen, grip, isFirst: wanted.isEmpty || !_mayReview),
          below: wanted.isEmpty ? null : (grip) => _wanted(context, wanted, grip),
        ),
        _studies(context, places, chosen),
      ],
    );
  }

  /// How many of the places can be compared at all, and which studies ask about each.
  Widget _lead(
    BuildContext context,
    List<AskedPlace> places,
    int? chosen,
    Cuts? grip, {
    required bool isFirst,
  }) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final ready = places.where((one) => isReviewed(one.place)).length;

    return Tile(
      title: strings('legal.expansion.places'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Wrap(
              spacing: Space.three,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                LeadCount(
                  ready,
                  of: '${strings('app.of')} ${isolated(formats.count(places.length))}',
                ),
                SmallWords([strings('legal.expansion.placesReady')]),
              ],
            ),
            PlacesAsked(
              places,
              chosen: chosen,
              onChoose: places.length > 1 ? widget.filters.legal.choosePlace : null,
            ),
            AboveGrip(
              grip,
              child: _mayStart
                  ? Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: Act(
                        strings('legal.expansion.start'),
                        kind: isFirst ? ActKind.main : ActKind.usual,
                        sign: Signs.add,
                        onPressed: start,
                      ),
                    )
                  : null,
            ),
          ],
        ),
      ),
    );
  }

  /// The place nobody has reviewed that most studies ask about: until somebody does, none of them says anything of it.
  Widget _wanted(BuildContext context, List<AskedPlace> wanted, Cuts? grip) {
    final strings = Strings.of(context);
    final first = wanted.first;
    final others = [for (final one in wanted.skip(1)) wordsOf(strings, one.place, 'name')];

    return Tile(
      rank: _mayReview ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.expansion.wants'))),
            NameText(
              wordsOf(strings, first.place, 'name') ?? '',
              style: context.type.headlineMedium,
            ),
            ProseText(
              '${strings.plural('legal.expansion.wantsBy', first.studies.length)} '
              '${namesOf(strings, [for (final study in first.studies) wordsOf(strings, study, 'title')])}',
              style: context.type.bodyMedium,
            ),
            if (others.isNotEmpty)
              SmallWords([
                strings('legal.expansion.wantsToo', {'places': namesOf(strings, others)}),
              ]),
            if (_mayReview)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  strings('legal.expansion.openPlace'),
                  kind: ActKind.main,
                  after: Signs.onward,
                  onPressed: () => openAndReturn(
                    context,
                    JurisdictionScreen(auth: widget.auth, filters: widget.filters, id: first.id),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _studies(BuildContext context, List<AskedPlace> places, int? chosen) {
    final strings = Strings.of(context);
    final every = strings('legal.expansion.everyPlace');
    final among = {for (final one in places) one.id: isolated(placeName(strings, one.place))};

    return RowPanel(
      title: strings('legal.expansion.studies'),
      beside: places.length < 2
          ? null
          : ScopePick(
              label: strings('legal.expansion.form.place'),
              // Where it lies is said in the choice: here its name alone leaves the name of the list whole.
              value: chosen == null
                  ? every
                  : isolated(
                      wordsOf(
                            strings,
                            places.firstWhere((one) => one.id == chosen).place,
                            'name',
                          ) ??
                          '',
                    ),
              onClear: chosen == null ? null : () => widget.filters.legal.choosePlace(null),
              onTap: () async {
                final picked = await showChoiceSheet<int>(
                  context,
                  title: strings('legal.expansion.form.place'),
                  value: chosen ?? 0,
                  choices: [
                    (0, every, null),
                    for (final MapEntry(key: id, value: name) in among.entries) (id, name, null),
                  ],
                );
                if (picked != null) widget.filters.legal.choosePlace(picked == 0 ? null : picked);
              },
            ),
      children: [
        for (final study in widget.studies)
          if (chosen == null || rowsOf(study['places']).any((place) => idOf(place['id']) == chosen))
            _row(context, study),
      ],
    );
  }

  Widget _row(BuildContext context, Json study) {
    final strings = Strings.of(context);
    final version = (study['version'] as num?)?.toInt() ?? 1;

    return EntryRow(
      name: written(wordsOf(strings, study, 'title') ?? ''),
      about: [
        aboutOf(strings, study),
        together(strings, [
          dayOf(strings, study['recorded_at']),
          if (study['author'] != null) named(study['author']),
          if (version > 1) strings('legal.expansion.version', {'n': isolated('$version')}),
        ]),
      ].join('\n'),
      beneath: Padding(
        padding: const EdgeInsets.only(top: Space.two),
        child: PlacesOf(study),
      ),
      goesOn: true,
      onTap: () => _read(study['id']),
    );
  }
}
