/// A line that is drawn sideways, going out at the edge behind which there is more of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';

/// Holds something that scrolls sideways. Where a part of it lies past an edge the line goes out there, so that a name
/// that stops at the edge is seen to go on; at an end nothing goes out.
class MoreAside extends StatefulWidget {
  const MoreAside({super.key, required this.child, this.wide = 34});

  final Widget child;
  final double wide;

  @override
  State<MoreAside> createState() => _MoreAsideState();
}

class _MoreAsideState extends State<MoreAside> {
  bool _isBefore = false;
  bool _isAfter = false;

  bool _look(ScrollMetrics now) {
    if (now.axis != Axis.horizontal) return false;
    final (before, after) = (now.extentBefore > 2, now.extentAfter > 2);
    if (before == _isBefore && after == _isAfter) return false;
    // The first word of it comes while the line is being laid out.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        setState(() {
          _isBefore = before;
          _isAfter = after;
        });
      }
    });

    return false;
  }

  @override
  Widget build(BuildContext context) {
    const whole = Color(0xFF000000);
    const none = Color(0x00000000);

    return NotificationListener<ScrollMetricsNotification>(
      onNotification: (told) => _look(told.metrics),
      child: NotificationListener<ScrollUpdateNotification>(
        onNotification: (told) => _look(told.metrics),
        child: ShaderMask(
          blendMode: BlendMode.dstIn,
          shaderCallback: (area) {
            final edge = area.width <= 0 ? 0.0 : (widget.wide / area.width).clamp(0.0, 0.4);

            return LinearGradient(
              begin: AlignmentDirectional.centerStart,
              end: AlignmentDirectional.centerEnd,
              colors: [_isBefore ? none : whole, whole, whole, _isAfter ? none : whole],
              stops: [0, edge, 1 - edge, 1],
            ).createShader(area, textDirection: Directionality.of(context));
          },
          // What lies past an edge is outside the light and dark of the mask, and would stand there whole again. Above and
          // below nothing is cut: the ring of what has the keyboard lies there.
          child: ClipRect(clipper: const _Aside(), child: widget.child),
        ),
      ),
    );
  }
}

class _Aside extends CustomClipper<Rect> {
  const _Aside();

  @override
  Rect getClip(Size size) => Rect.fromLTRB(0, -Space.two, size.width, size.height + Space.two);

  @override
  bool shouldReclip(_Aside before) => false;
}
