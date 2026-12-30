/// One country or place: how much of its law is held here, subject by subject, what each rests on
/// and when that was last read, the rules in force on the chosen day, and who applies them.
///
/// A subject with nothing on record is said to have nothing on record. It is not said to ask
/// nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/places_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Caution;
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'drafts_from_texts.dart';
import 'forms_of_company.dart';
import 'law_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'place_walks.dart';
import 'place_acts.dart';
import 'published_rates.dart';
import 'searched_list.dart' show bothOf;
import 'source_pieces.dart';
import 'source_screen.dart';
import 'sources_looked_for.dart';

class JurisdictionScreen extends StatelessWidget {
  const JurisdictionScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.walk,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// The search of its public bodies that a link named.
  final int? walk;

  @override
  Widget build(BuildContext context) {
    final desk = Desk(auth: auth, filters: filters, entity: const {});

    return LegalPage(
      module: LegalModule.jurisdictions,
      page: 'legal.jurisdiction',
      title: Strings.of(context)('legal.trail.place'),
      auth: auth,
      filters: filters,
      follows: const {ViewPart.day},
      regions: (context, subject) => [
        AsyncSection<(Json, Json)?>(
          rows: 8,
          panel: true,
          load: () =>
              unlessGone(() => bothOf(desk.rules.place(id), desk.rules.lawOf(id, subject.view))),
          builder: (context, answers) => answers == null
              ? const _Gone()
              : _Place(
                  desk: desk,
                  place: mapOf(answers.$1['data']),
                  meta: mapOf(answers.$1['meta']),
                  law: mapOf(answers.$2['data']),
                  day: subject.view[ViewPart.day.parameter],
                  walk: walk,
                ),
        ),
      ],
    );
  }
}

class _Gone extends StatelessWidget {
  const _Gone();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 28),
      child: StateBlock(
        state: LoadState.empty,
        title: strings('legal.place.notHere'),
        body: strings('legal.place.notHereBody'),
      ),
    );
  }
}

/// Who switched a place off and when, why, and which place it was where this one only lies in it. One
/// that was off before anybody had to say why has neither. Nothing for a place that is in use.
List<String> howSwitchedOff(Strings strings, Formats formats, Json? off) {
  if (off == null) return const [];

  String w(String key, [Map<String, Object> slots = const {}]) =>
      strings('legal.place.off.$key', slots);
  final around = mapOrNull(off['with']);
  final at = off['at'] as String?;
  final by = off['by'] as String?;
  final because = off['because'] as String?;

  return [
    if (around != null) w('with', {'place': named(nameOf(strings, around))}),
    if (at == null)
      w('unsaid')
    else if (by == null)
      w('on', {'date': isolated(formats.date(at))})
    else
      w('by', {'name': named(by), 'date': isolated(formats.date(at))}),
    if (because != null) isolated(because),
    w('means'),
  ];
}

class _Place extends StatelessWidget {
  const _Place({
    required this.desk,
    required this.place,
    required this.meta,
    required this.law,
    required this.day,
    this.walk,
  });

  final Desk desk;
  final Json place;

  /// What an authority of it can be, and how much refers to it.
  final Json meta;

  /// Its law, subject by subject.
  final Json law;

  /// The day it is read on, or null for today.
  final String? day;
  final int? walk;

  Object? get _kinds => meta['authority_kinds'];

