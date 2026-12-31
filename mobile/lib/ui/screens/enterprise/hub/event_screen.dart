/// What is this one, how did we come to know of it, and what came of it?
///
/// What it is about leads with its amount, and under it runs its way to everybody who heard. Who that is grips into it in
/// the hue of how it ended: teal where all of it is done, lime where this reader can play it again and somebody has to.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/hub_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart' show ActBar;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'event_days.dart';
import 'event_way.dart';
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
      final entity = subject.companies.single['id'];

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$event'),
          rows: 8,
          panel: true,
          load: () => hub.event(event),
          builder: (context, one) => _Event(
            one,
            hub: hub,
            toSource: switch (one['source']) {
              final Object source => enterpriseLink(
                context,
                '/enterprise/integrations/sources/${mapOf(source)['id']}?entity=$entity',
                auth: auth,
                filters: filters,
              ),
              _ => null,
            },
          ),
        ),
      ];
    },
  );
}

class _Event extends StatelessWidget {
  const _Event(this.event, {required this.hub, this.toSource});

  final Json event;
  final HubRepository hub;
  final VoidCallback? toSource;

  List<Json> get _turns => rowsOf(event['turns']);

  bool get _isStuck =>
      _turns.any((turn) => const {'set_aside', 'held_back'}.contains(codeOf(turn['state'])));

  bool get _mayAgain => listOf(event['may']).contains('again') && _turns.isNotEmpty;

