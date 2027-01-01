/// What is not read now, who stopped it and until when, and the stop itself.
///
/// Every account is a mark in the first piece, and the stop that holds grips into it with the way to let it go on. Where
/// nothing is stopped the brake stands there: from one account to everything, each opens the question already answered.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart' show Decimal;
import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'connect_parts.dart';

class StopsScreen extends StatelessWidget {
  const StopsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.stops',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 6,
          panel: true,
          load: () async {
            final [stops, accounts] = await Future.wait([of.stops(), of.accounts()]);

            return {
              ...stops,
              'accounts': [
                for (final one in rowsOf(accounts['data']))
                  if (one['origin'] != 'file' &&
                      !const {'disconnected', 'retired'}.contains(one['state']))
                    one,
              ],
            };
          },
          builder: (context, now) => _told(context, of, now),
        ),
      ];
    },
  );

  Widget _told(BuildContext context, ConnectRepository of, Json now) {
    final strings = Strings.of(context);
    final accounts = rowsOf(now['accounts']);
    final providers = {
      for (final one in accounts)
        '${mapOf(one['provider'])['key']}': namedOf(strings, one['provider']),
    };
    // For every company there is and every one that comes: whoever administers the platform.
    final mayEverywhere = auth.user?.can('enterprise.administer') ?? false;
    final mayStop = auth.user?.can('enterprise.connect') ?? false;
    final holding = [
      for (final one in rowsOf(now['everywhere']))
        _Holding(
          one,
          strings,
          providers,
          isEverywhere: true,
          goOn: mayEverywhere ? (record) => _goOnEverywhere(strings, of, one, record) : null,
        ),
      for (final one in rowsOf(now['data']))
        _Holding(
          one,
          strings,
          providers,
          goOn: listOf(one['may']).contains('let_go_on')
              ? (record) => _goOn(strings, of, one, record)
              : null,
        ),
    ];
    final brake = [
      if (mayStop)
        for (final (scope, key) in [
          if (accounts.isNotEmpty) ('account', 'account'),
          if (accounts.isNotEmpty) ('provider', 'provider'),
          ('area', 'area'),
          ('company', 'everything'),
        ])
          _stop(
            strings,
            of,
            accounts,
            providers,
            rowsOf(now['areas']),
            scope: scope,
            label: centerSay(strings, 'stops.$key'),
          ),
      if (mayEverywhere) _stopEverywhere(strings, of),
    ];
    final before = rowsOf(now['before']);
    Widget lead(Cuts? grip) => _lead(context, accounts, holding.isEmpty, grip);
    // What holds comes before what can be stopped, and one of the two grips into the lead.
    final next = [
      if (holding.isNotEmpty) (Cuts? grip) => _Holds(holding, grip: grip),
      if (brake.isNotEmpty) (Cuts? grip) => _brake(context, brake, holding.isEmpty, grip),
    ];

    return Sides.led([
      if (next.isNotEmpty && Gripping.isFor(context))
        Gripping(above: lead, below: next.first)
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), if (next.isNotEmpty) next.first(null)],
        ),
      if (next.length > 1) next.last(null),
      if (accounts.isNotEmpty) _accounts(context, accounts, holding.isEmpty),
      if (before.isNotEmpty) _Before(before, providers),
    ]);
  }

  /// Every account as a mark: what is read, what is not, and what nobody can say yet.
  Widget _lead(BuildContext context, List<Json> accounts, bool isNothing, Cuts? grip) {
    final strings = Strings.of(context);
    final looks = [for (final one in accounts) _lookOf(one)]
      ..sort((one, other) => one.index.compareTo(other.index));
    int countOf(_Look look) => looks.where((one) => one == look).length;

    return Tile(
      rank: Rank.lead,
      title: centerSay(strings, 'stops.accounts'),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (isNothing)
              Text(
                centerSay(strings, 'phone.nothingStopped'),
                style: FigureSize.head.words(context),
              ),
            if (accounts.isEmpty)
              Text(centerSay(strings, 'stops.noAccounts'))
            else ...[
              Wrap(
                spacing: Space.two,
                crossAxisAlignment: WrapCrossAlignment.end,
                children: [
                  Digits(
                    Decimal.tryParse(countOf(_Look.read)),
                    style: (isNothing ? FigureSize.high : FigureSize.lead).style(context),
                  ),
                  Padding(
                    padding: const EdgeInsets.only(bottom: Space.one),
                    child: Text(
                      strings.plural('enterprise.center.stops.ofAccounts', accounts.length),
                    ),
                  ),
                ],
              ),
              Semantics(
                label: [
                  for (final look in _Look.values)
                    if (countOf(look) > 0)
                      '${centerSay(strings, 'stops.looks.${look.name}')}: ${countOf(look)}',
                ].join(strings.isArabic ? '، ' : ', '),
                excludeSemantics: true,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.three,
                  children: [
                    Wrap(
                      spacing: Space.two,
                      runSpacing: Space.two,
                      children: [for (final look in looks) _LookMark(look, size: 18)],
                    ),
                    AboveGrip(
                      grip,
                      child: Wrap(
                        spacing: Space.three,
                        runSpacing: Space.one,
                        children: [
                          for (final look in _Look.values)
                            if (countOf(look) > 0)
                              Row(
                                mainAxisSize: MainAxisSize.min,
                                spacing: Space.one,
                                children: [
                                  _LookMark(look),
                                  Flexible(
                                    child: Text(
                                      '${centerSay(strings, 'stops.looks.${look.name}')} ${countOf(look)}',
                                      style: context.type.bodySmall,
                                    ),
                                  ),
                                ],
                              ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  /// What can be stopped, from one account to everything: each opens the question with that already answered.
  Widget _brake(BuildContext context, List<PageAct> brake, bool isFirst, Cuts? grip) => Tile(
    rank: isFirst ? Rank.signal : Rank.usual,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          BesideGrip(grip, child: Headline(centerSay(Strings.of(context), 'stops.stop'))),
          Ways(brake, asRows: true),
        ],
      ),
    ),
  );

  /// What is not read stands first: of a long list the first few are what decides.
  Widget _accounts(BuildContext context, List<Json> accounts, bool isNothing) {
    final strings = Strings.of(context);
    final sorted = [
      for (final look in const [_Look.halted, _Look.unknown, _Look.read])
        ...accounts.where((one) => _lookOf(one) == look),
    ];
    final isHalted = accounts.any((one) => _lookOf(one) == _Look.halted);

    return RowPanel(
      title: centerSay(strings, 'phone.everyAccount'),
      about: isNothing && isHalted ? centerSay(strings, 'stops.notByAStop') : null,
      children: [
        ShortList(first: 6, [
          for (final one in sorted)
            () {
              final open = enterpriseLink(
                context,
                '/enterprise/integrations/accounts/${one['id']}',
                auth: auth,
                filters: filters,
              );
              final look = _lookOf(one);

              return EntryRow(
                key: ValueKey('account.${one['id']}'),
                lead: _LookMark(look),
                name: isolated('${one['name']}'),
                about: namedOf(strings, one['provider']),
                state: look == _Look.read
                    ? null
                    : NewsMark(centerSay(strings, 'stops.looks.${look.name}'), news: News.calm),
                goesOn: open != null,
                onTap: open,
              );
            }(),
        ]),
      ],
    );
  }

  /// What is behind meanwhile is said before it goes on.
  static PageAct _goOn(Strings strings, ConnectRepository of, Json one, String record) {
    var behind = <String>[];

    return askAct(
      centerSay(strings, 'stops.goOn'),
      title: centerSay(strings, 'stops.goOnTitle'),
      record: record,
      about: one['id'],
      head: [
        Builder(
          builder: (_) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [for (final said in behind) ProseText(said)],
          ),
        ),
      ],
      asks: () async {
        behind = [
          for (final its in await of.beforeGoingOn(one))
            if (idOf(its['count']) > 0) wordOf(strings, its, 'label') ?? '',
        ];

        return (_) => [whyAsk(strings)];
      },
      send: (answers) => of.goOn(one, '${answers['why']}'.trim()),
      done: centerSay(strings, 'stops.wentOn'),
    );
  }

  static PageAct _stop(
    Strings strings,
    ConnectRepository of,
    List<Json> accounts,
    Map<String, String> providers,
    List<Json> areas, {
    required String scope,
    required String label,
  }) {
    String t(String key) => centerSay(strings, 'stops.$key');

    return askAct(
      label,
      title: t('stopTitle'),
      about: scope,
      action: t('stop'),
      follows: t('confirm'),
      danger: true,
      held: {'scope': scope},
      mayWait: const {'until'},
      waitsUnder: t('untilHint2'),
      asks: () async =>
          (answers) => [
            FormAsk.choice('scope', t('what'), [
              if (accounts.isNotEmpty) ('account', t('account'), null),
              if (accounts.isNotEmpty) ('provider', t('provider'), null),
              ('area', t('area'), null),
              ('company', t('everything'), null),
            ], required: true),
            if (answers['scope'] == 'account')
              FormAsk.choice('account_id', t('which'), [
                for (final one in accounts) ('${one['id']}', isolated('${one['name']}'), null),
              ], required: true),
            if (answers['scope'] == 'provider')
              FormAsk.choice('provider', t('which'), [
                for (final MapEntry(:key, :value) in providers.entries) (key, value, null),
              ], required: true),
            if (answers['scope'] == 'area')
              FormAsk.choice('area', t('which'), [
                for (final one in areas) ('${one['code']}', told(strings, one), null),
              ], required: true),
            whyAsk(strings),
            FormAsk.day('until', centerSay(strings, 'until'), hint: t('untilHint')),
          ],
      send: (answers) => of.stop({
        'scope': answers['scope'],
        if (answers['scope'] == 'account') 'account_id': answers['account_id'],
        if (answers['scope'] == 'provider') 'provider': answers['provider'],
        if (answers['scope'] == 'area') 'area': answers['area'],
        'why': '${answers['why']}'.trim(),
        // Of a day the whole of it is meant.
        'until': ?_untilIn(answers),
      }),
      done: t('stopped'),
    );
  }

  static String? _untilIn(Json answers) => '${answers['until'] ?? ''}'.isEmpty
      ? null
      : DateTime.parse('${answers['until']}T23:59:00').toUtc().toIso8601String();

  /// Of a provider this company need not have: all there are can be named.
  static PageAct _stopEverywhere(Strings strings, ConnectRepository of) {
    String t(String key) => centerSay(strings, 'stops.$key');

    return askAct(
      t('stopEvery'),
      title: t('stopEveryTitle'),
      follows: t('confirmEvery'),
      danger: true,
      mayWait: const {'until'},
      waitsUnder: t('untilHint2'),
      asks: () async {
        final connectors = rowsOf((await of.connectors())['data']);

        return (answers) => [
          FormAsk.choice('scope', t('what'), [
            ('provider', t('provider'), null),
            ('everything', t('every'), null),
          ], required: true),
          if (answers['scope'] == 'provider')
            FormAsk.choice('provider', t('which'), [
              for (final one in connectors) ('${one['key']}', namedOf(strings, one), null),
            ], required: true),
          whyAsk(strings),
          FormAsk.day('until', centerSay(strings, 'until'), hint: t('untilHint')),
        ];
      },
      send: (answers) => of.stopEverywhere({
        if (answers['scope'] == 'provider') 'provider': answers['provider'],
        'why': '${answers['why']}'.trim(),
        'until': ?_untilIn(answers),
      }),
      done: t('stoppedEvery'),
    );
  }

  static PageAct _goOnEverywhere(Strings strings, ConnectRepository of, Json one, String about) {
    String t(String key) => centerSay(strings, 'stops.$key');

    return askAct(
      t('goOn'),
      title: t('goOnEveryTitle'),
      body: '$about. ${t('goOnEverySays')}',
      about: about,
      asks: () async =>
          (_) => const <FormAsk>[],
      send: (_) => of.goOnEverywhere(one['provider']),
      done: t('wentOnEvery'),
    );
  }
}

/// How an account stands, as the server says it, whoever or whatever stopped it.
enum _Look { read, halted, unknown }

_Look _lookOf(Json account) => switch (mapOf(account['stands'])['code']) {
  'halted' => _Look.halted,
  'unknown' => _Look.unknown,
  _ => _Look.read,
};

class _LookMark extends StatelessWidget {
  const _LookMark(this.look, {this.size = 10});

  final _Look look;
  final double size;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: size,
    child: DecoratedBox(
      decoration: switch (look) {
        _Look.read => bead(context, context.hues.teal.hue),
        _Look.halted => bead(context, null, edge: context.hues.coral.hue, width: size / 3.4),
        _Look.unknown => bead(context, null),
      },
    ),
  );
}

/// What was stopped by its own name, and how much that is: an account, a provider, an area, everything.
(String, String?) _calledOf(Strings strings, Map<String, String> providers, Json one) {
  final scope = told(strings, one['scope']);
  final name = one['account'] != null
      ? isolated('${mapOf(one['account'])['name']}')
      : one['area'] != null
      ? told(strings, one['area'])
      : one['provider'] != null
      ? providers['${one['provider']}'] ?? '${one['provider']}'
      : null;

  return (name ?? scope, name == null ? null : scope);
}

String _lasts(Strings strings, Object? from, DateTime to) {
  final days = to.difference(DateTime.parse('$from')).inDays;

  return days < 1
      ? centerSay(strings, 'stops.underADay')
      : strings.plural('enterprise.center.stops.daysN', days);
}

String _byWhom(Strings strings, Formats formats, Object? who, Object? when) {
  final at = isolated(formats.dateTime('$when'));

  return who == null
      ? centerSay(strings, 'stops.byNobody', {'at': at})
      : centerSay(strings, 'stops.by', {'name': isolated('${mapOf(who)['name']}'), 'at': at});
}

/// A stop that holds, with the way to let it go on where that is the reader's.
class _Holding {
  _Holding(
    this.one,
    Strings strings,
    Map<String, String> providers, {
    this.isEverywhere = false,
    PageAct Function(String record)? goOn,
  }) : called = _calledOf(strings, providers, one),
       goOn = goOn?.call(switch (_calledOf(strings, providers, one)) {
         (final name, null) => name,
         (final name, final scope?) => '$scope: $name',
       });

  final Json one;
  final (String, String?) called;
  final bool isEverywhere;
  final PageAct? goOn;
}

class _Holds extends StatelessWidget {
  const _Holds(this.all, {this.grip});

  final List<_Holding> all;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isMine = all.any((one) => one.goOn != null);

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      block: isMine ? null : (hues) => hues.coral,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            BesideGrip(grip, child: Headline(centerSay(strings, 'stops.now'))),
            for (final one in all) _hold(context, one),
          ],
        ),
      ),
    );
  }

  Widget _hold(BuildContext context, _Holding it) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final one = it.one;
    final from = one['stopped_at'] ?? one['since'];
    final (name, scope) = it.called;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            Expanded(child: Text(name, style: FigureSize.head.words(context))),
            Text(_lasts(strings, from, DateTime.now()), style: context.type.titleMedium),
          ],
        ),
        if (it.isEverywhere)
          Text(centerSay(strings, 'stops.everywhere'))
        else if (scope != null)
          Text(scope),
        if ('${one['why'] ?? ''}'.isNotEmpty) Text(isolated('${one['why']}')),
        Text(_byWhom(strings, formats, one['stopped_by'], from), style: context.type.bodySmall),
        Text(
          one['until'] != null
              ? centerSay(strings, 'stops.untilAt', {
                  'at': isolated(formats.dateTime('${one['until']}')),
                })
              : it.isEverywhere && it.goOn == null
              ? centerSay(strings, 'stops.everywhereSays')
              : centerSay(strings, 'stops.untilHint2'),
          style: context.type.bodySmall,
        ),
        // Before its day comes it is not this reader's to lift, and who can is said as well.
        if (one['until'] != null && it.isEverywhere && it.goOn == null)
          Text(centerSay(strings, 'stops.everywhereSays'), style: context.type.bodySmall),
        if (it.goOn case final goOn?)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: ActBar(first: goOn),
          ),
      ],
    );
  }
}

