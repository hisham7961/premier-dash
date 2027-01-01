/// Which activities have been researched in which country.
///
/// It exists for the rows with nothing in them. A country nobody has read the rules of is listed like
/// the others and says so, because an absence nobody shows is the one somebody relies on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/industries_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/legal_industries.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart' show formatsOf;
import 'legal_modules.dart';
import 'legal_view.dart';
import 'market_pieces.dart';
import 'searched_list.dart';

class IndustryCoverageScreen extends StatelessWidget {
  const IndustryCoverageScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => PlainPage(
    title: Strings.of(context)('legal.industries.tabs.coverage'),
    regions: (context) => [
      ListenableBuilder(
        listenable: filters.legal,
        builder: (context, _) => ViewPicker(
          auth: auth,
          filters: filters,
          follows: const {ViewPart.place, ViewPart.activity, ViewPart.day},
        ),
      ),
      ListenableBuilder(
        listenable: filters.legal,
        builder: (context, _) {
          // Every activity comes with every country, so which one is read is decided here and not
          // asked for.
          final view = filters.legal.viewFor(const {ViewPart.place, ViewPart.day});

          return AsyncSection<Json>(
            key: ValueKey('$view'),
            load: () => IndustriesRepository(auth.api).coverage(1, view),
            rows: 6,
            panel: true,
            builder: (context, answer) => _Coverage(
              answer,
              activity: filters.legal.activity,
              view: view,
              auth: auth,
              filters: filters,
            ),
          );
        },
      ),
    ],
  );
}

class _Coverage extends StatelessWidget {
  const _Coverage(
    this.first, {
    required this.activity,
    required this.view,
    required this.auth,
    required this.filters,
  });

  final Json first;

  /// The one activity the countries are read for. Null for every activity, a country at a time.
  final String? activity;
  final Map<String, String> view;
  final AuthController auth;
  final FiltersController filters;

  String _said(Strings strings, String key, [Map<String, Object?> args = const {}]) =>
      strings('legal.industries.coverage.$key', args);

  Json get _meta => mapOf(first['meta']);
  List<Json> get _places => rowsOf(first['data']);
  List<Json> get _listed => rowsOf(_meta['activities']);

  /// Only a list that is here whole can be counted.
  bool get _isWhole => (_meta['last_page'] as num?) == 1;

  bool _isCovered(Json place) => activity == null
      ? _listed.any((one) => _approved(_about(place, one['code'])))
      : _approved(_about(place, activity));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (_places.isEmpty) {
      return Tile(
        rank: Rank.lead,
        child: Blank(
          sign: Signs.map,
          title: _said(strings, 'none'),
          body: strings('legal.place.noneBody'),
          act: auth.opensPage(LegalModule.jurisdictions.page)
              ? Act(
                  strings(LegalModule.jurisdictions.label),
                  kind: ActKind.main,
                  onPressed: () =>
                      openAndReturn(context, LegalModule.jurisdictions.screen(auth, filters)),
                )
              : null,
        ),
      );
    }

    final covered = _places.where(_isCovered).toList();
    final nowhere = [
      if (activity == null && _isWhole && _places.isNotEmpty)
        for (final one in _listed)
          if (!_places.any((place) => _approved(_about(place, one['code'])))) one,
    ];

    final others = _places.where((place) => !_isCovered(place)).toList();
    // Where nothing was researched in any of the others, that is said once over all of them.
    final isSaid =
        activity == null &&
        _isWhole &&
        others.isNotEmpty &&
        others.every((place) => _known(place, _listed).isEmpty);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (nowhere.isNotEmpty && Gripping.isFor(context))
          Gripping(
            above: (grip) => _lead(context, covered, grip),
            below: (grip) => _open(context, nowhere, grip),
          )
        else ...[
          _lead(context, covered, null),
          if (nowhere.isNotEmpty) _open(context, nowhere, null),
        ],
        Tile(
          title: _said(strings, isSaid ? 'noneApproved' : 'title'),
          about: _said(strings, 'note'),
          child: PagedRows(
            key: ValueKey(activity),
            // Those with approved rules stand in the piece that leads, and are not listed again.
            first: {...first, 'data': others},
            page: (page) => IndustriesRepository(auth.api).coverage(page, view),
            notes: (_) => const [],
            empty: const SizedBox.shrink(),
            row: (place) => _row(place, isSaid: isSaid),
          ),
        ),
      ],
    );
  }

  Widget _row(Json place, {bool isSaid = false}) => activity == null
      ? _Country(place, listed: _listed, isSaid: isSaid)
      : _OfOne(place, activity!);

  /// The countries with approved rules, each over a field for every activity.
  Widget _lead(BuildContext context, List<Json> covered, Cuts? grip) {
    final strings = Strings.of(context);
    final note = inLanguage(strings, _meta['note'], _meta['note_ar']);

    return Tile(
      title: activity == null
          ? _said(strings, 'lead')
          : _said(strings, 'leadFor', {
              'activity': activityNames(strings, [activity], _listed),
            }),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                spacing: Space.three,
                children: [
                  Figure(
                    _isWhole ? counted(covered.length) : counted(null),
                    kind: MetricKind.count,
                    size: FigureSize.lead,
                  ),
                  Expanded(
                    child: Padding(
                      padding: const EdgeInsets.only(bottom: Space.two),
                      child: ProseText(
                        strings.plural(
                          'legal.industries.coverage.ofTotal',
                          (_meta['total'] as num?)?.toInt() ?? 0,
                        ),
                        style: context.type.bodySmall,
                      ),
                    ),
                  ),
                ],
              ),
              if (covered.isNotEmpty) ShortList([for (final place in covered) _row(place)]),
              if (note != null)
                FractionallySizedBox(
                  widthFactor: grip == null ? 1 : 0.46,
                  alignment: AlignmentDirectional.centerStart,
                  child: ConstrainedBox(
                    constraints: BoxConstraints(minHeight: grip == null ? 0 : Space.seven),
                    child: ProseText(note, style: context.type.bodySmall),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  /// The activities no country has approved rules about.
  Widget _open(BuildContext context, List<Json> nowhere, Cuts? grip) => Tile(
    block: (hues) => hues.amber,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(
            grip,
            child: Semantics(header: true, child: Headline(_said(Strings.of(context), 'nowhere'))),
          ),
          Figure(counted(nowhere.length), kind: MetricKind.count, size: FigureSize.high),
          ProseText(
            formatsOf(context)
                .list([for (final one in nowhere) isolated(labelled(Strings.of(context), one))]),
            style: context.type.bodyMedium,
          ),
        ],
      ),
    ),
  );
}

