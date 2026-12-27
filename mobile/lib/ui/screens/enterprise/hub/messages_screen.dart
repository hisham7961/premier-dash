/// What providers tell by themselves: how each address stands, and every message with what became of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/hub_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_page.dart';
import 'hub_parts.dart';

class MessagesScreen extends StatefulWidget {
  const MessagesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `state`, as a link named it.
  final Map<String, String> start;

  @override
  State<MessagesScreen> createState() => _MessagesScreenState();
}

class _MessagesScreenState extends State<MessagesScreen> {
  List<Json> _states = const [];

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.messages',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final hub = HubRepository(subject.desk);
      String t(String key) => hubSay(strings, 'messages.$key');

      return [
        ProseText(t('subtitle')),
        AsyncSection<Json>(
          key: ValueKey('doors${subject.desk}'),
          rows: 3,
          load: hub.doors,
          builder: (context, now) => RowsCard(
            title: t('doors'),
            rows: [
              for (final door in rowsOf(now['data']))
                DoorTile(door, hub: hub, days: idOf(now['refused_days'])),
            ],
            foot: [if (rowsOf(now['data']).any(_isMade)) ProseText(hubSay(strings, 'phone.make'))],
            empty: t('doorsNone'),
          ),
        ),
        CenterList(
          title: t('list'),
          start: widget.start,
          filters: [FormAsk.choice('state', t('state'), choicesOf(strings, _states))],
          ask: (narrowed, page) async {
            final answer = await hub.messages(narrowed, page);
            if (mounted) setState(() => _states = rowsOf(mapOf(answer['meta'])['states']));

            return answer;
          },
          none: (_, {required isNarrowed}) => isNarrowed ? hubSay(strings, 'noneFits') : t('none'),
          row: (message) => _message(context, hub, message),
        ),
      ];
    },
  );

  /// Whether something of this one is done where an address is entered at the provider.
  static bool _isMade(Json door) =>
      listOf(door['may']).contains('make') || listOf(mapOf(door['hook'])['may']).contains('secret');

  Widget _message(BuildContext context, HubRepository hub, Json message) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => hubSay(strings, 'messages.$key');

    return RowTile(
      title: aboutOf(strings, message['dataset'], message['key']) ?? isolated('${message['kind']}'),
      chips: [stateChip(strings, message['state'])],
      lines: [
        if (message['is_withheld'] == true) hubSay(strings, 'withheld'),
        if (message['why'] != null)
          told(strings, message['why'])
        else
          for (final one in rowsOf(message['read']))
            '${told(strings, one)}: ${formats.count(idOf(one['count']))}',
        formats.facts([
          '${mapOf(message['source'])['name'] ?? ''}',
          '${message['kind']}',
          formats.dateTime('${message['received_at']}'),
        ]),
      ],
      acts: [
        if (listOf(message['may']).contains('again'))
          askAct(
            t('again'),
            title: t('againTitle'),
            about: message['id'],
            asks: () async =>
                (_) => [noteAsk('why', hubSay(strings, 'why'), hint: hubSay(strings, 'whyHint'))],
            send: (answers) => hub.workOffAgain(message, '${answers['why']}'.trim()),
            done: t('againDone'),
          ),
      ],
    );
  }
}

class DoorTile extends StatelessWidget {
  const DoorTile(this.door, {super.key, required this.hub, required this.days});

  final Json door;
  final HubRepository hub;

  /// So far back is looked for what was turned away.
  final int days;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => hubSay(strings, 'messages.$key', args);
    final name = '${mapOf(door['source'])['name']}';
    final hook = mapOrNull(door['hook']);
    final may = listOf(hook?['may']);
    final refused = rowsOf(hook?['refused']);

    PageAct move(String act, String state, String done, {bool danger = false, bool says = true}) =>
        askAct(
          t(act),
          title: '${t(act)}: ${isolated(name)}',
          body: says ? t('${act}Means') : null,
          danger: danger,
          about: name,
          asks: () async =>
              (_) => const <FormAsk>[],
          send: (_) => hub.move(hook!, state),
          done: t(done),
        );

    return RowTile(
      title: isolated(name),
      chips: [if (hook != null) stateChip(strings, hook['state'])],
      lines: [
        if (hook == null) t('noDoor'),
        '${t('tells')}: ${formats.list([for (final one in rowsOf(door['tells'])) told(strings, one)])}',
        if (hook != null) ...[
          '${t('last')}: ${hook['last_at'] == null ? t('never') : isolated(formats.dateTime('${hook['last_at']}'))}',
          if (hook['before_until'] != null)
            t('until', {'at': isolated(formats.dateTime('${hook['before_until']}'))}),
          if (hook['why_not'] != null) told(strings, hook['why_not']),
          if (hook['is_quiet'] == true) t('quiet'),
          if (refused.isNotEmpty) t('refused', {'n': days}),
          for (final one in refused)
            formats.facts([
              '${told(strings, one)}: ${formats.count(idOf(one['times']))}',
              if (one['off_by'] != null) t('offBy', {'n': (idOf(one['off_by']) / 60).round()}),
            ]),
        ],
      ],
      acts: [
        if (may.contains('pause')) move('pause', 'paused', 'paused'),
        if (may.contains('open')) move('open', 'open', 'opened', says: false),
        if (may.contains('close')) move('close', 'closed', 'closed', danger: true),
      ],
    );
  }
}
