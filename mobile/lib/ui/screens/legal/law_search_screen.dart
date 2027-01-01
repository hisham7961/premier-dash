/// Whether the law is looked for without being asked, how much that may read in a day and how much of it
/// today has taken, and the sites somebody named as a public body's or ruled out.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/law_search_repository.dart';
import '../../../data/sources_repository.dart';
import '../../../l10n/strings.dart';
import '../../../core/money.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show gripped;
import 'company_law_search_screen.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'duty_pieces.dart';
import 'law_pieces.dart' show IfAny;
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';

/// The places on record, for whatever is said or chosen of one.
Future<List<Json>> placesOnRecord(AuthController auth) async => [
  for (final row in rowsOf((await SourcesRepository(auth.api).places())['data']))
    ?mapOrNull(row['jurisdiction']),
];

List<(String, String, String?)> choicesOfPlaces(Strings strings, List<Json> places) => [
  for (final place in places) ('${place['id']}', isolated(nameOf(strings, place) ?? ''), null),
];

class LawSearchScreen extends StatelessWidget {
  const LawSearchScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.sources,
      title: strings('legal.lawSearch.parts.looking'),
      auth: auth,
      filters: filters,
      regions: (context, subject) => [
        if (auth.fromOutside)
          StateBlock(state: LoadState.empty, title: strings('legal.source.notHere'))
        else ...[
          AsyncSection<Json>(
            rows: 8,
            panel: true,
            load: LawSearchRepository(auth.api).rules,
            builder: (context, answer) => _Rules(auth: auth, filters: filters, answer: answer),
          ),
        ],
      ],
    );
  }
}

class _Rules extends StatelessWidget {
  const _Rules({required this.auth, required this.filters, required this.answer});

  final AuthController auth;
  final FiltersController filters;
  final Json answer;

  /// What today has taken of each limit that is of a day.
  static const _taken = {
    'pages_a_day': 'pages',
    'megabytes_a_day': 'megabytes',
    'renders_a_day': 'renders',
    'searches_a_day': 'searches',
  };

  Json get _now => mapOf(answer['data']);
  bool get _mayChange => mapOf(answer['meta'])['may_change'] == true;
  LawSearchRepository get _api => LawSearchRepository(auth.api);

