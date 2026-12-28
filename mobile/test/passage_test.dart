/// How a page follows another: along the reading direction, out of the tile that was pressed, and at once for
/// whoever asked for less movement. An iPhone keeps its swipe back in all of it.
library;

import 'package:flutter/gestures.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/passage.dart';

void main() {
  Widget app({
    TextDirection way = TextDirection.ltr,
    TargetPlatform platform = TargetPlatform.android,
    bool still = false,
    bool grows = false,
  }) => MaterialApp(
    theme: AppTheme.dark().copyWith(platform: platform),
    builder: (context, child) => MediaQuery(
      data: MediaQuery.of(context).copyWith(disableAnimations: still),
      child: Directionality(textDirection: way, child: child!),
    ),
    home: Scaffold(
      body: Align(
        alignment: Alignment.topLeft,
        child: Padding(
          padding: const EdgeInsets.all(100),
          child: SizedBox(
            width: 200,
            height: 80,
            child: Builder(
              builder: (tile) => TextButton(
                onPressed: () => grows
                    ? growPage<void>(
                        tile,
                        const Scaffold(body: SizedBox.expand(child: Text('next'))),
                      )
                    : openPage<void>(
                        tile,
                        const Scaffold(body: SizedBox.expand(child: Text('next'))),
                      ),
                child: const Text('go'),
              ),
            ),
          ),
        ),
      ),
    ),
  );

  double leftOf(WidgetTester tester) => tester.getTopLeft(find.text('next')).dx;

  for (final (way, onward) in [(TextDirection.ltr, 1), (TextDirection.rtl, -1)]) {
    testWidgets('the next page comes along the line, $way', (tester) async {
      await tester.pumpWidget(app(way: way));
      await tester.tap(find.text('go'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 30));
      final began = tester.getRect(find.text('next')).center.dx;
      await tester.pumpAndSettle();
      final came = tester.getRect(find.text('next')).center.dx;
      expect((began - came).sign, onward);
      expect((began - came).abs(), lessThanOrEqualTo(30));
    });
  }

  testWidgets('less movement asked for is no movement', (tester) async {
    for (final grows in [false, true]) {
      await tester.pumpWidget(app(still: true, grows: grows));
      await tester.tap(find.text('go'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 20));
      expect(leftOf(tester), 0);
      Navigator.of(tester.element(find.text('next'))).pop();
      await tester.pumpAndSettle();
    }
  });

  testWidgets('a tile grows into its page and the page goes back into it', (tester) async {
    await tester.pumpWidget(app(grows: true));
    final tile = tester.getRect(find.byType(TextButton));
    await tester.tap(find.text('go'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 1));
    final clip = find.ancestor(of: find.text('next'), matching: find.byType(ClipRRect));
    expect(tester.getRect(clip.first).left, closeTo(tile.left, 12));
    expect(tester.getRect(clip.first).height, lessThan(200));
    await tester.pumpAndSettle();
    expect(clip, findsNothing);
    expect(leftOf(tester), 0);
    Navigator.of(tester.element(find.text('next'))).pop();
    await tester.pumpAndSettle();
    expect(find.text('next'), findsNothing);
  });

  testWidgets('an iPhone swipes back from both', (tester) async {
    for (final grows in [false, true]) {
      await tester.pumpWidget(app(platform: TargetPlatform.iOS, grows: grows));
      await tester.tap(find.text('go'));
      await tester.pumpAndSettle();
      final finger = await tester.startGesture(const Offset(5, 300), kind: PointerDeviceKind.touch);
      for (var i = 0; i < 12; i++) {
        await finger.moveBy(const Offset(50, 0));
        await tester.pump(const Duration(milliseconds: 16));
      }
      expect(leftOf(tester), greaterThan(200));
      await finger.up();
      await tester.pumpAndSettle();
      expect(find.text('next'), findsNothing);
    }
  });
}
