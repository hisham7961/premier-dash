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
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show Folded, StateChip;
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
      Card(
        clipBehavior: Clip.antiAlias,
        child: ListenableBuilder(
          listenable: filters.legal,
          builder: (context, _) => ViewPicker(
            auth: auth,
            filters: filters,
            follows: const {ViewPart.place, ViewPart.activity, ViewPart.day},
          ),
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
            builder: (context, answer) =>
                _Coverage(answer, activity: filters.legal.activity, view: view, auth: auth),
          );
        },
      ),
    ],
  );
}

class _Coverage extends StatelessWidget {
  const _Coverage(this.first, {required this.activity, required this.view, required this.auth});

  final Json first;

  /// The one activity the countries are read for. Null for every activity, a country at a time.
  final String? activity;
  final Map<String, String> view;
  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final meta = mapOf(first['meta']);
    final places = rowsOf(first['data']);
    final listed = rowsOf(meta['activities']);
    String said(String key, [Map<String, Object?> args = const {}]) =>
        strings('legal.industries.coverage.$key', args);

    final covered = places.where(
      (place) => activity == null
          ? listed.any((one) => _approved(_about(place, one['code'])))
          : _approved(_about(place, activity)),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        LeadFigure(
          label: activity == null
              ? said('lead')
              : said('leadFor', {
                  'activity': activityNames(strings, [activity], listed),
                }),
          // Only a list that is here whole can be counted.
          metric: (meta['last_page'] as num?) == 1 ? counted(covered.length) : counted(null),
          kind: MetricKind.count,
          scope: [
            ProseText(
              strings.plural(
                'legal.industries.coverage.ofTotal',
                (meta['total'] as num?)?.toInt() ?? 0,
              ),
              style: small,
            ),
            if (inLanguage(strings, meta['note'], meta['note_ar']) case final note?)
              ProseText(note, style: small),
          ],
        ),
        Card(
          clipBehavior: Clip.antiAlias,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 4,
                  children: [
                    Semantics(
                      header: true,
                      child: Text(said('title'), style: Theme.of(context).textTheme.titleMedium),
                    ),
                    if (places.isNotEmpty) ProseText(said('note'), style: small),
                  ],
                ),
              ),
              PagedRows(
                key: ValueKey(activity),
                first: first,
                page: (page) => IndustriesRepository(auth.api).coverage(page, view),
                notes: (_) => const [],
                empty: ProseText(said('none'), style: Theme.of(context).textTheme.bodyMedium),
                row: (place) => activity == null
                    ? _Country(place, listed: listed)
                    : RecordRow(
                        title: isolated(nameOf(strings, place) ?? ''),
                        chips: [_chip(strings, _about(place, activity))],
                        lines: [_counts(context, _about(place, activity))],
                      ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// What is known about one activity in one country.
Json _about(Json place, Object? code) => mapOf(mapOf(place['activities'])[code]);

bool _approved(Json about) => about['coverage'] == 'rules_approved';

Widget _chip(Strings strings, Json about) => StateChip(
  strings('legal.industries.reason.${about['reason']}'),
  coverageSignal(about['reason']),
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

class _Country extends StatelessWidget {
  const _Country(this.place, {required this.listed});

  final Json place;
  final List<Json> listed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    Json about(Json one) => _about(place, one['code']);
    final approved = listed.where((one) => _approved(about(one))).length;

    return Folded(
      title: isolated(nameOf(strings, place) ?? ''),
      subtitle: Padding(
        padding: const EdgeInsets.only(top: 3, bottom: 2),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 6,
          children: [
            ProseText(
              strings.plural(
                'legal.industries.coverage.forEverybody',
                (place['rules_for_everybody'] as num?)?.toInt() ?? 0,
              ),
              style: theme.textTheme.bodySmall,
            ),
            StateChip(
              approved > 0
                  ? strings.plural('legal.industries.coverage.approvedFor', approved)
                  : strings('legal.industries.coverage.noneApproved'),
              approved > 0 ? Signal.positive : Signal.none,
            ),
          ],
        ),
      ),
      children: [
        for (final (index, one) in listed.indexed) ...[
          if (index > 0) const Divider(),
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 9),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                FigureRow(
                  start: Text(labelled(strings, one), style: theme.textTheme.bodyMedium),
                  end: _chip(strings, about(one)),
                ),
                if (_counts(context, about(one)) case final words?)
                  ProseText(words, style: theme.textTheme.bodySmall),
              ],
            ),
          ),
        ],
      ],
    );
  }
}
