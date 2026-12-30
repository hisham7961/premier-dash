/// A page goes to a place in itself gliding, and at once for whoever asked for less motion.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/glide.dart';

void main() {
  for (final isLess in [false, true]) {
    testWidgets('a list ${isLess ? 'stands at once' : 'glides'} where it was led', (tester) async {
      final scroll = ScrollController();
      addTearDown(scroll.dispose);
      late BuildContext page;
      await tester.pumpWidget(
        MediaQuery(
          data: MediaQueryData(disableAnimations: isLess),
          child: Directionality(
            textDirection: TextDirection.ltr,
            child: Builder(
              builder: (context) {
                page = context;
                return ListView(
                  controller: scroll,
                  children: [for (var i = 0; i < 40; i++) const SizedBox(height: 100)],
                );
              },
            ),
          ),
        ),
      );

      scroll.glideTo(page, 900);
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 60));
      isLess ? expect(scroll.offset, 900) : expect(scroll.offset, inExclusiveRange(0, 900));
      await tester.pumpAndSettle();
      expect(scroll.offset, 900);
    });
  }
}
