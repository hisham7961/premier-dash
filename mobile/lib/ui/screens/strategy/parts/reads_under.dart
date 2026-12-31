/// The way from a part of a drawing to its words, for the pages that lead with one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../kit/kit.dart';

/// Which part of a drawing the finger chose, and the way from there to its words further down the page.
mixin ReadsUnder<T extends StatefulWidget> on State<T> {
  String? part;
  String? open;
  final keys = <String, GlobalKey>{};

  GlobalKey keyOf(String section) => keys.putIfAbsent(section, GlobalKey.new);

  void choose(String section) => setState(() => part = section);

  void read(String section) {
    keyOf(section);
    setState(() => open = section);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (keys[section]?.currentContext case final there?) {
        Scrollable.ensureVisible(
          there,
          alignment: 0.1,
          duration: MediaQuery.disableAnimationsOf(there) ? Duration.zero : Time.slow,
        );
      }
    });
  }
}
