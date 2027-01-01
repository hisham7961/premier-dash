/// What sources told otherwise than usual: along its days, one of them with its answer under the thumb, and all of them by
/// the source that told them.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart';
import '../../../../data/enterprise/trust_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import 'trust_words.dart';

/// What a source told on a day beside what is usual there.
class AgainstUsual {
  AgainstUsual._(String found, String usual, this.currency)
    : found = Decimal.tryParse(found)!,
      usual = Decimal.tryParse(usual)!,
      atFound = double.parse(found).abs(),
      atUsual = double.parse(usual).abs();

  final Decimal found;
  final Decimal usual;

  /// Their places in a drawing, and no figures.
  final double atFound;
  final double atUsual;

  /// Null where records are counted.
  final String? currency;

  bool get isOver => atFound > atUsual;

  late final int _places = currency == null ? 0 : placesIn(currency, [found, usual]);

  String said(Formats formats, Decimal one) =>
      isolated([formats.decimal(one, places: _places), ?currency].join(' '));

  Widget figure(Decimal one, TextStyle? style) =>
      Digits(one, currency: currency, decimals: _places, style: style, mayFold: true);

  static final _amount = RegExp(
    r'^(-?\d+(?:\.\d+)?) ([A-Z]{3}), where (-?\d+(?:\.\d+)?) \2 are usual\.$',
  );
  static final _count = RegExp(r'^(-?\d+(?:\.\d+)?) records, where (-?\d+(?:\.\d+)?) are usual\.$');

  /// Out of the server's own sentence, as the web reads it; null where the change is no figure.
  static AgainstUsual? of(Json drift) {
    final says = '${mapOf(drift['says'])['text'] ?? ''}';
    if (_amount.firstMatch(says) case final its?) {
      return AgainstUsual._(its[1]!, its[3]!, its[2]);
    }
    if (_count.firstMatch(says) case final its?) {
      return AgainstUsual._(its[1]!, its[2]!, null);
    }

    return null;
  }
}

/// The changes of one source, and of these the ones that are counted in one unit.
class ToldBy {
  ToldBy(this.source);

  final String source;
  final drifts = <Json>[];
  final lanes = <String, List<Json>>{};

  /// By who told them, the newest first, as they come.
  static List<ToldBy> all(List<Json> drifts) {
    final found = <String, ToldBy>{};
    for (final one in drifts) {
      final its = found.putIfAbsent('${one['source']}', () => ToldBy('${one['source']}'));
      its.drifts.add(one);
      its.lanes.putIfAbsent(laneOf(one), () => []).add(one);
    }

    return [...found.values];
  }

  static String laneOf(Json drift) => [
    drift['source'],
    mapOf(drift['dataset_title'])['text'],
    mapOf(drift['kind_title'])['text'],
    AgainstUsual.of(drift)?.currency,
  ].join('|');

  /// Its kinds of data, each with the figures that rest on it: every change of one kind names the same.
  Map<String, Json> get kinds => {
    for (final one in drifts.reversed) '${mapOf(one['dataset_title'])['text']}': one,
  };
}

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    trustSay(strings, key, args);

/// What was told against what is usual, a lane for each thing and all of them over the same days, with how many of them there are. A finger on a lane
/// reads the day under it.
class ChangesLead extends StatefulWidget {
  const ChangesLead(
    this.groups, {
    super.key,
    required this.total,
    required this.conflicts,
    required this.isSettled,
    this.grip,
  });

  final List<ToldBy> groups;
  final int total;

  /// How many records contradict each other. Null where nobody said.
  final int? conflicts;
  final bool isSettled;
  final Cuts? grip;

  @override
  State<ChangesLead> createState() => _ChangesLeadState();
}

class _ChangesLeadState extends State<ChangesLead> {
  Json? _near;

