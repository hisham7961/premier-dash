/// What the page of the briefs is led by: the two lists it holds, each by how many are in it, and the drawing of the
/// one that is open. The briefs lie on their days, a line for each kind, and one that nobody took on is a ring; the
/// messages lie by the way they went and what became of them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/words.dart' show beside;
import 'brief_points.dart';
import 'brief_work.dart' show isTaken;
import 'office_parts.dart';
import 'write_brief.dart';

class BriefingsLead extends StatelessWidget {
  const BriefingsLead({
    super.key,
    required this.written,
    required this.sent,
    required this.isSent,
    required this.onChoose,
    required this.onKind,
    required this.desk,
    this.grip,
  });

  /// The first page of each list, with how many there are.
  final Json written;
  final Json sent;
  final bool isSent;
  final void Function(bool isSent) onChoose;

  /// Leaves one kind of brief in the list under it.
  final void Function(String kind) onKind;
  final OfficeDesk desk;
  final Cuts? grip;

  static int _all(Json answer) => howMany(mapOf(answer['meta'])['total']);

  @override
  Widget build(BuildContext context) {
    final notch = grip?.bottomEnd;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      padding: notch == null ? Tile.room : Tile.room.copyWith(bottom: 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  for (final (answer, key, isOne) in [
                    (written, 'list', false),
                    (sent, 'sent', true),
                  ])
                    Expanded(
                      child: _List(
                        say(context, 'briefings.$key'),
                        _all(answer),
                        isChosen: isSent == isOne,
                        onTap: () => onChoose(isOne),
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(height: Space.four),
            if (isSent)
              _Ways(rowsOf(sent['data']))
            else
              _Days(rowsOf(written['data']), onKind: onKind),
            Container(
              constraints: BoxConstraints(minHeight: notch == null ? 0 : notch.height + Space.two),
              alignment: AlignmentDirectional.centerStart,
              padding: EdgeInsetsDirectional.only(
                top: Space.three,
                bottom: notch == null ? 0 : Space.three,
                end: notch?.width ?? 0,
              ),
              child: isSent ? null : WriteBrief(desk: desk),
            ),
          ],
        ),
      ),
    );
  }
}

class _List extends StatelessWidget {
  const _List(this.name, this.count, {required this.isChosen, required this.onTap});

  final String name;
  final int count;
  final bool isChosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final ink = isChosen ? shades.onBone : shades.text;

    return Semantics(
      button: true,
      selected: isChosen,
      label: '$name: $count',
      excludeSemantics: true,
      child: Material(
        color: isChosen ? shades.bone : shades.up,
        borderRadius: BorderRadius.circular(Corner.inner),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(Space.three),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  countOf(context, count),
                  style: (isChosen ? FigureSize.high : FigureSize.head)
                      .style(context)
                      .copyWith(color: ink),
                ),
                Text(name, style: context.type.labelMedium?.copyWith(color: ink)),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// A name and what lies beside it on one line.
class _Lane extends StatelessWidget {
  const _Lane(this.name, {required this.says, required this.child, this.onTap});

  final String name;
  final String says;
  final Widget child;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: onTap != null,
    label: '$name: $says',
    excludeSemantics: true,
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(Corner.inner),
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 48),
        child: Row(
          spacing: Space.three,
          children: [
            SizedBox(width: 76, child: Text(name, style: context.type.labelMedium, maxLines: 2)),
            Expanded(child: child),
          ],
        ),
      ),
    ),
  );
}

/// The briefs of the first page on their days. Time runs from left to right in both languages.
class _Days extends StatelessWidget {
  const _Days(this.briefs, {required this.onKind});

  final List<Json> briefs;
  final void Function(String kind) onKind;

  static DateTime? _dayOf(Json brief) {
    final day = DateTime.tryParse('${brief['made_at']}')?.toLocal();

    return day == null ? null : DateTime.utc(day.year, day.month, day.day);
  }

  @override
  Widget build(BuildContext context) {
    final days = [for (final one in briefs) ?_dayOf(one)]..sort();
    if (days.isEmpty) {
      return Text(say(context, 'briefings.none'), style: context.type.headlineSmall);
    }
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final (from, until) = (days.first, days.last);
    final wide = until.difference(from).inDays;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final kind in const ['event', ...rhythms])
          if (briefs.where((one) => one['kind'] == kind).toList() case final own
              when own.isNotEmpty)
            _Lane(
              say(context, 'kinds.$kind'),
              says: strings.plural('list.count', own.length),
              onTap: () => onKind(kind),
              child: _Marks([
                for (final day in {for (final one in own) ?_dayOf(one)})
                  (
                    wide == 0 ? 1.0 : day.difference(from).inDays / wide,
                    [
                      for (final one in own)
                        if (_dayOf(one) == day) one,
                    ],
                  ),
              ]),
            ),
        Padding(
          padding: const EdgeInsetsDirectional.only(start: 76 + Space.three),
          child: Row(
            textDirection: TextDirection.ltr,
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              for (final day in {from, until})
                Flexible(
                  child: Text(
                    formats.dateShort(day.toIso8601String()),
                    style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(height: Space.two),
        Wrap(
          spacing: Space.four,
          runSpacing: Space.one,
          children: [
            for (final (mark, words) in [
              (PointLight(context.hues.teal, size: Space.two), 'with'),
              (_Ring(context.hues.amber, count: 1, size: Space.three), 'without'),
            ])
              Row(
                mainAxisSize: MainAxisSize.min,
                spacing: Space.two,
                children: [
                  mark,
                  Flexible(
                    child: Text(
                      strings('strategy.phone.brief.$words'),
                      style: context.type.bodySmall,
                    ),
                  ),
                ],
              ),
          ],
        ),
      ],
    );
  }
}

/// The briefs of one kind along the line of the days, those of one day in one mark with their number.
class _Marks extends StatelessWidget {
  const _Marks(this.days);

