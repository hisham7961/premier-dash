/// How a page goes to a place in itself: gliding, or at once for whoever asked for less motion.
///
/// The platform takes the time out of what the framework moves by itself, not out of a scroll that is told how long to
/// take. So every way there asks here.
library;

import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';

/// How long the way to a place in a page may take.
Duration glide(BuildContext context, [Duration within = Time.slow]) =>
    MediaQuery.disableAnimationsOf(context) ? Duration.zero : within;

extension Glides on ScrollController {
  Future<void> glideTo(BuildContext context, double place, {Duration within = Time.slow}) async {
    final time = glide(context, within);
    if (time == Duration.zero) return jumpTo(place);
    await animateTo(place, duration: time, curve: spring);
  }
}
