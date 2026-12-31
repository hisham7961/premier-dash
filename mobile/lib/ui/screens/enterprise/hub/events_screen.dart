/// What happened at the sources of a company and whether any of it waits for somebody.
///
/// Every event is a dot over its day, in the hue of how grave it is and open as long as nothing came of it. Whether what
/// comes in is worked off grips into that, and the events stand under their days. Those that are ticked are played again
/// in one go, at the foot of the page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart' show Decimal;
import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../data/enterprise/hub_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'event_days.dart';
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
  HubRepository? _hub;
  final _chosen = <int, Json>{};

  void _tick(Json event, bool on) =>
      setState(() => on ? _chosen[idOf(event['id'])] = event : _chosen.remove(idOf(event['id'])));

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.events',
    auth: widget.auth,
    filters: widget.filters,
    foot: _chosen.isEmpty ? null : _again(context),
    regions: (context, subject) {
      final strings = Strings.of(context);
      final hub = HubRepository(subject.desk);
      final entity = subject.companies.single['id'];
      String t(String key) => hubSay(strings, key);
      VoidCallback? opens(String path) => enterpriseLink(
        context,
        '$path?entity=$entity',
        auth: widget.auth,
        filters: widget.filters,
      );
      final follows = opens('/enterprise/events/follows');
      Widget health(
        Json meta, {
        Cuts? grip,
        ValueChanged<String>? onShow,
        List<Json> events = const [],
      }) => HubHealth(
        mapOf(meta['health']),
        grip: grip,
        everywhere: widget.auth.user?.can('enterprise.administer') ?? false
            ? () async => mapOf(
                (await EnterpriseDesk.ofTheCenter(widget.auth.api).read('hub-health'))['data'],
              )
            : null,
        mayAgain: listOf(meta['may']).contains('again'),
        onShow: onShow,
        doors: opens('/enterprise/messages'),
        beneath: _WhoHeard(events, hearers: rowsOf(meta['hearers']), onOpen: follows),
      );

      return [
        CenterList(
          // The page has its name already.
          title: '',
          start: widget.start,
          filters: [
            for (final (key, from, label) in [
              ('type', 'types', 'type'),
              ('severity', 'severities', 'severity'),
              ('turn', 'turns', 'turn'),
              ('source', 'sources', 'source'),
            ])
              FormAsk.choice(key, t(label), choicesOf(strings, rowsOf(_meta[from]))),
            FormAsk.day('from', t('from')),
            FormAsk.day('to', t('to')),
          ],
          ask: (narrowed, page) async {
            final answer = await hub.events(narrowed, page);
            if (mounted) {
              setState(() {
                _hub = hub;
                _meta = mapOf(answer['meta']);
                if (page == 1) _chosen.clear();
              });
            }

            return answer;
          },
          counted: (_, total) => strings.plural('enterprise.hub.field.events', total),
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'none'),
          firstStep: (_) => health(_meta),
          leads: (context, rows, about) {
            Widget beside(Cuts? grip) => health(
              about.meta,
              grip: grip,
              events: rows,
              onShow: (turn) => about.narrow({'turn': turn}),
            );
            if (rows.isEmpty) return beside(null);
            Widget lead(Cuts? grip) => _WhereAndWhen(rows, about: about, grip: grip);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (Gripping.isFor(context))
                  Gripping(above: lead, below: beside)
                else ...[
                  lead(null),
                  beside(null),
                ],
                _ByDay(
                  rows,
                  line: about.line(isCounted: false),
                  row: (event, {required severity, required turn}) => EventRow(
                    event,
                    usualSeverity: severity,
                    usualTurn: turn,
                    ticked: _chosen.containsKey(idOf(event['id'])),
                    onTick: listOf(about.meta['may']).contains('again')
                        ? (on) => _tick(event, on)
                        : null,
                    onTap: opens('/enterprise/events/${event['id']}'),
                  ),
                ),
              ],
            );
          },
          row: (_) => const SizedBox.shrink(),
        ),
      ];
    },
  );

  /// How many are chosen, and what is done with them, under the thumb.
  Widget _again(BuildContext context) {
    final strings = Strings.of(context);

    return ColoredBox(
      color: context.shades.page,
      child: SafeArea(
        top: false,
        minimum: const EdgeInsets.all(Space.four),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    strings.plural('enterprise.hub.chosen', _chosen.length),
                    style: context.type.titleSmall,
                  ),
                ),
                RoundAct(
                  Signs.close,
                  key: const ValueKey('events.none'),
                  says: hubSay(strings, 'chooseNone'),
                  onPressed: () => setState(_chosen.clear),
                ),
              ],
            ),
            if (_hub case final hub?)
              ActBar(
                isEven: true,
                first: againAct(strings, hub, [..._chosen.values], rowsOf(_meta['hearers'])),
              ),
          ],
        ),
      ),
    );
  }
}