/// What is known about one activity in one country.
Json _about(Json place, Object? code) => mapOf(mapOf(place['activities'])[code]);

/// The activities something is on record about in one country.
List<Json> _known(Json place, List<Json> listed) => [
  for (final one in listed)
    if (_about(place, one['code'])['reason'] != 'no_rules_researched') one,
];

bool _approved(Json about) => about['coverage'] == 'rules_approved';

/// How far the research has come, in a word. That it has not begun is what most rows say, so it is quiet.
NewsMark _stands(Strings strings, Json about) => NewsMark(
  strings('legal.industries.reason.${about['reason']}'),
  news: switch (coverageSignal(about['reason'])) {
    Signal.positive => News.good,
    Signal.warning => News.watch,
    _ => News.calm,
  },
);

/// How far the research has come, or null where it has not begun.
String? _counts(BuildContext context, Json about) {
  final formats = formatsOf(context);
  String count(String name) => formats.count(about[name] as num?);

  return about['recorded'] == 0
      ? null
      : Strings.of(context)('legal.industries.coverage.counts', {
          'recorded': count('recorded'),
          'sourced': count('sourced'),
          'approved': count('approved'),
        });
}

/// One country, read for one activity.
class _OfOne extends StatelessWidget {
  const _OfOne(this.place, this.activity);

  final Json place;
  final String activity;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final about = _about(place, activity);

    return EntryRow(
      name: isolated(nameOf(strings, place) ?? ''),
      state: _stands(strings, about),
      about: _counts(context, about),
    );
  }
}

/// One country: its rules for every business, and a field for each activity where any was researched.
class _Country extends StatelessWidget {
  const _Country(this.place, {required this.listed, required this.isSaid});

  final Json place;
  final List<Json> listed;

  /// That no activity was researched stands over the list.
  final bool isSaid;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    Json about(Json one) => _about(place, one['code']);
    final approved = [
      for (final one in listed)
        if (_approved(about(one))) one,
    ];
    final known = _known(place, listed);
    final rest = [
      for (final one in listed)
        if (!known.contains(one)) one,
    ];

    final name = isolated(nameOf(strings, place) ?? '');
    final said = together(strings, [
      strings.plural(
        'legal.industries.coverage.forEverybody',
        (place['rules_for_everybody'] as num?)?.toInt() ?? 0,
      ),
      if (approved.isNotEmpty)
        amidLine(strings.plural('legal.industries.coverage.approvedFor', approved.length))
      else if (!isSaid)
        amidLine(strings('legal.industries.coverage.noneApproved')),
    ]);
    // With nothing on record there is nothing to open.
    if (known.isEmpty) return EntryRow(name: name, about: said);

    return FoldRow(
      name: name,
      about: said,
      beneath: ExcludeSemantics(
        child: HeldFields([
          for (final one in listed)
            _approved(about(one))
                ? Held.inForce
                : known.contains(one)
                ? Held.notYet
                : Held.nothing,
        ]),
      ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          for (final one in known)
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(isolated(labelled(strings, one)), style: context.type.titleSmall),
                _stands(strings, about(one)),
                if (_counts(context, about(one)) case final words?)
                  ProseText(words, style: context.type.bodySmall),
              ],
            ),
          // What nobody has researched is the same for each of them, so it is said once.
          if (rest.isNotEmpty)
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  strings('legal.industries.reason.no_rules_researched'),
                  style: context.type.titleSmall,
                ),
                ProseText(
                  formatsOf(context)
                      .list([for (final one in rest) isolated(labelled(strings, one))]),
                  style: context.type.bodySmall,
                ),
              ],
            ),
        ],
      ),
    );
  }
}
