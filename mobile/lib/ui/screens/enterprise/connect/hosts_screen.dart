/// The servers of the company's own that may be asked, and which of them are still kept at the gate.
///
/// One person names a server and another lets it through, and that is drawn: every server is a way that begins with
/// whoever named it, meets the second person and ends at the server. The first that this reader can decide grips into the
/// piece with what it is for and the answer.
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
    hasSides: true,
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 4,
          panel: true,
          load: of.hosts,
          builder: (context, now) => _told(context, of, rowsOf(now['data'])),
        ),
      ];
    },
  );

  Widget _told(BuildContext context, ConnectRepository of, List<Json> hosts) {
    final strings = Strings.of(context);
    final name = auth.user?.can('enterprise.connect') ?? false ? _name(strings, of) : null;
    if (hosts.isEmpty) {
      return Tile(
        child: Blank(
          title: _t(strings, 'none'),
          body: _t(strings, 'subtitle'),
          sign: Signs.server,
          room: Room.page,
          act: name == null ? null : IntrinsicWidth(child: ActBar(first: name, isStep: true)),
        ),
      );
    }

    final waiting = hosts.where((one) => _gateOf(one) == _Gate.waits);
    // The first this reader can decide; without one the first that waits for somebody else.
    final first =
        waiting.where((one) => listOf(one['may']).contains('approve')).firstOrNull ??
        waiting.firstOrNull;
    Widget lead(Cuts? grip) => _Ways(hosts, of, first: first, grip: grip);
    final next = [
      if (first != null) (Cuts? grip) => _AtTheGate(first, of, grip: grip),
      if (name != null) (Cuts? grip) => _naming(context, name, grip),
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
    ]);
  }

  /// One more server, with what comes of naming it.
  Widget _naming(BuildContext context, PageAct name, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(_t(strings, 'nameTitle'))),
            Text(_t(strings, 'asks'), style: context.type.bodySmall),
            ActBar(first: name, firm: false),
          ],
        ),
      ),
    );
  }

  static PageAct _name(Strings strings, ConnectRepository of) => askAct(
    _t(strings, 'name'),
    title: _t(strings, 'nameTitle'),
    follows: _t(strings, 'asks'),
    asks: () async =>
        (_) => [
          FormAsk.words('host', _t(strings, 'host'), hint: _t(strings, 'hostHint'), required: true),
          FormAsk.words('why', _t(strings, 'why'), required: true, lines: 3),
        ],
    send: (answers) => of.nameHost('${answers['host']}'.trim(), '${answers['why']}'.trim()),
    done: _t(strings, 'asked'),
  );
}

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    centerSay(strings, 'hosts.$key', args);

String _said(Strings strings, Formats formats, String how, Object? who, Object? at) =>
    _t(strings, how, {'name': isolated('$who'), 'at': isolated(formats.dateTime('$at'))});

/// Its address. In large letters it may break after a point, and so never in the middle of a word.
String _addressOf(BuildContext context, Json host) {
  final name = '${host['host']}';

  return isolated(
    MediaQuery.textScalerOf(context).scale(1) > 1.2 ? name.replaceAll('.', '.\u200B') : name,
  );
}

/// Where a server stands: let through, held for the second person, or turned away and taken back.
enum _Gate {
  waits(Signs.clock),
  open(Signs.check),
  shut(Signs.close);

  const _Gate(this.sign);

  /// What stands in the gate.
  final IconData sign;
}

_Gate _gateOf(Json host) => switch (host['state']) {
  'asked' => _Gate.waits,
  'approved' => _Gate.open,
  _ => _Gate.shut,
};

/// The yes, the no and the way back, each only where the server lets this reader have it.
({PageAct? yes, PageAct? no, PageAct? drop}) _actsOf(
  Strings strings,
  ConnectRepository of,
  Json host,
) {
  final may = listOf(host['may']);
  final name = isolated('${host['host']}');
  final why = isolated('${host['why'] ?? ''}');
  PageAct decide(String act, String done, {required bool approve}) => sureAct(
    _t(strings, act),
    title: name,
    record: why,
    body: _t(strings, '${act}Says', {'host': name}),
    about: '$act${host['id']}',
    send: () => of.decideHost(host, approve: approve),
    done: _t(strings, done),
  );

  return (
    yes: may.contains('approve') ? decide('approve', 'approved', approve: true) : null,
    no: may.contains('refuse') ? decide('decline', 'declined', approve: false) : null,
    drop: may.contains('take_back')
        ? sureAct(
            _t(strings, 'drop'),
            title: _t(strings, 'dropTitle', {'host': name}),
            record: why,
            body: _t(strings, 'dropSays'),
            danger: true,
            about: host['id'],
            send: () => of.dropHost(host),
            done: _t(strings, 'dropped'),
          )
        : null,
  );
}

/// How many may be asked, and every server as its way to the one gate and through it. What stands in a gate has its word
/// at the foot.
class _Ways extends StatelessWidget {
  const _Ways(this.hosts, this.of, {required this.first, this.grip});

  final List<Json> hosts;
  final ConnectRepository of;

