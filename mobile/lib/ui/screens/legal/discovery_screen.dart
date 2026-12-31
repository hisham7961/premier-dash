/// Which duties the approved rules put on the companies in view: how many apply over one band of all
/// answers, what nobody can decide with the companies to ask about, and the same band for each place,
/// each company or each activity, whichever the reader cuts it by. Each row opens the duties behind it.
///
/// A place or an activity nobody has rules for and a company nobody has gone through have no counts.
/// A nought there would say that nothing is owed.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../data/duties_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../models/what_applies.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart' show formatsOf;
import 'compliance_pieces.dart' show LeadWord;
import 'industries_screen.dart';
import 'law_pieces.dart' show IfAny;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show NothingYet, inTurn;
import 'what_applies_screen.dart';

class DiscoveryScreen extends StatelessWidget {
  const DiscoveryScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.discovery,
    title: Strings.of(context)('legal.applies.title'),
    auth: auth,
    filters: filters,
    follows: const {ViewPart.place, ViewPart.activity},
    regions: (context, subject) => [
      AsyncSection<Json>(
        rows: 6,
        panel: true,
        load: () => DutiesRepository(auth.api).whatApplies(subject.view),
        builder: (context, answer) => _Everybody(
          auth: auth,
          filters: filters,
          view: subject.view,
          data: mapOf(answer['data']),
        ),
      ),
    ],
  );
}

/// What the four counts of a page leave out, in the order both pages say it.
List<StripFigure> answerFigures(
  Strings strings,
  Json counts, {
  VoidCallback? Function(String answer)? onTap,
}) => [
  for (final key in const [...otherAnswers, 'by_a_person'])
    StripFigure(
      strings('legal.applies.counts.$key'),
      counted(counts[key]),
      kind: MetricKind.count,
      onTap: onTap?.call(key),
    ),
];

/// How the counts were reached, in the words both pages end with.
Widget howApplied(Strings strings) => ExplainNotes([
  for (final key in const ['howCounted', 'howSeveral', 'howUnknown', 'howOften'])
    strings('legal.applies.$key'),
]);

int _of(Json row, String key) => (row[key] as num?)?.toInt() ?? 0;

/// What the rules answered, drawn, and said to whoever hears the page.
Widget _band(Strings strings, Json counts, {int? most}) => Semantics(
  label: [
    for (final key in const ['yes', ...otherAnswers])
      '${strings('legal.applies.columns.$key')}: ${_of(counts, key)}',
  ].join(strings.isArabic ? '، ' : ', '),
  child: AnswerBand(
    applies: _of(counts, 'yes'),
    unknown: _of(counts, 'unknown'),
    letGo: _of(counts, 'exempt'),
    not: _of(counts, 'no'),
    most: most,
    isLead: most == null,
  ),
);

/// Every answer together: the length of a band.
int _all(Json counts) =>
    const ['yes', ...otherAnswers].fold(0, (sum, key) => sum + _of(counts, key));

int _most(Iterable<Json> counts) => counts.fold(1, (most, one) => math.max(most, _all(one)));

class _Everybody extends StatelessWidget {
  const _Everybody({
    required this.auth,
    required this.filters,
    required this.view,
    required this.data,
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> view;
  final Json data;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final companies = rowsOf(data['companies']);
    if (companies.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: Space.five),
        child: StateBlock(
          state: LoadState.empty,
          title: view.isEmpty ? strings('legal.applies.noCompany') : null,
          body: strings(view.isEmpty ? 'legal.applies.noCompanyBody' : 'legal.view.nothing'),
        ),
      );
    }

    final never = _of(data, 'companies_never_gone_through');
    final unruled = _of(data, 'places_without_rules');
    final counts = mapOf(data['counts']);
    final isOpen = _of(counts, 'unknown') > 0;
    // Before the first duty is on record a nought would say that nothing is owed.
    final isFirst = _of(counts, 'in_all') == 0 && never + unruled > 0;

