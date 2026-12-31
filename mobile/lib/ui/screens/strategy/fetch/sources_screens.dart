/// How the public web is read: the ways to it, the lists, each site and each page that was read.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/sources_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/own_page.dart' show ClosedSection;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/statement.dart' show AddressLine;
import '../strategy_links.dart';
import '../strategy_page.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.fetch.$key', args);

String? _at(BuildContext context, Object? moment) =>
    moment is String ? formatsOf(context).dateTime(moment) : null;

String _count(BuildContext context, Object? number) => switch (shareOf(number)) {
  final value? => formatsOf(context).count(value),
  null => Strings.of(context)('strategy.parts.notKnown'),
};

Signal _signalOfSite(Object? standing) => switch (standing) {
  'open' => Signal.positive,
  'paused' => Signal.warning,
  _ => Signal.none,
};

List<(String, String, String?)> choicesSaid(Strings strings, Object? all) => [
  for (final one in rowsOf(all)) ('${one['code']}', saidOf(strings, one) ?? '', null),
];

/// The reason a site is not read, chosen out of those the server knows.
Future<void> askOfSite(
  BuildContext context, {
  required String title,
  required String body,
  required String action,
  required List<FormAsk> asks,
  required Future<void> Function(Json answers) send,
  bool danger = false,
}) async {
  final done = await showSheet<bool>(
    context,
    FormSheet(
      title: title,
      body: body,
      action: action,
      danger: danger,
      asks: (_) => asks,
      held: const {'with_subdomains': true},
      send: (answers) async {
        await send(answers);

        return true;
      },
    ),
  );
  if (done == true && context.mounted) await settledOn(context, _t(context, 'saved'));
}

class SourcesScreen extends StatefulWidget {
  const SourcesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<SourcesScreen> createState() => _SourcesScreenState();
}

class _SourcesScreenState extends State<SourcesScreen> {
  /// What the list of sites names itself: the kinds a site can be of, the reasons it is closed for.
  Json _named = const {};

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.sources',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final repository = WebSourcesRepository(subject.desk);

