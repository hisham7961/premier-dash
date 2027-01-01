/// The parts of the way of one record: its stations on a thread, what does not agree on it, and one sale by the words
/// different systems have for its money.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../links/match_parts.dart' show saidBy;
import '../stretches.dart';
import 'case_parts.dart' show FirstRows;
import 'money_parts.dart';

/// The address of the way of a record, opened, or null where it has none.
typedef OpensSide = VoidCallback? Function(Json side);

/// The first tie that is only asked, which is answered beside the way. One between two records nobody shows this reader
/// asks them nothing.
Json? askedFirst(Json way) => rowsOf(way['ties'])
    .where(
      (tie) =>
          mapOf(tie['state'])['key'] == 'proposed' &&
          !(mapOf(tie['from'])['hidden'] == true && mapOf(tie['to'])['hidden'] == true),
    )
    .firstOrNull;

/// Records that may belong to the way and wait for an answer: they stand in a tie that is asked and at no station. Those of
/// the tie that is answered beside the way are left out.
List<Json> askedOn(Json way) {
  final inHand = askedFirst(way);
  final held = [for (final level in rowsOf(way['levels'])) ...rowsOf(level['sides'])];
  final asked = <Json>[];
  for (final tie in rowsOf(way['ties'])) {
    if (tie['id'] == inHand?['id'] || mapOf(tie['state'])['key'] != 'proposed') continue;
    for (final side in [mapOf(tie['from']), mapOf(tie['to'])]) {
      if (![...held, ...asked].any((one) => isSameRecord(one, side))) asked.add(side);
    }
  }

  return asked;
}

/// Where a sale, a payment or a payout has been, one record under another on a thread in the order its money took. The
/// record one came with has a ring. A kind of which there are many is one station with a dot for each, and opens them. What
/// is only asked hangs on a broken thread, which runs on to the question beside the way. A sale ends in what is known of its
/// money at the bank: an open ring where it has not been seen there.
class WayStations extends StatelessWidget {
  const WayStations(this.way, {super.key, required this.opens, this.leads, this.ends, this.grip});

  final Json way;
  final OpensSide opens;

  /// The amount that stands large over them, which the record one came with does not say again.
  final Object? leads;

  /// What is said at the end of the way, and whether the money came there.
  final ({String says, bool isThere})? ends;

  /// What the piece under it takes out of its foot.
  final Cuts? grip;

  /// So many records of a kind stand by themselves.
  static const _few = 3;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final start = mapOf(way['start']);
    String said(Object? amount) => amount == null ? '' : amountSaid(strings, amount);
    final stops = <Widget>[];
    String before = '';
    final asked = askedOn(way);
    final levels = [
      for (final level in rowsOf(way['levels']))
        if (rowsOf(level['sides']).isNotEmpty) level,
    ];
    final goesOn = askedFirst(way) != null;
    var left = asked.length + (ends == null ? 0 : 1) + (goesOn ? 1 : 0);
    for (final level in levels) {
      left += rowsOf(level['sides']).length > _few ? 1 : rowsOf(level['sides']).length;
    }
    final all = left;
    void stop(Widget Function(({bool isFirst, bool isLast}) at) make) {
      stops.add(make((isFirst: left == all, isLast: left == 1)));
      left--;
    }

    void record(Json side, {bool isAsked = false}) {
      final isHere = isSameRecord(side, start);
      final own = said(side['amount']);
      stop(
        (at) => _Stop(
          // A number with strokes in it is not parted at one of them.
          name: sideName(strings, side).replaceAll('/', '/\u2060'),
          about: together(strings, [
            if (isAsked) moneySay(strings, 'askedHere'),
            if (side['hidden'] == true) moneySay(strings, 'hidden'),
            if (side['gone'] == true) moneySay(strings, 'gone'),
            placeAndDay(context, side),
          ]),
          amount: isHere && own == said(leads) ? null : side['amount'],
          // The money that went on as it was is quiet; where it changed the eye stops.
          isSame: own == before,
          hue: hueOfRecord(side, context.hues),
          isHere: isHere,
          isAsked: isAsked,
          isFirst: at.isFirst,
          isLast: at.isLast,
          onTap: isHere ? null : opens(side),
        ),
      );
      if (own.isNotEmpty) before = own;
    }