  /// Nothing refers to it, so it can still be taken off the list.
  bool get _isFree {
    final on = mapOf(meta['dependents']);

    return on.isNotEmpty &&
        rowsOf(place['children']).isEmpty &&
        idOf(on['records_total']) + idOf(on['knowledge_total']) == 0;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final summary = mapOf(law['summary']);
    final support = mapOf(law['support']);
    final above = rowsOf(place['lineage']).skip(1).toList();
    final parts = rowsOf(place['children']);
    final subjects = rowsOf(law['topics']);
    final begun = [
      for (final subject in subjects)
        if (isBegun(subject)) subject,
    ];
    final untouched = [
      for (final subject in subjects)
        if (!isBegun(subject)) subject,
    ];
    // Rules whose percentage is a share of something nobody here can read.
    final unread = [
      for (final subject in subjects)
        for (final rule in rowsOf(subject['unread_shares'])) (subject, rule),
    ];
    final off = howSwitchedOff(strings, formatsOf(context), mapOrNull(place['switched_off']));
    final waits = begun.where((subject) => subject['waiting'] != null).toList();
    final missing = untouched.isEmpty
        ? null
        : ([Cuts? grip]) => _Untouched(desk: desk, place: place, subjects: untouched, grip: grip);
    final second = waits.isNotEmpty ? ([Cuts? grip]) => _waiting(strings, waits, grip) : missing;
    Widget lead([Cuts? grip]) =>
        _lead(context, strings, summary: summary, support: support, above: above, grip: grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (off.isNotEmpty)
          NoteBox(tone: Urgency.warning, title: strings('legal.place.off.is'), lines: off),
        if (second != null && Gripping.isFor(context))
          Gripping(above: lead, below: second)
        else ...[
          lead(),
          ?second?.call(),
        ],
        AsyncSection<Json>(
          key: ValueKey(day),
          rows: 6,
          panel: true,
          title: strings('legal.place.rulesInForce'),
          load: () => desk.rules.inForce(idOf(place['id']), day: day),
          builder: (context, answer) => _Law(
            desk: desk,
            subjects: begun,
            inForce: mapOf(answer['data']),
            day: day,
            above: above,
          ),
        ),
        if (waits.isNotEmpty) ?missing?.call(),
        if (unread.isNotEmpty)
          RowPanel(
            title: strings('legal.place.unreadShares'),
            about: strings('legal.place.unreadSharesNote'),
            children: [
              for (final (subject, rule) in unread)
                EntryRow(
                  name: isolated(titleIn(strings, rule) ?? ''),
                  about: together(strings, [
                    saidOf(strings, subject['name']),
                    strings('legal.place.takenOn', {'words': named(rule['words'])}),
                  ]),
                  goesOn: true,
                  onTap: intoRule(context, desk, rule['version_id']),
                ),
            ],
          ),
        // None of this, the drafts and the searches below is among what an engagement opens.
        if (!desk.fromOutside) FormsOfPlace(desk: desk, place: idOf(place['id']), day: day),
        if (parts.isNotEmpty)
          RowPanel(
            title: strings('legal.place.partsOfIt'),
            children: [
              for (final part in parts)
                EntryRow(
                  name: isolated(nameOf(strings, part) ?? ''),
                  goesOn: true,
                  onTap: () => openPlace(context, desk, part['id']),
                ),
            ],
          ),
        _authorities(context, strings),
        Tile(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (!desk.fromOutside) ...[
                PlaceWalks(desk: desk, place: place, walk: walk),
                DraftsFromTexts(desk: desk, place: idOf(place['id'])),
                SourcesLookedFor(desk: desk, place: place, kinds: _kinds),
              ],
              PublishedRates(desk: desk, place: idOf(place['id'])),
              for (final (words, module) in [
                ('legal.place.toSources', LegalModule.sources),
                if (desk.opens('obligations')) ('legal.place.toCalendar', LegalModule.calendar),
              ])
                Padding(
                  padding: EdgeInsets.symmetric(horizontal: Tile.room.left),
                  child: EntryRow(
                    name: strings(words),
                    goesOn: true,
                    onTap: () {
                      final view = desk.filters.legal;
                      view.setView(
                        place: idOf(place['id']),
                        activity: view.activity,
                        asOf: view.asOf,
                      );
                      openPage<void>(context, module.screen(desk.auth, desk.filters));
                    },
                  ),
                ),
            ],
          ),
        ),
        Tile(
          title: strings('legal.place.about'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Pairs([
                for (final (label, value) in [
                  ('code', place['code']),
                  ('currency', place['currency_code']),
                  ('timezone', place['timezone']),
                  ('yearOpens', _yearOpens(context)),
                  ('notes', place['notes']),
                ])
                  (
                    strings('legal.place.$label'),
                    value == null || '$value'.isEmpty
                        ? strings('legal.shared.notRecorded')
                        : isolated('$value'),
                  ),
                // Whether anything filed here was ever accepted. What was invented says so.
                if (mapOrNull(law['published']) case final published?)
                  for (final (label, of) in [
                    ('legal.place.itsForms', 'forms'),
                    ('legal.place.itsTaxonomies', 'taxonomies'),
                  ])
                    (strings(label), saidOf(strings, published[of]) ?? ''),
              ]),
              if (desk.keepsSources) _keeping(context, strings),
            ],
          ),
        ),
        ExplainNotes([
          strings('legal.place.howWord'),
          strings('legal.place.howInForce'),
          strings('legal.place.howRead'),
        ], title: strings('legal.place.howItWorks')),
      ],
    );
  }

  static Future<void> _saved(BuildContext context, Object answer) async {
    if (answer is String) sayDone(context, answer);
    if (context.mounted) await SectionedPage.refresh(context);
  }

  static const _yearParts = ['fiscal_year_start_month', 'fiscal_year_start_day'];

  /// The day its tax year opens, as "6 Apr", or null where nobody has recorded it.
  String? _yearOpens(BuildContext context) {
    final month = place['fiscal_year_start_month'];
    final day = place['fiscal_year_start_day'];
    if (month == null || day == null) return null;

    return formatsOf(context)
        .dateShort('2001-${'$month'.padLeft(2, '0')}-${'$day'.padLeft(2, '0')}');
  }

  /// What somebody who keeps the places changes here.
  Widget _keeping(BuildContext context, Strings strings) {
    final places = PlacesRepository(desk.auth.api);
    final id = idOf(place['id']);
    final name = {'name': named(nameOf(strings, place))};
    String w(String key, [Map<String, Object> slots = const {}]) =>
        strings('legal.place.$key', slots);

    return ActRow(
      [
        correctPlace(strings, desk, place),
        RecordAct.asking(w('yearOpens'), () {
          final held = {for (final part in _yearParts) part: place[part]?.toString()};

          return FormSheet(
            title: w('yearOpens'),
            body: w('yearHint'),
            action: strings('app.save'),
            held: held,
            asks: (_) => [
              FormAsk.choice(_yearParts.first, w('yearMonth'), [
                for (var month = 1; month <= 12; month++)
                  ('$month', formatsOf(context).monthName(month), null),
              ]),
              FormAsk.words(_yearParts.last, w('yearDay'), number: true),
            ],
            send: (answers) => places
                .correct(id, {
                  for (final MapEntry(:key, :value) in filledIn(_yearParts, answers, held).entries)
                    key: value == null ? null : plainNumber(value),
                })
                .then((_) => strings('app.saved')),
          );
        }, quiet: true),
        if (place['is_active'] == false)
          RecordAct.asking(
            w('on.act'),
            () => FormSheet(
              title: w('on.of', name),
              body: w('on.body'),
              action: w('on.act'),
              send: (_) async {
                final meta = mapOf((await places.correct(id, {'is_active': true}))['meta']);
                final asked = (meta['entities_asked_again'] as num?)?.toInt() ?? 0;

                return asked > 0 ? strings.plural('legal.place.on.asked', asked) : w('on.nobody');
              },
            ),
          )
        else
          RecordAct.asking(
            w('off.act'),
            () => FormSheet(
              title: w('off.of', name),
              body: w('off.body'),
              action: w('off.act'),
              danger: true,
              asks: (_) => [
                FormAsk.words('switched_off_because', w('off.why'), required: true, lines: 3),
              ],
              send: (answers) => places
                  .correct(id, {
                    'is_active': false,
                    'switched_off_because': '${answers['switched_off_because']}'.trim(),
                  })
                  .then((_) => true),
            ),
            quiet: true,
          ),
        if (_isFree) removePlace(context, strings, desk, place),
      ],
      done: (answer) async {
        if (answer is Removed) return Navigator.of(context).pop();
        if (answer is String) sayDone(context, answer);
        if (context.mounted) await SectionedPage.refresh(context);
      },
    );
  }

  /// The place as its seal: a field for each subject, how many are in force, and what that is worth in words.
  Widget _lead(
    BuildContext context,
    Strings strings, {
    required Json summary,
    required Json support,
    required List<Json> above,
    Cuts? grip,
  }) {
    int count(String key) => (summary[key] as num?)?.toInt() ?? 0;
    final foot = [
      if (count('in_preparation') > 0)
        strings.plural('legal.place.inPreparation', count('in_preparation')),
      ?lawInvented(strings, summary),
    ];

    return Tile(
      title: isolated(nameOf(strings, place) ?? ''),
      about: together(strings, [
        saidOf(strings, place['level_name']),
        for (final one in above) nameOf(strings, one),
      ]),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Wrap(
                spacing: Space.five,
                runSpacing: Space.three,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Semantics(
                    label: strings.plural('legal.place.inForce', count('in_force')),
                    excludeSemantics: true,
                    child: LawSeal(
                      inForce: count('in_force'),
                      notYet: count('in_preparation'),
                      of: count('of'),
                      wide: 148,
                      middle: MetricText(
                        counted(summary['in_force']),
                        kind: MetricKind.count,
                        style: FigureSize.lead.style(context),
                      ),
                    ),
                  ),
                  ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 148),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: Space.two,
                      children: [
                        Text(strings('legal.place.withRules'), style: context.type.titleMedium),
                        ProseText(
                          strings('legal.place.ofSubjects', {
                            'n': formatsOf(context).count(count('of')),
                          }),
                          style: context.type.bodySmall,
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              Text(saidOf(strings, support) ?? '', style: context.type.titleSmall),
              ProseText(saidOf(strings, support['means']) ?? '', style: context.type.bodySmall),
              if (foot.isNotEmpty || grip != null)
                FractionallySizedBox(
                  widthFactor: grip == null ? 1 : 0.46,
                  alignment: AlignmentDirectional.centerStart,
                  child: ConstrainedBox(
                    constraints: BoxConstraints(minHeight: grip == null ? 0 : Space.six),
                    child: Text(together(strings, foot), style: context.type.bodySmall),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  /// The subjects of which a version is on its way, on the signal for whoever takes its steps.
  Widget _waiting(Strings strings, List<Json> waits, [Cuts? grip]) => Tile(
    rank: desk.fromOutside ? Rank.usual : Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          BesideGrip(grip, child: Headline(strings('legal.law.inHand'))),
          const SizedBox(height: Space.two),
          ShortList([
            for (final subject in waits)
              EntryRow(
                name: saidOf(strings, subject['name']) ?? '',
                about: strings('legal.place.waiting', {
                  'name': named(mapOf(subject['waiting'])['version_label']),
                  'standing': saidOf(strings, mapOf(subject['waiting'])['standing']),
                }),
                goesOn: !desk.fromOutside,
                onTap: intoSubject(
                  context,
                  desk,
                  subject['pack_id'],
                  version: mapOf(subject['waiting'])['version_id'],
                ),
              ),
          ], first: 3),
        ],
      ),
    ),
  );

  Widget _authorities(BuildContext context, Strings strings) {
    final found = rowsOf(place['authorities']);
    Json standing(Json one) => mapOf(one['standing']);
    bool isPlain(Json one) => '${one['website'] ?? ''}${one['notes'] ?? ''}'.isEmpty;
    // What is true of all of them is said once, under their heading.
    final same = found.length > 2 && found.map((one) => standing(one)['code']).toSet().length == 1
        ? saidOf(strings, standing(found.first))
        : null;

    return RowPanel(
      title: strings('legal.place.authorities'),
      about: same,
      foot: desk.keepsSources
          ? ActRow([
              writeAuthority(context, desk, place, _kinds),
            ], done: (answer) => _saved(context, answer))
          : null,
      children: [
        if (found.isEmpty) Blank(room: Room.row, title: strings('legal.place.noAuthority')),
        ShortList([
          for (final one in found)
            if (!desk.keepsSources && isPlain(one) && one['text'] == null)
              EntryRow(
                name: isolated(nameOf(strings, one) ?? ''),
                about: together(strings, [
                  saidOf(strings, one['kind_name']),
                  if (same == null) saidOf(strings, standing(one)),
                ]),
              )
            else
              FoldRow(
                name: isolated(nameOf(strings, one) ?? ''),
                about: together(strings, [
                  saidOf(strings, one['kind_name']),
                  if (same == null) saidOf(strings, standing(one)),
                ]),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    if (one['website'] case final String site)
                      Text(isolated(site), style: context.type.bodySmall),
                    if (one['notes'] case final String notes)
                      ProseText(notes, style: context.type.bodySmall),
                    ..._knownFrom(context, strings, one),
                    if (desk.keepsSources)
                      ActRow([
                        writeAuthority(context, desk, place, _kinds, held: one),
                        removeAuthority(strings, desk, place, one),
                      ], done: (answer) => _saved(context, answer)),
                  ],
                ),
              ),
        ], first: 4),
      ],
    );
  }

  /// The text an authority is named in. One with no text, or whose text nobody accepted, says so.
  List<Widget> _knownFrom(BuildContext context, Strings strings, Json one) {
    final text = mapOf(one['text']);
    final where = '${one['source_locator'] ?? ''}';

    return [
      if (nameOf(strings, text) case final name?)
        LinkText(
          where.isEmpty
              ? strings('legal.place.namedIn', {'text': named(name)})
              : strings('legal.place.namedAt', {'text': named(name), 'where': named(where)}),
          onTap: desk.intoRecord(
            'legal.source',
            text['source_id'],
            () => openPage<void>(context, SourceScreen(desk: desk, id: idOf(text['source_id']))),
          ),
        ),
    ];
  }
}

