/// How long what came from the providers is kept, kind by kind, and the forgetting of one person who asks for it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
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

class KeepingScreen extends StatelessWidget {
  const KeepingScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.keeping',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final formats = formatsOf(context);
      final of = ConnectRepository(subject.desk);
      String t(String key, [Map<String, Object?>? args]) =>
          centerSay(strings, 'keeping.$key', args);
      String whose(Json row) => row['whose'] != null && row['whose'] != 'company'
          ? t('byRule')
          : row['chosen_by'] == null
          ? t('usual')
          : t('chosen', {
              'name': isolated('${row['chosen_by']}'),
              'at': isolated(formats.dateTime('${row['chosen_at']}')),
            });

      return [
        ProseText(t('subtitle')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 10,
          load: of.keeping,
          builder: (context, now) => RowsCard(
            title: t('what'),
            rows: [
              for (final row in rowsOf(now['data']))
                RowTile(
                  title: namedOf(strings, row),
                  lines: [
                    row['days'] == null
                        ? t('forever')
                        : strings.plural('enterprise.center.keeping.daysN', idOf(row['days'])),
                    whose(row),
                  ],
                  acts: [
                    askAct(
                      t('change'),
                      title: t('changeTitle', {'what': namedOf(strings, row)}),
                      body: t('shorter'),
                      action: centerSay(strings, 'steps.save'),
                      danger: true,
                      held: {'days': '${row['chosen'] ?? ''}'},
                      asks: () async =>
                          (_) => [
                            FormAsk.words(
                              'days',
                              t('daysLabel'),
                              hint: t('daysHint'),
                              number: true,
                            ),
                            whyAsk(strings),
                          ],
                      send: (answers) => of.keep(
                        row,
                        int.tryParse('${answers['days'] ?? ''}'),
                        '${answers['why']}'.trim(),
                      ),
                      done: t('changed'),
                    ),
                  ],
                ),
            ],
          ),
        ),
        RowsCard(
          title: t('forgetTitle'),
          head: [ProseText(t('forgetSays'))],
          foot: [ActBar(first: _forget(strings, of))],
        ),
      ];
    },
  );

  static PageAct _forget(Strings strings, ConnectRepository of) {
    String t(String key) => centerSay(strings, 'keeping.$key');

    return askAct(
      t('forget'),
      title: t('forgetTitle'),
      body: '${t('forgetSays')} ${t('forgetWarns')}',
      danger: true,
      // Whom it was asked for stands in no form afterwards.
      goesOn: true,
      asks: () async =>
          (_) => [
            FormAsk.choice('kind', t('kind'), [
              for (final kind in const ['email', 'phone', 'account', 'number'])
                (kind, t('kinds.$kind'), null),
            ], required: true),
            FormAsk.words('value', t('value'), required: true),
          ],
      send: (answers) => of.forget('${answers['kind']}', '${answers['value']}'.trim()),
      done: centerSay(strings, 'phone.forgotten'),
    );
  }
}
