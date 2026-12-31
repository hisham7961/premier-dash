/// The trail as it is drawn and told: a line for everybody who did something, a dot on it for each act, over the days;
/// and under it the same acts in words, by the day and by who did them.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/states.dart';
import '../parts/who.dart';
import '../talk/talk_words.dart' show hourOf;
import '../work/result_days.dart' show DayHead, byTheirDay;
import 'gov_words.dart';

/// Who did it, or null where the platform did it by itself.
int? doneBy(Json act) => mapOrNull(act['by'])?['id'] as int?;

/// What an act is called. One this app does not know is said to be another.
String actCalled(Strings strings, Object? action) =>
    strings.or('admin.audit.actions.$action', govSay(strings, 'trail.another'));

String _nameOf(Strings strings, Json act) =>
    Somebody.from(act['by'])?.name(strings) ?? govSay(strings, 'trail.platform');

/// Everybody who did something under one another, whoever did the most first, and their acts as dots over the days, the
/// oldest day at the left. A press on somebody keeps their acts alone, a press on a day those of that day; pressed
/// again, both let go.
class TrailScore extends StatelessWidget {
  const TrailScore(
    this.acts, {
    super.key,
    required this.total,
    required this.onPerson,
    required this.onDay,
    this.person,
    this.day,
  });

  /// The newest first.
  final List<Json> acts;

  /// How many there are in all. Where they are not all drawn, the drawing says how many it shows.
  final int total;

  final void Function(String person) onPerson;
  final void Function(String day) onDay;

  /// Whose acts are kept, and of which day.
  final String? person;
  final String? day;

  /// The dots of one day stand in twos over each other.
  static const int _high = 2;
  static const double _most = 13;
  static const double _least = 5;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final strings = Strings.of(context);
      final least = MediaQuery.textScalerOf(context).scale(24);
      final days = <({String day, List<Json> some, int columns})>[];
      var used = 0.0;
      for (final (day, some) in byTheirDay(context, acts)) {
        if (day == null) continue;
        final columns = _columnsOf(some);
        used += math.max(columns * _least, least) + (days.isEmpty ? 0 : Space.three);
        // The newest day is always drawn. Older ones are, as long as there is room for them.
        if (days.isNotEmpty && used > room.maxWidth) break;
        days.insert(0, (day: day, some: some, columns: columns));
      }
      if (days.isEmpty) return const SizedBox.shrink();

      final free = room.maxWidth - Space.three * (days.length - 1);
      double widthAt(double pitch) =>
          days.fold(0, (sum, one) => sum + math.max(one.columns * pitch, least));
      var pitch = _most;
      while (pitch > 2 && widthAt(pitch) > free) {
        pitch -= 0.5;
      }
      final more = math.max(0.0, free - widthAt(pitch)) / days.length;
      final widths = [for (final one in days) math.max(one.columns * pitch, least) + more];

      final drawn = [for (final one in days) ...one.some];
      final whose = <int?, List<Json>>{};
      for (final act in drawn) {
        (whose[doneBy(act)] ??= []).add(act);
      }
      final lanes = whose.entries.toList()
        ..sort((one, other) => other.value.length.compareTo(one.value.length));

      Widget overDays(List<Widget> cells) => Directionality(
        textDirection: TextDirection.ltr,
        child: Row(
          spacing: Space.three,
          children: [
            for (final (at, cell) in cells.indexed) SizedBox(width: widths[at], child: cell),
          ],
        ),
      );

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final MapEntry(key: id, value: some) in lanes)
            _lane(
              context,
              id,
              some,
              overDays([
                for (final one in days)
                  SizedBox(
                    height: _high * pitch,
                    child: CustomPaint(
                      painter: _Dots(
                        one.some.where((act) => doneBy(act) == id).length,
                        high: _high,
                        pitch: pitch,
                        color: (id == null ? context.hues.mute : context.hues.orchid).hue,
                      ),
                    ),
                  ),
              ]),
            ),
          overDays([
            for (final one in days)
              _Pressed(
                says:
                    '${formatsOf(context).date(one.day)}: ${strings.plural('list.count', one.some.length)}',
                isChosen: day == one.day,
                onTap: () => onDay(one.day),
                child: Align(
                  alignment: Alignment.centerLeft,
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(
                        '${int.parse(one.day.substring(8))}',
                        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                      ),
                      if (day == one.day) Icon(Signs.close, size: 16, color: context.shades.text2),
                    ],
                  ),
                ),
              ),
          ]),
          if (drawn.length < total)
            Text(
              govSay(strings, 'trail.drawn', {'n': isolated('${drawn.length}')}),
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
        ],
      );
    },
  );

  static int _columnsOf(List<Json> some) {
    final each = <int?, int>{};
    for (final act in some) {
      each[doneBy(act)] = (each[doneBy(act)] ?? 0) + 1;
    }

    return (each.values.fold(0, math.max) / _high).ceil();
  }

  Widget _lane(BuildContext context, int? id, List<Json> some, Widget dots) {
    final strings = Strings.of(context);
    final name = _nameOf(strings, some.first);
    final isKept = id != null && person == '$id';
    final body = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisAlignment: MainAxisAlignment.center,
      mainAxisSize: MainAxisSize.min,
      spacing: Space.one,
      children: [
        Row(
          spacing: Space.two,
          children: [
            // Beside the name: at the far end it would stand over the dots of one day.
            Flexible(child: NameText(name, style: context.type.bodySmall)),
            Text(
              '${some.length}',
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
            if (isKept) Icon(Signs.close, size: 16, color: context.shades.text2),
          ],
        ),
        dots,
      ],
    );

    return _Pressed(
      says: '$name: ${strings.plural('list.count', some.length)}',
      isChosen: isKept,
      onTap: id == null ? null : () => onPerson('$id'),
      child: body,
    );
  }
}