      return [
        AsyncSection<Json>(
          load: repository.sources,
          rows: 8,
          panel: true,
          builder: (context, now) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              _Reading(now, repository: repository),
              RowsCard(
                title: _t(context, 'ways.title'),
                note: _t(context, 'ways.subtitle'),
                rows: [
                  for (final way in rowsOf(now['adapters']))
                    _Way(
                      way,
                      services: rowsOf(now['services']),
                      repository: repository,
                      mayManage: now['may_manage'] == true,
                    ),
                ],
              ),
              _Lists(now, repository: repository),
            ],
          ),
        ),
        ClosedSection(auth: widget.auth, page: 'strategy.sources', part: 'sites'),
        if (widget.auth.user?.closedPart('strategy.sources', 'sites') == null)
          if (widget.auth.user?.can('strategy.manage_research') == true)
            _sites(context, repository),
        SectionCard(title: _t(context, 'never.title'), child: ProseText(_t(context, 'never.body'))),
      ];
    },
  );

  Widget _sites(BuildContext context, WebSourcesRepository repository) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        CenterList(
          title: _t(context, 'sites.title'),
          search: _t(context, 'sites.search'),
          ask: (filters, page) async {
            final answer = await repository.sites({
              for (final MapEntry(:key, :value) in filters.entries)
                key == 'q' ? 'search' : key: value,
            }, page);
            if (mounted) setState(() => _named = mapOf(answer['meta']));

            return answer;
          },
          filters: [
            FormAsk.choice('standing', _t(context, 'sites.standing'), [
              for (final one in const ['open', 'paused', 'excluded'])
                (one, _t(context, 'sites.standings.$one'), null),
            ]),
            if (_named['kinds'] case final kinds?)
              FormAsk.choice('kind', _t(context, 'sites.kind'), choicesSaid(strings, kinds)),
            FormAsk.choice('trouble', _t(context, 'sites.trouble'), [
              ('1', _t(context, 'sites.troubled'), null),
            ]),
          ],
          none: (_, {required isNarrowed}) =>
              _t(context, isNarrowed ? 'sites.noneSo' : 'sites.none'),
          row: (one) {
            final (went, wrong) = (one['last_success_at'], one['last_error_at']);
            final isTroubled = wrong is String && (went is! String || wrong.compareTo(went) > 0);

            return RowTile(
              title: isolated('${one['host']}'),
              chips: [
                StateChip(
                  saidOf(strings, one['standing']) ?? '',
                  _signalOfSite(mapOf(one['standing'])['code']),
                ),
              ],
              lines: [
                together(strings, [
                  if (mapOf(one['kind'])['code'] != 'unknown') ?saidOf(strings, one['kind']),
                  if (one['publisher'] case final String name) isolated(name),
                ]),
                if (one['pages'] == 0)
                  _t(context, 'sites.notRead')
                else
                  _t(context, 'sites.readLast', {
                    'pages': strings.plural(
                      'strategy.fetch.sites.pages',
                      (one['pages'] as num?)?.toInt() ?? 0,
                    ),
                    'date': _at(context, went) ?? _t(context, 'neverYet'),
                  }),
                if (isTroubled) saidOf(strings, one['last_error']),
              ],
              onTap: centerTap(
                context,
                '/strategy/sources/sites/${one['id']}',
                auth: widget.auth,
                filters: widget.filters,
              ),
            );
          },
        ),
        if (_named['reasons'] case final reasons?)
          ActBar(
            firm: false,
            others: [
              PageAct.asking(
                _t(context, 'sites.close'),
                (context) => askOfSite(
                  context,
                  title: _t(context, 'sites.close'),
                  body: _t(context, 'sites.closeNote'),
                  action: _t(context, 'sites.closeAct'),
                  danger: true,
                  asks: [
                    FormAsk.words(
                      'host',
                      _t(context, 'sites.host'),
                      hint: _t(context, 'sites.hostHint'),
                      required: true,
                    ),
                    FormAsk.choice(
                      'because',
                      _t(context, 'site.because'),
                      choicesSaid(strings, reasons),
                      required: true,
                    ),
                    FormAsk.yes('with_subdomains', _t(context, 'site.fields.with_subdomains')),
                  ],
                  send: (answers) => repository.close(
                    '${answers['host']}'.trim(),
                    because: '${answers['because']}',
                    withSubdomains: answers['with_subdomains'] == true,
                  ),
                ),
              ),
            ],
          ),
      ],
    );
  }
}

/// Whether anything is read at all, how much was, and the one press that holds it.
class _Reading extends StatelessWidget {
  const _Reading(this.now, {required this.repository});

  final Json now;
  final WebSourcesRepository repository;

  @override
  Widget build(BuildContext context) {
    final (isAllowed, isPaused) = (now['is_allowed_here'] == true, now['is_paused'] == true);
    final isRead = isAllowed && !isPaused;

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateChip(
              _t(context, isRead ? 'isRead' : 'isHeld'),
              isRead ? Signal.positive : Signal.warning,
            ),
          ),
          ProseText(
            _t(
              context,
              isRead
                  ? 'isReadNote'
                  : isAllowed
                  ? 'isHeldNote'
                  : 'notAllowedNote',
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final key in const ['hosts', 'pages', 'visits_in_a_day', 'resting', 'closed'])
                FactRow(
                  _t(context, 'counts.$key'),
                  value: _count(context, mapOf(now['counts'])[key]),
                ),
            ],
          ),
          if (now['may_manage'] == true && isAllowed)
            ActBar(
              firm: isPaused,
              first: PageAct(_t(context, isPaused ? 'resume' : 'pause'), (_) async {
                await repository.pause(isPaused: !isPaused);

                return null;
              }),
            ),
        ],
      ),
    );
  }
}

