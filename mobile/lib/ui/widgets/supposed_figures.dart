/// Whether the page around a figure has already said that all its figures are supposed.
library;

import 'package:material_ui/material_ui.dart';

/// A page whose every figure is supposed, which says so once at its head.
///
/// Its figures then go without the mark of an estimate: on every line it is a word a reader learns
/// to skip, and the one page where it matters most would be the one that taught them to.
class SupposedFigures extends InheritedWidget {
  const SupposedFigures({super.key, required super.child});

  static bool areOver(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<SupposedFigures>() != null;

  @override
  bool updateShouldNotify(SupposedFigures old) => false;
}