  static DateTime? _day(Json drift) => DateTime.tryParse('${drift['day']}T00:00:00Z');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final all = [for (final one in widget.groups) ...one.drifts];
    final days = [for (final one in all) ?_day(one)]..sort();
    final now = DateTime.now();
    final today = DateTime.utc(now.year, now.month, now.day);
    final last = days.isEmpty || days.last.isBefore(today) ? today : days.last;
    final short = last.subtract(const Duration(days: 13));
    final first = days.isEmpty || days.first.isAfter(short) ? short : days.first;
    final read = [for (final one in all) ?AgainstUsual.of(one)];
    String iso(DateTime day) => day.toIso8601String().substring(0, 10);

    // The days somebody points at, or what the colours say: beside what grips in, so that the lime comes up.
    Widget footOf(BuildContext context) => _near != null
        ? ProseText(
            '${isolated(formats.dayInList('${_near!['day']}'))}: ${wordsOf(strings, _near!['says'])}',
            style: context.type.bodyMedium,
          )
        : read.isEmpty
        ? const SizedBox.shrink()
        : DrawingKey([
            (_t(strings, 'upToUsual'), context.shades.text3),
            if (read.any((one) => one.isOver)) (_t(strings, 'overUsual'), context.hues.amber.hue),
            if (read.any((one) => !one.isOver)) (_t(strings, 'underUsual'), null),
          ]);