typedef _About = ({
  Json meta,
  Map<String, String> filters,
  Widget Function({int above, bool isCounted}) line,
  void Function(Map<String, String> filters) narrow,
});

/// How many events there are and when they happened, with how grave they are as the key that narrows them.
class _WhereAndWhen extends StatelessWidget {
  const _WhereAndWhen(this.events, {required this.about, this.grip});

  final List<Json> events;
  final _About about;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final total = idOf(about.meta['total'] ?? events.length);
    final chosen = about.filters['severity'];
    final isOneDay = about.filters['from'] != null && about.filters['from'] == about.filters['to'];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: hubSay(strings, 'field.title'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Row(
              spacing: Space.three,
              children: [
                Digits(Decimal.tryParse(total), style: FigureSize.lead.style(context)),
                Expanded(
                  child: Wrap(
                    spacing: Space.one,
                    runSpacing: Space.one,
                    alignment: WrapAlignment.end,
                    children: [
                      for (final one in rowsOf(about.meta['severities']).reversed)
                        if (events.where((event) => codeOf(event['severity']) == one['code']).length
                            case final n when n > 0)
                          Choice(
                            '${told(strings, one)} $n',
                            hue: hueOfSeverity(one),
                            isOn: chosen == one['code'],
                            onChange: (on) =>
                                about.narrow({'severity': on ? '${one['code']}' : ''}),
                          ),
                    ],
                  ),
                ),
              ],
            ),
            EventDays(
              events,
              grip: grip,
              notes: events.length < total || events.any(isUnsettled)
                  ? Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (events.any(isUnsettled))
                          Row(
                            mainAxisSize: MainAxisSize.min,
                            spacing: Space.two,
                            children: [
                              SizedBox.square(
                                dimension: Space.three,
                                child: DecoratedBox(
                                  decoration: bead(
                                    context,
                                    null,
                                    edge: context.shades.text2,
                                    width: 2,
                                  ),
                                ),
                              ),
                              Flexible(
                                child: Text(
                                  hubSay(strings, 'field.open'),
                                  style: context.type.bodySmall,
                                ),
                              ),
                            ],
                          ),
                        if (events.length < total)
                          Text(
                            hubSay(strings, 'field.part', {'n': '${events.length}'}),
                            style: context.type.bodySmall,
                          ),
                      ],
                    )
                  : null,
              onDay: isOneDay
                  ? null
                  : (iso) {
                      final day = Formats.toBusiness(DateTime.parse(iso))
                          .toIso8601String()
                          .substring(0, 10);
                      about.narrow({'from': day, 'to': day});
                    },
            ),
          ],
        ),
      ),
    );
  }
}

/// Who heard of the events in the list, and how many are written down only.
class _WhoHeard extends StatelessWidget {
  const _WhoHeard(this.events, {required this.hearers, this.onOpen});

  final List<Json> events;
  final List<Json> hearers;

  /// To what each kind of event sets off.
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final nobody = events.where((one) => rowsOf(one['turns']).isEmpty).length;
    final heard = [
      for (final one in hearers)
        (
          told(strings, one),
          events
              .where(
                (event) =>
                    rowsOf(event['turns']).any((turn) => codeOf(turn['hearer']) == one['code']),
              )
              .length,
        ),
      (hubSay(strings, 'nobody'), nobody),
    ].where((one) => one.$2 > 0);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (heard.isNotEmpty)
          Text(
            '${hubSay(strings, 'heard')}: ${[for (final (name, n) in heard) '$name $n'].join(strings.isArabic ? '، ' : ', ')}',
            style: context.type.bodySmall,
          ),
        if (onOpen != null) WordLink.on(hubSay(strings, 'follows'), onPressed: onOpen),
      ],
    );
  }
}

