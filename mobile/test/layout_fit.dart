/// Does a label actually fit the box it was given?
///
/// The honest answer is `RenderParagraph.didExceedMaxLines` and nothing else. The string is in
/// the widget tree either way, so `find.text` says yes; `TextOverflow.ellipsis` is set on these
/// labels, so nothing is thrown and `tester.takeException()` is null; and a screenshot of
/// shaped Arabic is not something to judge truncation from. Two confirmed findings turned on
/// exactly this — bottom-bar labels at one and a half times the text size, and every product
/// name in the low-stock card — and the tests written to catch both asserted presence.
///
/// Shared, because the two findings asked for the same assertion.
library;

import 'package:flutter/rendering.dart' show RenderObject, RenderParagraph;
import 'package:flutter_test/flutter_test.dart';

/// Every paragraph under [within] that did not fit, with the width it had and the width it
/// wanted. Empty is the passing case.
///
/// [tolerance] is how much of the single-line intrinsic width a paragraph may want beyond
/// what it was given before it counts as clipped: a label an em or two over has lost nothing
/// a reader needs, and holding every ellipsis in the app to zero would be a different task
/// from the two this was written for.
List<String> clippedIn(WidgetTester tester, Finder within, {double tolerance = 1.0}) {
  final out = <String>[];

  void walk(RenderObject node) {
    if (node is RenderParagraph && node.didExceedMaxLines) {
      final wanted = node.getMaxIntrinsicWidth(double.infinity);
      // With no line limit the flag is only raised by an ellipsis, which cuts the text at the
      // first line that overflowed: one line's worth is what a reader got.
      final lines = node.maxLines ?? 1;
      final given = node.size.width * lines;
      if (wanted > given * tolerance) {
        out.add(
          '"${node.text.toPlainText()}" had ${given.toStringAsFixed(0)}pt '
          'over $lines line(s) and wanted ${wanted.toStringAsFixed(0)}pt',
        );
      }
    }
    node.visitChildren(walk);
  }

  for (final element in within.evaluate()) {
    final render = element.renderObject;
    if (render != null) walk(render);
  }

  return out;
}
