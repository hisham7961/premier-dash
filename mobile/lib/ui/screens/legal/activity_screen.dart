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
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/legal_industries.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show CalmLine, SmallWords, gripped;
import 'choosing.dart';
import 'common_asks.dart' show Asking, today;
import 'compliance_pieces.dart' show LeadWord, RecordName;
import 'dated_records.dart';
import 'jurisdiction_screen.dart';
import 'law_pieces.dart' show IfAny;
import 'legal_modules.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'place_parts.dart';
import 'scenario_words.dart' show liesIn;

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
    mayWait: const {'classification', 'authority', 'checked_against'},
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

        return {
          ...one,
          'scope': scope,
          'listed': meta['activities'],
          'named': meta['topics'],
          'as_of': meta['as_of'],
        };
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
    final waiting = _waiting(context, activity, said);
    final law = _law(context, activity, said);
    final records = _onRecord(context, activity, said, isAsked: waiting != null);
    final folds = _folds(context, activity, said);

    return [
      ...gripped(
        context,
        above: (grip) => _lead(context, activity, said, grip),
        below: waiting ?? law ?? records,
      ),
      if (waiting != null && law != null) law(null),
      if ((waiting ?? law) != null) records(null),
      if (folds.isNotEmpty)
        Tile(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: folds),
        ),
    ];
  }

  /// Whether it is allowed and whether it is done, as two lanes over the same days: what lies between them is what a person
  /// acts on.
  Widget _lead(BuildContext context, Json activity, String Function(String key) said, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final stays = <Stay>[
      for (final (name, facts) in [
        (said('licences'), rowsOf(activity['licensed'])),
        (said('practice'), rowsOf(activity['actual'])),
      ])
        if (facts.isEmpty)
          (name: name, from: null, until: null, isKnown: false)
        else
          for (final fact in facts)
            (
              name: name,
              from: DateTime.tryParse('${fact['effective_from']}'),
              until: DateTime.tryParse('${fact['effective_to']}'),
              isKnown: fact['is_confirmed'] == true,
            ),
    ];
    final since = Stays.firstOf(stays);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            RecordName(isolated(labelled(strings, activity))),
            // The marks over an Arabic letter reach above its line.
            Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: LeadWord(said('standing.${activity['standing']}')),
            ),
            if (since != null)
              InHue(
                (hues) => hues.sky,
                child: Stays(
                  stays,
                  starts: formats.date(isoDay(since)),
                  ends: formats.date('${activity['as_of'] ?? today}'),
                ),
              ),
            AboveGrip(
              grip,
              child: SmallWords([
                if (activity['code'] == null)
                  said('notOnTheList')
                else
                  whatItBrings(strings, activity),
              ]),
            ),
          ],
        ),
      ),
    );
  }

  RecordAct _asks(
    BuildContext context,
    Json activity,
    String words,
    Json held, {
    bool primary = false,
  }) => RecordAct.asking(
    words,
    () => activitySheet(
      context,
      auth: auth,
      entity: entity,
      listed: rowsOf(activity['listed']),
      held: held,
    ),
    primary: primary,
  );

  /// The one step that lets a rule read this activity, or that brings the licence and the practice together. Null where
  /// there is none for this reader.
  Widget Function(Cuts? grip)? _waiting(
    BuildContext context,
    Json activity,
    String Function(String key) said,
  ) {
    if (!auth.may('legal.manage_entities')) return null;
    final open = _unconfirmed(activity);
    final isListed = activity['code'] != null;

    final (String title, String? why, List<Widget> does) = switch (activity) {
      _ when !isListed => (
        said('licences'),
        null,
        [
          ActRow(
            [
              _asks(context, activity, said('match'), {
                'kind': 'licensed_activity',
                'label': activity['label'],
              }, primary: true),
            ],
            // It is another activity from then on, which is found on the page before this one.
            done: (_) async => Navigator.of(context).pop(),
          ),
        ],
      ),
      _ when open.isNotEmpty => (
        said(open.first['kind'] == 'actual_activity' ? 'practice' : 'licences'),
        said('doesNote'),
        [for (final fact in open) _record(context, fact, said, isMain: fact == open.first)],
      ),
      {'standing': 'no_licence_on_record'} => (
        said('licences'),
        said('noLicences'),
        [
          ActRow([
            _asks(context, activity, said('recordLicence'), {
              'kind': 'licensed_activity',
              'code': activity['code'],
            }, primary: true),
          ]),
        ],
      ),
      _ => ('', '', const <Widget>[]),
    };
    if (does.isEmpty) return null;

    return (grip) => Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Semantics(header: true, child: Headline(title))),
            if (why != null) ProseText(why, style: context.type.bodySmall),
            ...does,
          ],
        ),
      ),
    );
  }

  List<Json> _unconfirmed(Json activity) => [
    for (final fact in [...rowsOf(activity['licensed']), ...rowsOf(activity['actual'])])
      if (fact['is_confirmed'] != true) fact,
  ];

  /// What a licence says and what was seen in practice, each with its days and who stands behind it. What waits on the
  /// signal already, [isAsked], is not said a second time.
  Widget Function(Cuts? grip) _onRecord(
    BuildContext context,
    Json activity,
    String Function(String key) said, {
    required bool isAsked,
  }) {
    final isListed = activity['code'] != null;
    final mayAdd = isListed && auth.may('legal.manage_entities');
    final onSignal = {
      if (isAsked && isListed)
        for (final fact in _unconfirmed(activity)) fact['id'],
    };
    final asksForLicence =
        isAsked && onSignal.isEmpty && activity['standing'] == 'no_licence_on_record';

    Widget none(String kind, String words, String act) => EntryRow(
      name: words,
      beneath: mayAdd
          ? ActRow([
              _asks(context, activity, act, {'kind': kind, 'code': activity['code']}),
            ])
          : null,
    );

    final rows = [
      for (final fact in rowsOf(activity['licensed']))
        if (!onSignal.contains(fact['id'])) _record(context, fact, said),
      if (rowsOf(activity['licensed']).isEmpty && !asksForLicence)
        none('licensed_activity', said('noLicences'), said('recordLicence')),
      for (final fact in rowsOf(activity['actual']))
        if (!onSignal.contains(fact['id'])) _record(context, fact, said),
      if (rowsOf(activity['actual']).isEmpty)
        none('actual_activity', said('noPractice'), said('recordPractice')),
    ];

    return (grip) => rows.isEmpty
        ? const SizedBox.shrink()
        : Tile(
            grip: grip,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                BesideGrip(
                  grip,
                  child: Semantics(
                    header: true,
                    child: Headline(Strings.of(context)('legal.tower.onRecord')),
                  ),
                ),
                ...rows,
              ],
            ),
          );
  }

  Widget _record(
    BuildContext context,
    Json fact,
    String Function(String key) said, {
    bool isMain = false,
  }) {
    final strings = Strings.of(context);
    final api = IndustriesRepository(auth.api);
    final acts = RecordActs(strings);
    final mayWrite = auth.may('legal.manage_entities');
    final value = mapOf(fact['value']);
    final (:quiet, :news) = reliedOn(strings, fact);

    // The server answers with the record alone, and the page is about more than that.
    Future<Object?> read(Future<Json> answer) async {
      await answer;

      return true;
    }

    final does = [
      if (mayWrite && fact['is_confirmed'] != true)
        acts.confirm(
          (body) => read(api.confirm(entity, idOf(fact['id']), body)),
          isMain: isMain,
          about: isolated(labelled(strings, value)),
        ),
      if (mayWrite && fact['effective_to'] == null)
        acts.end(
          (body) => read(api.end(entity, idOf(fact['id']), body)),
          about: isolated(labelled(strings, value)),
        ),
    ];

    return EntryRow(
      name: fact['kind'] == 'actual_activity'
          ? said('carriedOn')
          : value['label'] == null
          ? said('standing.licensed_only')
          : strings('legal.industries.licensedAs', {'name': named(value['label'])}),
      about: [
        if (value['authority'] != null)
          strings('legal.industries.issuedBy', {'name': named(value['authority'])}),
        together(strings, [periodOf(context, fact), quiet]),
        if (fact['source_note'] != null) named(fact['source_note']),
      ].where((line) => line.isNotEmpty).join('\n'),
      state: news,
      beneath: does.isEmpty ? null : ActRow(does),
    );
  }

  /// Country by country what its rules say about it, with the requirements they bring. The countries nobody has looked at
  /// for it are one line.
  Widget Function(Cuts? grip)? _law(
    BuildContext context,
    Json activity,
    String Function(String key) said,
  ) {
    if (activity['code'] == null) return null;
    final strings = Strings.of(context);
    final scope = mapOf(activity['scope']);
    final places = rowsOf(scope['jurisdictions']);
    final brought = [
      for (final one in rowsOf(scope['requirements']))
        if (listOf(activity['requirement_ids']).contains(one['obligation_id']) &&
            one['applicability'] != 'no')
          one,
    ];
    final cover = rowsOf(activity['coverage']);
    final silent = [
      for (final one in cover)
        if (one['reason'] == 'no_rules_researched' &&
            !brought.any((asked) => asked['jurisdiction_id'] == one['jurisdiction_id']))
          one,
    ];

    Json? placeOf(Object? id) => places.where((one) => one['id'] == id).firstOrNull;
    String asked(Object? id) => [
      for (final one in brought)
        if (one['jurisdiction_id'] == id) isolated(titleOf(strings, one) ?? ''),
    ].join('\n');

    Widget place(Object? id, {String? name, String? reason}) => EntryRow(
      name: isolated(name ?? nameOf(strings, placeOf(id)) ?? ''),
      about: asked(id).ifAny,
      state: reason == null
          ? null
          : NewsMark(
              said('reason.$reason'),
              news: coverageSignal(reason) == Signal.warning ? News.watch : News.calm,
            ),
      goesOn: !auth.fromOutside && placeOf(id) != null,
      onTap: auth.fromOutside || placeOf(id) == null
          ? null
          : () => openPage<void>(
              context,
              JurisdictionScreen(auth: auth, filters: filters, id: idOf(id)),
            ),
    );

    final rows = [
      for (final one in cover)
        if (!silent.contains(one)) place(one['jurisdiction_id'], reason: '${one['reason']}'),
      // A requirement of a country that is not among those it answers to is still said.
      for (final id in {for (final one in brought) one['jurisdiction_id']})
        if (!cover.any((one) => one['jurisdiction_id'] == id))
          place(
            id,
            name: nameOf(
              strings,
              brought.firstWhere((one) => one['jurisdiction_id'] == id)['jurisdiction'],
            ),
          ),
      if (silent case [final only])
        place(only['jurisdiction_id'], reason: '${only['reason']}')
      else if (silent.isNotEmpty)
        CalmLine(
          said('reason.no_rules_researched'),
          [for (final one in silent) nameOf(strings, placeOf(one['jurisdiction_id']))],
          [for (final one in silent) place(one['jurisdiction_id'])],
        ),
    ];
    if (rows.isEmpty) return null;

    return (grip) => Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          BesideGrip(grip, child: Semantics(header: true, child: Headline(said('whereRules')))),
          ...rows,
        ],
      ),
    );
  }

  /// What is read once: the subjects worth researching, and the pages that deal with it.
  List<Widget> _folds(BuildContext context, Json activity, String Function(String key) said) {
    final strings = Strings.of(context);
    final names = mapOf(activity['named']);
    final topics = [for (final one in listOf(activity['topics'])) '$one'];
    final places = rowsOf(mapOf(activity['scope'])['jurisdictions']);
    final pages = [
      for (final module in LegalModule.values)
        if (listOf(activity['pages']).contains(module.name) && auth.opens(module)) module,
    ];
    Widget inset(List<Widget> rows) => Padding(
      padding: EdgeInsets.symmetric(horizontal: Tile.room.left),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows),
    );

    return [
      if (topics.isNotEmpty)
        PartOfPlace(
          name: said('topics'),
          stands: liesIn(strings, [for (final topic in topics) saidOf(strings, names[topic])]),
          child: inset([
            ProseText(said('topicsNote'), style: context.type.bodySmall),
            for (final topic in topics)
              EntryRow(
                name: saidOf(strings, names[topic]) ?? '',
                about: _spokenOn(context, places, topic).ifAny,
              ),
          ]),
        ),
      if (pages.isNotEmpty)
        PartOfPlace(
          name: said('pages'),
          stands: liesIn(strings, [
            for (final module in pages) strings('legal.modules.${module.name}'),
          ]),
          child: inset([
            for (final module in pages)
              EntryRow(
                name: strings('legal.modules.${module.name}'),
                goesOn: true,
                onTap: () => openPage<void>(context, module.screen(auth, filters)),
              ),
          ]),
        ),
    ];
  }

  /// Where the law speaks on a subject already and where it does not: a subject to research, and never a statement that it
  /// applies.
  String _spokenOn(BuildContext context, List<Json> places, String topic) {
    final strings = Strings.of(context);

    return [
      for (final (held, key) in const [(true, 'topicHeld'), (false, 'topicOpen')])
        if ([
              for (final place in places)
                if (listOf(place['topics_in_force']).contains(topic) == held)
                  nameOf(strings, place) ?? '',
            ]
            case final found when found.isNotEmpty)
          strings('legal.industries.$key', {'places': named(formatsOf(context).list(found))}),
    ].join('\n');
  }
}
