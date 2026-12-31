/// What a screen shows while it is waiting.
///
/// MOB-10 — nineteen screens load through `AsyncView`, seventeen of them passed no skeleton,
/// and the default was a spinner in the middle of a blank page. A spinner says only "wait":
/// it does not say what is coming, and the layout jumps when the answer lands. The default is
/// now the shape of the content.
///
/// Two spinners survive on purpose, and this test names them, so a third cannot arrive
/// without someone deciding to add it.
library;

import 'dart:async';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Shape, Tile;
import 'package:premier_dashboard/ui/widgets/states.dart';

Future<void> _open(WidgetTester tester, Widget child) async {
  tester.view.physicalSize = const Size(600, 1200);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);

  await tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.light(),
      locale: const Locale('en'),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      home: Scaffold(body: child),
    ),
  );
  await tester.pump();
}

void main() {
  group('a screen still waiting', () {
    testWidgets('draws the shape of its content, not a spinner', (tester) async {
      final answer = Completer<String>();

      await _open(
        tester,
        AsyncView<String>(
          load: () => answer.future,
          builder: (context, value, state) => Text(value),
        ),
      );

      expect(find.byType(PanelSkeleton), findsOneWidget);
      expect(find.byType(Shape), findsWidgets);
      expect(find.byType(CircularProgressIndicator), findsNothing);

      answer.complete('the answer');
      await tester.pump();
      await tester.pump();

      expect(find.text('the answer'), findsOneWidget);
      expect(find.byType(PanelSkeleton), findsNothing);
    });

    testWidgets('still takes a skeleton of its own where the shape is different', (tester) async {
      final answer = Completer<String>();

      await _open(
        tester,
        AsyncView<String>(
          load: () => answer.future,
          skeleton: const Center(child: Text('a shape all of its own')),
          builder: (context, value, state) => Text(value),
        ),
      );

      expect(find.text('a shape all of its own'), findsOneWidget);
      expect(find.byType(PanelSkeleton), findsNothing);

      answer.complete('the answer');
      await tester.pump();
      await tester.pump();
    });
  });

  group('the skeleton', () {
    testWidgets('scrolls as a screen body and does not inside something that already does', (
      tester,
    ) async {
      await _open(tester, const PanelSkeleton());
      expect(find.byType(ListView), findsOneWidget);

      await _open(
        tester,
        ListView(children: const [PanelSkeleton(scrollable: false, panel: false, rows: 2)]),
      );
      // One ListView: the outer one. A second, unbounded, would have thrown.
      expect(find.byType(ListView), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('draws the panel only when the screen leads with one', (tester) async {
      await _open(tester, const PanelSkeleton(rows: 3));
      final withPanel = tester.widgetList(find.byType(Tile)).length;

      await _open(tester, const PanelSkeleton(rows: 3, panel: false));
      final without = tester.widgetList(find.byType(Tile)).length;

      expect(withPanel, without + 1);
    });
  });

  group('the spinners that are left', () {
    /// A spinner alone over a blank region is the pattern MOB-10 was about. One remains, and it is named
    /// here: `app.dart`, the moment before the app knows whether anyone is signed in. There is no shape to
    /// promise yet — the next screen may be the dashboard or the sign-in form.
    ///
    /// The next page of a register was the second. It is drawn in the shape of the rows it will be now
    /// (`MoreRows`), which is what `SYSTEM.md` asks of everything that is on its way: a wheel turning at the
    /// foot of a list the reader is reading is the one thing moving on the screen.
    ///
    /// A spinner inside a button the reader has just pressed is not this pattern and is not
    /// counted: it confirms an action, which is what motion is for.
    test('are the one that was argued for, and no others', () {
      final found = <String>[];
      // In the middle of the page, or alone at its top over the letter of the house.
      final alone = RegExp(r'(Center\(|SafeArea\(.*)child: CircularProgressIndicator');

      for (final file in Directory('lib').listSync(recursive: true).whereType<File>()) {
        if (!file.path.endsWith('.dart')) continue;
        final lines = file.readAsLinesSync();
        for (var i = 0; i < lines.length; i++) {
          if (alone.hasMatch(lines[i])) {
            found.add('${file.path}:${i + 1}');
          }
        }
      }

      expect(found, hasLength(1), reason: 'found: $found');
      expect(found.any((f) => f.startsWith('lib/app.dart:')), isTrue, reason: 'found: $found');
    });
  });
}
