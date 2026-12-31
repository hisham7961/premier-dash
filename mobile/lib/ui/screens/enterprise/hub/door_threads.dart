/// The addresses at which providers tell by themselves, each a thread that runs through the days to its door here, with
/// every message that came along it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/enterprise/hub_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../connect/connect_parts.dart' show Ways;
import 'hub_parts.dart';

/// The hue of what became of a message.
HueStep Function(Spectrum hues) hueOfMessage(Object? state) => switch (codeOf(state)) {
  'done' => (hues) => hues.teal,
  'set_aside' => (hues) => hues.coral,
  'held_back' => (hues) => hues.amber,
  'waiting' || 'working' => (hues) => hues.sky,
  _ => (hues) => hues.mute,
};

/// Nothing came of it yet, or somebody has to help.
bool isMessageOpen(Json message) =>
    const {'waiting', 'working', 'held_back', 'set_aside'}.contains(codeOf(message['state']));

/// The states [messages] stand in with how many of each, what wants somebody first.
List<(Json state, int count)> statesOf(List<Json> messages) {
  const order = ['set_aside', 'held_back', 'working', 'waiting', 'done', 'not_for_us', 'dropped'];
  final found = <String, (Json, int)>{};
  for (final one in messages) {
    final code = codeOf(one['state']);
    found[code] = (mapOf(one['state']), (found[code]?.$2 ?? 0) + 1);
  }

  return [...found.values]..sort(
    (one, other) => order.indexOf('${one.$1['code']}') - order.indexOf('${other.$1['code']}'),
  );
}

/// The days the messages came on, none left out, so that a silence is as long as it was. Where they reach further back
/// than a thread has room for, a place holds several days.
class DaysOfMessages {
  DaysOfMessages._(this._from, this._each, this.places);

  factory DaysOfMessages.of(List<Json> messages) {
    final days = [for (final one in messages) _day('${one['received_at']}')]..sort();
    if (days.isEmpty) return DaysOfMessages._(DateTime.utc(1970), 1, const []);
    final span = days.last.difference(days.first).inDays + 1;
    final each = (span / _room).ceil();
    final places = List.generate((span / each).ceil(), (_) => <Json>[]);
    for (final one in messages) {
      places[_day('${one['received_at']}').difference(days.first).inDays ~/ each].add(one);
    }

    return DaysOfMessages._(days.first, each, places);
  }

  static const int _room = 42;

  final DateTime _from;
  final int _each;

  /// What came at each place, the oldest first.
  final List<List<Json>> places;

  static DateTime _day(String at) {
    final here = Formats.toBusiness(DateTime.parse(at));

    return DateTime.utc(here.year, here.month, here.day);
  }

  /// The day of a place, or its first and its last.
  String said(Formats formats, int place) {
    String day(int nth) =>
        formats.dayInList(_from.add(Duration(days: nth)).toIso8601String().substring(0, 10));
    final first = place * _each;

    return _each == 1 ? day(first) : '${day(first)} – ${day(first + _each - 1)}';
  }
}

/// Every address over the same days. The finger along any of them reads the day on all.
class ThreadsAtDoors extends StatefulWidget {
  const ThreadsAtDoors({
    super.key,
    required this.doors,
    required this.messages,
    required this.days,
    required this.hub,
    this.kept,
    this.grip,
  });

  final List<Json> doors;
  final List<Json> messages;

  /// So far back is looked for what was turned away.
  final int days;
  final HubRepository hub;

  /// The state the list keeps to. What it leaves out steps back.
  final String? kept;
  final Cuts? grip;

  @override
  State<ThreadsAtDoors> createState() => _ThreadsAtDoorsState();
}

class _ThreadsAtDoorsState extends State<ThreadsAtDoors> {
  int? _chosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final time = DaysOfMessages.of(widget.messages);
    final count = time.places.length;
    final at = _chosen != null && _chosen! < count ? _chosen! : count - 1;
    final comma = strings.isArabic ? '، ' : ', ';
    String many(List<Json> of) => strings.plural('enterprise.hub.messages.many', of.length);

    // A source that has no address any more is still the one its messages came from.
    final known = {for (final one in widget.doors) mapOf(one['source'])['id']};
    final gone = {
      for (final one in widget.messages)
        if (!known.contains(mapOf(one['source'])['id']))
          mapOf(one['source'])['id']: {'source': mapOf(one['source'])},
    };
    final lanes = [...widget.doors, ...gone.values];