  /// Somebody has to help, and this reader can.
  bool get _isMine => _isStuck && _mayAgain;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final facts = rowsOf(event['facts']);
    final amount = facts.where((fact) => fact['kind'] == 'amount').firstOrNull;
    final others = [
      for (final fact in facts)
        if (!identical(fact, amount)) fact,
    ];
    // Two of them stand with what it is. Where somebody has to act, the act comes before all of them.
    final beside = _isMine ? 0 : 2;
    List<(String, Object)> pairs(Iterable<Json> of) => [
      for (final fact in of) (told(strings, fact['name']), factSaid(context, fact)),
    ];
    Widget lead(Cuts? grip) => _lead(context, amount, pairs(others.take(beside)), grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: lead, below: (grip) => _heard(context, grip))
        else ...[
          lead(null),
          _heard(context, null),
        ],
        if (others.length > beside || (_isMine && _said(context).isNotEmpty))
          Tile(
            title: hubSay(strings, 'trace.fact'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.two,
              children: [
                if (others.length > beside) Pairs(pairs(others.skip(beside))),
                if (_isMine) ..._said(context),
              ],
            ),
          ),
        if (rowsOf(event['again']) case final again when again.isNotEmpty) _played(context, again),
      ],
    );
  }

  Widget _lead(BuildContext context, Json? amount, List<(String, Object)> facts, Cuts? grip) {
    final strings = Strings.of(context);
    final about = aboutOf(strings, event['about'], event['about_key']);

    return Tile(
      rank: Rank.lead,
      title: told(strings, event['type']),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (about != null)
                  Text(
                    about,
                    style: amount == null
                        ? FigureSize.head.words(context)
                        : context.type.titleSmall?.copyWith(color: context.shades.text2),
                  ),
                if (amount != null)
                  amount['currency'] == null
                      ? Text(factSaid(context, amount), style: FigureSize.lead.words(context))
                      : Figure(
                          Metric.from({
                            'state': 'ok',
                            'value': '${amount['value']}',
                            'currency': amount['currency'],
                            'decimals': amount['decimals'],
                          }),
                          size: FigureSize.lead,
                        ),
              ],
            ),
            if (event['is_withheld'] == true) Text(hubSay(strings, 'withheld')),
            Wrap(
              spacing: Space.four,
              runSpacing: Space.one,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: Space.two,
                  children: [
                    HueMark(hueOfSeverity(event['severity'])),
                    Text(told(strings, event['severity'])),
                  ],
                ),
                if (mapOf(event['source'])['name'] case final Object name)
                  toSource == null
                      ? Text(isolated('$name'))
                      : WordLink.on(isolated('$name'), onPressed: toSource),
              ],
            ),
            if (facts.isNotEmpty) Pairs(facts),
            ..._came(context, grip),
          ],
        ),
      ),
    );
  }

  /// How it came, drawn, and what is to be said of the stops where nothing presses.
  List<Widget> _came(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key) => hubSay(strings, key);
    String at(Object? moment) => isolated(formatsOf(context).momentInList('$moment'));
    final message = mapOrNull(event['message']);

    return [
      EventWay(
        label: t('trace.title'),
        turns: _turns,
        stops: [
          (name: t('trace.happened'), at: at(event['occurred_at']), isOpen: false),
          if (message != null)
            (
              name: t('trace.message'),
              at: at(message['received_at']),
              isOpen: codeOf(message['state']) != 'done',
            )
          else if (event['run_id'] != null)
            (name: t('trace.reading'), at: null, isOpen: false),
          (name: t('trace.event'), at: at(event['received_at']), isOpen: false),
        ],
      ),
      AboveGrip(
        grip,
        child: _isMine
            ? null
            : DefaultTextStyle.merge(
                style: context.type.bodySmall,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.one,
                  children: _said(context),
                ),
              ),
      ),
    ];
  }

  /// The message it came by and what else came with it, or that it was found while reading.
  List<Widget> _said(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final message = mapOrNull(event['message']);
    final together = idOf(event['together']);
    final read = rowsOf(message?['read']);
    final isDone = codeOf(message?['state']) == 'done';

    return [
      if (message != null) ...[
        if (!isDone) turnMark(strings, message['state']),
        Text(
          formats.facts([
            isolated('${message['kind']}'),
            strings.plural('enterprise.hub.trace.times', idOf(message['times'])),
            if (isDone) amidLine(told(strings, message['state'])),
          ]),
        ),
        if (read.isNotEmpty)
          Text(
            formats.facts([
              for (final one in read) '${told(strings, one)}: ${formats.count(idOf(one['count']))}',
            ]),
          ),
      ] else if (event['run_id'] != null)
        Text(hubSay(strings, 'trace.readingSays')),
      if (together > 0) Text(strings.plural('enterprise.hub.trace.together', together)),
    ];
  }

  Widget _heard(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final turns = _turns;
    final isMine = _isMine;
    // Said once where all of them stand the same.
    final same = {for (final turn in turns) codeOf(turn['state'])}.length == 1 && turns.length > 1
        ? turns.first['state']
        : null;

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      block: switch (turns) {
        _ when isMine || turns.isEmpty => null,
        _ when _isStuck => (hues) => hues.amber,
        _ when isUnsettled(event) => (hues) => hues.aqua,
        _ => (hues) => hues.teal,
      },
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Headline(hubSay(strings, 'heard')),
                  if (same != null) turnMark(strings, same),
                ],
              ),
            ),
            if (turns.isEmpty) Text(hubSay(strings, 'trace.none')),
            for (final turn in turns) HeardBy(turn, isStateSaid: same == null),
            if (_mayAgain)
              ActBar(
                firm: isMine,
                isEven: isMine,
                first: againAct(strings, hub, [event], HubRepository.hearersOf(event)),
              ),
          ],
        ),
      ),
    );
  }

  Widget _played(BuildContext context, List<Json> again) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return RowPanel(
      title: hubSay(strings, 'played'),
      children: [
        for (final one in again)
          EntryRow(
            name: isolated('${one['why']}'),
            about: [
              hubSay(strings, 'playedBy', {
                'who': isolated('${mapOf(one['by'])['name'] ?? ''}'),
                'at': isolated(formats.momentInList('${one['at']}')),
              }),
              for (final each in rowsOf(one['each']))
                '${told(strings, each['hearer'])}: ${formats.facts([told(strings, each['what']), if (each['came'] != null && codeOf(each['came']) != 'unchanged') told(strings, each['came'])])}',
            ].join('\n'),
          ),
      ],
    );
  }
}