/// A piece of the drawing that narrows it, high enough for the thumb.
class _Pressed extends StatelessWidget {
  const _Pressed({
    required this.says,
    required this.isChosen,
    required this.child,
    required this.onTap,
  });

  final String says;
  final bool isChosen;
  final Widget child;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: onTap != null,
    selected: isChosen,
    label: says,
    onTap: onTap,
    excludeSemantics: true,
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(Corner.small),
      child: ConstrainedBox(constraints: const BoxConstraints(minHeight: 48), child: child),
    ),
  );
}

class _Dots extends CustomPainter {
  const _Dots(this.many, {required this.high, required this.pitch, required this.color});

  final int many;
  final int high;
  final double pitch;
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()..color = color;
    for (var at = 0; at < many; at++) {
      canvas.drawCircle(
        Offset((at ~/ high + 0.5) * pitch, size.height - (at % high + 0.5) * pitch),
        pitch * 0.36,
        paint,
      );
    }
  }

  @override
  bool shouldRepaint(_Dots old) =>
      old.many != many || old.pitch != pitch || old.color != color || old.high != high;
}

/// The acts under the number of their day. Whoever did several things in a row is named once, and so are the minute and
/// what was done where it was done to several one after another.
class TrailDays extends StatelessWidget {
  const TrailDays(this.acts, {super.key, required this.pageOf, this.leads = false});

  /// The newest first.
  final List<Json> acts;

  /// Opens the page of what an act is about, where it has one and the reader may go there.
  final VoidCallback? Function(Json act) pageOf;

  /// They are all there is on the page.
  final bool leads;

  @override
  Widget build(BuildContext context) => Tile(
    rank: leads ? Rank.lead : Rank.usual,
    padding: const EdgeInsets.only(top: Space.one, bottom: Space.three),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (day, some) in byTheirDay(context, acts)) ...[
            if (day != null) DayHead(day),
            for (final run in _runsOf(some)) _run(context, run),
          ],
        ],
      ),
    ),
  );

  static List<List<Json>> _runsOf(List<Json> some) {
    final runs = <List<Json>>[];
    for (final act in some) {
      if (runs.isNotEmpty && doneBy(runs.last.first) == doneBy(act)) {
        runs.last.add(act);
      } else {
        runs.add([act]);
      }
    }

    return runs;
  }

  Widget _run(BuildContext context, List<Json> run) {
    final strings = Strings.of(context);
    final who = Somebody.from(run.first['by']);

    return Padding(
      padding: const EdgeInsets.fromLTRB(18, Space.three, 18, 0),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          if (who == null)
            const SignMark(Signs.layers)
          else
            Semantics(label: who.being(strings), child: WhoFace(who, size: 38, isMarked: false)),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                NameText(
                  _nameOf(strings, run.first),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
                for (final (at, act) in run.indexed)
                  _act(context, act, before: at == 0 ? null : run[at - 1]),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _act(BuildContext context, Json act, {Json? before}) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final about = mapOrNull(act['about']);
    final called = actCalled(strings, act['action']);
    final hour = hourOf(context, act['at']);
    final open = pageOf(act);
    final isSame = before != null && about != null && before['action'] == act['action'];
    final thing = about == null
        ? null
        : govSay(strings, 'trail.about', {
            'kind': strings.or(
              'workforce.gov.trail.kinds.${about['kind']}',
              govSay(strings, 'trail.record'),
            ),
            'n': isolated('${about['id']}'),
          });
    final lines = [
      ?thing,
      for (final one in rowsOf(act['said']))
        '${govSay(strings, 'trail.said.${one['what']}')} ${_said(context, one)}',
    ];

    final row = Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.two,
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 2,
            children: [
              if (!isSame) Text(called, style: context.type.titleSmall),
              for (final line in lines) Text(line, style: quiet),
            ],
          ),
        ),
        if (before == null || hourOf(context, before['at']) != hour)
          Text(hour, style: quiet)
        else
          Semantics(label: hour, child: const SizedBox.shrink()),
        if (open != null) Icon(Signs.onward, size: 18, color: context.shades.text3),
      ],
    );
    if (open == null) {
      return MergeSemantics(
        child: Padding(
          padding: EdgeInsets.only(top: isSame ? 2 : Space.two),
          child: isSame ? Semantics(label: called, child: row) : row,
        ),
      );
    }

    return MergeSemantics(
      child: Semantics(
        button: true,
        label: isSame ? called : null,
        child: RowTouch(
          onTap: open,
          padding: const EdgeInsets.symmetric(vertical: Space.one),
          child: row,
        ),
      ),
    );
  }

  /// Names, or from what to what. A state is told in the words its pages use for it.
  String _said(BuildContext context, Json one) {
    final strings = Strings.of(context);
    if (one['names'] != null) return namesIn(context, one['names']);
    String? side(Object? value) {
      if (value == null) return null;
      if (one['what'] != 'state') return nameIn(strings, value) ?? isolated('$value');
      final kind = StateOf.values.where((its) => its.name == one['of']).firstOrNull;

      return kind == null
          ? strings.or(
              'workforce.parts.states.${one['of']}.$value',
              strings('workforce.parts.states.figure.unknown'),
            )
          : stateWord(strings, kind, value);
    }

    final (from, to) = (side(one['from']), side(one['to']));
    final now = to ?? govSay(strings, 'trail.nothing');

    return from == null ? now : govSay(strings, 'trail.fromTo', {'from': from, 'to': now});
  }
}