/// What was stopped before, each stop as long as it lasted on one line of days that ends today.
class _Before extends StatelessWidget {
  const _Before(this.all, this.providers);

  final List<Json> all;
  final Map<String, String> providers;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    DateTime at(Object? moment) => DateTime.parse('$moment');
    final first = [for (final one in all) at(one['stopped_at'])]
        .reduce((one, other) => one.isBefore(other) ? one : other);
    final now = DateTime.now();
    final whole = now.difference(first).inMinutes.clamp(1, 1 << 40);

    return RowPanel(
      title: centerSay(strings, 'stops.before'),
      children: [
        for (final one in all)
          () {
            final (name, scope) = _calledOf(strings, providers, one);
            final (from, to) = (at(one['stopped_at']), at(one['lifted_at']));

            return FoldRow(
              key: ValueKey('before.${one['id']}'),
              name: name,
              about: scope,
              figureText: isolated(_lasts(strings, one['stopped_at'], to)),
              beneath: _Lasted(
                start: from.difference(first).inMinutes / whole,
                long: to.difference(from).inMinutes / whole,
              ),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  if ('${one['why'] ?? ''}'.isNotEmpty) Text(isolated('${one['why']}')),
                  Text(
                    _byWhom(strings, formats, one['stopped_by'], one['stopped_at']),
                    style: context.type.bodySmall,
                  ),
                  Text(
                    centerSay(strings, 'stops.lifted', {
                      'at': isolated(formats.dateTime('${one['lifted_at']}')),
                      'name': isolated('${mapOf(one['lifted_by'])['name'] ?? ''}'),
                      'why': isolated('${one['lifted_why'] ?? ''}'),
                    }),
                    style: context.type.bodySmall,
                  ),
                ],
              ),
            );
          }(),
        ExcludeSemantics(
          child: Directionality(
            textDirection: TextDirection.ltr,
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                for (final said in [
                  formats.date(first.toIso8601String()),
                  centerSay(strings, 'stops.today'),
                ])
                  Text(
                    said,
                    textDirection: Directionality.of(context),
                    style: context.type.bodySmall,
                  ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

/// How long one stop lasted, on the days since the first of them, from left to right in both languages.
class _Lasted extends StatelessWidget {
  const _Lasted({required this.start, required this.long});

  final double start;
  final double long;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final width = (room.maxWidth * long).clamp(6.0, room.maxWidth);

      return SizedBox(
        height: 8,
        child: Stack(
          textDirection: TextDirection.ltr,
          children: [
            Positioned.fill(child: DecoratedBox(decoration: bead(context, null))),
            Positioned(
              left: (room.maxWidth * start).clamp(0.0, room.maxWidth - width),
              width: width,
              top: 0,
              bottom: 0,
              child: DecoratedBox(decoration: bead(context, context.hues.coral.hue)),
            ),
          ],
        ),
      );
    },
  );
}