  /// A number as it is, with its tenth where it has one: megabytes come in parts.
  String _number(BuildContext context, Object? value) {
    final number = value as num?;
    if (number == null) return Strings.of(context)('legal.shared.notRecorded');

    return isolated(
      number == number.roundToDouble()
          ? formatsOf(context).count(number.toInt())
          : formatsOf(context).decimal(Decimal.tryParse('$number'), places: 1),
    );
  }

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      ...gripped(
        context,
        above: (grip) => _lead(context, grip),
        below: (grip) => _sites(context, grip),
      ),
      _rest(context),
      _ways(context),
    ],
  );

  /// Whether it searches by itself, and how much of what a day may take today has taken: a bar for each limit of a day.
  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String w(String key, [Map<String, Object?>? args]) => strings('legal.lawSearch.$key', args);
    final on = _now['is_unattended'] == true;
    final today = mapOf(_now['used_today']);
    // At the foot where nothing is to be done there.
    final means = Builder(
      builder: (context) =>
          ProseText(w(on ? 'rules.onMeans' : 'rules.offMeans'), style: context.type.bodySmall),
    );

    return Tile(
      title: w('rules.title'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                LeadWord(w(on ? 'rules.on' : 'rules.off')),
                if (_mayChange || grip == null) means,
              ],
            ),
            InHue(
              (hues) => on ? hues.sky : hues.petrol,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  for (final one in rowsOf(_now['limits']))
                    if (_taken[one['code']] case final taken?)
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        spacing: Space.one,
                        children: [
                          NameAndFigure(
                            least: 120,
                            way: Directionality.of(context),
                            children: [
                              Text(saidOf(strings, one) ?? '', style: context.type.bodySmall),
                              Text(
                                w('rules.ofLimit', {
                                  'used': _number(context, today[taken]),
                                  'limit': _number(context, one['is']),
                                }),
                                textAlign: TextAlign.end,
                                style: context.type.labelLarge,
                              ),
                            ],
                          ),
                          Bullet(
                            value: (today[taken] as num?)?.toDouble() ?? 0,
                            of: (one['is'] as num?)?.toDouble() ?? 0,
                          ),
                        ],
                      ),
                ],
              ),
            ),
            if (_mayChange)
              AboveGrip(
                grip,
                child: ActRow([
                  RecordAct.asking(w('rules.change'), () => _limits(strings)),
                ], done: (_) => SectionedPage.refresh(context)),
              )
            else if (grip != null)
              AboveGrip(grip, child: means),
          ],
        ),
      ),
    );
  }

  /// The sites named for the law: those that are searched, then those that are ruled out. Each opens on who named it and
  /// where it begins.
  Widget _sites(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String w(String key) => strings('legal.lawSearch.$key');
    final only = listOf(_now['only_these_hosts']);
    bool isRefused(Json site) => mapOf(site['standing'])['code'] == 'refused';
    final all = rowsOf(_now['sites']);
    final sites = [
      for (final refused in const [false, true])
        for (final site in all)
          if (isRefused(site) == refused) site,
    ];

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Semantics(header: true, child: Headline(w('sites.title')))),
            if (only.isNotEmpty)
              StateLine([
                Caution(
                  title: w('rules.only'),
                  points: [for (final host in only) isolated('$host')],
                ),
              ], inFull: true),
            ProseText(
              w(sites.isEmpty ? 'sites.none' : 'sites.note'),
              style: context.type.bodySmall,
            ),
            ShortList([
              for (final site in sites) _site(context, strings, site, isRefused: isRefused(site)),
            ], first: 6),
            if (_mayChange)
              ActRow([
                RecordAct.asking(w('sites.add'), () => _name(strings)),
              ], done: (_) => SectionedPage.refresh(context)),
          ],
        ),
      ),
    );
  }

  /// How far one walk goes and how often it comes back, and whether anything of it may be paid for.
  Widget _rest(BuildContext context) {
    final strings = Strings.of(context);
    String w(String key) => strings('legal.lawSearch.rules.$key');

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ProseText(w('note'), style: context.type.bodySmall),
          Pairs([
            for (final one in rowsOf(_now['limits']))
              if (_taken[one['code']] == null)
                (saidOf(strings, one) ?? '', _number(context, one['is'])),
            (w('paid'), w(_now['paid_research_is_on'] == true ? 'paidOn' : 'paidOff')),
          ]),
        ],
      ),
    );
  }

  Widget _ways(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      children: [
        EntryRow(
          name: strings('legal.lawSearch.company.heading'),
          goesOn: true,
          onTap: () =>
              openPage<void>(context, CompanyLawSearchScreen(auth: auth, filters: filters)),
        ),
        for (final (words, address) in const [
          ('rules.toShared', '/strategy/sources'),
          ('rules.toBudget', '/strategy/budget'),
        ])
          if (legalLink(context, address, auth: auth, filters: filters) case final open?)
            EntryRow(name: strings('legal.lawSearch.$words'), goesOn: true, onTap: open),
      ],
    );
  }

  Widget _limits(Strings strings) {
    String w(String key, [Map<String, Object?>? args]) => strings('legal.lawSearch.$key', args);
    final limits = rowsOf(_now['limits']);

    return FormSheet(
      title: w('rules.form'),
      action: strings('app.save'),
      body: w('rules.note'),
      held: {
        'is_unattended': _now['is_unattended'] == true,
        for (final one in limits) '${one['code']}': '${one['is']}',
      },
      asks: (_) => [
        FormAsk.yes('is_unattended', w('rules.unattended')),
        for (final one in limits)
          FormAsk.words(
            '${one['code']}',
            saidOf(strings, one) ?? '${one['code']}',
            hint: w('rules.most', {'n': isolated('${one['most']}')}),
            number: true,
            required: true,
          ),
      ],
      // Only what was changed is sent, so that nobody overwrites a limit they never touched.
      send: (answers) => _api
          .setRules({
            'is_unattended': answers['is_unattended'] == true,
            'limits': {
              for (final one in limits)
                if ('${answers['${one['code']}'] ?? ''}' != '${one['is']}')
                  '${one['code']}': answers['${one['code']}'],
            },
          })
          .then((_) => true),
    );
  }

  Widget _name(Strings strings) => LoadedSheet<List<Json>>(
    load: () => placesOnRecord(auth),
    builder: (context, places) {
      String w(String key) => strings('legal.lawSearch.sites.$key');
      List<FormAsk> asks(Json answers) {
        final isOfficial = answers['standing'] == 'official';

        return [
          FormAsk.words('host', w('host'), hint: w('hostHint'), required: true),
          FormAsk.choice('standing', w('standing'), [
            for (final one in const ['official', 'refused']) (one, w(one), null),
          ], required: true),
          if (isOfficial)
            FormAsk.choice(
              'jurisdiction_id',
              w('place'),
              choicesOfPlaces(strings, places),
              required: true,
            ),
          FormAsk.yes('with_subdomains', w('subdomains')),
          if (isOfficial) FormAsk.words('start_address', w('start'), hint: w('startHint')),
          FormAsk.words('note', w('noteField'), lines: 3),
        ];
      }

      return FormSheet(
        title: w('add'),
        action: w('add'),
        held: const {'standing': 'official'},
        mayWait: const {'with_subdomains', 'start_address', 'note'},
        asks: asks,
        send: (answers) {
          final body = filledIn([for (final ask in asks(answers)) ask.name], answers);
          final place = body['jurisdiction_id'];

          return _api
              .nameSite({
                ...body,
                'with_subdomains': answers['with_subdomains'] == true,
                if (place != null) 'jurisdiction_id': int.parse('$place'),
              })
              .then((_) => true);
        },
      );
    },
  );

  Widget _site(BuildContext context, Strings strings, Json site, {required bool isRefused}) {
    String w(String key, [Map<String, Object?>? args]) =>
        strings('legal.lawSearch.sites.$key', args);
    final host = named(site['host']);
    final standing = saidOf(strings, mapOf(site['standing'])) ?? '';

    return FoldRow(
      name: isolated('${site['host']}'),
      about: [
        nameOf(strings, site['jurisdiction']) ?? '',
        if (site['with_subdomains'] == true) w('withBeneath'),
      ].where((line) => line.isNotEmpty).join('\n').ifAny,
      state: NewsMark(standing, news: isRefused ? News.watch : News.calm),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (site['note'] case final String note) QuoteText(note),
          for (final line in [
            if (site['start_address'] case final String start)
              w('startsAt', {'address': named(start)}),
            w('setBy', {
              'name': site['set_by'] == null
                  ? strings('legal.source.somebody')
                  : named(site['set_by']),
              'when': isolated(formatsOf(context).dateTime(site['set_at'] as String?)),
            }),
          ])
            ProseText(line, style: context.type.bodySmall),
          if (_mayChange)
            ActRow([
              RecordAct.asking(
                w('remove'),
                () => FormSheet(
                  title: w('removeOf', {'name': host}),
                  body: w('removeBody'),
                  action: w('remove'),
                  danger: true,
                  send: (_) => _api.removeSite(idOf(site['id'])).then((_) => true),
                ),
                quiet: true,
              ),
            ], done: (_) => SectionedPage.refresh(context)),
        ],
      ),
    );
  }
}
