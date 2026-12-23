/// One thing a business does: whether a licence allows it and whether it is really carried on, which
/// countries have rules about it, and what it brings.
///
/// The licence and the practice are kept apart to the last line, because the difference between them
/// is what a person has to act on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../data/industries_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/legal_industries.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'compliance_pieces.dart' show StateChip;
import 'dated_records.dart';
import 'jurisdiction_screen.dart';
import 'legal_modules.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';

/// What an activity comes to, in a line: how much it brings, or why it brings nothing.
String whatItBrings(Strings strings, Json activity) {
  final brought = (mapOf(activity['counts'])['yes'] as num?)?.toInt() ?? 0;

  return activity['code'] == null
      ? strings('legal.industries.onLicenceOnly')
      : brought > 0
      ? strings.plural('legal.industries.brings', brought)
      : strings('legal.industries.bringsNothing');
}

/// [held] is what is known already: an activity's code, or the words of a licence.
Widget activitySheet(
  BuildContext context, {
  required AuthController auth,
  required int entity,
  required List<Json> listed,
  Json held = const {},
}) {
  final strings = Strings.of(context);
  String said(String key) => strings('legal.industries.form.$key');

  return AskSheet(
    title: said('recordTitle'),
    body: said('recordIntro'),
    action: strings('app.save'),
    held: {
      ...held,
      if (held['code'] case final code?)
        'code': ('$code', activityNames(strings, [code], listed), null),
    },
    asks: (answers) => [
      FormAsk.choice('kind', said('which'), [
        ('licensed_activity', said('kind.licensed_activity'), null),
        ('actual_activity', said('kind.actual_activity'), null),
      ], required: true),
      pickAsk(
        'code',
        said('activity'),
        hint: said('activityHint'),
        choices: [for (final one in listed) ('${one['code']}', labelled(strings, one), null)],
        required: true,
      ),
      if (answers['kind'] == 'licensed_activity') ...[
        FormAsk.words('label', said('asWritten')),
        FormAsk.words('classification', said('classification')),
        FormAsk.words('authority', said('issuer')),
      ],
      ..._sinceWhen(said),
    ],
    send: (body) async {
      await IndustriesRepository(auth.api).record(entity, body);

      return true;
    },
  );
}

Widget placeSheet(BuildContext context, {required AuthController auth, required int entity}) {
  final strings = Strings.of(context);
  final asking = Asking(context, auth);
  String said(String key) => strings('legal.industries.form.$key');

  return AskSheet(
    title: said('placeTitle'),
    action: strings('app.save'),
    asks: (_) => [
      asking.country('country', required: true),
      FormAsk.choice('kind', said('which'), [
        ('market', said('placeKind.market'), null),
        ('customer_country', said('placeKind.customer_country'), null),
        ('supplier_country', said('placeKind.supplier_country'), null),
      ], required: true),
      ..._sinceWhen(said),
    ],
    send: (body) async {
      await IndustriesRepository(auth.api).record(entity, body);

      return true;
    },
  );
}

List<FormAsk> _sinceWhen(String Function(String key) said) => [
  FormAsk.day('effective_from', said('since'), required: true),
  FormAsk.words('checked_against', said('against'), hint: said('againstHint')),
];

