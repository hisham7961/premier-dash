/// How the public web is read: the ways to it, the lists, each site and each page that was read.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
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
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/listing.dart';
import '../parts/record.dart';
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

List<(String, String, String?)> _choices(Strings strings, Object? all) => [
  for (final one in rowsOf(all)) ('${one['code']}', saidOf(strings, one) ?? '', null),
];

/// The reason a site is not read, chosen out of those the server knows.
Future<void> _ask(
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
              FormAsk.choice('kind', _t(context, 'sites.kind'), _choices(strings, kinds)),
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
                (context) => _ask(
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
                      _choices(strings, reasons),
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
          (context) => _ask(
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

/// One site: whether it is read, by which rules, when it was visited and which of its pages were read.
class SiteScreen extends StatelessWidget {
  const SiteScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.site',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = WebSourcesRepository(subject.desk);

      return [
        RecordSection(
          load: () => repository.site(id),
          builder: (context, one) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: _record(context, repository, one),
          ),
        ),
      ];
    },
  );

  Widget _acts(BuildContext context, WebSourcesRepository repository, Json one) {
    final standing = mapOf(one['standing'])['code'];
    PageAct closing(String label, String to, {bool danger = false}) => PageAct.asking(
      _t(context, 'site.$label'),
      (context) => _ask(
        context,
        title: _t(context, 'site.$label'),
        body: _t(context, 'site.${to}Note'),
        action: _t(context, 'site.$label'),
        danger: danger,
        asks: [
          FormAsk.choice(
            'because',
            _t(context, 'site.because'),
            _choices(Strings.of(context), one['reasons']),
            required: true,
          ),
        ],
        send: (answers) => repository.stand(id, to, because: '${answers['because']}'),
      ),
    );

    return ActBar(
      firm: false,
      first: standing == 'open'
          ? closing('pause', 'paused')
          : PageAct(_t(context, 'site.open'), (_) async {
              await repository.stand(id, 'open');

              return null;
            }),
      others: [if (standing != 'excluded') closing('exclude', 'excluded', danger: true)],
    );
  }

  List<Widget> _record(BuildContext context, WebSourcesRepository repository, Json one) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String field(String key) => _t(context, 'site.fields.$key');
    String yesNo(Object? value) => _t(context, value == true ? 'site.yes' : 'site.no');
    String own(String key, [String? unit]) => one[key] == null
        ? _t(context, 'site.asEverywhere')
        : unit == null
        ? _count(context, one[key])
        : _t(context, 'site.$unit', {'n': _count(context, one[key])});
    final closed = listOf(one['closed_paths']);

    return [
      SectionCard(
        title: isolated('${one['host']}'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 10,
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StateChip(
                saidOf(strings, one['standing']) ?? '',
                _signalOfSite(mapOf(one['standing'])['code']),
              ),
            ),
            for (final line in [
              saidOf(strings, one['because']),
              if (one['standing_since'] case final String since)
                _t(context, 'site.since', {'date': formats.date(since)}),
            ])
              if (line != null) ProseText(line),
            _acts(context, repository, one),
          ],
        ),
      ),
      SectionCard(
        title: _t(context, 'site.rules'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final (label, value) in <(String, String?)>[
              (field('kind'), saidOf(strings, one['kind'])),
              (field('publisher'), one['publisher'] as String?),
              (field('licence'), one['licence'] as String?),
              (field('robots'), _t(context, 'site.robots.${one['robots']}')),
              (
                _t(context, 'lastSuccess'),
                _at(context, one['last_success_at']) ?? _t(context, 'neverYet'),
              ),
              if (one['last_error_at'] != null)
                (
                  _t(context, 'lastError'),
                  [
                    ?_at(context, one['last_error_at']),
                    ?saidOf(strings, one['last_error']),
                  ].join('. '),
                ),
              (field('rests_until'), _at(context, one['rests_until'])),
              (field('seconds_between'), own('seconds_between', 'seconds')),
              (field('pages_a_day'), own('pages_a_day')),
              (field('keeps_wording'), yesNo(one['keeps_wording'])),
              (field('keep_days'), own('keep_days', 'days')),
              (field('excerpt_length'), own('excerpt_length', 'characters')),
              (field('may_render'), yesNo(one['may_render'])),
              (field('with_subdomains'), yesNo(one['with_subdomains'])),
              if (closed.isNotEmpty) (field('closed_paths'), isolated(closed.join('  '))),
            ])
              if (value != null) FactRow(label, value: value),
            for (final limit in rowsOf(one['limits']))
              if (saidOf(strings, limit) case final said?)
                Padding(padding: const EdgeInsets.only(top: 8), child: ProseText(said)),
            if (one['terms_address'] case final String address) ...[
              const SizedBox(height: 10),
              Text(_t(context, 'site.terms'), style: Theme.of(context).textTheme.bodySmall),
              AddressLine(address),
            ],
            const SizedBox(height: 10),
            ProseText(
              _t(context, 'phone.rulesOnTheWeb'),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ],
        ),
      ),
      RowsCard(
        title: _t(context, 'site.pages'),
        empty: _t(context, 'site.noPages'),
        most: 10,
        rows: [
          for (final page in rowsOf(one['read_pages']))
            RowTile(
              title: isolated('${page['title'] ?? page['address']}'),
              lines: [
                if (page['title'] != null) isolated('${page['address']}'),
                saidOf(strings, page['reason']) ?? saidOf(strings, page['state']),
                if (_at(context, page['visited_at']) case final date?)
                  _t(context, 'site.visitedAt', {'date': date}),
              ],
              onTap: centerTap(
                context,
                '/strategy/sources/pages/${page['id']}',
                auth: auth,
                filters: filters,
              ),
            ),
        ],
      ),
      RowsCard(
        title: _t(context, 'visits.title'),
        note: _t(context, 'visits.subtitle'),
        empty: _t(context, 'visits.none'),
        most: 6,
        rows: [
          for (final visit in rowsOf(one['visits']))
            RowTile(
              title: _t(context, 'visits.kinds.${visit['what']}'),
              lines: [
                _at(context, visit['at']),
                saidOf(strings, visit['state']),
                saidOf(strings, visit['reason']) ??
                    (visit['status'] == null
                        ? null
                        : _t(context, 'visits.status', {'status': isolated('${visit['status']}')})),
              ],
            ),
        ],
      ),
    ];
  }
}