    Widget thread(Json door) {
      final places = [
        for (final all in time.places)
          [
            for (final one in all)
              if (mapOf(one['source'])['id'] == mapOf(door['source'])['id']) one,
          ],
      ];

      return Semantics(
        container: true,
        label: [
          for (final (nth, all) in places.indexed)
            if (all.isNotEmpty) '${time.said(formats, nth)}: ${many(all)}',
        ].join(comma),
        child: ExcludeSemantics(
          child: SizedBox(
            height: places.any((all) => all.isNotEmpty) ? Space.seven : Space.five,
            child: Stack(
              fit: StackFit.expand,
              children: [
                CustomPaint(
                  painter: _Thread(context, places, count > 1 ? at : -1, door, widget.kept),
                ),
                if (count > 1)
                  Padding(
                    padding: const EdgeInsets.only(right: _Thread.doorRoom),
                    child: Finger(
                      count: count,
                      chosen: at,
                      onChoose: (to) => setState(() => _chosen = to),
                      child: const ColoredBox(color: Colors.transparent, child: SizedBox.expand()),
                    ),
                  ),
              ],
            ),
          ),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final door in lanes)
          DoorLane(
            door,
            key: ValueKey('door.${mapOf(door['source'])['id']}'),
            hub: widget.hub,
            days: widget.days,
            isOpen: lanes.length == 1,
            thread: thread(door),
          ),
        AboveGrip(
          widget.grip,
          child: count == 0
              ? null
              : Semantics(
                  liveRegion: true,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(time.said(formats, at), style: context.type.titleSmall),
                      Text(
                        time.places[at].isEmpty
                            ? many(const [])
                            : formats.facts([
                                for (final (nth, (state, n)) in statesOf(time.places[at]).indexed)
                                  '${nth == 0 ? told(strings, state) : amidLine(told(strings, state))} $n',
                              ]),
                        style: context.type.bodySmall,
                      ),
                    ],
                  ),
                ),
        ),
      ],
    );
  }
}

/// One address: how it stands, when a message last came and what is wrong with it in sight, with its thread. What it
/// tells of and what can be done with it open under it.
class DoorLane extends StatelessWidget {
  const DoorLane(
    this.door, {
    super.key,
    required this.hub,
    required this.days,
    required this.thread,
    this.isOpen = false,
  });

  final Json door;
  final HubRepository hub;
  final int days;
  final Widget thread;
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => hubSay(strings, 'messages.$key', args);
    final hook = mapOrNull(door['hook']);
    final refused = rowsOf(hook?['refused']);
    final tells = rowsOf(door['tells']);
    final isLet = codeOf(hook?['state']) == 'open';

    return FoldRow(
      name: isolated('${mapOf(door['source'])['name'] ?? ''}'),
      isOpen: isOpen,
      state: hook == null || isLet ? null : turnMark(strings, hook['state']),
      about: [
        if (hook == null)
          t('noDoor')
        else
          formats.facts([
            if (isLet) told(strings, hook['state']),
            '${isLet ? amidLine(t('last')) : t('last')}: ${hook['last_at'] == null ? t('never') : isolated(formats.momentInList('${hook['last_at']}'))}',
          ]),
        if (hook?['why_not'] case final Object why) told(strings, why),
        if (refused.isNotEmpty)
          '${t('refused', {'n': days})}: ${[
            for (final one in refused) formats.facts([
                '${told(strings, one)}: ${formats.count(idOf(one['times']))}',
                if (one['off_by'] != null) amidLine(t('offBy', {'n': (idOf(one['off_by']) / 60).round()})),
              ]),
          ].join(strings.isArabic ? '، ' : ', ')}',
        if (hook?['is_quiet'] == true) t('quiet'),
      ].join('\n'),
      beneath: thread,
      within: (context) => _within(context, hook, tells),
    );
  }

  Widget _within(BuildContext context, Json? hook, List<Json> tells) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => hubSay(strings, 'messages.$key', args);
    final name = '${mapOf(door['source'])['name'] ?? ''}';
    final may = listOf(hook?['may']);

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
    final acts = [
      if (may.contains('pause')) move('pause', 'paused', 'paused'),
      if (may.contains('open')) move('open', 'open', 'opened', says: false),
      if (may.contains('close')) move('close', 'closed', 'closed', danger: true),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.one,
      children: [
        if (tells.isNotEmpty)
          Text('${t('tells')}: ${formats.list([for (final one in tells) told(strings, one)])}'),
        if (hook?['before_until'] case final Object until)
          Text(t('until', {'at': isolated(formats.dateTime('$until'))})),
        if (acts.isNotEmpty) Ways(acts),
        if (listOf(door['may']).contains('make') || may.contains('secret'))
          Text(hubSay(strings, 'phone.make'), style: context.type.bodySmall),
      ],
    );
  }
}