  final List<(double, List<Json>)> days;

  static const _size = 22.0;

  @override
  Widget build(BuildContext context) => SizedBox(
    height: _size,
    child: LayoutBuilder(
      builder: (context, room) => Stack(
        children: [
          Positioned(
            left: 0,
            right: 0,
            top: _size / 2 - 0.5,
            height: 1,
            child: ColoredBox(color: context.shades.line),
          ),
          for (final (at, own) in days)
            Positioned(
              left: at * (room.maxWidth - _size),
              top: 0,
              child: own.every(isTaken)
                  ? _Whole(context.hues.teal, count: own.length)
                  : _Ring(
                      hueOfGravity(byGravity(own).first['severity'], context.hues),
                      count: own.length,
                      size: _size,
                    ),
            ),
        ],
      ),
    ),
  );
}

/// A number inside a mark, as large as the mark lets it be.
class _Count extends StatelessWidget {
  const _Count(this.count, this.style);

  final int count;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) =>
      MediaQuery.withNoTextScaling(child: Text('$count', style: style));
}

class _Whole extends StatelessWidget {
  const _Whole(this.hue, {required this.count});

  final HueStep hue;
  final int count;

  @override
  Widget build(BuildContext context) => Container(
    width: _Marks._size,
    height: _Marks._size,
    alignment: Alignment.center,
    decoration: BoxDecoration(shape: BoxShape.circle, color: hue.hue),
    child: count < 2 ? null : _Count(count, context.type.labelSmall?.copyWith(color: hue.on)),
  );
}

class _Ring extends StatelessWidget {
  const _Ring(this.hue, {required this.count, required this.size});

  /// Null where nobody weighed it.
  final HueStep? hue;
  final int count;
  final double size;

  @override
  Widget build(BuildContext context) => Container(
    width: size,
    height: size,
    alignment: Alignment.center,
    decoration: BoxDecoration(
      shape: BoxShape.circle,
      color: context.shades.tile,
      border: Border.all(color: hue?.hue ?? context.shades.text3, width: 2),
    ),
    child: count < 2 ? null : _Count(count, context.type.labelSmall),
  );
}

/// What became of the latest messages, a light for each on the line of the way it went.
class _Ways extends StatelessWidget {
  const _Ways(this.sent);

  final List<Json> sent;

  @override
  Widget build(BuildContext context) {
    if (sent.isEmpty) {
      return Text(say(context, 'briefings.noneSent'), style: context.type.titleMedium);
    }
    final strings = Strings.of(context);
    final went = <String, List<String>>{};
    for (final one in sent) {
      for (final way in rowsOf(one['deliveries'])) {
        went.putIfAbsent('${way['channel']}', () => []).add('${way['outcome']}');
      }
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(
          strings('strategy.phone.brief.ways', {'n': countOf(context, sent.length)}),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
        for (final MapEntry(key: way, value: outcomes) in went.entries) ...[
          _Lane(
            say(context, 'ways.$way'),
            says: _came(context, outcomes),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              spacing: Space.one,
              children: [
                Wrap(
                  spacing: Space.one,
                  runSpacing: Space.one,
                  children: [
                    for (final outcome in outcomes)
                      PointLight(hueOfOutcome(outcome, context.hues), size: Space.two),
                  ],
                ),
                Text(
                  _came(context, outcomes),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              ],
            ),
          ),
        ],
      ],
    );
  }

  static String _came(BuildContext context, List<String> outcomes) => beside(Strings.of(context), [
    for (final one in {...outcomes})
      '${say(context, 'ways.outcomes.$one')} ${outcomes.where((other) => other == one).length}',
  ]);
}

/// Null is a way nothing went by: not set up, not allowed, no address.
HueStep? hueOfOutcome(Object? outcome, Spectrum hues) => switch (outcome) {
  'accepted' => hues.teal,
  // One that waits for the morning is no fault.
  'quiet_hours' => hues.sky,
  'failed' => hues.coral,
  'dead_address' => hues.amber,
  _ => null,
};