  /// The one that is told in full beside this piece.
  final Json? first;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final open = hosts.where((one) => _gateOf(one) == _Gate.open).length;
    // Every state there is among them, once, by its word.
    final states = <String, List<Json>>{};
    for (final one in hosts) {
      (states['${one['state']}'] ??= []).add(one);
    }

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Row(
              spacing: Space.three,
              children: [
                Digits(Decimal.tryParse(open), style: FigureSize.lead.style(context)),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Headline(_t(strings, 'mayBeAsked')),
                      Text(strings.plural('enterprise.center.hosts.ofNamed', hosts.length)),
                    ],
                  ),
                ),
              ],
            ),
            ShortList(first: 4, [for (final one in hosts) _way(context, one)]),
            AboveGrip(
              grip,
              child: Wrap(
                spacing: Space.three,
                runSpacing: Space.one,
                children: [
                  for (final all in states.values)
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: Space.one,
                      children: [
                        Icon(_gateOf(all.first).sign, size: Space.four),
                        Flexible(
                          child: Text(
                            '${wordOf(strings, all.first, 'state_label') ?? ''} ${all.length}',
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
    );
  }

  Widget _way(BuildContext context, Json host) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final name = _addressOf(context, host);
    final key = ValueKey('host.${host['id']}');
    final way = _Way(
      _gateOf(host),
      says: wordOf(strings, host, 'state_label') ?? '',
      isMine: listOf(host['may']).contains('approve'),
    );
    if (identical(host, first)) return EntryRow(key: key, name: name, beneath: way);

    final acts = _actsOf(strings, of, host);

    return FoldRow(
      key: key,
      name: name,
      beneath: way,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          if (host['why'] != null) Text(isolated('${host['why']}')),
          if (host['asked_by'] != null)
            Text(
              _said(strings, formats, 'by', host['asked_by'], host['asked_at']),
              style: context.type.bodySmall,
            ),
          if (host['decided_by'] != null)
            Text(
              _said(strings, formats, 'decided', host['decided_by'], host['decided_at']),
              style: context.type.bodySmall,
            ),
          if ([?acts.yes, ?acts.no, ?acts.drop] case final all when all.isNotEmpty) Ways(all),
        ],
      ),
    );
  }
}

/// From whoever named it to the server: whole where it was let through, held at the gate where it waits, ended there
/// where it was turned away. It runs with the reading.
class _Way extends StatelessWidget {
  const _Way(this.gate, {required this.says, required this.isMine});

  final _Gate gate;

  /// Its state by its word, for whoever hears the page.
  final String says;

  /// It waits for this reader, and not for somebody else.
  final bool isMine;

  @override
  Widget build(BuildContext context) {
    final hues = context.hues;
    final quiet = context.shades.text3;
    final (run, ink) = switch (gate) {
      _Gate.open => (hues.teal.hue, hues.teal.on),
      _Gate.waits when isMine => (hues.lime.hue, hues.lime.on),
      _Gate.waits => (hues.amber.hue, hues.amber.on),
      _Gate.shut => (quiet, null),
    };
    final isOpen = gate == _Gate.open;

    return Semantics(
      label: says,
      child: SizedBox(
        height: Space.five,
        child: Row(
          children: [
            _end(context, run),
            Expanded(flex: 3, child: _line(run, isWhole: gate != _Gate.shut)),
            Container(
              width: Space.five,
              height: Space.five,
              decoration: gate == _Gate.shut
                  ? bead(context, null, edge: quiet, width: 2)
                  : bead(context, run),
              child: Icon(gate.sign, size: Space.four, color: ink ?? quiet),
            ),
            Expanded(flex: 2, child: _line(isOpen ? run : quiet, isWhole: isOpen)),
            _end(context, isOpen ? run : null),
          ],
        ),
      ),
    );
  }

  Widget _line(Color colour, {required bool isWhole}) => Align(
    child: SizedBox(
      width: double.infinity,
      height: isWhole ? Space.one : 1,
      child: ColoredBox(color: colour),
    ),
  );

  Widget _end(BuildContext context, Color? colour) => SizedBox.square(
    dimension: Space.three,
    child: DecoratedBox(decoration: bead(context, colour)),
  );
}

/// The one that waits: what it is for, who asks, for how long by now, and what follows from a yes.
class _AtTheGate extends StatelessWidget {
  const _AtTheGate(this.host, this.of, {this.grip});

  final Json host;
  final ConnectRepository of;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final acts = _actsOf(strings, of, host);
    final isMine = acts.yes != null;
    final asked = DateTime.tryParse('${host['asked_at']}');
    // Whole days by now.
    final waited = asked == null ? 0 : DateTime.now().difference(asked).inDays;

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(_t(strings, isMine ? 'waitsForYou' : 'waitsForAnother')),
            ),
            Text(_addressOf(context, host), style: FigureSize.head.words(context)),
            NameAndFigure(
              least: Space.eight,
              way: Directionality.of(context),
              children: [
                Text(isolated('${host['why'] ?? ''}')),
                Text(
                  waited > 0 ? strings.plural('enterprise.center.hosts.waitedDays', waited) : '',
                  textAlign: TextAlign.end,
                  style: context.type.titleSmall,
                ),
              ],
            ),
            if (host['asked_by'] != null)
              Text(
                _said(strings, formats, 'by', host['asked_by'], host['asked_at']),
                style: context.type.bodySmall,
              ),
            if (acts.yes case final yes?) ActBar(first: yes, others: [?acts.no], isEven: true),
            if (isMine)
              Text(
                _t(strings, 'approveSays', {'host': isolated('${host['host']}')}),
                style: context.type.bodySmall,
              ),
            if (acts.drop case final drop?) Ways([drop]),
          ],
        ),
      ),
    );
  }
}
