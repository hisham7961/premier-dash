/// The way of the work through the office, from the clock that begins it to what has ended: five stations with how many stand
/// at each. The line is broken behind a station where nothing goes on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/moments.dart';
import 'health_words.dart';
import 'ops_words.dart';

typedef _Station = ({
  String name,
  Object? count,
  IconData? sign,
  HueStep? hue,
  bool isBroken,
  List<String> notes,
});

class RunningWay extends StatelessWidget {
  const RunningWay(this.now, {super.key});

  /// `GET health`, or the same over all offices.
  final Json now;

  List<_Station> _stations(BuildContext context) {
    final strings = Strings.of(context);
    final hues = context.hues;
    String t(String key, [Map<String, Object?>? args]) => opsSay(strings, 'health.$key', args);
    final [runs, schedules] = [mapOf(now['runs']), mapOf(now['schedules'])];
    final looks = rowsOf(now['looks']);
    bool some(Object? count) => count is num && count > 0;
    final isLate = looks.any((one) => one['late'] == true);
    final isStuck =
        some(runs['without_a_worker']) ||
        mapOf(now['queue'])['why'] != null ||
        rowsOf(now['alarms']).any((one) => one['key'] == 'waits');

    return [
      (
        name: t('clockShort'),
        count: null,
        sign: isLate ? Signs.warning : Signs.check,
        hue: isLate ? hues.coral : hues.teal,
        isBroken: isLate,
        notes: [
          for (final look in looks)
            '${t('look.${look['command']}')}: '
                '${look['last'] == null ? t('neverLooked') : momentInRow(context, look['last'])}',
        ],
      ),
      (
        name: t('due'),
        count: schedules['due_and_waiting'],
        sign: null,
        hue: some(schedules['due_and_waiting']) ? hues.amber : null,
        isBroken: false,
        notes: [
          '${t('on')}: ${countOf(context, schedules['on'])}',
          if (some(schedules['missed']))
            '${t('missedShort')}: ${countOf(context, schedules['missed'])}',
        ],
      ),
      (
        name: t('waiting'),
        count: runs['waiting'],
        sign: null,
        hue: some(runs['waiting']) ? (isStuck ? hues.coral : hues.sky) : null,
        isBroken: isStuck,
        notes: [
          if (runs['waiting_since'] != null)
            asALine(t('waitingSince', {'when': momentInRow(context, runs['waiting_since'])})),
        ],
      ),
      (
        name: t('going'),
        count: runs['going_on'],
        sign: null,
        hue: some(runs['going_on']) ? hues.lime : null,
        isBroken: false,
        notes: [
          if (runs['places'] case final num places)
            strings.plural('workforce.ops.health.places', places.toInt()),
          if (runs['gives_way_to'] != null) t('givesWay'),
        ],
      ),
      (
        name: t('ended'),
        count: runs['ended'],
        sign: null,
        hue: some(runs['ended']) ? hues.teal : null,
        isBroken: false,
        notes: [
          if (some(runs['failed'])) '${t('failed')}: ${countOf(context, runs['failed'])}',
          switch (runs['seconds_half']) {
            final num half => '${t('half')} ${soLong(strings, half)}',
            _ => t(some(runs['ended']) ? 'notKnown' : 'nothingEnded'),
          },
        ],
      ),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final stations = _stations(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (at, one) in stations.indexed)
          MergeSemantics(child: _row(context, one, isLast: at == stations.length - 1)),
      ],
    );
  }

  Widget _row(BuildContext context, _Station one, {required bool isLast}) {
    final (shades, hues) = (context.shades, context.hues);
    final size = MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.4).scale(46);
    final ink = one.hue?.on ?? shades.text3;

    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Column(
            children: [
              Container(
                width: size,
                height: size,
                alignment: Alignment.center,
                decoration: bead(context, one.hue?.hue ?? hues.mute.hue.withValues(alpha: 0.25)),
                child: one.sign != null
                    ? Icon(one.sign, size: 24, color: ink)
                    : Text(
                        countOf(context, one.count),
                        style: FigureSize.head.style(context).copyWith(color: ink),
                      ),
              ),
              if (!isLast)
                Expanded(
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(minHeight: Space.four),
                    child: CustomPaint(
                      painter: _Line(
                        one.isBroken ? hues.coral.hue : shades.text3,
                        isBroken: one.isBroken,
                      ),
                      size: const Size(4, double.infinity),
                    ),
                  ),
                ),
            ],
          ),
          Expanded(
            child: Padding(
              padding: EdgeInsets.only(top: Space.one, bottom: isLast ? 0 : Space.four),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(one.name, style: context.type.titleSmall),
                  for (final note in one.notes) Text(note, style: context.type.bodySmall),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _Line extends CustomPainter {
  const _Line(this.color, {required this.isBroken});

  final Color color;
  final bool isBroken;

  @override
  bool shouldRepaint(_Line old) => old.color != color || old.isBroken != isBroken;

  @override
  void paint(Canvas canvas, Size size) {
    final ink = Paint()
      ..color = color
      ..strokeWidth = size.width;
    final middle = size.width / 2;
    if (!isBroken) {
      canvas.drawLine(Offset(middle, 0), Offset(middle, size.height), ink);
      return;
    }
    for (var at = 4.0; at < size.height - 2; at += 9) {
      canvas.drawLine(Offset(middle, at), Offset(middle, at + 4), ink);
    }
  }
}
