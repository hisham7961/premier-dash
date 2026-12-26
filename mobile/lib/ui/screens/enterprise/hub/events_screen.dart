/// What happened at the sources of a company, the newest first, with what came of it. Several are played again in one go.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../data/enterprise/hub_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'hub_parts.dart';

class EventsScreen extends StatefulWidget {
  const EventsScreen({super.key, required this.auth, required this.filters, this.start = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// `type`, `severity`, `source`, `turn`, `from` and `to`, as a link named them.
  final Map<String, String> start;

  @override
  State<EventsScreen> createState() => _EventsScreenState();
}

class _EventsScreenState extends State<EventsScreen> {
  Json _meta = const {};
  final _chosen = <int, Json>{};

  void _tick(Json event, bool on) =>
      setState(() => on ? _chosen[idOf(event['id'])] = event : _chosen.remove(idOf(event['id'])));

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.events',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final hub = HubRepository(subject.desk);
      final entity = subject.companies.single['id'];
      String t(String key) => hubSay(strings, key);
      final mayAgain = listOf(_meta['may']).contains('again');
      final follows = enterpriseLink(
        context,
        '/enterprise/events/follows?entity=$entity',
        auth: widget.auth,
        filters: widget.filters,
      );

      return [
        ProseText(t('subtitle')),
        if (_meta['health'] case final Object health) HubHealth(mapOf(health)),
        if (widget.auth.user?.can('enterprise.administer') ?? false)
          AsyncSection<Json>(
            rows: 1,
            load: () async => mapOf(
              (await EnterpriseDesk.ofTheCenter(widget.auth.api).read('hub-health'))['data'],
            ),
            builder: (_, health) =>
                RowsCard(title: t('health.everywhere'), head: [HubHealth(health)]),
          ),
        if (follows != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: OutlinedButton(onPressed: follows, child: Text(t('follows'))),
          ),
        if (_chosen.isNotEmpty)
          RowsCard(
            title: strings.plural('enterprise.hub.chosen', _chosen.length),
            foot: [
              ActBar(first: againAct(strings, hub, [..._chosen.values], rowsOf(_meta['hearers']))),
            ],
          ),
        CenterList(
          title: t('pages.events'),
          start: widget.start,
          filters: [
            for (final (key, from, label) in [
              ('type', 'types', 'type'),
              ('severity', 'severities', 'severity'),
              ('source', 'sources', 'source'),
              ('turn', 'turns', 'turn'),
            ])
              FormAsk.choice(key, t(label), choicesOf(strings, rowsOf(_meta[from]))),
            FormAsk.day('from', t('from')),
            FormAsk.day('to', t('to')),
          ],
          ask: (narrowed, page) async {
            final answer = await hub.events(narrowed, page);
            if (mounted) {
              setState(() {
                _meta = mapOf(answer['meta']);
                if (page == 1) _chosen.clear();
              });
            }

            return answer;
          },
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'none'),
          row: (event) => EventTile(
            event,
            ticked: _chosen.containsKey(idOf(event['id'])),
            onTick: mayAgain ? (on) => _tick(event, on) : null,
            onTap: enterpriseLink(
              context,
              '/enterprise/events/${event['id']}?entity=$entity',
              auth: widget.auth,
              filters: widget.filters,
            ),
          ),
        ),
      ];
    },
  );
}

class EventTile extends StatelessWidget {
  const EventTile(this.event, {super.key, required this.ticked, this.onTick, this.onTap});

  final Json event;
  final bool ticked;

  /// None where the reader may not play it again, and then there is no box.
  final ValueChanged<bool>? onTick;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final what = told(strings, event['type']);
    final worst = worstOf(rowsOf(event['turns']));
    final tile = RowTile(
      title: what,
      chips: [
        severityChip(strings, event['severity']),
        if (worst != null) stateChip(strings, worst['state']),
      ],
      lines: [
        ?aboutOf(strings, event['about'], event['about_key']),
        formatsOf(context).facts([
          '${mapOf(event['source'])['name'] ?? ''}',
          formatsOf(context).dateTime('${event['occurred_at']}'),
        ]),
        if (event['is_withheld'] == true) hubSay(strings, 'withheld'),
        if (worst == null) hubSay(strings, 'nobody'),
      ],
      onTap: onTap,
      children: [for (final fact in rowsOf(event['facts']).take(2)) FactOf(fact)],
    );
    if (onTick == null) return tile;

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Semantics(
          label: hubSay(strings, 'pick', {'what': '$what ${event['about_key'] ?? ''}'.trim()}),
          child: Checkbox(value: ticked, onChanged: (on) => onTick!(on ?? false)),
        ),
        Expanded(child: tile),
      ],
    );
  }
}