/// The law of the place by subject, each opening on its rules in force. What nearly all subjects share is said once.
class _Law extends StatelessWidget {
  const _Law({
    required this.desk,
    required this.subjects,
    required this.inForce,
    required this.day,
    required this.above,
  });

  final Desk desk;
  final List<Json> subjects;
  final Json inForce;
  final String? day;

  /// The places around it, whose law reaches it too.
  final List<Json> above;

  /// What more than half of them say, or null.
  static String? _usual(Iterable<String?> all) {
    final times = <String, int>{};
    for (final one in all.nonNulls) {
      times[one] = (times[one] ?? 0) + 1;
    }

    return [
      for (final MapEntry(:key, :value) in times.entries)
        if (value > 2 && value * 2 > all.length) key,
    ].firstOrNull;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final contested = [
      for (final group in rowsOf(inForce['ambiguous'])) ...rowsOf(group['versions']),
    ];
    final governing = rowsOf(inForce['governing']);
    final known = {for (final subject in subjects) subject['pack_id']};
    final others = [
      for (final rule in governing)
        if (!known.contains(mapOf(rule['rule'])['country_pack_id'])) rule,
    ];
    String? version(Json one) => one['version_label'] == null ? null : versionLine(strings, one);
    final usual = _usual(subjects.map(version));
    final read = _usual(subjects.map((one) => lastRead(strings, one)));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // Two versions that claim one day are shown as that, and neither is called the law.
        if (contested.isNotEmpty)
          RowPanel(
            title: strings('legal.law.contested'),
            children: [
              for (final rule in contested)
                RuleInForce(rule, desk: desk, state: News.critical, saysDays: true),
            ],
          ),
        RowPanel(
          title: strings('legal.place.bySubject'),
          about: [
            if (day != null)
              strings('legal.place.onDay', {'date': isolated(formatsOf(context).date(day))}),
            if (governing.isEmpty && contested.isEmpty)
              strings(day == null ? 'legal.place.noRuleNow' : 'legal.place.noRuleThen'),
            if (usual != null)
              strings('legal.law.sameForMost', {
                'name': strings('legal.law.version'),
                'value': usual,
              }),
            if (read != null) strings('legal.law.mostly', {'what': read}),
          ].join(' '),
          foot: above.isEmpty
              ? null
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    ProseText(strings('legal.place.alsoAbove'), style: context.type.bodySmall),
                    for (final one in above)
                      EntryRow(
                        name: isolated(nameOf(strings, one) ?? ''),
                        goesOn: true,
                        onTap: () => openPlace(context, desk, one['id']),
                      ),
                  ],
                ),
          children: [
            if (subjects.isEmpty) Blank(room: Room.row, title: strings('legal.place.nothingBegun')),
            for (final subject in waitingFirst(subjects))
              _subject(
                context,
                strings,
                subject,
                [
                  for (final rule in governing)
                    if (mapOf(rule['rule'])['country_pack_id'] == subject['pack_id']) rule,
                ],
                version: version(subject) == usual ? null : version(subject),
                read: lastRead(strings, subject) == read ? null : lastRead(strings, subject),
              ),
            for (final rule in others) RuleInForce(rule, desk: desk, saysDays: true),
          ],
        ),
      ],
    );
  }

  Widget _subject(
    BuildContext context,
    Strings strings,
    Json subject,
    List<Json> rules, {
    String? version,
    String? read,
  }) {
    final standing = mapOf(subject['standing']);
    final byModel = (subject['proposed_by_a_model'] as num?)?.toInt() ?? 0;
    final sources = textsBehind(strings, subject);
    final into = intoSubject(
      context,
      desk,
      subject['pack_id'],
      version: mapOrNull(subject['waiting'])?['version_id'],
    );

    return FoldRow(
      name: saidOf(strings, subject['name']) ?? '',
      state: standing['code'] == 'in_force'
          ? null
          : NewsMark(
              saidOf(strings, standing) ?? '',
              news: News.from(context, standingTone(context, standing['code'])),
            ),
      figureText: formatsOf(context).count(rules.length),
      about: together(strings, [
        if (subject['test_only'] == true) strings('legal.law.invented'),
        ?version,
        if (byModel > 0) strings.plural('legal.place.byModel', byModel),
        ?read,
      ]).ifAny,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final rule in rules)
            RuleInForce(
              rule,
              desk: desk,
              saysDays:
                  rule['effective_from'] != subject['effective_from'] ||
                  rule['effective_to'] != subject['effective_to'],
            ),
          const SizedBox(height: Space.two),
          ProseText(
            together(strings, [
              rowsOf(subject['rules']).isEmpty
                  ? strings('legal.place.noRules')
                  : rulesStanding(strings, subject),
              if (sources.isNotEmpty) formatsOf(context).list(sources),
            ]),
            style: context.type.bodySmall,
          ),
          if (into != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(strings('legal.place.openSubject'), onPressed: into),
            ),
        ],
      ),
    );
  }
}

