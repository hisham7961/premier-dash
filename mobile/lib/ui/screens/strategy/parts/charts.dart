/// Two pictures the center compares things with: a field of points on two axes, and a grid of a few steps
/// each way. Every point carries a number, and the list under the picture says whose it is with both of
/// its values, so nothing is read from the picture alone. A screen reader hears one sentence for the
/// picture and then the list.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';

/// One thing in a [ScatterField], with its place on both axes in percent or points of a hundred. A value
/// that is not known is null: the thing is listed and has no point.
typedef ScatterPoint = ({String name, num? across, num? up, VoidCallback? onTap});

class ScatterField extends StatelessWidget {
  const ScatterField({
    super.key,
    required this.points,
    required this.across,
    required this.up,
    this.sentence,
  });

  /// The most a phone can tell apart in one picture. The list has all of them.
  static const mostDrawn = 24;

  final List<ScatterPoint> points;

  /// What the axes stand for.
  final String across;
  final String up;

  /// What the picture shows, for whoever cannot see it. How many there are and the axes otherwise.
  final String? sentence;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final formats = Formats(strings.locale.languageCode);
    final known = [
      for (final point in points)
        if (point.across != null && point.up != null) point,
    ];
    final unplaced = [
      for (final point in points)
        if (point.across == null || point.up == null) point,
    ];
    final drawn = known.take(mostDrawn).toList();
    String value(num? value) =>
        value == null ? strings('strategy.parts.chart.notKnown') : formats.count(value);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (drawn.isNotEmpty) ...[
          Text(up, style: small),
          const SizedBox(height: 4),
          Semantics(
            label:
                sentence ??
                strings('strategy.parts.chart.scatterSays', {
                  'count': formats.count(drawn.length),
                  'across': across,
                  'up': up,
                }),
            child: ExcludeSemantics(
              child: SizedBox(
                height: 240,
                child: CustomPaint(
                  size: Size.infinite,
                  painter: _Field(
                    at: [for (final one in drawn) (_share(one.across!), _share(one.up!))],
                    dot: colors.brand,
                    ink: Theme.of(context).colorScheme.surface,
                    guide: colors.subtle,
                    rightToLeft: Directionality.of(context) == TextDirection.rtl,
                  ),
                ),
              ),
            ),
          ),
          const SizedBox(height: 4),
          Text(across, style: small, textAlign: TextAlign.end),
          const SizedBox(height: 8),
        ],
        for (final (index, point) in [...known, ...unplaced].indexed) ...[
          if (index > 0) const Divider(),
          ListTile(
            contentPadding: EdgeInsets.zero,
            leading: index < drawn.length ? _Number(index + 1) : null,
            title: Text(isolated(point.name)),
            subtitle: Text(
              '$across: ${value(point.across)}\n$up: ${value(point.up)}',
              style: small,
            ),
            onTap: point.onTap,
          ),
        ],
      ],
    );
  }

  static double _share(num value) => (value / 100).clamp(0, 1).toDouble();
}

/// The number of a point, as it stands in the picture.
class _Number extends StatelessWidget {
  const _Number(this.number);

  final int number;

  @override
  Widget build(BuildContext context) => CircleAvatar(
    radius: 13,
    backgroundColor: PremierColors.of(context).brand,
    child: Text(
      '$number',
      textScaler: TextScaler.noScaling,
      style: TextStyle(
        fontSize: 12,
        fontWeight: FontWeight.w600,
        color: Theme.of(context).colorScheme.surface,
      ),
    ),
  );
}

class _Field extends CustomPainter {
  const _Field({
    required this.at,
    required this.dot,
    required this.ink,
    required this.guide,
    required this.rightToLeft,
  });

  final List<(double, double)> at;
  final Color dot;
  final Color ink;
  final Color guide;

  /// The lower end of the axis stands where a line of this language begins.
  final bool rightToLeft;

  static const _radius = 11.0;

  @override
  void paint(Canvas canvas, Size size) {
    final lines = Paint()
      ..color = guide.withValues(alpha: 0.35)
      ..strokeWidth = 1;
    for (final step in const [0.0, 0.5, 1.0]) {
      canvas
        ..drawLine(Offset(0, size.height * step), Offset(size.width, size.height * step), lines)
        ..drawLine(Offset(size.width * step, 0), Offset(size.width * step, size.height), lines);
    }

    final (wide, high) = (size.width - _radius * 2, size.height - _radius * 2);
    // The first of the list lies on top where two fall together.
    for (final (index, (across, up)) in at.indexed.toList().reversed) {
      final centre = Offset(
        _radius + wide * (rightToLeft ? 1 - across : across),
        _radius + high * (1 - up),
      );
      canvas
        ..drawCircle(centre, _radius, Paint()..color = dot)
        ..drawCircle(
          centre,
          _radius,
          Paint()
            ..color = ink
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1.5,
        );
      final number = TextPainter(
        text: TextSpan(
          text: '${index + 1}',
          style: TextStyle(color: ink, fontSize: 11, fontWeight: FontWeight.w600),
        ),
        textDirection: TextDirection.ltr,
      )..layout();
      number.paint(canvas, centre - Offset(number.width / 2, number.height / 2));
    }
  }

