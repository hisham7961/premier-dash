/// How the public web is read: the ways to it, the lists, each site and each page that was read.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/strategy/sources_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/own_page.dart' show ClosedSection;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../know/brands_drawn.dart' show leading;
import '../parts/charts.dart';
import '../parts/listing.dart';
import '../parts/reads_under.dart';
import '../parts/said.dart';
import '../parts/statement.dart' show AddressLine;
import '../parts/words.dart' show PartsBelow;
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

String? _orNone(String words) => words.isEmpty ? null : words;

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
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final repository = WebSourcesRepository(subject.desk);

      return [
        Sides.led([
          AsyncSection<Json>(
            load: repository.sources,
            rows: 8,
            shape: const LeadShape(),
            builder: (context, now) => _Sources(now, repository: repository),
          ),
          ClosedSection(auth: widget.auth, page: 'strategy.sources', part: 'sites'),
          if (widget.auth.user?.closedPart('strategy.sources', 'sites') == null)
            if (widget.auth.user?.can('strategy.manage_research') == true)
              _sites(context, repository),
          RowPanel(
            children: [
              FoldRow(
                name: _t(context, 'never.title'),
                within: (context) => ProseText(_t(context, 'never.body')),
              ),
            ],
          ),
        ]),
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
          together: (rows, _) => RowPanel(children: [for (final one in rows) _site(context, one)]),
          row: (one) => _site(context, one),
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

  Widget _site(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final (went, wrong) = (one['last_success_at'], one['last_error_at']);
    final isTroubled = wrong is String && (went is! String || wrong.compareTo(went) > 0);

    final standing = mapOf(one['standing'])['code'];
    final isRead = standing == 'open';
    final hasPages = one['pages'] != 0;

    return EntryRow(
      name: isolated('${one['host']}'),
      lead: Door.small(
        !isRead
            ? Visit.held
            : isTroubled
            ? Visit.shut
            : hasPages
            ? Visit.open
            : Visit.never,
      ),
      // That a site is read is the usual case: only another one is said.
      state: isRead
          ? null
          : NewsMark(
              saidOf(strings, one['standing']) ?? '',
              news: standing == 'paused' ? News.watch : News.calm,
            ),
      about: hasPages
          ? _t(context, 'sites.readLast', {
              'pages': strings.plural(
                'strategy.fetch.sites.pages',
                (one['pages'] as num?)?.toInt() ?? 0,
              ),
              // A row in a list says its day without the year that everybody knows.
              'date': went is String
                  ? formatsOf(context).momentInList(went)
                  : amidLine(_t(context, 'neverYet')),
            })
          : _t(context, 'sites.notRead'),
      beneath: switch ([
        if (isTroubled) ?saidOf(strings, one['last_error']),
        ?_orNone(
          together(strings, [
            if (mapOf(one['kind'])['code'] != 'unknown') saidOf(strings, one['kind']),
            if (one['publisher'] case final String name) isolated(name),
          ]),
        ),
      ]) {
        [] => null,
        // Under the name, beside the door.
        final lines => Padding(
          padding: const EdgeInsetsDirectional.only(start: 18 + Space.three),
          child: PartsBelow(spacing: 0, [
            for (final line in lines) ProseText(line, style: context.type.bodySmall),
          ]),
        ),
      },
      goesOn: true,
      onTap: centerTap(
        context,
        '/strategy/sources/sites/${one['id']}',
        auth: widget.auth,
        filters: widget.filters,
      ),
    );
  }
}

/// How the web is read, as it stands now: the ways and what came in by them, what holds one of them up, and each way
/// and each list with what can be done to it.
class _Sources extends StatefulWidget {
  const _Sources(this.now, {required this.repository});

  final Json now;
  final WebSourcesRepository repository;

  @override
  State<_Sources> createState() => _SourcesState();
}

class _SourcesState extends State<_Sources> with ReadsUnder {
  Json get now => widget.now;

  bool get mayManage => now['may_manage'] == true;
  bool get isAllowed => now['is_allowed_here'] == true;
  bool get isPaused => now['is_paused'] == true;