/// The events under their days. How grave most are and what came of most is said once at the foot.
class _ByDay extends StatelessWidget {
  const _ByDay(this.events, {required this.line, required this.row});

  final List<Json> events;
  final Widget line;
  final Widget Function(Json event, {required String? severity, required String? turn}) row;

  /// What more than half of [all] say.
  static String? _usual(Iterable<String> all) {
    final counts = <String, int>{};
    for (final one in all) {
      counts[one] = (counts[one] ?? 0) + 1;
    }

    return counts.entries
        .where((one) => one.value > 1 && one.value * 2 > all.length)
        .firstOrNull
        ?.key;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final severity = _usual([for (final one in events) told(strings, one['severity'])]);
    final turn = _usual([for (final one in events) turnSaid(strings, one)]);

    return Tile(
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            line,
            for (final day in byDay(context, events)) ...[
              Padding(
                padding: const EdgeInsets.only(top: Space.three),
                child: Text(
                  day.day,
                  style: context.type.labelMedium?.copyWith(color: context.shades.text2),
                ),
              ),
              for (final event in day.events) row(event, severity: severity, turn: turn),
            ],
            Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: Text(
                [
                  for (final (label, value) in [('severity', severity), ('turn', turn)])
                    if (value != null)
                      strings('enterprise.ground.usualRow', {
                        'label': hubSay(strings, label),
                        'value': value,
                      }),
                ].join('\n'),
                style: context.type.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// What came of an event in words: how it stands with the one it stands worst with, or that nobody hears of it.
String turnSaid(Strings strings, Json event) => switch (worstOf(rowsOf(event['turns']))) {
  final worst? => told(strings, worst['state']),
  null => hubSay(strings, 'nobody'),
};

/// One event under its day: what it was and what it comes to, what it says, where and at what time.
class EventRow extends StatelessWidget {
  const EventRow(
    this.event, {
    super.key,
    required this.ticked,
    this.usualSeverity,
    this.usualTurn,
    this.onTick,
    this.onTap,
  });

  final Json event;
  final bool ticked;

  /// What most rows say, and the list says once.
  final String? usualSeverity;
  final String? usualTurn;

  /// None where the reader may not play it again, and then there is no ring to fill.
  final ValueChanged<bool>? onTick;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final what = told(strings, event['type']);
    final facts = rowsOf(event['facts']);
    final amount = facts.where((fact) => fact['kind'] == 'amount').firstOrNull;
    final severity = told(strings, event['severity']);
    final turn = turnSaid(strings, event);
    final hue = hueOfSeverity(event['severity']);

    return EntryRow(
      name: what,
      lead: onTick == null
          ? HueMark(hue)
          : Semantics(
              label: hubSay(strings, 'pick', {'what': '$what ${event['about_key'] ?? ''}'.trim()}),
              child: Checkbox(
                key: ValueKey('pick.${event['id']}'),
                value: ticked,
                shape: const CircleBorder(),
                side: BorderSide(color: hue(context.hues).hue, width: 2),
                onChanged: (on) => onTick!(on ?? false),
              ),
            ),
      figure: amount == null ? null : factValue(context, amount),
      state: turn == usualTurn || rowsOf(event['turns']).isEmpty
          ? null
          : turnMark(strings, worstOf(rowsOf(event['turns']))!['state']),
      about: [
        formats.facts([
          if (severity != usualSeverity) severity,
          aboutOf(strings, event['about'], event['about_key']),
          for (final fact in facts.where((one) => !identical(one, amount)).take(2))
            fact['words'] == null
                ? '${told(strings, fact['name'])}: ${factSaid(context, fact)}'
                : told(strings, fact['words']),
        ]),
        if (event['is_withheld'] == true) hubSay(strings, 'withheld'),
        formats.facts([
          if (mapOf(event['source'])['name'] case final Object name) isolated('$name'),
          isolated(formats.time('${event['occurred_at']}')),
          if (rowsOf(event['turns']).isEmpty && turn != usualTurn) turn,
        ]),
      ].join('\n'),
      onTap: onTap,
    );
  }
}