/// One way to the web: what it does, how it stands, and what it costs.
class _Way extends StatelessWidget {
  const _Way(this.way, {required this.services, required this.repository, required this.mayManage});

  final Json way;
  final List<Json> services;
  final WebSourcesRepository repository;
  final bool mayManage;

  String _price(BuildContext context) => way['is_paid'] != true
      ? _t(context, 'ways.free')
      : way['price'] != null
      ? _t(context, 'ways.priceEach', {'price': isolated('${way['price']} ${way['currency']}')})
      : _t(context, way['key'] == 'model' ? 'ways.priceOfModel' : 'ways.priceMissing');

  String? _limit(BuildContext context) {
    final limits = mapOf(way['limits']);
    String n(Object? value) => _count(context, value);
    if (way['is_paid'] == true) {
      final asked = n(way['asked_today']);

      return way['searches_a_day'] == null
          ? _t(context, 'ways.searchesNoLimit', {'asked': asked})
          : _t(context, 'ways.searchesOf', {'asked': asked, 'most': n(way['searches_a_day'])});
    }

    return switch (way['key']) {
      'plain' => _t(context, 'ways.limitsPlain', {
        'pages': n(limits['pages_a_day']),
        'between': n(limits['seconds_between']),
        'seconds': n(limits['seconds']),
      }),
      'browser' => _t(context, 'ways.limitsBrowser', {
        'requests': n(limits['requests']),
        'seconds': n(limits['seconds']),
      }),
      _ => null,
    };
  }

  List<PageAct> _acts(BuildContext context) {
    final (key, isOn, hasKey) = (way['key'], way['is_on'] == true, way['has_key'] == true);
    // The plain reader is on as long as anything is read.
    if (!mayManage || key == 'plain') return const [];

    return [
      if (key != 'service' || hasKey || isOn)
        PageAct(_t(context, isOn ? 'ways.turnOff' : 'ways.turnOn'), (context) async {
          final done = _t(context, isOn ? 'ways.turnedOff' : 'ways.turnedOn');
          await repository.turnWay(key, isOn: !isOn);

          return done;
        }),
      if (key == 'browser' && isOn)
        PageAct(_t(context, 'ways.look'), (context) async {
          final done = _t(context, 'ways.lookedAt');
          await repository.lookAtTheBrowser();

          return done;
        }),
      if (hasKey)
        PageAct(_t(context, 'ways.forgetKey'), (context) async {
          final done = _t(context, 'ways.keyForgotten');
          await repository.forgetKey(key);

          return done;
        }),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (key, state) = (way['key'], way['state']);
    final isHeld = way['is_held'] == true;
    final acts = _acts(context);
    final terms = services.where((one) => one['key'] == way['service']).firstOrNull?['terms'];
    final facts = <(String, String?)>[
      (
        'ways.asks',
        way['provider'] == null ? _t(context, 'ways.$key.asks') : isolated('${way['provider']}'),
      ),
      for (final of in const ['languages', 'fresh', 'reads'])
        ('ways.$of', _t(context, 'ways.$key.$of')),
      ('ways.price', _price(context)),
      ('ways.limit', _limit(context)),
      if (key == 'service')
        ('ways.key', _t(context, way['has_key'] == true ? 'ways.keyKept' : 'ways.keyMissing')),
      ('ways.payer', way['answers_for_it'] as String?),
      ('lastSuccess', _at(context, way['last_success_at']) ?? _t(context, 'neverYet')),
      (
        'lastError',
        way['last_error_at'] == null
            ? null
            : [?_at(context, way['last_error_at']), ?saidOf(strings, way['last_error'])].join('. '),
      ),
      if ((shareOf(way['read_by_an_older_version']) ?? 0) > 0)
        ('ways.readOlder', _count(context, way['read_by_an_older_version'])),
    ];

    return RowTile(
      title: _t(context, 'ways.$key.name'),
      chips: [
        StateChip(
          _t(context, 'ways.states.${isHeld ? 'held' : state}'),
          isHeld || state == 'not_ready'
              ? Signal.warning
              : state == 'ready'
              ? Signal.positive
              : Signal.none,
        ),
      ],
      lines: [
        _t(context, 'ways.$key.does'),
        if (state == 'not_ready') saidOf(strings, way['reason']),
      ],
      children: [
        if (acts.isNotEmpty) ActBar(firm: false, first: acts.first, others: acts.sublist(1)),
        Folded(
          title: _t(context, 'ways.more'),
          bare: true,
          children: [
            for (final (label, value) in facts)
              if (value != null) FactRow(_t(context, label), value: value),
            if (terms case final String address) ...[
              Text(_t(context, 'ways.terms'), style: Theme.of(context).textTheme.bodySmall),
              AddressLine(address),
            ],
          ],
        ),
      ],
    );
  }
}

/// The feeds, site maps and open searches that are looked through, and those that are offered.
class _Lists extends StatelessWidget {
  const _Lists(this.now, {required this.repository});