class ActivityScreen extends StatelessWidget {
  const ActivityScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.entity,
    required this.code,
    required this.label,
  });

  final AuthController auth;
  final FiltersController filters;
  final int entity;

  /// Null for one known only by the words of a licence, and then [label] is those words.
  final Object? code;
  final Object? label;

  Future<Json> _load() async {
    final answer = await IndustriesRepository(auth.api).scope(entity);
    final scope = mapOf(answer['data']);

    for (final one in rowsOf(scope['activities'])) {
      if (one['code'] == code && (code != null || one['label'] == label)) {
        final meta = mapOf(answer['meta']);

        return {...one, 'scope': scope, 'listed': meta['activities'], 'named': meta['topics']};
      }
    }

    throw ApiException(status: 404, code: 'not_found', message: '');
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.industries.$key');

    return RecordPage<bool>(
      title: said('title'),
      load: _load,
      words: () async => true,
      notFound: (title: said('activityGone'), body: said('activityGoneWhy')),
      open: (_) => this,
      regions: (context, activity, _) => _regions(context, activity, said),
    );
  }

  List<Widget> _regions(BuildContext context, Json activity, String Function(String key) said) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final scope = mapOf(activity['scope']);
    final listed = rowsOf(activity['listed']);
    final mayWrite = auth.may('legal.manage_entities');
    final onTheList = activity['code'] != null;

    RecordAct asks(String words, Json held, {bool primary = false}) => RecordAct.asking(
      words,
      () => activitySheet(context, auth: auth, entity: entity, listed: listed, held: held),
      primary: primary,
    );

    final brought = [
      for (final one in rowsOf(scope['requirements']))
        if (listOf(activity['requirement_ids']).contains(one['obligation_id']) &&
            one['applicability'] != 'no')
          one,
    ];

    return [
      RecordHead(title: isolated(labelled(strings, activity))),
      StandingLead(
        label: strings('legal.shared.standing'),
        standing: strings('legal.industries.standing.${activity['standing']}'),
        signal: activitySignal(activity['standing']),
        why: onTheList ? whatItBrings(strings, activity) : said('notOnTheList'),
        answer: [
          if (mayWrite && !onTheList)
            ActRow(
              [
                asks(said('match'), {
                  'kind': 'licensed_activity',
                  'label': activity['label'],
                }, primary: true),
              ],
              // It is another activity from then on, which is found on the page before this one.
              done: (_) async => Navigator.of(context).pop(),
            ),
        ],
      ),
      _records(
        context,
        title: said('licences'),
        none: said('noLicences'),
        facts: rowsOf(activity['licensed']),
        says: (value) => [
          value['label'] == null
              ? said('standing.licensed_only')
              : strings('legal.industries.licensedAs', {'name': named(value['label'])}),
          if (value['authority'] != null)
            strings('legal.industries.issuedBy', {'name': named(value['authority'])}),
        ].join('. '),
        add: mayWrite && onTheList
            ? asks(said('recordLicence'), {'kind': 'licensed_activity', 'code': activity['code']})
            : null,
      ),
      _records(
        context,
        title: said('practice'),
        none: said('noPractice'),
        facts: rowsOf(activity['actual']),
        says: (_) => said('carriedOn'),
        add: mayWrite && onTheList
            ? asks(said('recordPractice'), {'kind': 'actual_activity', 'code': activity['code']})
            : null,
      ),
      if (onTheList)
        Panel(
          title: said('whereRules'),
          rows: [
            for (final place in rowsOf(activity['coverage']))
              PanelRow(
                children: [
                  FigureRow(
                    start: Text(
                      nameOf(
                            strings,
                            rowsOf(scope['jurisdictions'])
                                .where((one) => one['id'] == place['jurisdiction_id'])
                                .firstOrNull,
                          ) ??
                          '',
                      style: theme.textTheme.bodyLarge,
                    ),
                    end: StateChip(
                      strings('legal.industries.reason.${place['reason']}'),
                      coverageSignal(place['reason']),
                    ),
                  ),
                ],
              ),
          ],
        ),
      if (brought.isNotEmpty)
        Panel(
          title: said('requirementsOf'),
          rows: [
            for (final one in brought)
              PanelRow(
                children: [
                  ProseText(
                    isolated(titleOf(strings, one) ?? ''),
                    style: theme.textTheme.bodyLarge,
                  ),
                  ProseText(
                    nameOf(strings, one['jurisdiction']) ?? '',
                    style: theme.textTheme.bodySmall,
                  ),
                ],
              ),
          ],
        ),
      if (listOf(activity['topics']).isNotEmpty) _topics(context, activity, said),
      if ([
            for (final module in LegalModule.values)
              if (listOf(activity['pages']).contains(module.name) && auth.opens(module)) module,
          ]
          case final pages when pages.isNotEmpty)
        Panel(
          title: said('pages'),
          foot: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final module in pages)
                LinkText(
                  strings('legal.modules.${module.name}'),
                  onTap: () => openPage<void>(context, module.screen(auth, filters)),
                ),
            ],
          ),
        ),
    ];
  }

  /// What the law of a country often covers for this kind of business: subjects to research, and
  /// never a statement that one of them applies.
  Widget _topics(BuildContext context, Json activity, String Function(String key) said) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final formats = formatsOf(context);
    final names = mapOf(activity['named']);
    final places = rowsOf(mapOf(activity['scope'])['jurisdictions']);

    String spokenOn(Object? topic) => [
      for (final (held, key) in const [(true, 'topicHeld'), (false, 'topicOpen')])
        if ([
              for (final place in places)
                if (listOf(place['topics_in_force']).contains(topic) == held)
                  nameOf(strings, place) ?? '',
            ]
            case final found when found.isNotEmpty)
          strings('legal.industries.$key', {'places': named(formats.list(found))}),
    ].join(' ');

    return Panel(
      title: said('topics'),
      note: said('topicsNote'),
      rows: [
        for (final topic in listOf(activity['topics']))
          PanelRow(
            children: [
              ProseText(saidOf(strings, names['$topic']) ?? '', style: text.bodyLarge),
              if (places.isNotEmpty) ProseText(spokenOn(topic), style: text.bodySmall),
            ],
          ),
      ],
      foot: auth.fromOutside || places.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ProseText(said('researchedAt'), style: text.bodySmall),
                for (final place in places)
                  LinkText(
                    isolated(nameOf(strings, place) ?? ''),
                    onTap: () => openPage<void>(
                      context,
                      JurisdictionScreen(auth: auth, filters: filters, id: idOf(place['id'])),
                    ),
                  ),
              ],
            ),
    );
  }

  Widget _records(
    BuildContext context, {
    required String title,
    required String none,
    required List<Json> facts,
    required String Function(Json value) says,
    required RecordAct? add,
  }) {
    final api = IndustriesRepository(auth.api);
    final acts = RecordActs(Strings.of(context));
    final mayWrite = auth.may('legal.manage_entities');

    // The server answers with the record alone, and the page is about more than that.
    Future<Object?> read(Future<Json> answer) async {
      await answer;

      return true;
    }

    return Panel(
      title: title,
      rows: [
        if (facts.isEmpty) NothingYet(none),
        for (final fact in facts)
          PanelRow(
            children: [
              DatedRecord(
                fact,
                says: says(mapOf(fact['value'])),
                note: named(fact['source_note']),
                acts: [
                  if (mayWrite && fact['is_confirmed'] != true)
                    acts.confirm((body) => read(api.confirm(entity, idOf(fact['id']), body))),
                  if (mayWrite && fact['effective_to'] == null)
                    acts.end((body) => read(api.end(entity, idOf(fact['id']), body))),
                ],
              ),
            ],
          ),
      ],
      foot: facts.isEmpty && add != null ? ActRow([add]) : null,
    );
  }
}