    return Tile(
      rank: Rank.lead,
      title: _t(strings, 'drifts'),
      grip: widget.grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Wrap(
              crossAxisAlignment: WrapCrossAlignment.end,
              spacing: Space.three,
              children: [
                Digits(Decimal.tryParse(widget.total), style: FigureSize.hero.style(context)),
                Padding(
                  padding: const EdgeInsets.only(bottom: Space.two),
                  child: Text(
                    _t(strings, widget.isSettled ? 'settled' : 'waitingFact'),
                    style: context.type.bodyMedium,
                  ),
                ),
              ],
            ),
            if (widget.conflicts == 0)
              Text(_t(strings, 'noConflicts'), style: context.type.bodySmall)
            else if (widget.conflicts case final many?)
              Text(
                '${_t(strings, 'conflicts')}: ${isolated('$many')}',
                style: context.type.bodyMedium,
              ),
            // The days stand over the lanes, so that what opens more of them does not come between the two.
            ExcludeSemantics(
              child: Row(
                textDirection: TextDirection.ltr,
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  for (final day in [first, last])
                    Text(formats.dayInList(iso(day)), style: context.type.labelSmall),
                ],
              ),
            ),
            // The first of them say what kind of thing it is; each stands by its source further down as well.
            ShortList(first: 2, [
              for (final group in widget.groups)
                for (final (at, lane) in group.lanes.values.indexed)
                  Padding(
                    padding: const EdgeInsets.only(bottom: Space.two),
                    child: _lane(context, strings, lane, (first, last), isFirst: at == 0),
                  ),
            ]),
            AboveGrip(widget.grip, child: footOf(context)),
          ],
        ),
      ),
    );
  }

  Widget _lane(
    BuildContext context,
    Strings strings,
    List<Json> lane,
    (DateTime, DateTime) reach, {
    required bool isFirst,
  }) {
    final read = AgainstUsual.of(lane.first);
    final what = together(strings, [
      wordsOf(strings, lane.first['dataset_title']),
      if (read != null) read.currency ?? _t(strings, 'records'),
    ]);
    final span = reach.$2.difference(reach.$1).inDays + 1;

    return Semantics(
      container: true,
      label: together(strings, [
        '${lane.first['source']}',
        what,
        strings.plural('enterprise.trust.changes', lane.length),
        wordsOf(strings, lane.first['says']),
      ]),
      excludeSemantics: true,
      child: LayoutBuilder(
        builder: (context, room) {
          void look(Offset at) {
            final day = at.dx / room.maxWidth * span - 0.5;
            double off(Json one) =>
                ((_day(one)?.difference(reach.$1).inDays ?? 0) - day).abs().toDouble();
            final nearest = lane.reduce((a, b) => off(b) < off(a) ? b : a);
            if (nearest != _near) setState(() => _near = nearest);
          }

          return GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTapDown: (at) => look(at.localPosition),
            onHorizontalDragUpdate: (at) => look(at.localPosition),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                if (isFirst)
                  NameAndFigure(
                    least: 120,
                    way: Directionality.of(context),
                    children: [
                      Text(what, style: context.type.bodyMedium),
                      Text(isolated('${lane.first['source']}'), style: context.type.bodySmall),
                    ],
                  )
                else
                  Text(what, style: context.type.bodyMedium),
                CustomPaint(
                  size: Size(room.maxWidth, 32),
                  painter: _Lane(context, [
                    for (final one in lane)
                      if (_day(one) case final day?)
                        (day.difference(reach.$1).inDays, AgainstUsual.of(one), one == _near),
                  ], span),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

/// One lane: up to the usual a column is quiet, over it amber, and what is missing up to it hatched; the usual is dashed across all days. A change that is no figure is
/// a ring on its day.
class _Lane extends Painted {
  _Lane(super.context, this.told, this.span);

  final List<(int, AgainstUsual?, bool)> told;
  final int span;

  @override
  List<Object?> get drawn => [
    for (final (day, its, isNear) in told) ...[day, its?.found, its?.usual, isNear],
    span,
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final slot = size.width / span;
    final wide = (slot - 3).clamp(4.0, 14.0);
    final floor = size.height - 1;
    final known = [for (final (_, its, _) in told) ?its];
    final most = known.fold(0.0, (sum, one) => math.max(sum, math.max(one.atFound, one.atUsual)));
    double high(double value) => most == 0 ? floor : floor - value / most * (floor - 3);
    final isPicked = told.any((one) => one.$3);
    canvas.drawRect(Rect.fromLTWH(0, floor, size.width, 1), Paint()..color = shades.edge);

    for (final (day, its, isNear) in told) {
      final middle = (day + 0.5) * slot;
      final strength = isPicked && !isNear ? 0.45 : 1.0;
      if (its == null) {
        canvas.drawCircle(
          Offset(middle, size.height / 2),
          6,
          Paint()
            ..color = hues.amber.hue.withValues(alpha: strength)
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2,
        );
        continue;
      }
      final (found, usual) = (high(its.atFound), high(its.atUsual));
      Rect column(double top, double foot) =>
          Rect.fromLTRB(middle - wide / 2, top, middle + wide / 2, foot);
      canvas.drawRect(
        column(math.max(found, usual), floor),
        Paint()..color = shades.text3.withValues(alpha: strength * 0.7),
      );
      final other = RRect.fromRectAndRadius(
        column(math.min(found, usual), math.max(found, usual)),
        const Radius.circular(2),
      );
      if (its.isOver) {
        canvas.drawRRect(other, Paint()..color = hues.amber.hue.withValues(alpha: strength));
      } else {
        hatch(canvas, other, color: hues.coral.hue.withValues(alpha: strength), step: 5);
      }
    }
    final order = [
      for (final (day, its, _) in told)
        if (its != null) (day, its.atUsual),
    ]..sort((a, b) => a.$1.compareTo(b.$1));
    if (order.isEmpty) return;
    final line = Path()..moveTo(0, high(order.first.$2));
    for (final (day, usual) in order) {
      line.lineTo((day + 0.5) * slot, high(usual));
    }
    line.lineTo(size.width, high(order.last.$2));
    final brush = Paint()
      ..color = shades.text2
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.4;
    for (final part in line.computeMetrics()) {
      for (var gone = 0.0; gone < part.length; gone += 7) {
        canvas.drawPath(part.extractPath(gone, math.min(gone + 4, part.length)), brush);
      }
    }
  }
}

/// Says what somebody found on that day. The act of the piece and of every row.
PageAct lookAct(BuildContext context, TrustRepository trust, Json drift) {
  final strings = Strings.of(context);

  return askAct(
    _t(strings, 'lookedAt'),
    title: _t(strings, 'lookTitle'),
    record: together(strings, [
      isolated('${drift['source']}'),
      wordsOf(strings, drift['dataset_title']),
      isolated(formatsOf(context).date('${drift['day']}')),
    ]),
    body: _t(strings, 'lookMeans'),
    asks: () async =>
        (_) => [noteAsk('why', _t(strings, 'why'), hint: _t(strings, 'whyHint'))],
    send: (answers) => trust.looked(drift['id'], '${answers['why']}'),
    done: _t(strings, 'kept'),
  );
}

/// The change to look at first: what was told and what is usual on one scale, whose it is, what to do about it, and the
/// answer.
class ChangeInHand extends StatelessWidget {
  const ChangeInHand(
    this.drift, {
    super.key,
    required this.trust,
    required this.mayDecide,
    this.grip,
  });

  final Json drift;
  final TrustRepository trust;
  final bool mayDecide;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final read = AgainstUsual.of(drift);
    final may = mayDecide && drift['may_look'] == true;
    final act = lookAct(context, trust, drift);

    return Tile(
      rank: may ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) {
          final formats = formatsOf(context);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(grip, child: Headline(_t(strings, 'lookFirst'))),
              if (read != null) ...[
                Wrap(
                  spacing: Space.two,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    read.figure(read.found, FigureSize.lead.style(context)),
                    if (read.currency == null)
                      Text(_t(strings, 'records'), style: context.type.bodyMedium),
                  ],
                ),
                Bullet(
                  value: read.atFound,
                  of: math.max(read.atFound, read.atUsual),
                  goal: read.atUsual,
                  high: 20,
                ),
                Text(
                  '${_t(strings, 'usual')} ${read.said(formats, read.usual)}',
                  style: context.type.titleSmall,
                ),
              ] else
                ProseText(wordsOf(strings, drift['says']), style: FigureSize.head.words(context)),
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  NameText('${drift['source']}', style: context.type.titleSmall),
                  ProseText(
                    together(strings, [
                      wordsOf(strings, drift['kind_title']),
                      wordsOf(strings, drift['dataset_title']),
                      isolated(formats.dayInList('${drift['day']}')),
                    ]),
                    style: context.type.bodyMedium,
                  ),
                ],
              ),
              // What to do about it is told to whoever reads it, also where another has to say that it was done.
              ProseText(wordsOf(strings, drift['mend']), style: context.type.bodyMedium),
              if (!may) ProseText(_t(strings, 'mayNotLook'), style: context.type.bodyMedium),
              if (may) ActBar(first: act),
              ProseText(
                restsOnIt(strings, rowsOf(drift['touches'])),
                style: context.type.bodySmall,
              ),
            ],
          );
        },
      ),
    );
  }
}

