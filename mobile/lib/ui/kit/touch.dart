/// What a finger feels. The one place that shakes the phone.
///
/// Each of these goes through the platform's own touch feedback, so a person who turned it off in the
/// settings of the phone feels nothing here either, and no permission is asked for.
library;

import 'package:flutter/services.dart';

abstract final class Feel {
  /// A choice moved: a segment, a tab, a column under the finger, a company.
  static void choose() => HapticFeedback.selectionClick();

  /// Something was confirmed and is done.
  static void confirm() => HapticFeedback.mediumImpact();

  /// Something was refused, or cannot be done.
  static void refuse() => HapticFeedback.heavyImpact();
}