/// The thread before there is a source at its end: broken, with nothing on it.
Widget bareThread(BuildContext context) => ExcludeSemantics(
  child: SizedBox(
    height: Space.five,
    width: double.infinity,
    child: CustomPaint(painter: _Thread(context, const [], -1, const {}, null)),
  ),
);

/// One thread from the provider to its door, the oldest day first. It is whole where messages are let in, and broken
/// where none is; at its end stands the door, filled where it is open.
class _Thread extends Painted {
  _Thread(super.context, this.places, this.at, Json door, this.kept)
    : state = codeOf(mapOf(door['hook'])['state']);

  /// What the door takes at the end of a thread.
  static const double doorRoom = Space.five + Space.one;

  final List<List<Json>> places;
  final int at;
  final String state;
  final String? kept;

  @override
  List<Object?> get drawn => [for (final one in places) ...one, places.length, at, state, kept];

  @override
  void paint(Canvas canvas, Size size) {
    const door = 10.0;
    final middle = size.height / 2;
    final end = size.width - door * 2;
    final hue = switch (state) {
      'open' => hues.teal,
      'waits' => hues.amber,
      _ => hues.mute,
    }.hue;
    Paint brush(Color colour, double wide) => Paint()
      ..color = colour
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = wide;

    final wide = (size.width - doorRoom) / (places.isEmpty ? 1 : places.length);
    if (at >= 0) {
      canvas.drawRRect(
        RRect.fromRectAndRadius(
          Rect.fromLTWH(wide * at, 0, wide < 3 ? 3 : wide, size.height),
          const Radius.circular(Corner.small),
        ),
        Paint()..color = shades.line,
      );
    }
    if (state == 'open') {
      canvas.drawLine(Offset(2, middle), Offset(end, middle), brush(hue, 2.5));
    } else {
      for (var gone = 2.0; gone < end - 4; gone += 10) {
        canvas.drawLine(Offset(gone, middle), Offset(gone + 4, middle), brush(hue, 2.5));
      }
    }
    final plug = Offset(size.width - door, middle);
    canvas.drawCircle(plug, door - 1.5, state == 'open' ? (Paint()..color = hue) : brush(hue, 2.5));
    canvas.drawCircle(plug, 3, Paint()..color = state == 'open' ? shades.tile : hue);

    final most = places.fold(0, (one, all) => all.length > one ? all.length : one);
    if (most == 0) return;
    var across = 1;
    while ((most / across).ceil() * 14 > size.height && (across + 1) * 7 <= wide) {
      across += 1;
    }
    final pitch = [
      14.0,
      wide < 6 ? 6.0 : wide / across,
      size.height / (most / across).ceil(),
    ].reduce((one, other) => one < other ? one : other);
    for (final (nth, all) in places.indexed) {
      final columns = all.length < across ? all.length : across;
      final rows = columns == 0 ? 0 : (all.length / columns).ceil();
      for (final (index, one) in all.indexed) {
        final here = Offset(
          wide * (nth + 0.5) + (index % columns - (columns - 1) / 2) * pitch,
          middle + (index ~/ columns - (rows - 1) / 2) * pitch,
        );
        final isKept = kept == null || codeOf(one['state']) == kept;
        final colour = hueOfMessage(one['state'])(hues).hue.withValues(alpha: isKept ? 1 : 0.28);
        final round = pitch * 0.4;
        canvas.drawCircle(here, round + 1, Paint()..color = shades.tile);
        canvas.drawCircle(
          here,
          isMessageOpen(one) ? round - 1 : round,
          isMessageOpen(one) ? brush(colour, 2) : (Paint()..color = colour),
        );
      }
    }
  }
}