/// All of them by the source that told them: each opens in its place, with every day, what was told there and what is
/// usual, and the figures that rest on it named once.
class SourceChanges extends StatelessWidget {
  const SourceChanges(
    this.groups, {
    super.key,
    required this.trust,
    required this.mayDecide,
    required this.beside,
    required this.none,
    this.isWhole = true,
    this.foot,
  });

  final List<ToldBy> groups;
  final TrustRepository trust;
  final bool mayDecide;

  /// Which of them are shown, at the head.
  final Widget beside;

  /// Said where there is none.
  final String none;

  /// Nothing more is to be read, so that they can be counted.
  final bool isWhole;
  final Widget? foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return RowPanel(
      title: _t(strings, 'bySource'),
      beside: beside,
      foot: foot,
      children: [
        if (groups.isEmpty) ProseText(none, style: context.type.bodyMedium),
        for (final group in groups)
          FoldRow(
            key: ValueKey('source:${group.source}'),
            name: isolated(group.source),
            about: together(strings, [
              for (final one in group.kinds.values) wordsOf(strings, one['dataset_title']),
              if (isWhole) ...[
                strings.plural('enterprise.trust.changes', group.drifts.length),
                _t(strings, 'sinceDay', {'day': isolated(formats.dayInList(_oldest(group)))}),
              ],
            ]),
            isOpen: groups.length == 1 && group.drifts.length < 6,
            within: (context) => _within(context, strings, group),
          ),
      ],
    );
  }

  static String _oldest(ToldBy group) =>
      ([for (final one in group.drifts) '${one['day']}']..sort()).first;

  Widget _within(BuildContext context, Strings strings, ToldBy group) {
    final mends = {
      for (final one in group.drifts)
        if (one['may_look'] == true) wordsOf(strings, one['mend']),
    };

    // Of one kind of data the figures are named once, unless one of its changes holds up others than the next.
    String dataset(Json one) => '${mapOf(one['dataset_title'])['text']}';
    final others = {
      for (final MapEntry(key: name, value: first) in group.kinds.entries)
        if (group.drifts.any(
          (one) => dataset(one) == name && _rests(strings, one) != _rests(strings, first),
        ))
          name,
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (mends.length == 1) ProseText(mends.single, style: context.type.bodyMedium),
        for (final lane in group.lanes.values) ...[
          if (group.lanes.length > 1)
            Padding(
              padding: const EdgeInsets.only(top: Space.three),
              child: ProseText(
                together(strings, [
                  wordsOf(strings, lane.first['dataset_title']),
                  wordsOf(strings, lane.first['kind_title']),
                ]),
                style: context.type.titleSmall,
              ),
            ),
          ShortList([
            for (final one in lane)
              _row(
                context,
                strings,
                one,
                mends: mends.length > 1,
                areAlike: !others.contains(dataset(one)),
              ),
          ]),
        ],
        for (final one in group.kinds.values.where((one) => !others.contains(dataset(one))))
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: ProseText(
              [
                if (group.kinds.length > 1) wordsOf(strings, one['dataset_title']),
                _rests(strings, one),
              ].join('\n'),
              style: context.type.bodySmall,
            ),
          ),
      ],
    );
  }

  /// The figures that rest on it, by name.
  static String _rests(Strings strings, Json one) => rowsOf(one['touches']).isEmpty
      ? _t(strings, 'noFigure')
      : '${_t(strings, 'touches')}: ${together(strings, [for (final figure in rowsOf(one['touches'])) namedIn(strings, figure)])}';

  Widget _row(
    BuildContext context,
    Strings strings,
    Json one, {
    required bool mends,
    required bool areAlike,
  }) {
    final formats = formatsOf(context);
    final read = AgainstUsual.of(one);
    final may = mayDecide && one['may_look'] == true;
    final looked = one['looked_by'] == null
        ? null
        : _t(strings, 'lookedBy', {
            'name': isolated('${one['looked_by']}'),
            'day': isolated(formats.dayInList('${one['looked_at']}')),
          });

    return Semantics(
      hint: may ? _t(strings, 'lookedAt') : null,
      child: EntryRow(
        name: formats.dayInList('${one['day']}'),
        about: [
          if (read == null) wordsOf(strings, one['says']),
          if (one['may_look'] == true && mends) wordsOf(strings, one['mend']),
          if (!areAlike) _rests(strings, one),
          if (one['why'] != null) '${one['why']}',
          ?looked,
          if (one['may_look'] != true && looked == null) wordsOf(strings, one['state_title']),
        ].join('\n'),
        figure: read?.figure(read.found, EntryRow.figureStyle(context)),
        under: read == null
            ? null
            : '${_t(strings, 'usual')} ${isolated(formats.decimal(read.usual, places: read._places))}',
        way: may ? Signs.check : null,
        goesOn: may,
        onTap: may ? () => lookAct(context, trust, one).form!(context) : null,
      ),
    );
  }
}
