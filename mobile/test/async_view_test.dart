/// The one widget every data screen in this app is built on.
///
/// It had a defect that no screen test caught and that no compiler could: the state started
/// as `const Loadable()`, a constant cannot carry the state's own `T`, so Dart inferred
/// `Loadable<Never>` — a subtype of `Loadable<T>`, so it compiled cleanly — and the first
/// answer to arrive was handed to a method whose parameter was `Never`. Every screen that
/// loads anything showed the error card over a perfectly good response.
///
/// So this test does the only thing that would have caught it: it loads something, and
/// looks at what is on the screen.
library;

import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

void main() {
  Widget host<T>({required Future<T> Function() load, required Widget Function(T) show}) =>
      MaterialApp(
        home: Scaffold(
          body: AsyncView<T>(load: load, builder: (context, value, state) => show(value)),
        ),
      );

  testWidgets('shows the answer it loaded, not an error', (tester) async {
    await tester.pumpWidget(
      host<Map<String, dynamic>>(
        load: () async => {'headline': 'KWD 1,234.500'},
        show: (value) => Text('${value['headline']}'),
      ),
    );
    await tester.pump();

    expect(find.text('KWD 1,234.500'), findsOneWidget);
  });

  testWidgets('carries a list through just as happily', (tester) async {
    await tester.pumpWidget(
      host<List<String>>(
        load: () async => ['first', 'second'],
        show: (value) => Text(value.join(' / ')),
      ),
    );
    await tester.pump();

    expect(find.text('first / second'), findsOneWidget);
  });

  testWidgets('a refusal is shown as a refusal, and the figures are not invented', (tester) async {
    await tester.pumpWidget(
      host<Map<String, dynamic>>(
        load: () async => throw ApiException(status: 403, code: 'forbidden', message: 'not yours'),
        show: (value) => const Text('should not be built'),
      ),
    );
    await tester.pump();

    expect(find.text('should not be built'), findsNothing);
  });

  test('a loaded state keeps its value, whatever the type', () {
    expect(Loadable<Map<String, dynamic>>().ready(const {'a': 1}).value, const {'a': 1});
    expect(Loadable<int>().ready(7).value, 7);
    expect(Loadable<List<int>>().ready(const [1, 2]).isReady, isTrue);
  });
}