    for (final level in levels) {
      final sides = rowsOf(level['sides']);
      final count = math.max(idOf(level['count']), sides.length);
      final beyond = count - sides.length;
      if (sides.length > _few) {
        final kind = titleIn(strings, sides.first['kind']);
        stop(
          (at) => _Stop(
            key: ValueKey('way.${level['key']}'),
            name: together(strings, [kind, isolated('$count')]),
            hue: hueOfRecord(sides.first, context.hues) ?? context.hues.sky,
            many: count,
            isHere: sides.any((side) => isSameRecord(side, start)),
            isFirst: at.isFirst,
            isLast: at.isLast,
            onTap: () => _openAll(context, kind, sides, beyond),
          ),
        );
        before = '';
      } else {
        for (final side in sides) {
          record(side);
        }
        if (beyond > 0) {
          stops.add(
            Padding(
              padding: const EdgeInsetsDirectional.only(start: _Stop.lane, bottom: Space.two),
              child: Text(
                moneySay(strings, 'andMore', {'n': isolated('$beyond')}),
                style: context.type.bodySmall,
              ),
            ),
          );
        }
      }
    }
    for (final side in asked) {
      record(side, isAsked: true);
    }
    if (ends case final end?) {
      stop(
        (at) => _Stop(
          name: end.says,
          hue: end.isThere ? context.hues.teal : null,
          isAsked: !end.isThere,
          isFirst: at.isFirst,
          isLast: at.isLast,
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // The last line stands beside the head of the piece that grips in.
        ...ends != null && grip != null ? stops.take(stops.length - 1) : stops,
        if (grip == null && goesOn) const _GoesOn(),
        if (grip case final grip?)
          AboveGrip(
            grip,
            child: goesOn
                ? const _GoesOn()
                : ends != null
                ? stops.last
                : null,
          ),
      ],
    );
  }

  void _openAll(BuildContext context, String kind, List<Json> sides, int beyond) {
    final strings = Strings.of(context);
    final start = mapOf(way['start']);
    openSheet<void>(
      context,
      title: kind,
      about: together(strings, [moneySay(strings, 'pages.way'), sideName(strings, start)]),
      builder: (sheet) => RowPanel(
        foot: beyond > 0 ? Text(moneySay(strings, 'andMore', {'n': isolated('$beyond')})) : null,
        children: [
          for (final side in sides)
            SideTile(
              side,
              onTap: switch (isSameRecord(side, start) ? null : opens(side)) {
                final go? => () {
                  Navigator.of(sheet).pop();
                  go();
                },
                null => null,
              },
            ),
        ],
      ),
    );
  }
}

/// One station: its bead on the thread, what stands there and its amount.
class _Stop extends StatelessWidget {
  const _Stop({
    super.key,
    required this.name,
    required this.isFirst,
    required this.isLast,
    this.about = '',
    this.amount,
    this.isSame = false,
    this.hue,
    this.many = 0,
    this.isHere = false,
    this.isAsked = false,
    this.onTap,
  });

  static const lane = Space.six + Space.one;

  final String name;
  final String about;
  final Object? amount;
  final bool isSame;

  /// Null for a record its reader may not see, or that is not there.
  final HueStep? hue;