  final Json now;
  final WebSourcesRepository repository;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final mayManage = now['may_manage'] == true;
    final known = rowsOf(now['known_lists']);
    List<String?> about(Json list) => [
      _t(context, 'lists.kinds.${list['kind']}'),
      // An open search has a place for the words in its address. Whose it is says more than that.
      isolated(
        list['kind'] == 'open_search'
            ? Uri.parse('${list['address']}'.split('?').first).host
            : '${list['address']}',
      ),
      if (list['finds'] == 'official') _t(context, 'lists.found.official'),
      if (_at(context, list['read_at']) case final date?)
        _t(context, 'lists.readAt', {'date': date}),
      saidOf(strings, list['reason']),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: _t(context, 'lists.title'),
          note: _t(context, 'lists.subtitle'),
          empty: _t(context, 'lists.none'),
          rows: [
            for (final list in rowsOf(now['lists']))
              RowTile(
                title: isolated('${list['name']}'),
                chips: [
                  StateChip(
                    _t(context, list['is_on'] == true ? 'lists.on' : 'lists.off'),
                    list['is_on'] == true ? Signal.positive : Signal.none,
                  ),
                ],
                lines: about(list),
                children: [if (mayManage) _acts(context, list)],
              ),
          ],
          foot: [
            if (mayManage)
              ProseText(
                _t(context, 'phone.onTheWeb'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
          ],
        ),
        if (mayManage && known.isNotEmpty)
          RowsCard(
            title: _t(context, 'lists.known'),
            rows: [
              for (final list in known)
                RowTile(
                  title: isolated('${list['name']}'),
                  lines: about(list),
                  children: [
                    ActBar(
                      firm: false,
                      first: PageAct(_t(context, 'lists.take'), (_) async {
                        await repository.takeList(list);

                        return null;
                      }),
                    ),
                  ],
                ),
            ],
          ),
      ],
    );
  }

  Widget _acts(BuildContext context, Json list) {
    final (id, isOn) = (idOf(list['id']), list['is_on'] == true);

    return ActBar(
      firm: false,
      first: PageAct(_t(context, isOn ? 'ways.turnOff' : 'ways.turnOn'), (_) async {
        await repository.turnList(id, isOn: !isOn);

        return null;
      }),
      others: [
        PageAct.asking(
          _t(context, 'lists.remove'),
          (context) => askOfSite(
            context,
            title: _t(context, 'lists.removeOne', {'name': isolated('${list['name']}')}),
            body: _t(context, 'lists.removeNote'),
            action: _t(context, 'lists.remove'),
            danger: true,
            asks: const [],
            send: (_) => repository.removeList(id),
          ),
        ),
      ],
    );
  }
}