  Road _roadOf(Json way) => switch (way['state']) {
    'not_ready' => Road.broken,
    'off' => Road.off,
    _ => !isAllowed || isPaused || way['is_held'] == true ? Road.held : Road.ready,
  };

  @override
  Widget build(BuildContext context) {
    final all = rowsOf(now['adapters']);
    // In the order they are asked: what costs money comes after what does not.
    final ways = [
      for (final isPaid in const [false, true])
        for (final way in all)
          if ((way['is_paid'] == true) == isPaid) way,
    ];
    final broken = [
      for (final way in ways)
        if (_roadOf(way) == Road.broken) way,
    ];
    final asks = !isAllowed || isPaused || broken.isNotEmpty;

    return PartsBelow([
      leading(
        context,
        (grip) => _WaysLead(
          ways,
          roads: [for (final way in ways) _roadOf(way)],
          counts: mapOf(now['counts']),
          chosen: part,
          onChoose: choose,
          onRead: read,
          grip: grip,
        ),
        (grip) => asks ? _wants(broken, grip) : _reading(context, grip),
      ),
      if (asks) _reading(context, null),
      RowPanel(
        title: _t(context, 'ways.each'),
        about: _t(context, 'ways.subtitle'),
        children: [
          for (final way in ways)
            KeyedSubtree(
              key: keyOf('${way['key']}'),
              child: _Way(
                way,
                key: ValueKey((way['key'], open == way['key'])),
                services: rowsOf(now['services']),
                repository: widget.repository,
                mayManage: mayManage,
                isOpen: open == way['key'],
              ),
            ),
        ],
      ),
      _Lists(now, repository: widget.repository),
    ]);
  }

  /// What keeps the web from being read: all of it before one way. On the signal only where this reader can do
  /// something about it here.
  Widget _wants(List<Json> broken, Cuts? grip) {
    final isHeld = !isAllowed || isPaused;
    final first = broken.firstOrNull;
    final act = !mayManage || !isAllowed
        ? null
        : isPaused
        ? PageAct(_t(context, 'resume'), (_) async {
            await widget.repository.pause(isPaused: false);

            return null;
          })
        : first?['key'] == 'browser' && first?['is_on'] == true
        ? _looksAgain(context, widget.repository)
        : null;

    return Tile(
      rank: act == null ? Rank.usual : Rank.signal,
      block: act == null ? (hues) => hues.coral : null,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(
            grip,
            child: Text(
              _t(context, isHeld ? 'isHeld' : 'ways.states.not_ready'),
              style: context.type.titleSmall,
            ),
          ),
          if (isHeld)
            _large(context, _t(context, isAllowed ? 'isHeldNote' : 'notAllowedNote'))
          else if (first != null) ...[
            _large(context, _t(context, 'ways.${first['key']}.name')),
            if (saidOf(Strings.of(context), first['reason']) case final why?) ProseText(why),
          ],
          if (act != null) ActBar(first: act),
          for (final way in isHeld ? broken : broken.skip(1))
            EntryRow(
              name: _t(context, 'ways.${way['key']}.name'),
              about: saidOf(Strings.of(context), way['reason']),
              goesOn: true,
              onTap: () => read('${way['key']}'),
            ),
        ]),
      ),
    );
  }

  static Widget _large(BuildContext context, String words) => MediaQuery.withClampedTextScaling(
    maxScaleFactor: 1.25,
    child: ProseText(words, style: context.type.titleLarge),
  );

  /// What was asked of the sites lately, and the one press that holds all of it.
  Widget _reading(BuildContext context, Cuts? grip) {
    final isRead = isAllowed && !isPaused;
    final counts = mapOf(now['counts']);

    return Tile(
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          if (isRead)
            BesideGrip(grip, child: Text(_t(context, 'isRead'), style: context.type.titleSmall)),
          if (isRead) ProseText(_t(context, 'isReadNote'), style: context.type.bodySmall),
          _Counted([
            for (final key in const ['visits_in_a_day', 'resting', 'closed'])
              (Decimal.tryParse(counts[key]), _t(context, 'counts.$key')),
          ]),
          if (isRead && mayManage)
            ActBar(
              firm: false,
              first: PageAct(_t(context, 'pause'), (_) async {
                await widget.repository.pause(isPaused: true);

                return null;
              }),
            ),
        ]),
      ),
    );
  }
}

