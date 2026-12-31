/// The six digits of an authenticator: one field that is heard by its name, whatever keyboard they come from.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/access_pieces.dart';

void main() {
  Future<void> open(
    WidgetTester tester, {
    bool isNamed = true,
    String? error,
    ValueChanged<String>? onChanged,
    VoidCallback? onFull,
  }) => tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.light(),
      home: Scaffold(
        body: CodeField(
          label: 'Verification code',
          isNamed: isNamed,
          error: error,
          onChanged: onChanged ?? (_) {},
          onFull: onFull,
        ),
      ),
    ),
  );

  for (final isNamed in [true, false]) {
    testWidgets('is one line, called by its name once (named above: $isNamed)', (tester) async {
      final hears = tester.ensureSemantics();
      await open(tester, isNamed: isNamed);

      final named = find.bySemanticsLabel('Verification code');
      expect(named, findsOneWidget);
      final data = tester.getSemantics(named).getSemanticsData();
      expect(data.flagsCollection.isTextField, isTrue);
      expect(data.flagsCollection.isMultiline, isFalse);
      hears.dispose();
    });
  }

  testWidgets('takes digits as they come and tells once that all six are there', (tester) async {
    final written = <String>[];
    var full = 0;
    await open(tester, onChanged: written.add, onFull: () => full++);

    await tester.enterText(find.byType(TextField), '١٢٣ 456 7');
    expect(written.last, '123456');
    expect(full, 1);

    await tester.enterText(find.byType(TextField), '123457');
    expect(full, 1);
  });

  testWidgets('a code pasted over one that was refused is a new one', (tester) async {
    var full = 0;
    await open(tester, onFull: () => full++);
    await tester.enterText(find.byType(TextField), '123456');
    await open(tester, error: 'Those details were not accepted.', onFull: () => full++);

    await tester.enterText(find.byType(TextField), '654321');
    expect(full, 2);
  });

  testWidgets('takes the finger over the whole height of its cells', (tester) async {
    await open(tester);

    expect(tester.getSize(find.byType(TextField)).height, 58);
  });
}
