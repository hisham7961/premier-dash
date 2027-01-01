import 'package:flutter/widgets.dart';

/// For a page that keeps, above its regions, what one of them was told: a list whose first row leads the page, a count that
/// stands on a tab. The regions are built anew for another company or office; what is kept above them is not, and would
/// stand under the other one's name until that one has answered, and for good where it does not.
mixin ToldOfOne<W extends StatefulWidget> on State<W> {
  String? _whose;

  /// To be called first as the regions of [desk] are built: what was told of another goes.
  void nowOf(Object desk) {
    final whose = '$desk';
    if (whose == _whose) return;
    final isAnother = _whose != null;
    _whose = whose;
    if (isAnother) letGo();
  }

  /// Whether what [desk] answered is still to be kept: an answer may come after another was chosen.
  bool isStillOf(Object desk) => mounted && '$desk' == _whose;

  /// Empties what is kept. It is called while the page is being built, so nothing is asked to be drawn again.
  void letGo();
}
