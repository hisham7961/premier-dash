/// What reads nothing now because somebody stopped it, and the stop itself.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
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
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);

      return [
        ProseText(centerSay(Strings.of(context), 'stops.subtitle')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 4,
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
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'stops.$key', args);
    String at(Object? moment) => isolated(formats.dateTime('$moment'));
    final accounts = rowsOf(now['accounts']);
    final providers = {
      for (final one in accounts)
        '${mapOf(one['provider'])['key']}': namedOf(strings, one['provider']),
    };
    String about(Json one) => [
      told(strings, one['scope']),
      if (one['account'] != null)
        isolated('${mapOf(one['account'])['name']}')
      else if (one['area'] != null)
        told(strings, one['area'])
      else if (one['provider'] != null)
        providers['${one['provider']}'] ?? '${one['provider']}',
    ].join(': ');
    String by(Json one, String who, Object? when) => one[who] == null
        ? t('byNobody', {'at': at(when)})
        : t('by', {'name': isolated('${mapOf(one[who])['name']}'), 'at': at(when)});
    final mayStop = auth.user?.can('enterprise.connect') ?? false;
    // For every company there is and every one that comes: whoever administers the platform.
    final mayEverywhere = auth.user?.can('enterprise.administer') ?? false;
    final (every, stopped, before) = (
      rowsOf(now['everywhere']),
      rowsOf(now['data']),
      rowsOf(now['before']),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (every.isNotEmpty)
          RowsCard(
            title: t('everywhere'),
            note: mayEverywhere ? null : t('everywhereSays'),
            rows: [
              for (final one in every)
                RowTile(
                  title: about(one),
                  lines: [
                    t('byNobody', {'at': at(one['since'])}),
                    if (one['until'] != null) t('untilAt', {'at': at(one['until'])}),
                  ],
                  acts: [if (mayEverywhere) _goOnEverywhere(strings, of, one, about(one))],
                ),
            ],
          ),
        RowsCard(
          title: t('now'),
          rows: [
            for (final one in stopped)
              RowTile(
                title: about(one),
                lines: [
                  by(one, 'stopped_by', one['stopped_at']),
                  if (one['until'] != null) t('untilAt', {'at': at(one['until'])}),
                  '${one['why'] ?? ''}',
                ],
                acts: [
                  if (listOf(one['may']).contains('let_go_on')) _goOn(strings, of, one, about(one)),
                ],
              ),
          ],
          foot: [
            if (mayStop || mayEverywhere)
              ActBar(
                first: mayStop
                    ? _stop(strings, of, accounts, providers, rowsOf(now['areas']))
                    : null,
                others: [if (mayEverywhere) _stopEverywhere(strings, of)],
              ),
          ],
          empty: t('nothing'),
        ),
        if (before.isNotEmpty)
          RowsCard(
            title: t('before'),
            rows: [
              for (final one in before)
                RowTile(
                  quiet: true,
                  title: about(one),
                  lines: [
                    by(one, 'stopped_by', one['stopped_at']),
                    t('lifted', {
                      'at': at(one['lifted_at']),
                      'name': isolated('${mapOf(one['lifted_by'])['name'] ?? ''}'),
                      'why': '${one['lifted_why'] ?? ''}',
                    }),
                  ],
                ),
            ],
          ),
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
    List<Json> areas,
  ) {
    String t(String key) => centerSay(strings, 'stops.$key');

    return askAct(
      t('stop'),
      title: t('stopTitle'),
      body: t('confirm'),
      danger: true,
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
            FormAsk.day('until', centerSay(strings, 'until'), hint: t('untilHint')),
            whyAsk(strings),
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
      body: t('confirmEvery'),
      danger: true,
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
          FormAsk.day('until', centerSay(strings, 'until'), hint: t('untilHint')),
          whyAsk(strings),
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
