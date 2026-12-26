/// By which clock moments are told where somebody stands.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';

/// Every moment below is told by the clock of one office. It goes along into the sheets and dialogs that are opened
/// from there, as a theme does; a page of its own says its own.
class OfficeTime extends InheritedTheme {
  const OfficeTime({super.key, required this.clock, required super.child});

  final PlaceClock clock;

  static PlaceClock of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<OfficeTime>()?.clock ?? const PlaceClock();

  @override
  bool updateShouldNotify(OfficeTime old) => old.clock != clock;

  @override
  Widget wrap(BuildContext context, Widget child) => OfficeTime(clock: clock, child: child);
}
