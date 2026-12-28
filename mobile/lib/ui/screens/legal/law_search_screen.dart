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
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_law_search_screen.dart';
import 'compliance_pieces.dart' show LinkLine, RowTile, RowsCard;
import 'duty_pieces.dart';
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
          Card(
            clipBehavior: Clip.antiAlias,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
              child: LinkLine(
                strings('legal.lawSearch.company.heading'),
                () => openPage<void>(context, CompanyLawSearchScreen(auth: auth, filters: filters)),
              ),
            ),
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
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    String w(String key, [Map<String, Object?>? args]) => strings('legal.lawSearch.$key', args);
    final on = _now['is_unattended'] == true;
    final today = mapOf(_now['used_today']);
    final only = listOf(_now['only_these_hosts']);
    final sites = rowsOf(_now['sites']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Panel(
          title: w('rules.title'),
          note: w('rules.note'),
          rows: [
            PanelRow(
              children: [
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: StatusChip(
                    w(on ? 'rules.on' : 'rules.off'),
                    tone: on ? colors.positive : null,
                  ),
                ),
                ProseText(w(on ? 'rules.onMeans' : 'rules.offMeans')),
                if (only.isNotEmpty)
                  NoteBox(
                    title: w('rules.only'),
                    lines: [for (final host in only) isolated('$host')],
                  ),
              ],
            ),
            PanelRow(
              children: [
                for (final one in rowsOf(_now['limits']))
                  Fact(
                    saidOf(strings, one) ?? '',
                    _taken[one['code']] == null
                        ? _number(context, one['is'])
                        : w('rules.ofLimit', {
                            'used': _number(context, today[_taken[one['code']]]),
                            'limit': _number(context, one['is']),
                          }),
                  ),
                Text(w('rules.paid'), style: Theme.of(context).textTheme.bodySmall),
                ProseText(
                  w(_now['paid_research_is_on'] == true ? 'rules.paidOn' : 'rules.paidOff'),
                ),
              ],
            ),
          ],
          foot: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final (words, address) in const [
                ('rules.toShared', '/strategy/sources'),
                ('rules.toBudget', '/strategy/budget'),
              ])
                if (legalLink(context, address, auth: auth, filters: filters) case final open?)
                  LinkLine(w(words), open),
              if (_mayChange)
                ActRow([
                  RecordAct.asking(w('rules.change'), () => _limits(strings)),
                ], done: (_) => SectionedPage.refresh(context)),
            ],
          ),
        ),
        RowsCard(
          title: w('sites.title'),
          note: w('sites.note'),
          most: 6,
          rows: [for (final site in sites) _site(context, strings, site)],
          empty: w('sites.none'),
          action: _mayChange
              ? (
                  w('sites.add'),
                  () async {
                    final named = await showSheet<Object>(context, _name(strings));
                    if (named != null && context.mounted) await SectionedPage.refresh(context);
                  },
                )
              : null,
        ),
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

  Widget _site(BuildContext context, Strings strings, Json site) {
    String w(String key, [Map<String, Object?>? args]) =>
        strings('legal.lawSearch.sites.$key', args);
    final standing = mapOf(site['standing']);
    final host = named(site['host']);

    return RowTile(
      title: isolated('${site['host']}'),
      chips: [
        StatusChip(
          saidOf(strings, standing) ?? '',
          tone: standing['code'] == 'official' ? PremierColors.of(context).positive : null,
        ),
      ],
      lines: [
        nameOf(strings, site['jurisdiction']),
        if (site['with_subdomains'] == true) w('withBeneath'),
        if (site['start_address'] case final String start) w('startsAt', {'address': named(start)}),
        w('setBy', {
          'name': site['set_by'] == null ? strings('legal.source.somebody') : named(site['set_by']),
          'when': isolated(formatsOf(context).dateTime(site['set_at'] as String?)),
        }),
      ],
      children: [
        if (site['note'] case final String note) QuoteText(note),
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
    );
  }
}
