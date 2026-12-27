/// The servers of the company's own that may be asked, each named by one person and approved by another.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import 'connect_parts.dart';

class HostsScreen extends StatelessWidget {
  const HostsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.hosts',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final formats = formatsOf(context);
      final of = ConnectRepository(subject.desk);
      String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'hosts.$key', args);
      String said(String how, Object? who, Object? at) =>
          t(how, {'name': isolated('$who'), 'at': isolated(formats.dateTime('$at'))});

      return [
        ProseText(t('subtitle')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 4,
          load: of.hosts,
          builder: (context, now) => RowsCard(
            title: centerSay(strings, 'pages.hosts'),
            rows: [
              for (final host in rowsOf(now['data']))
                RowTile(
                  title: isolated('${host['host']}'),
                  chips: [
                    StateChip(
                      wordOf(strings, host, 'state_label') ?? '',
                      _look['${host['state']}'] ?? Signal.none,
                    ),
                  ],
                  lines: [
                    if (host['why'] != null) '${host['why']}',
                    if (host['asked_by'] != null) said('by', host['asked_by'], host['asked_at']),
                    if (host['decided_by'] != null)
                      said('decided', host['decided_by'], host['decided_at']),
                  ],
                  acts: [
                    for (final (key, act, done, body) in const [
                      ('approve', 'approve', 'approved', 'approveSays'),
                      ('refuse', 'decline', 'declined', null),
                    ])
                      if (listOf(host['may']).contains(key))
                        sureAct(
                          t(act),
                          title: isolated('${host['host']}'),
                          body: body == null
                              ? null
                              : t(body, {'host': isolated('${host['host']}')}),
                          about: '$act${host['id']}',
                          send: () => of.decideHost(host, approve: key == 'approve'),
                          done: t(done),
                        ),
                    if (listOf(host['may']).contains('take_back'))
                      sureAct(
                        t('drop'),
                        title: t('dropTitle', {'host': isolated('${host['host']}')}),
                        body: t('dropSays'),
                        danger: true,
                        about: host['id'],
                        send: () => of.dropHost(host),
                        done: t('dropped'),
                      ),
                  ],
                ),
            ],
            foot: [
              if (auth.user?.can('enterprise.connect') ?? false)
                ActBar(
                  first: askAct(
                    t('name'),
                    title: t('nameTitle'),
                    asks: () async =>
                        (_) => [
                          FormAsk.words('host', t('host'), hint: t('hostHint'), required: true),
                          FormAsk.words('why', t('why'), required: true, lines: 3),
                        ],
                    send: (answers) =>
                        of.nameHost('${answers['host']}'.trim(), '${answers['why']}'.trim()),
                    done: t('asked'),
                  ),
                ),
            ],
            empty: t('none'),
          ),
        ),
      ];
    },
  );

  static const _look = {'asked': Signal.warning, 'approved': Signal.positive};
}