  /// How many records it stands for, where they are not shown one by one.
  final int many;
  final bool isHere;
  final bool isAsked;
  final bool isFirst;
  final bool isLast;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final names = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(name, style: context.type.titleSmall),
        if (about.isNotEmpty) Text(about, style: context.type.bodySmall),
      ],
    );
    final figure = amount == null
        ? null
        : Figure(
            Metric.from(amount),
            size: FigureSize.dense,
            style: isSame ? TextStyle(color: context.shades.text2) : null,
          );

    return MergeSemantics(
      child: Semantics(
        button: onTap != null,
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(Corner.small),
          child: Stack(
            children: [
              PositionedDirectional(
                start: 0,
                top: 0,
                bottom: 0,
                width: lane,
                child: ExcludeSemantics(
                  child: CustomPaint(
                    painter: _Beads(
                      context,
                      hue: hue,
                      isHere: isHere,
                      isAsked: isAsked,
                      isFirst: isFirst,
                      isLast: isLast,
                      isTurned: Directionality.of(context) == TextDirection.rtl,
                    ),
                  ),
                ),
              ),
              ConstrainedBox(
                constraints: const BoxConstraints(minHeight: kMinInteractiveDimension),
                child: Padding(
                  padding: const EdgeInsetsDirectional.only(
                    start: lane,
                    top: Space.one,
                    bottom: Space.one,
                  ),
                  child: Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            if (figure == null)
                              names
                            else
                              NameAndFigure(
                                least: 0,
                                way: Directionality.of(context),
                                children: [names, figure],
                              ),
                            if (many > 0 && many <= CountDots.most)
                              ExcludeSemantics(
                                child: LayoutBuilder(
                                  builder: (context, room) => CustomPaint(
                                    painter: _Many(
                                      context,
                                      many,
                                      hue!,
                                      isTurned: Directionality.of(context) == TextDirection.rtl,
                                    ),
                                    size: Size(room.maxWidth, _Many.highOf(many, room.maxWidth)),
                                  ),
                                ),
                              ),
                          ],
                        ),
                      ),
                      if (onTap != null) ...[
                        const SizedBox(width: Space.one),
                        Icon(Signs.onward, size: 16, color: context.shades.text3),
                      ],
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The thread running on, broken, to the question under the way.
class _GoesOn extends StatelessWidget {
  const _GoesOn();

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      painter: _Beads(
        context,
        isAlone: true,
        isTurned: Directionality.of(context) == TextDirection.rtl,
      ),
      size: const Size(double.infinity, Space.seven),
    ),
  );
}

class _Beads extends Painted {
  _Beads(
    super.context, {
    this.hue,
    this.isHere = false,
    this.isAsked = false,
    this.isFirst = false,
    this.isLast = false,
    this.isAlone = false,
    required this.isTurned,
  }) : place = 4 + scaledLine(context);

  /// The middle of the first line of a station.
  static double scaledLine(BuildContext context) =>
      MediaQuery.textScalerOf(context).scale(context.type.titleSmall!.fontSize!) * 0.7;

  final HueStep? hue;
  final bool isHere;
  final bool isAsked;
  final bool isFirst;
  final bool isLast;

  /// The thread alone, with no bead on it.
  final bool isAlone;
  final bool isTurned;
  final double place;

  @override
  List<Object?> get drawn => [hue, isHere, isAsked, isFirst, isLast, isAlone, isTurned, place];

  @override
  void paint(Canvas canvas, Size size) {
    final x = isTurned ? size.width - 9 : 9.0;
    final round = isHere ? 6.0 : 7.0;
    final thread = Paint()
      ..color = shades.text3
      ..strokeWidth = 2
      ..strokeCap = StrokeCap.round;
    void line(double from, double to, {bool isBroken = false}) {
      if (to <= from) return;
      if (!isBroken) return canvas.drawLine(Offset(x, from), Offset(x, to), thread);
      for (var y = from; y < to; y += 6) {
        canvas.drawLine(Offset(x, y), Offset(x, math.min(y + 2, to)), thread);
      }
    }

    if (isAlone) return line(0, size.height, isBroken: true);

    // The thread stops before a ring and goes on behind it.
    final reach = isHere ? 12.0 : 10.0;
    if (!isFirst) line(0, place - reach, isBroken: isAsked);
    if (!isLast) line(place + reach, size.height);
    final at = Offset(x, place);
    final edge = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 2
      ..color = shades.text2;
    if (isAsked || hue == null) {
      canvas.drawCircle(at, round - 1, edge);
    } else {
      canvas.drawCircle(at, round, Paint()..color = hue!.hue);
    }
    if (isHere) canvas.drawCircle(at, 9, edge..color = shades.text);
  }
}

/// A small dot for each of many records, that run together into the next station.
class _Many extends Painted {
  _Many(super.context, this.count, this.hue, {required this.isTurned});

  static const _slot = 8.0;
  static double highOf(int count, double wide) =>
      Space.one + (count / math.max(1, wide ~/ _slot)).ceil() * _slot;

  final int count;
  final HueStep hue;
  final bool isTurned;

  @override
  List<Object?> get drawn => [count, hue, isTurned];

  @override
  void paint(Canvas canvas, Size size) {
    final each = math.max(1, size.width ~/ _slot);
    final paint = Paint()..color = hue.hue;
    for (var at = 0; at < count; at++) {
      final x = (at % each + 0.5) * _slot - 1;
      canvas.drawCircle(
        Offset(isTurned ? size.width - x : x, Space.one + (at ~/ each + 0.5) * _slot),
        2.5,
        paint,
      );
    }
  }
}

/// What does not agree on this way: the first of it large, whatever else there is as rows under it.
class WayDisagrees extends StatelessWidget {
  const WayDisagrees(this.cases, {super.key, required this.opens, this.grip});

  final List<Json> cases;
  final VoidCallback? Function(Json one) opens;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => moneySay(strings, key);
    final one = cases.first;
    final about = mapOf(one['about']);
    final open = opens(one);
    final isAtRisk = cases.any(
      (one) => const ['open', 'reopened'].contains(mapOf(one['state'])['key']),
    );
    final missing = one['observed'] == null
        ? 'observed'
        : one['expected'] == null
        ? 'expected'
        : null;

    return Tile(
      block: isAtRisk ? (hues) => hues.coral : null,
      grip: grip,
      // A head that grips in has no room for the round button beside its words.
      openSays: t('pages.case'),
      onOpen: open == null || grip != null ? null : (_) => open(),
      title: grip == null ? t('doesNotAgree') : null,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            if (grip != null)
              BesideGrip(grip, child: Text(t('doesNotAgree'), style: context.type.titleMedium)),
            Figure(Metric.from(one['difference']), size: FigureSize.high),
            if (grip != null && open != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(caseName(context, about), onPressed: open),
              )
            else
              Text(caseName(context, about), style: context.type.titleSmall),
            Text(titleIn(strings, one['reason']), style: context.type.bodyMedium),
            Text(
              [
                // One side alone has the amount: then it is the figure, and only what is not there is said.
                for (final side in missing == null ? const ['expected', 'observed'] : [missing])
                  '${t(side)}: ${amountSaid(strings, one[side])}',
                together(strings, [
                  titleIn(strings, one['kind']),
                  if (caseMark(strings, one['state']) case final mark?) amidLine(mark.word),
                  strings.plural('enterprise.ties.days', idOf(one['days'])),
                ]),
                if (one['waits_for_a_second'] == true) t('waitsForOther'),
              ].join('\n'),
              style: context.type.bodySmall,
            ),
            if (cases.length > 1)
              FirstRows([
                for (final one in cases.skip(1)) CaseTile(one, onTap: opens(one), isInPanel: true),
              ]),
          ],
        ),
      ),
    );
  }
}

