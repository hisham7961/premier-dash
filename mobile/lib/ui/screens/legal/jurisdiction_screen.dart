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
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show LinkLine, RowTile, RowsCard;
import 'drafts_from_texts.dart';
import 'forms_of_company.dart';
import 'law_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show NothingYet, inTurn;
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
    final small = Theme.of(context).textTheme.bodySmall;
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
    final preparing = (summary['in_preparation'] as num?)?.toInt() ?? 0;
    final off = howSwitchedOff(strings, formatsOf(context), mapOrNull(place['switched_off']));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RecordHead(
          title: nameOf(strings, place) ?? '',
          lines: [
            together(strings, [
              saidOf(strings, place['level_name']),
              for (final one in above) nameOf(strings, one),
            ]),
          ],
        ),
        if (off.isNotEmpty)
          NoteBox(tone: Urgency.warning, title: strings('legal.place.off.is'), lines: off),
        LeadFigure(
          label: strings('legal.place.withRules'),
          metric: counted(summary['in_force']),
          kind: MetricKind.count,
          answer: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StatusChip(
                saidOf(strings, support) ?? '',
                tone: supportTone(context, support['code']),
              ),
            ),
            ProseText(saidOf(strings, support['means']) ?? '', style: small),
          ],
          scope: [
            ProseText(
              strings('legal.place.ofSubjects', {
                'n': formatsOf(context).count((summary['of'] as num?)?.toInt() ?? 0),
              }),
              style: small,
            ),
            if (preparing > 0)
              ProseText(strings.plural('legal.place.inPreparation', preparing), style: small),
            if (lawInvented(strings, summary) case final made?) ProseText(made, style: small),
          ],
        ),
        RowsCard(
          title: strings('legal.place.bySubject'),
          most: 6,
          rows: [for (final subject in waitingFirst(begun)) _subject(context, strings, subject)],
          empty: strings('legal.place.nothingBegun'),
        ),
        if (unread.isNotEmpty)
          RowsCard(
            title: strings('legal.place.unreadShares'),
            note: strings('legal.place.unreadSharesNote'),
            rows: [
              for (final (subject, rule) in unread)
                RowTile(
                  title: isolated(titleIn(strings, rule) ?? ''),
                  lines: [
                    saidOf(strings, subject['name']),
                    strings('legal.place.takenOn', {'words': named(rule['words'])}),
                  ],
                  onTap: intoRule(context, desk, rule['version_id']),
                ),
            ],
          ),
        if (untouched.isNotEmpty)
          Panel(
            title: strings('legal.place.untouched'),
            note: strings('legal.place.untouchedNote'),
            rows: [
              PanelRow(
                children: [
                  ProseText(
                    together(strings, [
                      for (final subject in untouched) saidOf(strings, subject['name']),
                    ]),
                  ),
                ],
              ),
            ],
            foot: desk.keepsSources
                ? ActRow(
                    [beginSubject(strings, desk, place, untouched)],
                    done: (made) async {
                      await openSubject(context, desk, made);
                      if (context.mounted) await SectionedPage.refresh(context);
                    },
                  )
                : null,
          ),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            RulesInForce(desk: desk, place: idOf(place['id']), day: day, above: above),
            // None of this, the drafts and the searches below is among what an engagement opens.
            if (!desk.fromOutside) FormsOfPlace(desk: desk, place: idOf(place['id']), day: day),
          ],
        ),
        if (!desk.fromOutside) ...[
          PlaceWalks(desk: desk, place: place, walk: walk),
          DraftsFromTexts(desk: desk, place: idOf(place['id'])),
          SourcesLookedFor(desk: desk, place: place, kinds: _kinds),
        ],
        if (parts.isNotEmpty)
          Panel(
            title: strings('legal.place.partsOfIt'),
            rows: [
              for (final part in parts)
                PanelRow(
                  onTap: () => openPlace(context, desk, part['id']),
                  children: [Text(isolated(nameOf(strings, part) ?? ''))],
                ),
            ],
          ),
        _authorities(context, strings),
        PublishedRates(desk: desk, place: idOf(place['id'])),
        Panel(
          title: strings('legal.place.about'),
          rows: [
            PanelRow(
              children: [
                for (final (label, value) in [
                  ('code', place['code']),
                  ('currency', place['currency_code']),
                  ('timezone', place['timezone']),
                  ('yearOpens', _yearOpens(context)),
                  ('notes', place['notes']),
                ])
                  Fact(
                    strings('legal.place.$label'),
                    value == null || '$value'.isEmpty
                        ? strings('legal.shared.notRecorded')
                        : isolated('$value'),
                    quiet: value == null || '$value'.isEmpty,
                  ),
                // Whether anything filed here was ever accepted. What was invented says so.
                if (mapOrNull(law['published']) case final published?)
                  for (final (label, of) in [
                    ('legal.place.itsForms', 'forms'),
                    ('legal.place.itsTaxonomies', 'taxonomies'),
                  ])
                    Fact(strings(label), saidOf(strings, published[of]) ?? ''),
              ],
            ),
          ],
          foot: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final (words, module) in [
                ('legal.place.toSources', LegalModule.sources),
                if (desk.opens('obligations')) ('legal.place.toCalendar', LegalModule.calendar),
              ])
                LinkLine(strings(words), () {
                  final view = desk.filters.legal;
                  view.setView(place: idOf(place['id']), activity: view.activity, asOf: view.asOf);
                  openPage<void>(context, module.screen(desk.auth, desk.filters));
                }),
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

  Widget _subject(BuildContext context, Strings strings, Json subject) {
    final standing = mapOf(subject['standing']);
    final waiting = mapOrNull(subject['waiting']);
    final byModel = (subject['proposed_by_a_model'] as num?)?.toInt() ?? 0;
    final sources = textsBehind(strings, subject);

    return RowTile(
      title: saidOf(strings, subject['name']) ?? '',
      chips: [
        StatusChip(saidOf(strings, standing) ?? '', tone: standingTone(context, standing['code'])),
        if (subject['test_only'] == true) StatusChip(strings('legal.law.invented')),
      ],
      lines: [
        if (subject['version_label'] != null) versionLine(strings, subject),
        if (waiting != null)
          strings('legal.place.waiting', {
            'name': named(waiting['version_label']),
            'standing': saidOf(strings, waiting['standing']),
          }),
        inTurn([
          rowsOf(subject['rules']).isEmpty
              ? strings('legal.place.noRules')
              : rulesStanding(strings, subject),
          if (byModel > 0) strings.plural('legal.place.byModel', byModel),
        ]),
        if (sources.isNotEmpty) formatsOf(context).list(sources),
        lastRead(strings, subject),
      ],
      onTap: intoSubject(context, desk, subject['pack_id'], version: waiting?['version_id']),
    );
  }

  Widget _authorities(BuildContext context, Strings strings) {
    final found = rowsOf(place['authorities']);
    final small = Theme.of(context).textTheme.bodySmall;

    return Panel(
      title: strings('legal.place.authorities'),
      most: 4,
      rows: [
        if (found.isEmpty) NothingYet(strings('legal.place.noAuthority')),
        for (final one in found)
          PanelRow(
            children: [
              Text(
                isolated(nameOf(strings, one) ?? ''),
                style: Theme.of(context).textTheme.titleMedium,
              ),
              ProseText(saidOf(strings, one['kind_name']) ?? '', style: small),
              if (one['website'] case final String site) Text(isolated(site), style: small),
              if (one['notes'] case final String notes) ProseText(notes, style: small),
              ..._knownFrom(context, strings, one),
              if (desk.keepsSources)
                ActRow([
                  writeAuthority(context, desk, place, _kinds, held: one),
                  removeAuthority(strings, desk, place, one),
                ], done: (answer) => _saved(context, answer)),
            ],
          ),
      ],
      foot: desk.keepsSources
          ? ActRow([
              writeAuthority(context, desk, place, _kinds),
            ], done: (answer) => _saved(context, answer))
          : null,
    );
  }

  /// The text an authority is named in. One with no text, or whose text nobody accepted, says so.
  List<Widget> _knownFrom(BuildContext context, Strings strings, Json one) {
    final text = mapOf(one['text']);
    final standing = mapOf(one['standing']);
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
      if (standing['code'] != 'named_in_an_accepted_text')
        if (saidOf(strings, standing) case final words?)
          ProseText(words, style: Theme.of(context).textTheme.bodySmall),
    ];
  }
}