/// One page as it was read: each fact with the words it was read from, and the versions of the page.
class ReadPageScreen extends StatelessWidget {
  const ReadPageScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.readPage',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = WebSourcesRepository(subject.desk);

      return [
        RecordSection(
          load: () => repository.page(id),
          builder: (context, one) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: _record(context, repository, one),
          ),
        ),
      ];
    },
  );

  List<Widget> _record(BuildContext context, WebSourcesRepository repository, Json one) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final versions = rowsOf(one['versions']);
    final facts = rowsOf(one['facts']);
    final newest = versions.firstOrNull;
    final things = <Object?, List<Json>>{};
    for (final fact in facts) {
      things.putIfAbsent(fact['item'], () => []).add(fact);
    }
    final all = (shareOf(one['facts_in_all']) ?? 0).toInt();
    String? day(Object? on) => on is String ? formats.date(on) : null;

    return [
      SectionCard(
        title: isolated('${one['title'] ?? one['host']}'),
        subtitle: _t(context, 'page.subtitle'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 6,
          children: [
            AddressLine('${one['address']}'),
            for (final (key, value) in <(String, String?)>[
              ('state', saidOf(strings, one['state'])),
              if (one['canonical_address'] != one['address'])
                (
                  'canonical',
                  one['canonical_address'] == null ? null : isolated('${one['canonical_address']}'),
                ),
              ('visited', _at(context, one['visited_at'])),
              ('read', _at(context, one['read_at']) ?? _t(context, 'neverYet')),
              ('published', day(newest?['published_on'])),
              ('changed', _at(context, one['changed_at'])),
            ])
              if (value != null) FactRow(_t(context, 'page.$key'), value: value),
            if (saidOf(strings, one['reason']) case final why?) NoteBox(lines: [why]),
            for (final sign in rowsOf(newest?['signs']))
              if (saidOf(strings, sign) case final said?)
                NoteBox(tone: Urgency.warning, lines: [said]),
            if (facts.isNotEmpty && auth.user?.can('strategy.use_ai') == true)
              ActBar(
                firm: false,
                first: PageAct(_t(context, 'page.translate'), (_) async {
                  await repository.translate(id, strings.isArabic ? 'ar' : 'en');

                  return null;
                }),
              ),
          ],
        ),
      ),
      RowsCard(
        title: _t(context, 'page.facts'),
        note: all > facts.length
            ? _t(context, 'page.firstFacts', {
                'shown': formats.count(facts.length),
                'all': formats.count(all),
              })
            : _t(context, 'page.factsNote'),
        empty: _t(context, 'page.noFacts'),
        most: 12,
        rows: [for (final rows in things.values) _Thing(rows, formats: formats)],
      ),
      RowsCard(
        title: _t(context, 'versions.title'),
        note: versions.isEmpty
            ? null
            : strings.plural('strategy.fetch.versions.note', versions.length),
        empty: _t(context, 'versions.none'),
        most: 6,
        rows: [
          for (final version in versions)
            RowTile(
              title: strings('strategy.know.says.figure', {
                'name': _t(context, 'versions.number'),
                'value': _count(context, version['number']),
              }),
              lines: [
                _at(context, version['observed_at']),
                if (day(version['published_on']) case final on?)
                  strings('strategy.know.says.figure', {
                    'name': _t(context, 'versions.published'),
                    'value': on,
                  }),
                _t(context, 'versions.because.${version['because']}'),
              ],
            ),
        ],
      ),
    ];
  }
}