PageAct _looksAgain(BuildContext context, WebSourcesRepository repository) =>
    PageAct(_t(context, 'ways.look'), (context) async {
      final done = _t(context, 'ways.lookedAt');
      await repository.lookAtTheBrowser();

      return done;
    });

/// Counts beside each other, each over what it counts. Large letters set two in a line.
class _Counted extends StatelessWidget {
  const _Counted(this.counts);

  final List<(Decimal?, String)> counts;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, box) {
      final across = MediaQuery.textScalerOf(context).scale(1) > 1.2 ? 2 : counts.length;
      final wide = (box.maxWidth - Space.three * (across - 1)) / across;

      return Wrap(
        spacing: Space.three,
        runSpacing: Space.three,
        children: [
          for (final (count, name) in counts)
            SizedBox(
              width: wide,
              child: PartsBelow(spacing: 0, [
                if (count == null)
                  Text(
                    Strings.of(context)('strategy.parts.notKnown'),
                    style: context.type.titleSmall,
                  )
                else
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Digits(count, style: FigureSize.head.style(context)),
                  ),
                Text(name, style: context.type.bodySmall),
              ]),
            ),
        ],
      );
    },
  );
}

/// The ways to the web, drawn, and under the stream they run together into what was read by them.
class _WaysLead extends StatelessWidget {
  const _WaysLead(
    this.ways, {
    required this.roads,
    required this.counts,
    required this.chosen,
    required this.onChoose,
    required this.onRead,
    this.grip,
  });

  final List<Json> ways;
  final List<Road> roads;
  final Json counts;
  final String? chosen;
  final ValueChanged<String> onChoose;
  final ValueChanged<String> onRead;
  final Cuts? grip;

  String _stands(BuildContext context, int index) => _t(
    context,
    'ways.states.${switch (roads[index]) {
      Road.ready => 'ready',
      Road.broken => 'not_ready',
      Road.off => 'off',
      Road.held => 'held',
    }}',
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final named = ways.indexWhere((way) => way['key'] == chosen);
    final at = named < 0 ? 0 : named;
    final figures = _Counted([
      for (final key in const ['pages', 'hosts'])
        (Decimal.tryParse(counts[key]), _t(context, 'counts.$key')),
    ]);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: _t(context, 'ways.title'),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          if (ways.isNotEmpty) ...[
            _chosen(context, strings, at),
            WebWays(
              roads,
              free: ways.where((way) => way['is_paid'] != true).length,
              names: (_t(context, 'costsNothing'), _t(context, 'costs')),
              says: [
                for (final (index, way) in ways.indexed)
                  '${_t(context, 'ways.${way['key']}.name')}: ${_stands(context, index)}',
              ].join(strings.isArabic ? '، ' : ', '),
              chosen: at,
              onChoose: (index) => onChoose('${ways[index]['key']}'),
            ),
          ],
          if (grip == null) figures else AboveGrip(grip, child: figures),
        ]),
      ),
    );
  }

  Widget _chosen(BuildContext context, Strings strings, int at) {
    final way = ways[at];
    final name = _t(context, 'ways.${way['key']}.name');

    return Semantics(
      button: true,
      label: strings('strategy.phone.fetch.readWay', {'way': name}),
      child: InkWell(
        onTap: () => onRead('${way['key']}'),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Row(
            spacing: Space.two,
            children: [
              Expanded(
                child: PartsBelow(spacing: 0, [
                  Text(name, style: context.type.titleMedium),
                  Text(_stands(context, at), style: context.type.bodySmall),
                ]),
              ),
              Icon(Signs.down, size: 18, color: context.shades.text3),
            ],
          ),
        ),
      ),
    );
  }
}