/// The rules that govern the place on a day. Two versions that claim the same day are shown as
/// that, and neither is called the law.
class RulesInForce extends StatelessWidget {
  const RulesInForce({
    super.key,
    required this.desk,
    required this.place,
    this.day,
    this.above = const [],
    this.more,
  });

  final Desk desk;
  final int place;
  final String? day;

  /// The places around it, whose law reaches it too.
  final List<Json> above;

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

      return RowsCard(
        title: strings('legal.place.rulesInForce'),
        // Two versions that claim one day are first, and never among the ones behind a press.
        most: contested.length > 8 ? contested.length : 8,
        note: day == null
            ? null
            : strings('legal.place.onDay', {'date': isolated(formatsOf(context).date(day))}),
        empty: strings(day == null ? 'legal.place.noRuleNow' : 'legal.place.noRuleThen'),
        rows: [
          for (final (at, rule) in rules.indexed)
            RowTile(
              title: isolated(titleIn(strings, mapOf(rule['rule'])) ?? ''),
              chips: [
                if (at < contested.length)
                  StatusChip(
                    strings('legal.law.contested'),
                    tone: PremierColors.of(context).negative,
                  ),
              ],
              lines: [
                saidOf(strings, rule['kind_name']),
                givesInBrief(strings, rule),
                daysCovered(strings, rule['effective_from'], rule['effective_to']),
              ],
              onTap: intoRule(context, desk, rule['version_id']),
            ),
        ],
        foot: [
          if (above.isNotEmpty) ...[
            ProseText(
              strings('legal.place.alsoAbove'),
              style: Theme.of(context).textTheme.bodySmall,
            ),
            for (final one in above)
              LinkLine(
                isolated(nameOf(strings, one) ?? ''),
                () => openPlace(context, desk, one['id']),
              ),
          ],
          ?more,
        ],
      );
    },
  );
}