  @override
  bool shouldRepaint(_Field old) =>
      old.at != at || old.dot != dot || old.guide != guide || old.rightToLeft != rightToLeft;
}

/// One thing in a [StepMatrix]: its step on both axes, counted from the lowest.
typedef MatrixEntry = ({String name, int across, int up, VoidCallback? onTap});

/// A grid of a few steps each way, how likely against how grave for instance. A cell says how many stand
/// in it, and a tap lists them. Under it stand all of them, the gravest cell first.
class StepMatrix extends StatefulWidget {
  const StepMatrix({
    super.key,
    required this.entries,
    required this.across,
    required this.up,
    required this.acrossSteps,
    required this.upSteps,
  });

  final List<MatrixEntry> entries;
  final String across;
  final String up;

  /// What the steps are called, from the lowest.
  final List<String> acrossSteps;
  final List<String> upSteps;

  @override
  State<StepMatrix> createState() => _StepMatrixState();
}

class _StepMatrixState extends State<StepMatrix> {
  (int, int)? _chosen;

  List<MatrixEntry> _in((int, int) cell) => [
    for (final one in widget.entries)
      if ((one.across, one.up) == cell) one,
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final shown = _chosen == null ? [...widget.entries] : _in(_chosen!);
    shown.sort((a, b) => (b.across + b.up).compareTo(a.across + a.up));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(widget.up, style: small),
        const SizedBox(height: 6),
        for (var up = widget.upSteps.length - 1; up >= 0; up--)
          Padding(
            padding: const EdgeInsets.only(bottom: 4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(widget.upSteps[up], style: small),
                const SizedBox(height: 2),
                Row(
                  spacing: 4,
                  children: [
                    for (var across = 0; across < widget.acrossSteps.length; across++)
                      Expanded(child: _cell(context, strings, across, up)),
                  ],
                ),
              ],
            ),
          ),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 4,
          children: [
            for (final step in widget.acrossSteps)
              Expanded(
                child: Text(step, style: small, textAlign: TextAlign.center),
              ),
          ],
        ),
        const SizedBox(height: 4),
        Text(widget.across, style: small, textAlign: TextAlign.end),
        const SizedBox(height: 8),
        if (_chosen case (final across, final up))
          Row(
            children: [
              Expanded(
                child: Text(
                  strings('strategy.parts.chart.cell', {
                    'up': widget.upSteps[up],
                    'across': widget.acrossSteps[across],
                  }),
                  style: Theme.of(context).textTheme.titleSmall,
                ),
              ),
              TextButton(
                onPressed: () => setState(() => _chosen = null),
                child: Text(strings('strategy.parts.chart.showAll')),
              ),
            ],
          ),
        for (final (index, one) in shown.indexed) ...[
          if (index > 0) const Divider(),
          ListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(isolated(one.name)),
            subtitle: Text(
              '${widget.up}: ${widget.upSteps[one.up]}\n${widget.across}: ${widget.acrossSteps[one.across]}',
              style: small,
            ),
            onTap: one.onTap,
          ),
        ],
      ],
    );
  }

  Widget _cell(BuildContext context, Strings strings, int across, int up) {
    final colors = PremierColors.of(context);
    final scheme = Theme.of(context).colorScheme;
    final held = _in((across, up)).length;
    final most = widget.acrossSteps.length + widget.upSteps.length - 2;
    // The two light grades of the app carry its text, the darkest one its ground, as in the risk grid.
    final (fill, ink) = held == 0
        ? (scheme.surfaceContainerHighest.withValues(alpha: 0.4), colors.muted)
        : switch (most == 0 ? 0 : ((across + up) * 2 / most).round()) {
            0 => (colors.heat[0], colors.text),
            1 => (colors.heat[1], colors.text),
            _ => (colors.heat[3], scheme.surfaceContainer),
          };

    return Semantics(
      button: held > 0,
      selected: _chosen == (across, up),
      label: strings('strategy.parts.chart.cellSays', {
        'count': Formats(strings.locale.languageCode).count(held),
        'up': widget.upSteps[up],
        'across': widget.acrossSteps[across],
      }),
      excludeSemantics: true,
      child: Material(
        color: fill,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(6),
          side: _chosen == (across, up)
              ? BorderSide(color: colors.text, width: 2)
              : BorderSide.none,
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: held == 0 ? null : () => setState(() => _chosen = (across, up)),
          child: SizedBox(
            height: 48,
            child: Center(
              child: held == 0
                  ? null
                  : Text(
                      '$held',
                      style: TextStyle(fontWeight: FontWeight.w700, color: ink),
                    ),
            ),
          ),
        ),
      ),
    );
  }
}