/// One way to the web: what it does, how it stands, and what it costs.
class _Way extends StatelessWidget {
  const _Way(
    this.way, {
    super.key,
    required this.services,
    required this.repository,
    required this.mayManage,
    required this.isOpen,
  });

  final Json way;
  final List<Json> services;
  final WebSourcesRepository repository;
  final bool mayManage;
  final bool isOpen;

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
      if (key == 'browser' && isOn) _looksAgain(context, repository),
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

    return FoldRow(
      name: _t(context, 'ways.$key.name'),
      isOpen: isOpen,
      // That a way is ready is the usual case.
      state: isHeld
          ? NewsMark(_t(context, 'ways.states.held'), news: News.watch)
          : state == 'not_ready'
          ? NewsMark(_t(context, 'ways.states.not_ready'), news: News.critical)
          : null,
      about: _orNone(
        together(strings, [
          if (state == 'off') _t(context, 'ways.states.off'),
          // What nearly all of them cost is said once, over the ways that are drawn.
          if (way['is_paid'] == true)
            state == 'off' ? amidLine(_t(context, 'costs')) : _t(context, 'costs'),
        ]),
      ),
      within: (context) => PartsBelow(spacing: Space.three, [
        ProseText(_t(context, 'ways.$key.does')),
        if (state == 'not_ready')
          if (saidOf(strings, way['reason']) case final why?) ProseText(why),
        Pairs([
          for (final (label, value) in facts)
            if (value != null) (_t(context, label), value),
        ]),
        if (terms case final String address)
          PartsBelow(spacing: 0, [
            Text(_t(context, 'ways.terms'), style: context.type.bodySmall),
            AddressLine(address),
          ]),
        if (acts.isNotEmpty) ActBar(firm: false, first: acts.first, others: acts.sublist(1)),
      ]),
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
    Widget? found(Json list) => list['finds'] == 'official'
        ? Text(_t(context, 'lists.found.official'), style: context.type.bodySmall)
        : null;
    String about(Json list) => together(strings, [
      if (list['is_on'] == false)
        _t(context, 'lists.off')
      // The day it was read says that it is looked through. Before that day only the word does.
      else if (list['is_on'] == true && list['read_at'] == null)
        _t(context, 'lists.on'),
      list['is_on'] == false
          ? amidLine(_t(context, 'lists.kinds.${list['kind']}'))
          : _t(context, 'lists.kinds.${list['kind']}'),
      // An open search has a place for the words in its address. Whose it is says more than that.
      isolated(
        list['kind'] == 'open_search'
            ? Uri.parse('${list['address']}'.split('?').first).host
            : '${list['address']}',
      ),
      if (_at(context, list['read_at']) case final date?)
        _t(context, 'lists.readAt', {'date': date}),
      saidOf(strings, list['reason']),
    ]);
    final lists = rowsOf(now['lists']);

    return PartsBelow([
      RowPanel(
        title: _t(context, 'lists.title'),
        about: _t(context, lists.isEmpty ? 'lists.none' : 'lists.subtitle'),
        foot: mayManage
            ? ProseText(_t(context, 'phone.onTheWeb'), style: context.type.bodySmall)
            : null,
        children: [
          for (final list in lists)
            if (mayManage)
              FoldRow(
                name: isolated('${list['name']}'),
                about: about(list),
                beneath: found(list),
                within: (context) => _acts(context, list),
              )
            else
              EntryRow(name: isolated('${list['name']}'), about: about(list), beneath: found(list)),
        ],
      ),
      if (mayManage && known.isNotEmpty)
        RowPanel(
          title: _t(context, 'lists.known'),
          children: [
            for (final list in known)
              PartsBelow(spacing: Space.two, [
                EntryRow(
                  name: isolated('${list['name']}'),
                  about: about(list),
                  beneath: found(list),
                ),
                ActBar(
                  firm: false,
                  first: PageAct(_t(context, 'lists.take'), (_) async {
                    await repository.takeList(list);

                    return null;
                  }),
                ),
              ]),
          ],
        ),
    ]);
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
