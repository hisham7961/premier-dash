/// One event from the message or the reading it came by to what came of it, and every time it was played again.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/hub_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../enterprise_page.dart';
import 'hub_parts.dart';

class EventScreen extends StatelessWidget {
  const EventScreen(this.event, {super.key, required this.auth, required this.filters});

  final int event;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.event',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final hub = HubRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$event'),
          rows: 8,
          load: () => hub.event(event),
          builder: (context, one) => _Trace(one, hub: hub),
        ),
      ];
    },
  );
}

class _Trace extends StatelessWidget {
  const _Trace(this.event, {required this.hub});

  final Json event;
  final HubRepository hub;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => hubSay(strings, key, args);
    String at(Object? moment) => isolated(formats.dateTime('$moment'));
    final message = mapOrNull(event['message']);
    final (turns, facts, again) = (
      rowsOf(event['turns']),
      rowsOf(event['facts']),
      rowsOf(event['again']),
    );
    final together = idOf(event['together']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: told(strings, event['type']),
          note: aboutOf(strings, event['about'], event['about_key']),
          head: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: severityChip(strings, event['severity']),
            ),
            FactRow(t('when'), value: at(event['occurred_at'])),
            if (event['source'] != null)
              FactRow(t('source'), value: '${mapOf(event['source'])['name']}'),
            if (event['is_withheld'] == true) ProseText(t('withheld')),
            for (final fact in facts) FactOf(fact),
          ],
          foot: [
            if (listOf(event['may']).contains('again') && turns.isNotEmpty)
              ActBar(first: againAct(strings, hub, [event], HubRepository.hearersOf(event))),
          ],
        ),
        RowsCard(
          title: t('trace.title'),
          rows: [
            if (message != null)
              RowTile(
                title: t('trace.message'),
                chips: [stateChip(strings, message['state'])],
                lines: [
                  isolated('${message['kind']}'),
                  formats.facts([
                    at(message['received_at']),
                    strings.plural('enterprise.hub.trace.times', idOf(message['times'])),
                  ]),
                  for (final one in rowsOf(message['read']))
                    '${told(strings, one)}: ${formats.count(idOf(one['count']))}',
                ],
              )
            else if (event['run_id'] != null)
              RowTile(title: t('trace.reading'), lines: [t('trace.readingSays')]),
            RowTile(
              title: t('trace.event'),
              lines: [
                t('trace.received', {'at': at(event['received_at'])}),
                if (together > 0) strings.plural('enterprise.hub.trace.together', together),
              ],
            ),
          ],
        ),
        RowsCard(
          title: t('heard'),
          rows: [for (final turn in turns) TurnTile(turn)],
          empty: t('trace.none'),
        ),
        if (again.isNotEmpty)
          RowsCard(
            title: t('played'),
            rows: [
              for (final one in again)
                RowTile(
                  title: isolated('${one['why']}'),
                  lines: [
                    t('playedBy', {
                      'who': isolated('${mapOf(one['by'])['name'] ?? ''}'),
                      'at': at(one['at']),
                    }),
                    for (final each in rowsOf(one['each']))
                      '${told(strings, each['hearer'])}: ${formats.facts([told(strings, each['what']), if (each['came'] != null && codeOf(each['came']) != 'unchanged') told(strings, each['came'])])}',
                  ],
                ),
            ],
          ),
      ],
    );
  }
}