    return Sides([
      if (isFirst)
        _nothingKnown(context, strings, never: never, unruled: unruled)
      else if (isOpen && Gripping.isFor(context))
        Gripping(
          above: (grip) => _lead(context, strings, grip),
          below: (grip) => _undecided(context, strings, companies, grip),
        )
      else ...[
        _lead(context, strings, null),
        if (isOpen) _undecided(context, strings, companies, null),
      ],
      if (never + unruled > 0 && !isFirst)
        StateLine([
          Caution(
            title: strings('legal.applies.partlyKnown'),
            points: [
              if (never > 0) strings.plural('legal.applies.neverGone', never),
              if (unruled > 0) strings.plural('legal.applies.placesWithoutRules', unruled),
            ],
            news: News.watch,
          ),
        ]),
      Aside(_CutBy(auth: auth, filters: filters, view: view, data: data)),
      howApplied(strings),
    ]);
  }

  /// No duty is on record yet: what is missing before one can be, and the way to it.
  Widget _nothingKnown(
    BuildContext context,
    Strings strings, {
    required int never,
    required int unruled,
  }) {
    return Tile(
      title: strings('legal.applies.counts.yes'),
      rank: Rank.lead,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            LeadWord(strings('legal.applies.columns.unknown')),
            const ExcludeSemantics(child: AnswerBand(applies: 0, unknown: 1, isLead: true)),
            if (unruled > 0)
              ProseText(
                strings.plural('legal.applies.placesWithoutRules', unruled),
                style: context.type.bodyMedium,
              ),
            if (never > 0)
              ProseText(
                strings.plural('legal.applies.neverGone', never),
                style: context.type.bodyMedium,
              ),
            if (unruled > 0 && (auth.user?.opens('legal.jurisdictions') ?? false))
              EntryRow(
                name: strings('legal.law.toPlaces'),
                goesOn: true,
                onTap: () =>
                    openPage<void>(context, LegalModule.jurisdictions.screen(auth, filters)),
              ),
          ],
        ),
      ),
    );
  }

  /// How many apply, over the band of all answers.
  Widget _lead(BuildContext context, Strings strings, Cuts? grip) {
    final counts = mapOf(data['counts']);
    final key = <(String, HueStep Function(Spectrum))>[
      ('yes', (hues) => hues.sky),
      ('unknown', (hues) => hues.amber),
      ('exempt', (hues) => hues.teal),
      ('no', (hues) => hues.mute),
    ];

    return Tile(
      title: strings('legal.applies.counts.yes'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Figure(counted(counts['yes']), kind: MetricKind.count, size: FigureSize.lead),
            ProseText(
              strings.plural('legal.applies.ofAll', _of(counts, 'in_all')),
              style: context.type.bodySmall,
            ),
            _band(strings, counts),
            ExcludeSemantics(
              child: FractionallySizedBox(
                widthFactor: grip == null ? 1 : 0.46,
                alignment: AlignmentDirectional.centerStart,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    for (final (name, hue) in key)
                      _key(
                        context,
                        name == 'unknown' ? const _OpenMark() : HueMark(hue),
                        strings('legal.applies.columns.$name'),
                        // The figure over the band and the one on amber beside it say these two.
                        name == 'exempt' || name == 'no' ? counts[name] : null,
                      ),
                    if (_of(counts, 'by_a_person') > 0)
                      _key(
                        context,
                        const HueMark(_graphite),
                        strings('legal.applies.counts.by_a_person'),
                        counts['by_a_person'],
                      ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  static HueStep _graphite(Spectrum hues) => hues.mute;

  Widget _key(BuildContext context, Widget mark, String name, Object? count) => Row(
    spacing: Space.two,
    children: [
      mark,
      Expanded(child: Text(name, style: context.type.bodySmall)),
      if (count != null) Figure(counted(count), kind: MetricKind.count, size: FigureSize.dense),
    ],
  );

  /// What nobody can say, and the companies to ask about it.
  Widget _undecided(BuildContext context, Strings strings, List<Json> companies, Cuts? grip) {
    final counts = mapOf(data['counts']);
    final asked = [
      for (final row in companies)
        if (_of(mapOf(row['counts']), 'unknown') > 0) row,
    ]..sort((a, b) => _of(mapOf(b['counts']), 'unknown') - _of(mapOf(a['counts']), 'unknown'));

    return Tile(
      block: (hues) => hues.amber,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Semantics(
                header: true,
                child: Headline(strings('legal.applies.counts.unknown')),
              ),
            ),
            Figure(counted(counts['unknown']), kind: MetricKind.count, size: FigureSize.high),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final row in asked)
                  EntryRow(
                    name: isolated(nameOf(strings, row['company']) ?? ''),
                    figureText: asked.length == 1
                        ? null
                        : formatsOf(context).count(_of(mapOf(row['counts']), 'unknown')),
                    goesOn: true,
                    onTap: () => openDuties(
                      context,
                      auth,
                      filters,
                      mapOf(row['company']),
                      only: const {'answer': 'unknown'},
                    ),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// The mark of what is not known, as the band draws it.
class _OpenMark extends StatelessWidget {
  const _OpenMark();

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: 13,
    child: Hatched(
      radius: BorderRadius.circular(Corner.mark - 1),
      step: 4,
      color: context.hues.amber.hue,
    ),
  );
}

/// The duties of a [company], in [place] and for [activity] where the row is about them. The page behind
/// is about all of them again, unless something else was chosen since.
Future<void> openDuties(
  BuildContext context,
  AuthController auth,
  FiltersController filters,
  Json company, {
  Object? place,
  String? activity,
  Map<String, String> only = const {},
}) async {
  final legal = filters.legal;
  final before = (legal.place, legal.activity);
  legal.chooseEntity(idOf(company['id']));
  if (place != null) legal.setView(place: idOf(place), activity: activity, asOf: legal.asOf);
  final asked = (legal.place, legal.activity);
  await openPage<void>(context, WhatAppliesScreen(auth: auth, filters: filters, only: only));

  if (place != null && (legal.place, legal.activity) == asked) {
    legal.setView(place: before.$1, activity: before.$2, asOf: legal.asOf);
  }
  if (context.mounted) await SectionedPage.refresh(context);
}

enum _By { place, company, activity }

/// The same answers by where, by whom or by what for: one band a row, all of a cut on one scale.
class _CutBy extends StatefulWidget {
  const _CutBy({required this.auth, required this.filters, required this.view, required this.data});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> view;
  final Json data;

  @override
  State<_CutBy> createState() => _CutByState();
}

class _CutByState extends State<_CutBy> {
  _By _by = _By.place;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Segments<_By>(
            choices: [
              (_By.place, strings('legal.applies.byPlace')),
              (_By.company, strings('legal.applies.byCompany')),
              (_By.activity, strings('legal.applies.byActivity')),
            ],
            chosen: _by,
            isWide: true,
            onChoose: (by) => setState(() => _by = by),
          ),
          switch (_by) {
            _By.place => _places(context, strings),
            _By.company => _companies(context, strings),
            _By.activity => AsyncSection<Json>(
              rows: 5,
              load: () => DutiesRepository(widget.auth.api).byActivity(widget.view),
              builder: (context, answer) => _activities(context, strings, answer),
            ),
          },
        ],
      ),
    );
  }

  Widget _rows(List<Widget> rows) =>
      Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows);

  /// Those with the most duties first, and last those no approved rule speaks about.
  Widget _places(BuildContext context, Strings strings) {
    int order(Json row) => _of(row, 'subjects_spoken_for') == 0 ? -1 : _all(mapOf(row['counts']));
    final places = [...rowsOf(widget.data['places'])]..sort((a, b) => order(b) - order(a));
    final most = _most(places.map((row) => mapOf(row['counts'])));

    return _rows([for (final row in places) _place(context, strings, row, most)]);
  }

  Widget _place(BuildContext context, Strings strings, Json row, int most) {
    final formats = formatsOf(context);
    final place = mapOf(row['place']);
    final counts = mapOf(row['counts']);
    final companies = rowsOf(row['companies']);
    final spoken = _of(row, 'subjects_spoken_for');
    final name = isolated(nameOf(strings, place) ?? '');
    final of = strings('legal.applies.spokenFor', {
      'count': formats.count(spoken),
      'all': formats.count(_of(widget.data, 'subjects')),
    });
    final rules = '${strings('legal.applies.rules')}: $of';
    final state = spoken > 0
        ? null
        : NewsMark(
            row['is_switched_off'] == true
                ? strings('legal.place.off.is')
                : '${strings('legal.applies.rules')}: ${strings('legal.tower.hasNoRules')}',
            news: News.watch,
          );
    final band = _all(counts) > 0 ? _band(strings, counts, most: most) : null;
    void open(Json company) =>
        openDuties(context, widget.auth, widget.filters, company, place: place['id']);

    if (companies.length < 2) {
      final company = companies.firstOrNull;

      return EntryRow(
        name: name,
        about: [if (spoken > 0) rules, ?nameOf(strings, company)].join('\n').ifAny,
        state: state,
        beneath: band,
        goesOn: company != null,
        onTap: company == null ? null : () => open(company),
      );
    }

    return FoldRow(
      name: name,
      about: spoken > 0 ? rules : null,
      state: state,
      beneath: band,
      within: (context) => _rows([
        for (final company in companies)
          EntryRow(
            name: isolated(nameOf(strings, company) ?? ''),
            goesOn: true,
            onTap: () => open(company),
          ),
      ]),
    );
  }

  Widget _companies(BuildContext context, Strings strings) {
    final companies = [...rowsOf(widget.data['companies'])]
      ..sort((a, b) => _all(mapOf(b['counts'])) - _all(mapOf(a['counts'])));
    final passes = {for (final row in companies) goneThrough(strings, mapOrNull(row['pass']))};
    final most = _most(companies.map((row) => mapOf(row['counts'])));
    String gone(String when) => strings('legal.applies.goneThroughOn', {'when': when});

    return _rows([
      if (passes.length == 1)
        ProseText(gone(passes.single), style: Theme.of(context).textTheme.bodySmall),
      for (final row in companies)
        EntryRow(
          name: isolated(nameOf(strings, row['company']) ?? ''),
          about: together(strings, [
            if (passes.length > 1) gone(goneThrough(strings, mapOrNull(row['pass']))),
            if (_of(row, 'places_without_rules') > 0)
              strings.plural(
                'legal.applies.inPlacesWithoutRules',
                _of(row, 'places_without_rules'),
              ),
          ]).ifAny,
          beneath: _all(mapOf(row['counts'])) > 0
              ? _band(strings, mapOf(row['counts']), most: most)
              : null,
          goesOn: true,
          onTap: () => openDuties(context, widget.auth, widget.filters, mapOf(row['company'])),
        ),
    ]);
  }

  /// Each activity with what it brings, and under it the companies and the places it brings that in. Those no
  /// approved rule names stand last and say so once.
  Widget _activities(BuildContext context, Strings strings, Json answer) {
    final brought = broughtByActivity(strings, answer);
    if (brought.isEmpty) {
      return NothingYet(
        strings(widget.view.isEmpty ? 'legal.applies.noActivityBody' : 'legal.view.nothing'),
      );
    }

    final sums = {
      for (final one in brought)
        one: {
          for (final key in const ['yes', ...otherAnswers])
            key: one.lines.fold<int>(0, (sum, line) => sum + _of(line.counts ?? const {}, key)),
        },
    };
    final most = _most(sums.values);

    return _rows([
      for (final one in [
        ...brought.where((one) => _all(sums[one]!) > 0),
        ...brought.where((one) => _all(sums[one]!) == 0),
      ])
        FoldRow(
          key: ValueKey(one.code),
          name: one.title,
          about: _silent(strings, one),
          beneath: _all(sums[one]!) > 0 ? _band(strings, sums[one]!, most: most) : null,
          within: (context) => _rows([
            for (final line in one.lines) _line(context, strings, line, code: one.code, most: most),
          ]),
        ),
      Padding(
        padding: const EdgeInsets.only(top: Space.two),
        child: ProseText(
          strings('legal.applies.byActivityNote'),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ),
    ]);
  }

  /// In how many places no approved rule names it.
  String? _silent(Strings strings, BroughtBy one) {
    final silent = {
      for (final line in one.lines)
        if (line.counts == null) ...line.places.map((place) => place['id']),
    }.length;

    return silent > 0 ? strings.plural('legal.applies.silentIn', silent) : null;
  }

  Widget _line(
    BuildContext context,
    Strings strings,
    ActivityLine line, {
    required String? code,
    required int most,
  }) {
    final counts = line.counts;

    return EntryRow(
      name: isolated(nameOf(strings, line.company) ?? ''),
      about: inTurn([
        together(strings, [for (final place in line.places) named(nameOf(strings, place))]),
        if (line.asksAbout.isNotEmpty)
          strings('legal.applies.asksAbout', {
            'activities': together(strings, [
              for (final activity in line.asksAbout) named(saidOf(strings, activity)),
            ]),
          }),
      ]),
      state: counts == null
          ? NewsMark(strings('legal.industries.reason.${line.research}'), news: News.watch)
          : null,
      beneath: counts == null ? null : _band(strings, counts, most: most),
      goesOn: true,
      onTap: () => counts == null || code == null
          ? _whatItDoes(context, line.company)
          : openDuties(
              context,
              widget.auth,
              widget.filters,
              line.company,
              place: line.places.first['id'],
              activity: code.isEmpty ? null : code,
            ),
    );
  }

  /// What the company does, which is where an activity is confirmed.
  Future<void> _whatItDoes(BuildContext context, Json company) async {
    widget.filters.legal.chooseEntity(idOf(company['id']));
    await openPage<void>(context, IndustriesScreen(auth: widget.auth, filters: widget.filters));
    if (context.mounted) await SectionedPage.refresh(context);
  }
}
