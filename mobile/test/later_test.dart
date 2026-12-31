/// What a piece asks for after the page is there: told where it did not come, kept quiet where it is closed.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/page/block.dart';

void main() {
  ApiException thrown(int status) => ApiException(status: status, code: 'x', message: 'boom');

  Future<void> open(WidgetTester tester, Future<String> Function() load) async {
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        localizationsDelegates: const [Strings.delegate],
        home: Scaffold(
          body: Later<String>(
            beside: 1,
            load: load,
            refused: (context) => const Text('without'),
            failed: (context, missed) => Column(children: [const Text('lead'), missed]),
            builder: (context, found) => Text(found ?? 'coming'),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  testWidgets('says that it did not come, and brings it when asked again', (tester) async {
    var asked = 0;
    await open(tester, () async => ++asked == 1 ? throw thrown(500) : 'here');

    expect(find.text('lead'), findsOneWidget);
    expect(find.text('The rest did not load'), findsOneWidget);

    await tester.tap(find.text('Try again'));
    await tester.pumpAndSettle();
    expect(asked, 2);
    expect(find.text('here'), findsOneWidget);
    expect(find.text('Try again'), findsNothing);
  });

  testWidgets('offers nothing to whom it is closed', (tester) async {
    await open(tester, () async => throw thrown(403));

    expect(find.text('without'), findsOneWidget);
    expect(find.text('Try again'), findsNothing);
  });
}