final Map<String, HueStep Function(Spectrum hues)> _words = {
  'ordered': (hues) => hues.violet,
  'invoiced': (hues) => hues.violet,
  'paid': (hues) => hues.azure,
  'given_back': (hues) => hues.coral,
  'paid_out': (hues) => hues.teal,
  'claimed': (hues) => hues.amber,
};

/// One sale by the words different systems have for its money, each as long as its amount on one measure for a currency.
/// They are names of the same money and never added. Those that say the same amount stand together, so that what is left
/// is where they part; what is only expected is hatched, and what nobody knows is one line.
class SaleWords extends StatelessWidget {
  const SaleWords(this.words, {super.key});

  final List<Json> words;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    double size(Json amount) => double.tryParse('${amount['value']}')?.abs() ?? 0;
    final most = <String, double>{};
    final rows = <({List<Json> names, List<Json> amounts, Json state})>[];
    final untold = <String, List<String>>{};
    for (final word in words) {
      final amounts = rowsOf(word['amounts']);
      final state = mapOf(word['state']);
      if (word['hidden'] == true || amounts.isEmpty) {
        final why = word['hidden'] == true ? moneySay(strings, 'hidden') : titleIn(strings, state);
        untold.putIfAbsent(why, () => []).add(titleIn(strings, word));
        continue;
      }
      for (final one in amounts) {
        final currency = '${one['currency']}';
        most[currency] = math.max(most[currency] ?? 0, size(one));
      }
      String told(List<Json> all) => all.map((one) => amountSaid(strings, one)).join('|');
      final same = rows
          .where((row) => row.state['key'] == state['key'] && told(row.amounts) == told(amounts))
          .firstOrNull;
      same == null
          ? rows.add((names: [word], amounts: amounts, state: state))
          : same.names.add(word);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        for (final row in rows)
          MergeSemantics(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(
                  together(strings, [
                    for (final (at, word) in row.names.indexed)
                      at == 0 ? titleIn(strings, word) : amidLine(titleIn(strings, word)),
                  ]),
                  style: context.type.titleSmall,
                ),
                for (final amount in row.amounts) ...[
                  Figure(Metric.from(amount), size: FigureSize.head),
                  for (final word in row.names)
                    Stretches([
                      (
                        from: 0,
                        to: (most['${amount['currency']}'] ?? 0) > 0
                            ? math.max(0.01, size(amount) / most['${amount['currency']}']!)
                            : 0.01,
                        look: const ['expected', 'estimated', 'forecast'].contains(row.state['key'])
                            ? StretchLook.hatched
                            : StretchLook.whole,
                        hue: _words['${word['key']}'] ?? (hues) => hues.sky,
                      ),
                    ], high: row.names.length > 1 ? 8 : 14),
                ],
                Text(titleIn(strings, row.state), style: context.type.bodySmall),
              ],
            ),
          ),
        if (untold.isNotEmpty)
          ProseText(
            [
              for (final MapEntry(key: why, value: names) in untold.entries)
                '${together(strings, [for (final (at, name) in names.indexed) at == 0 ? name : amidLine(name)])}: $why',
            ].join('\n'),
          ),
      ],
    );
  }
}

/// The word of the sale that says what reaches the company, or null where the record is no sale or nobody told.
Json? reachesOf(Json way) =>
    rowsOf(mapOf(way['sale'])['words'])
        .where((word) => word['key'] == 'paid_out' && rowsOf(word['amounts']).isNotEmpty)
        .firstOrNull;

/// The words of a state of a sale.
String stateSaid(Strings strings, Json word) =>
    saidBy(strings, mapOf(word['state'])['title']) ?? '';
