/// What each kind of event sets off in a company, and the choice of whoever administers the center.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/hub_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import 'hub_parts.dart';

class FollowsScreen extends StatelessWidget {
  const FollowsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.follows',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final hub = HubRepository(subject.desk);

      return [
        ProseText(hubSay(strings, 'rules.subtitle')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 8,
          load: hub.follows,
          builder: (context, now) => RowsCard(
            title: hubSay(strings, 'pages.follows'),
            rows: [for (final row in rowsOf(now['data'])) _tile(strings, hub, now, row)],
          ),
        ),
      ];
    },
  );

  Widget _tile(Strings strings, HubRepository hub, Json now, Json row) {
    String t(String key, [Map<String, Object?>? args]) => hubSay(strings, 'rules.$key', args);
    final choices = choicesOf(strings, rowsOf(now['choices']));
    final severities = choicesOf(strings, rowsOf(now['severities']));
    final follows = [
      for (final one in choices)
        if (listOf(row['follows']).contains(one.$1)) one,
    ];
    final (code, kind) = (codeOf(row['type']), told(strings, row['type']));
    final (isChosen, mayChoose) = (row['is_chosen'] == true, listOf(now['may']).contains('choose'));

    return RowTile(
      title: kind,
      lines: [
        if (follows.isEmpty)
          t('nothing')
        else ...[
          for (final one in follows) one.$2,
          '${t('from')}: ${severities.where((one) => one.$1 == row['from']).firstOrNull?.$2 ?? ''}',
        ],
        t(isChosen ? 'chosen' : 'usual'),
      ],
      acts: [
        if (mayChoose)
          askAct(
            t('change'),
            title: t('title', {'what': kind}),
            action: t('save'),
            about: kind,
            held: {'follows': follows, 'from': row['from']},
            asks: () async =>
                (_) => [
                  severalAsk('follows', t('pick'), choices),
                  FormAsk.choice(
                    'from',
                    t('from'),
                    severities,
                    hint: t('fromHint'),
                    required: true,
                  ),
                ],
            send: (answers) => hub.choose(code, [
              for (final one in (answers['follows'] as List?) ?? const <Choice>[])
                (one as Choice).$1,
            ], answers['from'] as String?),
            done: t('saved'),
          ),
        if (mayChoose && isChosen)
          askAct(
            t('back'),
            title: t('title', {'what': kind}),
            body: t('backMeans'),
            about: kind,
            asks: () async =>
                (_) => const <FormAsk>[],
            send: (_) => hub.choose(code, null),
            done: t('saved'),
          ),
      ],
    );
  }
}