/// A rule in force by its name and what it lays down; where that is one short value, it stands as the figure.
class RuleInForce extends StatelessWidget {
  const RuleInForce(this.rule, {super.key, required this.desk, this.state, this.saysDays = false});

  final Json rule;
  final Desk desk;
  final News? state;

  /// Its days are not those of its neighbours.
  final bool saysDays;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final gives = rowsOf(rule['gives']);
    final only = gives.length == 1 ? saidOf(strings, gives.first['value']) : null;
    final figure = only != null && only.length <= 14 ? only : null;
    final into = intoRule(context, desk, rule['version_id']);

    return EntryRow(
      name: isolated(titleIn(strings, mapOf(rule['rule'])) ?? ''),
      state: state == null ? null : NewsMark(strings('legal.law.contested'), news: state!),
      figureText: figure,
      about: together(strings, [
        saidOf(strings, rule['kind_name']),
        if (figure == null) givesInBrief(strings, rule),
        if (saysDays) daysCovered(strings, rule['effective_from'], rule['effective_to']),
      ]),
      goesOn: into != null,
      onTap: into,
    );
  }
}

/// The rules that govern the place on a day. Two versions that claim the same day are shown as
/// that, and neither is called the law.
class RulesInForce extends StatelessWidget {
  const RulesInForce({super.key, required this.desk, required this.place, this.day, this.more});

