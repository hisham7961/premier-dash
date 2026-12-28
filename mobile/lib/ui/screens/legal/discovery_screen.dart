/// Which duties the approved rules put on the companies in view: how many apply, how many nobody can
/// decide, by place, by company and by what each of them does. Each row opens the step below it.
///
/// A place or an activity nobody has rules for and a company nobody has gone through have no counts.
/// A nought there would say that nothing is owed.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/duties_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../models/what_applies.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'industries_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show NothingYet;
import 'paper_pieces.dart';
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

  static int _of(Json row, String key) => (row[key] as num?)?.toInt() ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final companies = rowsOf(data['companies']);
    if (companies.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          title: view.isEmpty ? strings('legal.applies.noCompany') : null,
          body: strings(view.isEmpty ? 'legal.applies.noCompanyBody' : 'legal.view.nothing'),
        ),
      );
    }

    final counts = mapOf(data['counts']);
    final never = _of(data, 'companies_never_gone_through');
    final unruled = _of(data, 'places_without_rules');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: strings('legal.applies.counts.yes'),
          metric: counted(counts['yes']),
          kind: MetricKind.count,
          scope: [
            for (final line in [
              strings.plural('legal.applies.ofAll', _of(counts, 'in_all')),
              if (never > 0) strings.plural('legal.applies.neverGone', never),
              if (unruled > 0) strings.plural('legal.applies.placesWithoutRules', unruled),
            ])
              ProseText(line, style: Theme.of(context).textTheme.bodySmall),
          ],
        ),
        FigureStrip(figures: answerFigures(strings, counts)),
        Panel(
          title: strings('legal.applies.byPlace'),
          rows: [for (final row in rowsOf(data['places'])) _place(context, strings, row)],
        ),
        Panel(
          title: strings('legal.applies.byCompany'),
          rows: [for (final row in companies) _company(context, strings, row)],
        ),
        AsyncSection<Json>(
          rows: 4,
          load: () => DutiesRepository(auth.api).byActivity(view),
          builder: (context, answer) => _byActivity(context, strings, answer),
        ),
        howApplied(strings),
      ],
    );
  }

  /// The two counts a reader looks for. The others are a step further, on the company's own page.
  Widget _counts(BuildContext context, Strings strings, Json counts) => Wrap(
    spacing: Space.two,
    runSpacing: 2,
    children: [
      for (final key in const ['yes', 'unknown'])
        Counted(
          strings('legal.applies.columns.$key'),
          formatsOf(context).count(_of(counts, key)),
          tone: key == 'unknown' && _of(counts, key) > 0 ? Urgency.warning : null,
        ),
    ],
  );

  Widget _place(BuildContext context, Strings strings, Json row) {
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final place = mapOf(row['place']);
    final counts = mapOf(row['counts']);
    final spoken = _of(row, 'subjects_spoken_for');
    final isChosen = view['jurisdiction_id'] == '${place['id']}';

    return PanelRow(
      onTap: isChosen ? null : () => filters.legal.choosePlace(idOf(place['id'])),
      children: [
        Text(isolated(nameOf(strings, place) ?? ''), style: theme.textTheme.titleMedium),
        if (spoken > 0 || _of(counts, 'in_all') > 0) _counts(context, strings, counts),
        Counted(
          strings('legal.applies.rules'),
          spoken == 0
              ? strings(
                  row['is_switched_off'] == true ? 'legal.place.off.is' : 'legal.tower.hasNoRules',
                )
              : strings('legal.applies.spokenFor', {
                  'count': formats.count(spoken),
                  'all': formats.count(_of(data, 'subjects')),
                }),
          tone: spoken == 0 ? Urgency.warning : null,
        ),
        ProseText(
          together(strings, [
            for (final company in rowsOf(row['companies'])) named(nameOf(strings, company)),
          ]),
          style: theme.textTheme.bodySmall,
        ),
      ],
    );
  }

  Widget _company(BuildContext context, Strings strings, Json row) {
    final theme = Theme.of(context);
    final company = mapOf(row['company']);
    final counts = mapOf(row['counts']);
    final pass = mapOrNull(row['pass']);
    final unruled = _of(row, 'places_without_rules');

    return PanelRow(
      onTap: () => _open(context, company),
      children: [
        Text(isolated(nameOf(strings, company) ?? ''), style: theme.textTheme.titleMedium),
        if (isGoneThrough(pass) || _of(counts, 'in_all') > 0) _counts(context, strings, counts),
        SaidText((
          text: strings('legal.applies.goneThroughOn', {'when': goneThrough(strings, pass)}),
          tone: isGoneThrough(pass) ? null : Urgency.warning,
        )),
        if (unruled > 0)
          ProseText(
            strings.plural('legal.applies.inPlacesWithoutRules', unruled),
            style: theme.textTheme.bodySmall,
          ),
      ],
    );
  }

  /// Each activity with its two counts, and behind it the companies and the places it brings them in.
  Widget _byActivity(BuildContext context, Strings strings, Json answer) {
    final brought = broughtByActivity(strings, answer);

    return Panel(
      title: strings('legal.applies.byActivity'),
      note: strings('legal.applies.byActivityNote'),
      rows: [
        if (brought.isEmpty)
          NothingYet(strings(view.isEmpty ? 'legal.applies.noActivityBody' : 'legal.view.nothing')),
        for (final one in brought)
          FoldedPart(
            key: ValueKey(one.code),
            title: one.title,
            said: _brings(context, strings, one),
            rows: true,
            children: [
              for (final line in one.lines) ...[
                const Divider(),
                _line(context, strings, line, code: one.code),
              ],
            ],
          ),
      ],
    );
  }

  /// What an activity brings in all, and how many places no approved rule names it in.
  String _brings(BuildContext context, Strings strings, BroughtBy one) {
    final formats = formatsOf(context);
    final counts = [for (final line in one.lines) ?line.counts];
    final silent = {
      for (final line in one.lines)
        if (line.counts == null) ...line.places.map((place) => place['id']),
    }.length;

    return formats.facts([
      if (counts.isNotEmpty)
        for (final key in const ['yes', 'unknown'])
          '${strings('legal.applies.columns.$key')} '
              '${formats.count(counts.fold<int>(0, (sum, row) => sum + _of(row, key)))}',
      if (silent > 0) strings.plural('legal.applies.silentIn', silent),
    ]);
  }

  Widget _line(BuildContext context, Strings strings, ActivityLine line, {required String? code}) {
    final theme = Theme.of(context);
    final counts = line.counts;

    return PanelRow(
      onTap: () => counts == null || code == null
          ? _whatItDoes(context, line.company)
          : _duties(context, line, code),
      children: [
        Text(isolated(nameOf(strings, line.company) ?? ''), style: theme.textTheme.titleMedium),
        if (counts != null)
          _counts(context, strings, counts)
        else
          SaidText((
            text: strings('legal.industries.reason.${line.research}'),
            tone: Urgency.warning,
          )),
        ProseText(
          together(strings, [for (final place in line.places) named(nameOf(strings, place))]),
          style: theme.textTheme.bodySmall,
        ),
        if (line.asksAbout.isNotEmpty)
          ProseText(
            strings('legal.applies.asksAbout', {
              'activities': together(strings, [
                for (final activity in line.asksAbout) named(saidOf(strings, activity)),
              ]),
            }),
            style: theme.textTheme.bodySmall,
          ),
      ],
    );
  }

  /// The company's duties in that place, for that activity where the line is about one.
  Future<void> _duties(BuildContext context, ActivityLine line, String code) async {
    final legal = filters.legal;
    final before = (legal.place, legal.activity);
    final asked = (idOf(line.places.first['id']), code.isEmpty ? null : code);

    legal
      ..chooseEntity(idOf(line.company['id']))
      ..setView(place: asked.$1, activity: asked.$2, asOf: legal.asOf);
    await openPage<void>(context, WhatAppliesScreen(auth: auth, filters: filters));

    // This page was about more than one line, and is again, unless something else was chosen since.
    if ((legal.place, legal.activity) == asked) {
      legal.setView(place: before.$1, activity: before.$2, asOf: legal.asOf);
    }
    if (context.mounted) await SectionedPage.refresh(context);
  }

  /// What the company does, which is where an activity is confirmed.
  Future<void> _whatItDoes(BuildContext context, Json company) async {
    filters.legal.chooseEntity(idOf(company['id']));
    await openPage<void>(context, IndustriesScreen(auth: auth, filters: filters));
    if (context.mounted) await SectionedPage.refresh(context);
  }

  Future<void> _open(BuildContext context, Json company) async {
    filters.legal.chooseEntity(idOf(company['id']));
    await openPage<void>(context, WhatAppliesScreen(auth: auth, filters: filters));
    if (context.mounted) await SectionedPage.refresh(context);
  }
}