/// What a page may say of the stock of a product, in a word of a program.
const _stock = {
  'in_stock',
  'out_of_stock',
  'limited',
  'in_store_only',
  'pre_order',
  'back_order',
  'made_to_order',
  'reserved',
  'discontinued',
};

/// What a page says about one thing.
class _Thing extends StatelessWidget {
  const _Thing(this.facts, {required this.formats});

  final List<Json> facts;
  final Formats formats;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final name = facts.map((one) => one['about']).nonNulls.firstOrNull;
    String codeOf(Json fact) => '${mapOf(fact['attribute'])['code']}';
    // A name that only repeats the heading over it says nothing, unless it is all that is said.
    final more = [
      for (final fact in facts)
        if (codeOf(fact) != 'name' || fact['value'] != name) fact,
    ];

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (name != null)
            Semantics(
              header: true,
              child: ProseText(isolated('$name'), style: theme.textTheme.titleMedium),
            ),
          for (final fact in more.isEmpty ? facts : more)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 4,
              children: [
                Text(saidOf(strings, fact['attribute']) ?? '', style: theme.textTheme.bodySmall),
                ProseText(
                  isolated(
                    [
                      if (codeOf(fact) == 'availability' && _stock.contains(fact['value']))
                        strings('strategy.presence.stock.${fact['value']}')
                      else ...[
                        fact['value'],
                        fact['currency'] ?? fact['unit'],
                      ],
                    ].nonNulls.where((one) => '$one'.isNotEmpty).join(' '),
                  ),
                  style: theme.textTheme.bodyLarge,
                ),
                ProseText(
                  together(strings, [
                    ?saidOf(strings, fact['nature']),
                    ?saidOf(strings, fact['method']),
                  ]),
                  style: theme.textTheme.bodySmall,
                ),
                if (rowsOf(fact['doubts']) case final doubts when doubts.isNotEmpty)
                  Wrap(
                    spacing: 6,
                    runSpacing: 4,
                    children: [
                      for (final doubt in doubts)
                        StateChip(saidOf(strings, doubt) ?? '', Signal.warning),
                    ],
                  ),
                // The words it was read from, where they are more than the value once more.
                if (fact['excerpt'] case final String words
                    when words.isNotEmpty && words != '${fact['value']}')
                  QuoteText(words),
                for (final other in rowsOf(fact['translations'])) ...[
                  QuoteText('${other['words'] ?? ''}'),
                  ProseText(
                    _t(context, 'page.translatedBy', {
                      'name': isolated('${other['by'] ?? ''}'),
                      'date': other['on'] is String ? formats.date('${other['on']}') : '',
                    }),
                    style: theme.textTheme.bodySmall,
                  ),
                ],
              ],
            ),
        ],
      ),
    );
  }
}