  final Desk desk;
  final int place;
  final String? day;

  /// The way on from here, where there is one.
  final Widget? more;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    rows: 3,
    panel: true,
    load: () => desk.rules.inForce(place, day: day),
    builder: (context, answer) {
      final strings = Strings.of(context);
      final data = mapOf(answer['data']);
      final contested = [
        for (final group in rowsOf(data['ambiguous'])) ...rowsOf(group['versions']),
      ];
      final rules = [...contested, ...rowsOf(data['governing'])];

      return RowPanel(
        title: strings('legal.place.rulesInForce'),
        about: day == null
            ? null
            : strings('legal.place.onDay', {'date': isolated(formatsOf(context).date(day))}),
        foot: more,
        children: [
          if (rules.isEmpty)
            Blank(
              room: Room.row,
              title: strings(day == null ? 'legal.place.noRuleNow' : 'legal.place.noRuleThen'),
            ),
          // Two versions that claim one day are first, and never among the ones behind a press.
          ShortList([
            for (final (at, rule) in rules.indexed)
              RuleInForce(
                rule,
                desk: desk,
                state: at < contested.length ? News.critical : null,
                saysDays: true,
              ),
          ], first: contested.length > 8 ? contested.length : 8),
        ],
      );
    },
  );
}

/// The subjects nobody has recorded, by their names.
class _Untouched extends StatelessWidget {
  const _Untouched({required this.desk, required this.place, required this.subjects, this.grip});

  final Desk desk;
  final Json place;
  final List<Json> subjects;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.place.untouched'))),
            ProseText(
              together(strings, [for (final subject in subjects) saidOf(strings, subject['name'])]),
              style: context.type.titleMedium,
            ),
            ProseText(strings('legal.place.untouchedNote'), style: context.type.bodySmall),
            if (desk.keepsSources)
              ActRow(
                [beginSubject(strings, desk, place, subjects)],
                done: (made) async {
                  await openSubject(context, desk, made);
                  if (context.mounted) await SectionedPage.refresh(context);
                },
              ),
          ],
        ),
      ),
    );
  }
}
